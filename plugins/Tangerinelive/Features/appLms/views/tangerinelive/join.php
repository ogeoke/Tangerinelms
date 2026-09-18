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

<div class="row">
    <div class="col-lg-8">

        <div class="box mb-4">
            <div class="box-header with-border">
                <h3 class="box-title">Meeting Details</h3>
            </div>
            <div class="box-body">

                <!-- Status Banner -->
                <?php
                $statusBadgeClass = 'secondary';
                $statusMessage = 'Scheduled';

                switch(strtolower($meetingStatus)) {
                    case 'live':
                        $statusBadgeClass = 'success';
                        $statusMessage = 'Live - Ready to Join';
                        break;
                    case 'scheduled':
                        $statusBadgeClass = 'warning';
                        $statusMessage = 'Upcoming - Scheduled';
                        break;
                    case 'ended':
                        $statusBadgeClass = 'secondary';
                        $statusMessage = 'Ended';
                        break;
                    case 'cancelled':
                        $statusBadgeClass = 'danger';
                        $statusMessage = 'Cancelled';
                        break;
                }
                ?>

                <div class="d-flex align-items-center gap-2 mb-3">
                    <?php if ($providerIconUrl !== ''): ?>
                        <span class="tl-provider-badge tl-provider-badge--<?= htmlspecialchars($meeting['provider'] ?? '') ?>">
                            <img src="<?= htmlspecialchars($providerIconUrl) ?>" alt="" width="16" height="16">
                        </span>
                    <?php endif; ?>
                    <span class="fw-semibold"><?= htmlspecialchars($formattedProvider) ?></span>
                </div>

                <div class="mb-4">
                    <span class="badge bg-<?= $statusBadgeClass ?> fs-6 px-3 py-2">
                        <i data-lucide="circle" class="me-2"></i><?= htmlspecialchars($statusMessage) ?>
                    </span>
                </div>

                <!-- Meeting Title -->
                <div class="mb-4">
                    <h2 class="mb-2">
                        <?= htmlspecialchars($meetingTitle) ?>
                    </h2>
                    <?php if ($meetingDescription !== ''): ?>
                        <p class="text-muted">
                            <?= htmlspecialchars(substr($meetingDescription, 0, 200)) ?>
                            <?php if (strlen($meetingDescription) > 200): ?>...<?php endif; ?>
                        </p>
                    <?php endif; ?>
                </div>

                <!-- Meeting Information Grid -->
                <div class="row g-4 mb-4">

                    <div class="col-sm-6">
                        <div class="d-flex align-items-start">
                            <div class="flex-shrink-0">
                                <i data-lucide="video" class="text-primary fs-5"></i>
                            </div>
                            <div class="flex-grow-1 ms-3">
                                <div class="text-muted small">Provider</div>
                                <div class="fw-semibold">
                                    <?= htmlspecialchars($formattedProvider) ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-sm-6">
                        <div class="d-flex align-items-start">
                            <div class="flex-shrink-0">
                                <i data-lucide="clock" class="text-primary fs-5"></i>
                            </div>
                            <div class="flex-grow-1 ms-3">
                                <div class="text-muted small">Start Time</div>
                                <div class="fw-semibold">
                                    <?= htmlspecialchars($formattedStartTime) ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-sm-6">
                        <div class="d-flex align-items-start">
                            <div class="flex-shrink-0">
                                <i data-lucide="hourglass" class="text-primary fs-5"></i>
                            </div>
                            <div class="flex-grow-1 ms-3">
                                <div class="text-muted small">Duration</div>
                                <div class="fw-semibold">
                                    <?= htmlspecialchars($formattedDuration) ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-sm-6">
                        <div class="d-flex align-items-start">
                            <div class="flex-shrink-0">
                                <i data-lucide="user" class="text-primary fs-5"></i>
                            </div>
                            <div class="flex-grow-1 ms-3">
                                <div class="text-muted small">You Will Join As</div>
                                <div class="fw-semibold">
                                    <?= htmlspecialchars($currentUserName) ?>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>

                <!-- Password Section (if applicable) -->
                <?php if ($meetingPassword !== ''): ?>
                    <div class="alert alert-info mb-4">
                        <div class="d-flex align-items-start">
                            <i data-lucide="key" class="me-3 mt-1"></i>
                            <div class="flex-grow-1">
                                <strong>Meeting Password:</strong>
                                <div class="mt-2 d-flex align-items-center gap-2">
                                    <div class="font-monospace border rounded p-2 bg-light flex-grow-1" id="meeting_password_value" style="user-select: all;">
                                        <?= htmlspecialchars($meetingPassword) ?>
                                    </div>
                                    <button type="button" class="btn btn-light border" id="copy_password_btn" title="Copy password" aria-label="Copy meeting password">
                                        <i data-lucide="copy"></i>
                                    </button>
                                </div>
                                <small class="text-muted">You may need this if the meeting requires authentication.</small>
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

                    <div class="alert alert-success mb-3">
                        <i data-lucide="circle-check" class="me-2"></i>
                        <strong>This meeting is now live!</strong> Click the button below to join.
                    </div>

                    <?php if ($joinUrl !== ''): ?>
                        <a href="<?= htmlspecialchars($joinUrl) ?>"
                           class="forma-button btn-lg w-p100 mb-3">
                            <i data-lucide="circle-play" class="me-2"></i>
                            Join Meeting Now
                        </a>
                    <?php else: ?>
                        <div class="alert alert-danger">
                            <i data-lucide="triangle-alert" class="me-2"></i>
                            The join link for this meeting is not available. Please contact the organizer.
                        </div>
                    <?php endif; ?>

                <?php elseif (strtolower($meetingStatus) === 'scheduled'): ?>

                    <div class="alert alert-info mb-3">
                        <i data-lucide="info" class="me-2"></i>
                        <strong>This meeting is scheduled for later.</strong> It will be available to join once it goes live.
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

                    <div class="alert alert-secondary mb-3">
                        <i data-lucide="check" class="me-2"></i>
                        <strong>This meeting has ended.</strong> You can no longer join it.
                    </div>

                    <button class="btn btn-secondary w-100" disabled>
                        <i data-lucide="clock" class="me-2"></i>
                        Meeting Ended
                    </button>

                <?php else: ?>

                    <div class="alert alert-danger mb-3">
                        <i data-lucide="circle-x" class="me-2"></i>
                        <strong>This meeting has been cancelled.</strong>
                    </div>

                    <button class="btn btn-danger w-100" disabled>
                        <i data-lucide="x" class="me-2"></i>
                        Meeting Cancelled
                    </button>

                <?php endif; ?>

            </div>
        </div>

        <!-- Instructions Card -->
        <div class="box mt-4">
            <div class="box-header with-border">
                <h3 class="box-title">Tips for Joining</h3>
            </div>
            <div class="box-body">
                <ul class="list-group list-group-flush">
                    <li class="list-group-item px-0">
                        <i data-lucide="wifi" class="text-primary me-2"></i>
                        <strong>Good internet</strong> - Ensure a stable connection
                    </li>
                    <li class="list-group-item px-0">
                        <i data-lucide="mic" class="text-primary me-2"></i>
                        <strong>Check audio/video</strong> - Test before joining
                    </li>
                    <li class="list-group-item px-0">
                        <i data-lucide="bell" class="text-primary me-2"></i>
                        <strong>Be on time</strong> - Join a few minutes early
                    </li>
                    <li class="list-group-item px-0">
                        <i data-lucide="message-circle" class="text-primary me-2"></i>
                        <strong>Quiet space</strong> - Find a quiet location to join from
                    </li>
                </ul>
            </div>
        </div>

    </div>

</div>

<!-- Back Link -->
<div class="mt-4">
    <a href="index.php?r=lms/tangerinelive/show" class="btn btn-outline-secondary">
        <i data-lucide="arrow-left" class="me-2"></i>
        Back to Video Conference
    </a>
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

