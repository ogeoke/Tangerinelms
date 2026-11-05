<?php
if (empty($modal)) {
    echo getContentHeader('Course Reminder Configuration', [['label' => 'Course Reminder']]);
}
?>
<div class="cr-card">
    <h3>Database needs update</h3>
    <p class="cr-warn">The database of this installation is missing columns that the Course Reminder plugin uses, so reminders cannot be shown or saved. Run the Coursereminder database update, then reload this page.</p>
</div>
