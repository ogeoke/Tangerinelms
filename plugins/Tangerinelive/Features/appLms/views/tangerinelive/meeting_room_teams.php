<?php
use Plugin\Tangerinelive\Features\Lib\TeamsProvider;

$meeting = isset($meeting) && is_array($meeting) ? $meeting : [];
$currentUserId = isset($currentUserId) ? (int)$currentUserId : 0;
$isSuperAdmin = isset($isSuperAdmin) ? (bool)$isSuperAdmin : false;
$isMeetingOwner = ($isSuperAdmin || ($currentUserId > 0 && $currentUserId === (int)($meeting['creator_id'] ?? 0)));

$meetingTitle = isset($meeting['title']) ? (string)$meeting['title'] : 'Video Conference';
$providerMeetingId = isset($meeting['provider_meeting_id']) ? (string)$meeting['provider_meeting_id'] : '';

// A meeting only has a real, joinable Microsoft Teams meeting behind it when
// provider_meeting_id is a genuine Graph-created composite id. Anything else
// (Phase 1's legacy fabricated "teams-xxxxxxxxxxxx" ids, or an empty id) was
// never a real Teams meeting and must never be treated as one.
$isRealMeeting = TeamsProvider::isRealMeetingId($providerMeetingId);

if ($isRealMeeting):
    $joinUrl = isset($meeting['provider_meeting_url']) ? trim((string)$meeting['provider_meeting_url']) : '';
    $organizer = isset($meeting['provider_uuid']) ? trim((string)$meeting['provider_uuid']) : '';
    $status = isset($meeting['status']) ? strtolower(trim((string)$meeting['status'])) : 'scheduled';
    $formattedStartTime = isset($formattedStartTime) ? (string)$formattedStartTime : '-';
    $formattedEndTime = isset($formattedEndTime) ? (string)$formattedEndTime : '-';

    $statusLabel = 'Scheduled';
    $statusBadgeClass = 'warning';
    switch ($status) {
        case 'live':
            $statusLabel = 'Live';
            $statusBadgeClass = 'success';
            break;
        case 'ended':
            $statusLabel = 'Ended';
            $statusBadgeClass = 'secondary';
            break;
        case 'cancelled':
            $statusLabel = 'Cancelled';
            $statusBadgeClass = 'danger';
            break;
    }

    echo getContentHeader(
        htmlspecialchars($meetingTitle),
        [
            ['label' => 'Video Conference', 'url' => 'index.php?r=lms/tangerinelive/show'],
            ['label' => 'Microsoft Teams Meeting'],
        ],
        'Join this Microsoft Teams meeting',
        []
    );
    ?>

    <div class="row">
        <div class="col-lg-8">

            <div class="box mb-4">
                <div class="box-header with-border">
                    <h3 class="box-title">
                        <i data-lucide="video" class="me-2"></i>
                        Microsoft Teams
                    </h3>
                </div>
                <div class="box-body">

                    <dl class="row mb-0">
                        <dt class="col-sm-3">Meeting</dt>
                        <dd class="col-sm-9"><?= htmlspecialchars($meetingTitle) ?></dd>

                        <dt class="col-sm-3">Starts</dt>
                        <dd class="col-sm-9"><?= htmlspecialchars($formattedStartTime) ?></dd>

                        <dt class="col-sm-3">Ends</dt>
                        <dd class="col-sm-9"><?= htmlspecialchars($formattedEndTime) ?></dd>

                        <dt class="col-sm-3">Status</dt>
                        <dd class="col-sm-9">
                            <span class="badge badge-<?= htmlspecialchars($statusBadgeClass) ?>"><?= htmlspecialchars($statusLabel) ?></span>
                        </dd>

                        <?php if ($organizer !== ''): ?>
                        <dt class="col-sm-3">Organizer</dt>
                        <dd class="col-sm-9"><?= htmlspecialchars($organizer) ?></dd>
                        <?php endif; ?>
                    </dl>

                    <hr>

                    <?php if ($joinUrl !== '' && in_array($status, ['scheduled', 'live'], true)): ?>
                        <a href="<?= htmlspecialchars($joinUrl) ?>" target="_blank" rel="noopener noreferrer" class="forma-button btn-lg w-p100">
                            <i data-lucide="external-link" class="me-2"></i>
                            Join Microsoft Teams Meeting
                        </a>
                        <p class="text-muted mt-2 mb-0">
                            <small>Opens in Microsoft Teams (the app if installed, otherwise the web).</small>
                        </p>
                    <?php elseif ($status === 'ended'): ?>
                        <div class="alert alert-secondary mb-0">
                            <i data-lucide="check" class="me-2"></i>
                            This meeting has ended.
                        </div>
                    <?php elseif ($status === 'cancelled'): ?>
                        <div class="alert alert-danger mb-0">
                            <i data-lucide="circle-x" class="me-2"></i>
                            This meeting has been cancelled.
                        </div>
                    <?php else: ?>
                        <div class="alert alert-warning mb-0">
                            <i data-lucide="triangle-alert" class="me-2"></i>
                            No join link is available for this meeting. Please contact the organizer.
                        </div>
                    <?php endif; ?>

                </div>
            </div>

        </div>
    </div>

    <div class="mt-4">
        <a href="index.php?r=lms/tangerinelive/show" class="btn btn-outline-secondary">
            <i data-lucide="arrow-left" class="me-2"></i>
            Back to Video Conference
        </a>
    </div>

<?php else: ?>

    <?php
    echo getContentHeader(
        htmlspecialchars($meetingTitle),
        [
            ['label' => 'Video Conference', 'url' => 'index.php?r=lms/tangerinelive/show'],
            ['label' => 'Meeting Unavailable'],
        ],
        'This meeting cannot be joined',
        []
    );
    ?>

    <div class="row">
        <div class="col-lg-8">

            <div class="box mb-4">
                <div class="box-header with-border">
                    <h3 class="box-title">Microsoft Teams Not Available</h3>
                </div>
                <div class="box-body">

                    <div class="alert alert-warning mb-3">
                        <i data-lucide="triangle-alert" class="me-2"></i>
                        <strong>This meeting was created before Microsoft Teams integration was enabled</strong>
                        and does not have a real Microsoft Teams meeting behind it, so it cannot be joined.
                    </div>

                    <p class="text-muted">
                        <?php if ($isMeetingOwner): ?>
                            Please cancel this meeting and create a new one — Microsoft Teams meetings created
                            from now on will be real, joinable Teams meetings.
                        <?php else: ?>
                            Please contact the meeting organizer for an alternative way to join.
                        <?php endif; ?>
                    </p>

                </div>
            </div>

        </div>
    </div>

    <div class="mt-4">
        <a href="index.php?r=lms/tangerinelive/show" class="btn btn-outline-secondary">
            <i data-lucide="arrow-left" class="me-2"></i>
            Back to Video Conference
        </a>
    </div>

<?php endif; ?>
