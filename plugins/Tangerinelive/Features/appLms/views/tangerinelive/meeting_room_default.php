<?php
$meeting = isset($meeting) && is_array($meeting) ? $meeting : [];
$formattedProvider = isset($formattedProvider) ? (string)$formattedProvider : 'Unknown Provider';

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
                <h3 class="box-title">Unsupported Video Provider</h3>
            </div>
            <div class="box-body">

                <div class="alert alert-danger mb-3">
                    <i data-lucide="circle-x" class="me-2"></i>
                    <strong>This meeting's video provider (<?= htmlspecialchars($formattedProvider) ?>) is not supported.</strong>
                    It cannot be joined through the platform.
                </div>

                <p class="text-muted">
                    Please contact the meeting organizer or your administrator for assistance.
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
