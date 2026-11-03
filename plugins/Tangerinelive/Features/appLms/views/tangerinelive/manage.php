<?php
$meeting = isset($meeting) && is_array($meeting) ? $meeting : [];
$participants = isset($participants) && is_array($participants) ? $participants : [];
$attendance = isset($attendance) && is_array($attendance) ? $attendance : [];
$attendanceSummary = isset($attendanceSummary) && is_array($attendanceSummary) ? $attendanceSummary : [
        'total_attendees' => count($attendance),
        'avg_duration_minutes' => 0,
        'first_joined_display' => null,
        'first_joined_label' => null,
        'last_left_display' => null,
        'last_left_label' => null,
];
$providerIconUrl = isset($providerIconUrl) ? (string)$providerIconUrl : '';

// Determine if edit button should be shown
$currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();
$currentUserId = $currentUser ? (int)$currentUser->getIdST() : 0;
$isSuperAdmin = isSuperAdmin();
$isCreator = ($currentUserId === (int)$meeting['creator_id']);
$meetingStatus = trim((string)$meeting['status']);
$statusKey = strtolower($meetingStatus);
$canEditMeeting = ($isSuperAdmin || $isCreator) && $statusKey === 'scheduled';
$statusLabels = ['scheduled' => 'Upcoming', 'live' => 'Live', 'ended' => 'Ended', 'cancelled' => 'Cancelled'];
$statusLabel = $statusLabels[$statusKey] ?? ucfirst($statusKey);

if (!function_exists('tl_format_minutes_compact')) {
    function tl_format_minutes_compact(int $minutes): string
    {
        if ($minutes <= 0) {
            return '0m';
        }
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;
        $out = '';
        if ($h > 0) {
            $out .= $h . 'h ';
        }
        $out .= $m . 'm';
        return trim($out);
    }
}

if (!function_exists('tl_initials')) {
    function tl_initials(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            return '?';
        }
        $parts = preg_split('/\s+/', $name);
        $initials = '';
        foreach (array_slice($parts, 0, 2) as $part) {
            $initials .= mb_strtoupper(mb_substr($part, 0, 1));
        }
        return $initials !== '' ? $initials : mb_strtoupper(mb_substr($name, 0, 2));
    }
}

// Build header buttons
$headerButtons = [
        [
                'label' => 'Back to Meetings',
                'url' => 'index.php?r=lms/tangerinelive/show',
                'class' => 'btn-sm forma-button forma-button-v1',
                'icon' => '<i data-lucide="chevron-left"></i>',
        ],
];

// Add edit button if meeting is scheduled
if ($canEditMeeting) {
    $headerButtons[] = [
            'label' => 'Edit Meeting',
            'url' => 'index.php?r=lms/tangerinelive/edit&id=' . (int)$meeting['id'],
            'class' => 'btn-sm forma-button',
            'icon' => '<i data-lucide="pencil"></i>',
    ];
}

echo getContentHeader(
        'Manage Meeting',
        [
                ['label' => 'Video Conference', 'url' => 'index.php?r=lms/tangerinelive/show'],
                ['label' => 'Manage Meeting'],
        ],
        'Manage participants and view attendance for this meeting.',
        $headerButtons
);
?>

<div class="box">
    <div class="box-body">

        <div class="d-flex align-items-center gap-3 mb-3">
            <?php if ($providerIconUrl !== ''): ?>
                <div class="tl-provider-badge tl-provider-badge--lg tl-provider-badge--<?= htmlspecialchars($meeting['provider'] ?? '') ?>"
                     style="width:56px;height:56px;">
                    <img src="<?= htmlspecialchars($providerIconUrl) ?>" alt="" width="28" height="28">
                </div>
            <?php else: ?>
                <div class="stats-icon-box" style="width:56px;height:56px;">
                    <i data-lucide="video"></i>
                </div>
            <?php endif; ?>
            <div>
                <div class="d-flex align-items-center gap-2">
                    <h4 class="mb-0"><?= htmlspecialchars($meeting['title'] ?? '') ?></h4>
                    <span class="tl-status-badge tl-status-badge--<?= htmlspecialchars($statusClasses[$statusKey] ?? 'secondary') ?>">
                        <span class="tl-status-dot"></span>
                        <?= htmlspecialchars($statusLabel) ?>
                    </span>
                </div>
                <?php if (!empty($meeting['description'])): ?>
                    <div class="text-muted small"><?= htmlspecialchars($meeting['description']) ?></div>
                <?php endif; ?>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-12 col-md-4">
                <div class="d-flex align-items-start gap-2 mb-3">
                    <div class="tl-icon-tint"><i data-lucide="video"></i></div>
                    <div>
                        <div class="text-muted small">Provider</div>
                        <div class="fw-semibold"><?= htmlspecialchars($formattedProvider ?? htmlspecialchars($meeting['provider'] ?? '')) ?></div>
                    </div>
                </div>
                <div class="d-flex align-items-start gap-2 mb-3">
                    <div class="tl-icon-tint"><i data-lucide="layers"></i></div>
                    <div>
                        <div class="text-muted small">Meeting Type</div>
                        <div class="fw-semibold"><?= htmlspecialchars(ucfirst(str_replace('_', ' ', $meeting['meeting_type'] ?? 'general'))) ?></div>
                    </div>
                </div>
                <div class="d-flex align-items-start gap-2">
                    <div class="tl-icon-tint"><i data-lucide="shield-check"></i></div>
                    <div>
                        <div class="text-muted small">Access Mode</div>
                        <div class="fw-semibold"><?= htmlspecialchars(ucfirst(str_replace('_', ' ', $meeting['access_mode'] ?? 'organization'))) ?></div>
                    </div>
                </div>
            </div>
            <div class="col-12 col-md-4">
                <div class="d-flex align-items-start gap-2 mb-3">
                    <div class="tl-icon-tint"><i data-lucide="calendar"></i></div>
                    <div>
                        <div class="text-muted small">Start Time</div>
                        <div class="fw-semibold"><?= htmlspecialchars($formattedStartTime ?? '') ?></div>
                    </div>
                </div>
                <div class="d-flex align-items-start gap-2 mb-3">
                    <div class="tl-icon-tint"><i data-lucide="calendar"></i></div>
                    <div>
                        <div class="text-muted small">End Time</div>
                        <div class="fw-semibold"><?= htmlspecialchars($formattedEndTime ?? '') ?></div>
                    </div>
                </div>
                <div class="d-flex align-items-start gap-2">
                    <div class="tl-icon-tint"><i data-lucide="clock"></i></div>
                    <div>
                        <div class="text-muted small">Duration</div>
                        <div class="fw-semibold"><?= htmlspecialchars($formattedDuration ?? '0 minutes') ?></div>
                    </div>
                </div>
            </div>
            <div class="col-12 col-md-4">
                <div class="d-flex align-items-start gap-2">
                    <div class="tl-icon-tint"><i data-lucide="globe"></i></div>
                    <div>
                        <div class="text-muted small">Timezone</div>
                        <div class="fw-semibold"><?= htmlspecialchars($meeting['timezone'] ?? 'UTC') ?></div>
                    </div>
                </div>
            </div>
        </div>

        <hr class="tl-form-divider">

        <div class="d-flex align-items-start gap-2">
            <div class="tl-icon-tint"><i data-lucide="file-text"></i></div>
            <div>
                <div class="fw-semibold">Description</div>
                <div class="text-muted small"><?= !empty($meeting['description']) ? htmlspecialchars($meeting['description']) : 'No description provided.' ?></div>
            </div>
        </div>

    </div>
</div>

<div class="box">
    <div class="box-body">

        <nav class="tl-manage-tabs" id="meeting-tabs" role="tablist" aria-label="Manage meeting">
            <a href="#participants" class="tl-manage-tab" data-tab-target="participants" role="tab">
                <i data-lucide="users"></i> Participants
            </a>
            <a href="#attendance" class="tl-manage-tab" data-tab-target="attendance" role="tab">
                <i data-lucide="clipboard"></i> Attendance
            </a>
        </nav>

        <div class="tab-content">
            <!-- Participants Tab -->
            <div id="participants" class="tab-pane active">
                <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
                    <div>
                        <h5 class="mb-1">Participants</h5>
                        <div class="text-muted small">Manage meeting participants and invite users to join.</div>
                    </div>
                    <div>
                        <a href="index.php?r=lms/tangerinelive/addparticipants&id=<?= (int)$meeting['id'] ?>"
                           class="forma-button">
                            <i data-lucide="plus"></i> Add Participant
                        </a>
                        <button type="button" id="bulk-delete-btn" class="btn btn-danger" style="display: none;">
                            <i data-lucide="trash-2"></i> Delete Selected
                        </button>
                    </div>
                </div>

                <?php if (empty($participants)): ?>

                    <div class="tl-empty-state">
                        <i data-lucide="users" class="tl-empty-icon mb-2"></i>
                        <h6 class="mb-1">No participants yet</h6>
                        <p class="text-muted mb-3">No participants have been added to this meeting.</p>
                        <a href="index.php?r=lms/tangerinelive/addparticipants&id=<?= (int)$meeting['id'] ?>"
                           class="forma-button">
                            <i data-lucide="plus"></i> Add Participant
                        </a>
                    </div>

                <?php else: ?>

                    <?php echo Form::openForm('participants_form', "index.php?r=lms/tangerinelive/removeparticipant"); ?>
                    <input type="hidden" name="meeting_id" value="<?= (int)$meeting['id'] ?>">
                    <input type="hidden" name="action" value="bulk">
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                            <tr>
                                <th style="width: 40px;">
                                    <input type="checkbox" id="select-all-participants" title="Select all">
                                </th>
                                <th>User</th>
                                <th>Type</th>
                                <th>Added At</th>
                                <th class="text-end">Actions</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($participants as $p): ?>
                                <tr>
                                    <td>
                                        <input type="checkbox" class="participant-checkbox" name="participants[]"
                                               value="<?= (int)$p['user_id'] ?>"
                                               data-access-type="<?= htmlspecialchars($p['access_type'] ?? 'user') ?>">
                                    </td>
                                    <td><?= htmlspecialchars($p['label']) ?></td>
                                    <td><?= htmlspecialchars($p['access_type_label'] ?? ucfirst(str_replace('_', ' ', $p['access_type'] ?? 'user'))) ?></td>
                                    <td><?= htmlspecialchars($p['created_at']) ?></td>
                                    <td class="text-end">
                                        <button type="button" class="btn btn-sm btn-danger delete-participant-btn"
                                                data-user-id="<?= (int)$p['user_id'] ?>"
                                                data-access-type="<?= htmlspecialchars($p['access_type'] ?? 'user') ?>">
                                            <i data-lucide="trash-2"></i> Remove
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php echo Form::closeForm(); ?>

                <?php endif; ?>
            </div>

            <!-- Attendance Tab -->
            <div id="attendance" class="tab-pane">
                <h5 class="mb-3">Attendance</h5>

                <?php if (empty($attendance)): ?>

                    <div class="tl-empty-state">
                        <i data-lucide="clipboard" class="tl-empty-icon mb-2"></i>
                        <h6 class="mb-1">No attendance recorded</h6>
                        <p class="text-muted mb-0">No one has joined this meeting yet.</p>
                    </div>

                <?php else: ?>

                    <div class="row g-3 mb-4">
                        <div class="col-6 col-lg-3">
                            <div class="box mb-0">
                                <div class="box-body d-flex align-items-center gap-3">
                                    <div class="stats-icon-box"><i data-lucide="users"></i></div>
                                    <div>
                                        <div class="text-muted small">Total Attendees</div>
                                        <div class="fw-bold fs-5"><?= (int)$attendanceSummary['total_attendees'] ?></div>
                                        <div class="text-muted small">Unique participants</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-6 col-lg-3">
                            <div class="box mb-0">
                                <div class="box-body d-flex align-items-center gap-3">
                                    <div class="stats-icon-box"><i data-lucide="clock"></i></div>
                                    <div>
                                        <div class="text-muted small">Avg Duration</div>
                                        <div class="fw-bold fs-5"><?= htmlspecialchars(tl_format_minutes_compact((int)$attendanceSummary['avg_duration_minutes'])) ?></div>
                                        <div class="text-muted small">Per participant</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-6 col-lg-3">
                            <div class="box mb-0">
                                <div class="box-body d-flex align-items-center gap-3">
                                    <div class="stats-icon-box"><i data-lucide="log-in"></i></div>
                                    <div>
                                        <div class="text-muted small">First Joined</div>
                                        <div class="fw-bold fs-6"><?= htmlspecialchars($attendanceSummary['first_joined_display'] ?? '-') ?></div>
                                        <div class="text-muted small"><?= htmlspecialchars($attendanceSummary['first_joined_label'] ?? '') ?></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-6 col-lg-3">
                            <div class="box mb-0">
                                <div class="box-body d-flex align-items-center gap-3">
                                    <div class="stats-icon-box"><i data-lucide="log-out"></i></div>
                                    <div>
                                        <div class="text-muted small">Last Left</div>
                                        <div class="fw-bold fs-6"><?= htmlspecialchars($attendanceSummary['last_left_display'] ?? '-') ?></div>
                                        <div class="text-muted small"><?= htmlspecialchars($attendanceSummary['last_left_label'] ?? '') ?></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                            <tr>
                                <th>Participant</th>
                                <th>Joined At</th>
                                <th>Left At</th>
                                <th>Duration</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($attendance as $a):
                                $inMeeting = empty($a['left_at']);
                                $durationMinutes = (int)($a['total_duration_minutes'] ?? 0);
                                if ($inMeeting && !empty($a['joined_at'])) {
                                    try {
                                        $joinedDt = new \DateTime((string)$a['joined_at'], new \DateTimeZone('UTC'));
                                        $nowDt = new \DateTime('now', new \DateTimeZone('UTC'));
                                        $durationMinutes = max(0, (int)floor(($nowDt->getTimestamp() - $joinedDt->getTimestamp()) / 60));
                                    } catch (\Throwable $e) {
                                        // keep stored duration on failure
                                    }
                                }
                                ?>
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="tl-avatar"><?= htmlspecialchars(tl_initials($a['user_label'] ?? '')) ?></span>
                                            <?= htmlspecialchars($a['user_label']) ?>
                                        </div>
                                    </td>
                                    <td><?= htmlspecialchars($a['joined_at'] ?: '-') ?></td>
                                    <td>
                                        <?php if ($inMeeting): ?>
                                            <span class="text-success"><i data-lucide="circle" class="me-1"></i>In meeting</span>
                                        <?php else: ?>
                                            <?= htmlspecialchars($a['left_at']) ?>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= htmlspecialchars(tl_format_minutes_compact($durationMinutes)) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
    (function () {
        var TAB_IDS = ['participants', 'attendance'];
        var tabLinks = document.querySelectorAll('#meeting-tabs .tl-manage-tab');
        var tabPanes = document.querySelectorAll('.tab-content > .tab-pane');

        function activateTab(tabId) {
            if (TAB_IDS.indexOf(tabId) === -1) {
                tabId = TAB_IDS[0];
            }
            tabLinks.forEach(function (link) {
                link.classList.toggle('active', link.getAttribute('data-tab-target') === tabId);
            });
            tabPanes.forEach(function (pane) {
                pane.classList.toggle('active', pane.id === tabId);
            });
        }

        function tabFromHash() {
            return (window.location.hash || '').replace('#', '') || TAB_IDS[0];
        }

        activateTab(tabFromHash());
        window.addEventListener('hashchange', function () {
            activateTab(tabFromHash());
        });
    })();
</script>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        // Handle individual delete button clicks
        document.querySelectorAll('.delete-participant-btn').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                const userId = this.getAttribute('data-user-id');
                const accessType = this.getAttribute('data-access-type');
                const userName = this.closest('tr').querySelector('td:nth-child(2)').textContent.trim();

                // Show confirmation dialog
                if (confirm('Are you sure you want to remove "' + userName + '" from this meeting?')) {
                    // Submit individual delete form
                    const form = document.createElement('form');
                    form.method = 'POST';
                    form.action = 'index.php?r=lms/tangerinelive/removeparticipant';

                    const authEl = document.querySelector('input[name="authentic_request"]');
                    const authToken = authEl ? authEl.value : '';

                    form.innerHTML = `
                    <input type="hidden" name="meeting_id" value="<?= (int)$meeting['id'] ?>">
                    <input type="hidden" name="action" value="single">
                    <input type="hidden" name="user_id" value="${userId}">
                    <input type="hidden" name="access_type" value="${accessType}">
                    ` + (authToken ? `<input type="hidden" name="authentic_request" value="${authToken}">` : '') + `
                `;
                    document.body.appendChild(form);
                    form.submit();
                }
            });
        });

        // Handle select all checkbox
        const selectAllCheckbox = document.getElementById('select-all-participants');
        const participantCheckboxes = document.querySelectorAll('.participant-checkbox');

        if (selectAllCheckbox) {
            selectAllCheckbox.addEventListener('change', function () {
                participantCheckboxes.forEach(function (checkbox) {
                    checkbox.checked = selectAllCheckbox.checked;
                });
                updateBulkDeleteButton();
            });
        }

        // Handle individual checkbox changes
        participantCheckboxes.forEach(function (checkbox) {
            checkbox.addEventListener('change', updateBulkDeleteButton);
        });

        // Update bulk delete button visibility
        function updateBulkDeleteButton() {
            const selectedCount = document.querySelectorAll('.participant-checkbox:checked').length;
            const bulkDeleteBtn = document.getElementById('bulk-delete-btn');

            if (selectedCount > 0) {
                bulkDeleteBtn.style.display = 'inline-block';
                bulkDeleteBtn.textContent = '';
                bulkDeleteBtn.innerHTML = '<i data-lucide="trash-2"></i> Delete Selected (' + selectedCount + ')';
                if (window.lucide && window.lucide.createIcons) window.lucide.createIcons({root: bulkDeleteBtn});
            } else {
                bulkDeleteBtn.style.display = 'none';
            }
        }

        // Handle bulk delete button click
        const bulkDeleteBtn = document.getElementById('bulk-delete-btn');
        if (bulkDeleteBtn) {
            bulkDeleteBtn.addEventListener('click', function () {
                const selectedCount = document.querySelectorAll('.participant-checkbox:checked').length;

                if (confirm('Are you sure you want to remove ' + selectedCount + ' participant(s) from this meeting? This action cannot be undone.')) {
                    // Ensure authentic_request is present on the bulk form before submitting
                    const bulkForm = document.getElementById('participants_form');
                    if (bulkForm) {
                        const existingAuth = bulkForm.querySelector('input[name="authentic_request"]');
                        if (!existingAuth) {
                            const authEl = document.querySelector('input[name="authentic_request"]');
                            const authToken = authEl ? authEl.value : '';
                            if (authToken) {
                                const hidden = document.createElement('input');
                                hidden.type = 'hidden';
                                hidden.name = 'authentic_request';
                                hidden.value = authToken;
                                bulkForm.appendChild(hidden);
                            }
                        }
                        bulkForm.submit();
                    }
                }
            });
        }
    });
</script>
