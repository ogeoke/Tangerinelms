<?php
$meeting = isset($meeting) && is_array($meeting) ? $meeting : [];
$providerMeetingId = isset($providerMeetingId) ? (string)$providerMeetingId : '';
$formattedProvider = isset($formattedProvider) ? (string)$formattedProvider : 'Unknown Provider';
$formattedStartTime = isset($formattedStartTime) ? (string)$formattedStartTime : '-';
$formattedEndTime = isset($formattedEndTime) ? (string)$formattedEndTime : '-';
$formattedDuration = isset($formattedDuration) ? (string)$formattedDuration : '-';
$currentUserName = isset($currentUserName) ? (string)$currentUserName : 'Guest';
$currentUserEmail = isset($currentUserEmail) ? (string)$currentUserEmail : '';

$meetingTitle = isset($meeting['title']) ? (string)$meeting['title'] : 'Video Conference';
$meetingDescription = isset($meeting['description']) ? (string)$meeting['description'] : '';
$meetingStatus = isset($meeting['status']) ? (string)$meeting['status'] : 'scheduled';
$joinUrl = 'index.php?r=lms/tangerinelive/meetingRoom&id='. urlencode($providerMeetingId);
$meetingPassword = isset($meeting['meeting_password']) ? (string)$meeting['meeting_password'] : '';
$providerIconUrl = isset($providerIconUrl) ? (string)$providerIconUrl : '';

echo getContentHeader(
    htmlspecialchars($meetingTitle),
    [
        ['label'=>'Video Conference', 'url'=>'index.php?r=lms/tangerinelive/show'],
        ['label'=>'Join Meeting'],
    ],
    'Join the video conference session',
    [
        [
            'label' => 'Back to Video Conference',
            'url' => 'index.php?r=lms/tangerinelive/show',
            'class' => 'btn-sm forma-button forma-button-v1',
            'icon' => '<i data-lucide="chevron-left"></i>',
        ],
    ]
);
?>

<div class="row g-4">
    <div class="col-lg-8">

        <div class="box mb-0">
            <div class="box-header with-border">
                <h3 class="box-title">Meeting Details</h3>
            </div>
            <div class="box-body">

                <?php
                $statusBadgeClass = 'secondary';
                $statusLabel = 'Scheduled';

                switch (strtolower($meetingStatus)) {
                    case 'live':
                        $statusBadgeClass = 'success';
                        $statusLabel = 'Live';
                        break;
                    case 'scheduled':
                        $statusBadgeClass = 'warning';
                        $statusLabel = 'Upcoming';
                        break;
                    case 'ended':
                        $statusBadgeClass = 'secondary';
                        $statusLabel = 'Ended';
                        break;
                    case 'cancelled':
                        $statusBadgeClass = 'danger';
                        $statusLabel = 'Cancelled';
                        break;
                }
                ?>

                <!-- Provider + Status -->
                <div class="d-flex align-items-center gap-3 mb-3">
                    <?php if ($providerIconUrl !== ''): ?>
                        <div class="tl-provider-badge tl-provider-badge--lg tl-provider-badge--<?= htmlspecialchars($meeting['provider'] ?? '') ?>" style="width:56px;height:56px;">
                            <img src="<?= htmlspecialchars($providerIconUrl) ?>" alt="" width="28" height="28">
                        </div>
                    <?php else: ?>
                        <div class="stats-icon-box" style="width:56px;height:56px;">
                            <i data-lucide="video"></i>
                        </div>
                    <?php endif; ?>
                    <span class="fw-semibold fs-5"><?= htmlspecialchars($formattedProvider) ?></span>
                    <span class="tl-status-badge tl-status-badge--<?= htmlspecialchars($statusBadgeClass) ?>">
                        <span class="tl-status-dot"></span>
                        <?= htmlspecialchars($statusLabel) ?>
                    </span>
                </div>

                <!-- Meeting Title -->
                <div class="mb-4">
                    <h4 class="mb-1">
                        <?= htmlspecialchars($meetingTitle) ?>
                    </h4>
                    <?php if ($meetingDescription !== ''): ?>
                        <p class="text-muted mb-0">
                            <?= htmlspecialchars(substr($meetingDescription, 0, 200)) ?>
                            <?php if (strlen($meetingDescription) > 200): ?>...<?php endif; ?>
                        </p>
                    <?php endif; ?>
                </div>

                <!-- Meeting Information Grid -->
                <div class="row g-4 mb-4">

                    <div class="col-sm-6">
                        <div class="d-flex align-items-start gap-2">
                            <div class="tl-icon-tint"><i data-lucide="video"></i></div>
                            <div>
                                <div class="text-muted small">Provider</div>
                                <div class="fw-semibold">
                                    <?= htmlspecialchars($formattedProvider) ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-sm-6">
                        <div class="d-flex align-items-start gap-2">
                            <div class="tl-icon-tint"><i data-lucide="clock"></i></div>
                            <div>
                                <div class="text-muted small">Start Time</div>
                                <div class="fw-semibold">
                                    <?= htmlspecialchars($formattedStartTime) ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-sm-6">
                        <div class="d-flex align-items-start gap-2">
                            <div class="tl-icon-tint"><i data-lucide="hourglass"></i></div>
                            <div>
                                <div class="text-muted small">Duration</div>
                                <div class="fw-semibold">
                                    <?= htmlspecialchars($formattedDuration) ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-sm-6">
                        <div class="d-flex align-items-start gap-2">
                            <div class="tl-icon-tint"><i data-lucide="user"></i></div>
                            <div>
                                <div class="text-muted small">Joining As</div>
                                <div class="fw-semibold">
                                    <?= htmlspecialchars($currentUserName) ?>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>

                <!-- Password Section (if applicable) -->
                <?php if ($meetingPassword !== ''): ?>
                    <hr class="tl-form-divider">

                    <div class="tl-password-panel">
                        <div class="d-flex align-items-start gap-2">
                            <i data-lucide="key" class="text-primary mt-1"></i>
                            <div class="flex-grow-1">
                                <div class="fw-semibold mb-2">Meeting Password</div>
                                <div class="d-flex align-items-center gap-2 mb-2" style="max-width: 320px;">
                                    <div class="font-monospace border rounded px-3 py-2 flex-grow-1" id="meeting_password_value" style="user-select: all;">
                                        <?= htmlspecialchars($meetingPassword) ?>
                                    </div>
                                    <button type="button" class="tl-action-icon" id="copy_password_btn" title="Copy password" aria-label="Copy meeting password">
                                        <i data-lucide="copy"></i>
                                    </button>
                                </div>
                                <div class="text-muted small">You may need this if the meeting requires authentication.</div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

            </div>
        </div>

    </div>

    <div class="col-lg-4">

        <!-- Join Meeting Card -->
        <div class="box">
            <div class="box-header with-border">
                <h3 class="box-title">Ready to Join?</h3>
            </div>
            <div class="box-body">

                <?php if (strtolower($meetingStatus) === 'live'): ?>

                    <div class="tl-status-panel tl-status-panel--success mb-3">
                        <i data-lucide="circle-check" class="mt-1"></i>
                        <div>
                            <div class="tl-status-panel-title">This meeting is now live!</div>
                            <div class="tl-status-panel-body">Click the button below to join the meeting.</div>
                        </div>
                    </div>

                    <?php if ($joinUrl !== ''): ?>
                        <a href="<?= htmlspecialchars($joinUrl) ?>"
                           class="forma-button btn-lg w-p100 mb-3">
                            <i data-lucide="circle-play" class="me-2"></i>
                            Join Meeting Now
                        </a>
                    <?php else: ?>
                        <div class="tl-status-panel tl-status-panel--danger">
                            <i data-lucide="triangle-alert" class="mt-1"></i>
                            <div class="tl-status-panel-body">The join link for this meeting is not available. Please contact the organizer.</div>
                        </div>
                    <?php endif; ?>

                <?php elseif (strtolower($meetingStatus) === 'scheduled'): ?>

                    <div class="tl-status-panel tl-status-panel--warning mb-3">
                        <i data-lucide="info" class="mt-1"></i>
                        <div>
                            <div class="tl-status-panel-title">This meeting is scheduled for later.</div>
                            <div class="tl-status-panel-body">It will be available to join once it goes live.</div>
                        </div>
                    </div>

                    <div class="d-grid gap-2">
                        <button class="btn btn-primary" disabled>
                            <i data-lucide="clock" class="me-2"></i>
                            Not Yet Available
                        </button>
                        <small class="text-muted text-center">
                            Join button will be enabled when the meeting starts
                        </small>
                    </div>

                <?php elseif (strtolower($meetingStatus) === 'ended'): ?>

                    <div class="tl-status-panel tl-status-panel--secondary mb-3">
                        <i data-lucide="check" class="mt-1"></i>
                        <div>
                            <div class="tl-status-panel-title">This meeting has ended.</div>
                            <div class="tl-status-panel-body">You can no longer join it.</div>
                        </div>
                    </div>

                    <button class="btn btn-secondary w-p100" disabled>
                        <i data-lucide="clock" class="me-2"></i>
                        Meeting Ended
                    </button>

                <?php else: ?>

                    <div class="tl-status-panel tl-status-panel--danger mb-3">
                        <i data-lucide="circle-x" class="mt-1"></i>
                        <div class="tl-status-panel-title">This meeting has been cancelled.</div>
                    </div>

                    <button class="btn btn-danger w-p100" disabled>
                        <i data-lucide="x" class="me-2"></i>
                        Meeting Cancelled
                    </button>

                <?php endif; ?>

            </div>
        </div>

        <!-- Instructions Card -->
        <div class="box mt-4 mb-0">
            <div class="box-header with-border">
                <h3 class="box-title">Tips for Joining</h3>
            </div>
            <div class="box-body">
                <ul class="list-group list-group-flush">
                    <li class="list-group-item px-0">
                        <div class="d-flex align-items-start gap-2">
                            <i data-lucide="wifi" class="text-primary mt-1"></i>
                            <div>
                                <div class="fw-semibold">Good internet</div>
                                <div class="text-muted small">Ensure a stable connection</div>
                            </div>
                        </div>
                    </li>
                    <li class="list-group-item px-0">
                        <div class="d-flex align-items-start gap-2">
                            <i data-lucide="mic" class="text-primary mt-1"></i>
                            <div>
                                <div class="fw-semibold">Check audio/video</div>
                                <div class="text-muted small">Test before joining</div>
                            </div>
                        </div>
                    </li>
                    <li class="list-group-item px-0">
                        <div class="d-flex align-items-start gap-2">
                            <i data-lucide="bell" class="text-primary mt-1"></i>
                            <div>
                                <div class="fw-semibold">Be on time</div>
                                <div class="text-muted small">Join a few minutes early</div>
                            </div>
                        </div>
                    </li>
                    <li class="list-group-item px-0">
                        <div class="d-flex align-items-start gap-2">
                            <i data-lucide="headphones" class="text-primary mt-1"></i>
                            <div>
                                <div class="fw-semibold">Quiet space</div>
                                <div class="text-muted small">Find a quiet location to join from</div>
                            </div>
                        </div>
                    </li>
                </ul>
            </div>
        </div>

    </div>

</div>

<?php if ($meetingPassword !== ''): ?>
<script>
    (function () {
        var copyBtn = document.getElementById('copy_password_btn');
        var valueEl = document.getElementById('meeting_password_value');
        if (!copyBtn || !valueEl) return;

        copyBtn.addEventListener('click', function () {
            var text = valueEl.textContent.trim();
            var done = function () {
                var icon = copyBtn.querySelector('i');
                copyBtn.setAttribute('title', 'Copied!');
                if (icon) icon.setAttribute('data-lucide', 'check');
                if (window.lucide && window.lucide.createIcons) window.lucide.createIcons({root: copyBtn});
                setTimeout(function () {
                    copyBtn.setAttribute('title', 'Copy password');
                    if (icon) icon.setAttribute('data-lucide', 'copy');
                    if (window.lucide && window.lucide.createIcons) window.lucide.createIcons({root: copyBtn});
                }, 2000);
            };

            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(done).catch(function () {});
            } else {
                var range = document.createRange();
                range.selectNode(valueEl);
                window.getSelection().removeAllRanges();
                window.getSelection().addRange(range);
                try { document.execCommand('copy'); done(); } catch (e) {}
                window.getSelection().removeAllRanges();
            }
        });
    })();
</script>
<?php endif; ?>
