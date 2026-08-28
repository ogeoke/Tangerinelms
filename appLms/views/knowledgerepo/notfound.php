<?php

echo getContentHeader('Knowledge unavailable', [['label' => 'Knowledge Repository', 'url' => 'index.php?r=lms/knowledgerepo/show'], ['label' => 'Not found', 'url' => '#']], 'The requested knowledge could not be opened.', []); ?>
<div class="kr-user-page">
    <div class="kr-user-empty kr-user-results-panel"><i class="fas fa-lock" aria-hidden="true"></i>
        <h3>Knowledge unavailable</h3>
        <p>This content may have been removed, expired, or may not be available to your account.</p><a
                class="forma-button" href="index.php?r=lms/knowledgerepo/show"><i class="fas fa-arrow-left"></i> Back to
            Knowledge Repository</a></div>
</div>
