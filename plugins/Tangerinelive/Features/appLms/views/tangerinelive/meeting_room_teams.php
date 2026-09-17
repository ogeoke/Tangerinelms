<?php
$meeting = isset($meeting) && is_array($meeting) ? $meeting : [];
$currentUserId = isset($currentUserId) ? (int)$currentUserId : 0;
$isSuperAdmin = isset($isSuperAdmin) ? (bool)$isSuperAdmin : false;
$isMeetingOwner = ($isSuperAdmin || ($currentUserId > 0 && $currentUserId === (int)($meeting['creator_id'] ?? 0)));

$meetingTitle = isset($meeting['title']) ? (string)$meeting['title'] : 'Video Conference';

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
                    <strong>Microsoft Teams integration is not available yet.</strong>
                    This meeting cannot be joined through the platform at this time.
                </div>

                <p class="text-muted">
                    Support for Microsoft Teams meetings is planned for a future release.
                    <?php if ($isMeetingOwner): ?>
                        In the meantime, please cancel this meeting and create a new one using
                        a supported provider (Zoom or Jitsi Meet).
                    <?php else: ?>
                        Please contact the meeting organizer for an alternative way to join.
                    <?php endif; ?>
                </p>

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
