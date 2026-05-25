<?php
$meeting = isset($meeting) && is_array($meeting) ? $meeting : [];
$participants = isset($participants) && is_array($participants) ? $participants : [];
$attendance = isset($attendance) && is_array($attendance) ? $attendance : [];

// Determine if edit button should be shown
$currentUser = \FormaLms\lib\FormaUser::getCurrentUser();
$currentUserId = $currentUser ? (int) $currentUser->getIdST() : 0;
$isSuperAdmin = isSuperAdmin();
$isCreator = ($currentUserId === (int) $meeting['creator_id']);
$meetingStatus = trim((string) $meeting['status']);
$canEditMeeting = ($isSuperAdmin || $isCreator) && strtolower($meetingStatus) === 'scheduled';

// Build header buttons
$headerButtons = [
        [
                'label' => 'Back to Meetings',
                'url' => 'index.php?r=lms/tangerinelive/show',
                'class' => 'btn-sm forma-button forma-button-v1',
                'icon' => '<i class="fa fa-arrow-left"></i>',
        ],
];

// Add edit button if meeting is scheduled
if ($canEditMeeting) {
        $headerButtons[] = [
                'label' => 'Edit Meeting',
                'url' => 'index.php?r=lms/tangerinelive/edit&id=' . (int)$meeting['id'],
                'class' => 'btn-sm forma-button',
                'icon' => '<i class="fa fa-pencil"></i>',
        ];
}

echo getContentHeader(
        'Manage Meeting',
        [],
        'Manage participants and view attendance for this meeting.',
        $headerButtons
);
?>

<div class="box">
    <div class="box-header">
        <h4><?= htmlspecialchars($meeting['title'] ?? '') ?></h4>

        <div class="row mt-3">
            <div class="col-md-6">
                <p><strong>Provider:</strong> <?= htmlspecialchars($formattedProvider ?? htmlspecialchars($meeting['provider'] ?? '')) ?></p>
                <p><strong>Status:</strong>
                    <span class="badge bg-<?= $statusClasses[$meetingStatus] ?>">
                        <?= ucfirst($meetingStatus) ?>
                    </span>
                </p>
                <p><strong>Meeting Type:</strong> <?= htmlspecialchars(ucfirst(str_replace('_', ' ', $meeting['meeting_type'] ?? 'general'))) ?></p>
                <p><strong>Access Mode:</strong> <?= htmlspecialchars(ucfirst(str_replace('_', ' ', $meeting['access_mode'] ?? 'organization'))) ?></p>
            </div>
            <div class="col-md-6">
                <p><strong>Start Time:</strong> <?= htmlspecialchars($formattedStartTime ?? '') ?></p>
                <p><strong>End Time:</strong> <?= htmlspecialchars($formattedEndTime ?? '') ?></p>
                <p><strong>Duration:</strong> <?= htmlspecialchars($formattedDuration ?? '0 minutes') ?></p>
                <p><strong>Timezone:</strong> <?= htmlspecialchars($meeting['timezone'] ?? 'UTC') ?></p>
            </div>
        </div>

        <?php if (!empty($meeting['description'])): ?>
        <div class="mt-3">
            <p><strong>Description:</strong></p>
            <p><?= htmlspecialchars($meeting['description'] ?? '') ?></p>
        </div>
        <?php endif; ?>
    </div>
    <div class="box-body">
        <ul class="nav nav-pills" id="meeting-tabs">
            <li class="active">
                <a data-toggle="pill" href="#participants" class="nav-link" data-bs-toggle="pill">
                    <i class="fa fa-users"></i> Meeting Participants
                </a>
            </li>
            <li class="">
                <a data-toggle="pill" href="#attendance" class="nav-link" data-bs-toggle="pill">
                    <i class="fa fa-clipboard"></i> Meeting Attendance
                </a>
            </li>

        </ul>

        <div class="tab-content">
            <!-- Participants Tab -->
            <div id="participants" class="tab-pane active">
                <h5 class="py-5">Participants</h5>
                <div class="mb-3">
                    <a href="index.php?r=lms/tangerinelive/addparticipants&id=<?= (int)$meeting['id'] ?>" class="forma-button">
                        <i class="fa fa-plus"></i> Add Participant
                    </a>
                    <button type="button" id="bulk-delete-btn" class="btn btn-danger" style="display: none;">
                        <i class="fa fa-trash"></i> Delete Selected
                    </button>
                </div>

                <?php echo Form::openForm('participants_form', "index.php?r=lms/tangerinelive/removeparticipant"); ?>
                    <input type="hidden" name="meeting_id" value="<?= (int)$meeting['id'] ?>">
                    <input type="hidden" name="action" value="bulk">
                    <table class="table">
                        <thead>
                        <tr>
                            <th style="width: 40px;">
                                <input type="checkbox" id="select-all-participants" title="Select all">
                            </th>
                            <th>User</th>
                            <th>Type</th>
                            <th>Added At</th>
                            <th>Actions</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php if (!empty($participants)): ?>
                            <?php foreach ($participants as $p): ?>
                                <tr>
                                    <td>
                                        <input type="checkbox" class="participant-checkbox" name="participants[]" value="<?= (int)$p['user_id'] ?>" data-access-type="<?= htmlspecialchars($p['access_type'] ?? 'user') ?>">
                                    </td>
                                    <td><?= htmlspecialchars($p['label']) ?></td>
                                    <td><?= htmlspecialchars($p['access_type_label'] ?? ucfirst(str_replace('_', ' ', $p['access_type'] ?? 'user'))) ?></td>
                                    <td><?= htmlspecialchars($p['created_at']) ?></td>
                                    <td>
                                        <button type="button" class="btn btn-sm btn-danger delete-participant-btn" data-user-id="<?= (int)$p['user_id'] ?>" data-access-type="<?= htmlspecialchars($p['access_type'] ?? 'user') ?>">
                                            <i class="fa fa-trash"></i> Remove
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" class="text-center text-muted">
                                    <i class="fa fa-users fa-5x" aria-hidden="true"></i><br>
                                    No participants added yet.
                                </td>
                            </tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                <?php echo Form::closeForm(); ?>
            </div>

            <!-- Attendance Tab -->
            <div id="attendance" class="tab-pane">
                <h5>Attendance</h5>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                        <tr>
                            <th>User</th>
                            <th>Status</th>
                            <th>Joined At</th>
                            <th>Left At</th>
                            <th>Duration (min)</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php if (!empty($attendance)): ?>
                            <?php foreach ($attendance as $a): ?>
                                <tr>
                                    <td><?= htmlspecialchars($a['user_label']) ?></td>
                                    <td><?= htmlspecialchars(ucfirst($a['attendance_status'])) ?></td>
                                    <td><?= htmlspecialchars($a['joined_at']) ?></td>
                                    <td><?= htmlspecialchars($a['left_at']) ?></td>
                                    <td><?= (int)$a['total_duration_minutes'] ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" class="text-center text-muted">
                                    <i class="fa fa-clipboard fa-5x" aria-hidden="true"></i><br>
                                    No attendance records available yet.
                                </td>
                            </tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Handle individual delete button clicks
    document.querySelectorAll('.delete-participant-btn').forEach(function(btn) {
        btn.addEventListener('click', function(e) {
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
        selectAllCheckbox.addEventListener('change', function() {
            participantCheckboxes.forEach(function(checkbox) {
                checkbox.checked = selectAllCheckbox.checked;
            });
            updateBulkDeleteButton();
        });
    }

    // Handle individual checkbox changes
    participantCheckboxes.forEach(function(checkbox) {
        checkbox.addEventListener('change', updateBulkDeleteButton);
    });

    // Update bulk delete button visibility
    function updateBulkDeleteButton() {
        const selectedCount = document.querySelectorAll('.participant-checkbox:checked').length;
        const bulkDeleteBtn = document.getElementById('bulk-delete-btn');

        if (selectedCount > 0) {
            bulkDeleteBtn.style.display = 'inline-block';
            bulkDeleteBtn.textContent = '';
            bulkDeleteBtn.innerHTML = '<i class="fa fa-trash"></i> Delete Selected (' + selectedCount + ')';
        } else {
            bulkDeleteBtn.style.display = 'none';
        }
    }

    // Handle bulk delete button click
    const bulkDeleteBtn = document.getElementById('bulk-delete-btn');
    if (bulkDeleteBtn) {
        bulkDeleteBtn.addEventListener('click', function() {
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

