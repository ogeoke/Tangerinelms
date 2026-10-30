<?php
$typeNames = ['course_login' => 'Course Login Reminder', 'course_start' => 'Course Start Reminder', 'course_end' => 'Course End Reminder'];
$typeHelp = [
    'course_login' => 'Sent to learners who have not started the course, X time after they were enrolled.',
    'course_start' => 'Sent to learners X time before the course start date (if the course has one).',
    'course_end' => 'Sent to learners who have not finished, X time before the course end date (if the course has one).',
];
$fmt = function ($i) {
    $parts = [];
    if ((int) $i['days'] > 0) {
        $parts[] = (int) $i['days'] . ((int) $i['days'] === 1 ? ' day' : ' days');
    }
    if ((int) $i['hours'] > 0) {
        $parts[] = (int) $i['hours'] . ((int) $i['hours'] === 1 ? ' hour' : ' hours');
    }
    if ((int) $i['mins'] > 0) {
        $parts[] = (int) $i['mins'] . ' min';
    }

    return implode(' ', $parts) ?: '0';
};
$own = (int) $course['reminders_custom'] === 1;
$courseId = (int) $course['idCourse'];
?>
<div class="title_block">
    <h1><a href="index.php?r=alms/coursereminder/show&amp;activeTab=courses_reminder">Course Reminder Configuration</a></h1>
</div>
<hr>
<div class="std_block cr-course">
    <h2 class="mb-1"><?php echo htmlspecialchars((string) $course['name'], ENT_QUOTES); ?> <small>(<?php echo htmlspecialchars((string) $course['code'], ENT_QUOTES); ?>)</small></h2>
    <p><a href="index.php?r=alms/coursereminder/show&amp;activeTab=courses_reminder">&lsaquo; All courses</a></p>

    <?php echo Form::openForm('course_reminder_choice', 'index.php?r=alms/coursereminder/savecourse'); ?>
    <input type="hidden" name="course_id" value="<?php echo $courseId; ?>">
    <div class="cr-card">
        <label class="cr-switch-row"><input type="checkbox" name="reminders_enabled" value="1" <?php echo (int) $course['reminders_enabled'] === 1 ? 'checked' : ''; ?>> <strong>Send reminders for this course</strong></label>
        <div class="cr-modes">
            <label><input type="radio" name="interval_mode" value="default" <?php echo $own ? '' : 'checked'; ?>> Use the default intervals <small>(the same for every course, set in the other tabs)</small></label>
            <label><input type="radio" name="interval_mode" value="own" <?php echo $own ? 'checked' : ''; ?>> Use this course's own intervals <small>(set below)</small></label>
        </div>
        <button type="submit" class="forma-button">Save</button>
    </div>
    <?php echo Form::closeForm(); ?>

    <?php foreach ($typeNames as $type => $label) {
        $default = $types[$type]['default'];
        $ownList = $types[$type]['own']; ?>
        <div class="cr-card">
            <h3><?php echo $label; ?></h3>
            <p class="cr-help"><?php echo $typeHelp[$type]; ?></p>

            <h4>Default intervals <?php echo $own ? '' : '<span class="cr-badge on">In use</span>'; ?></h4>
            <p>
                <?php if (empty($default)) { echo '<em>None set.</em>'; }
                foreach ($default as $i) { echo '<span class="cr-chip default">' . $fmt($i) . '</span> '; } ?>
            </p>

            <h4>This course's own intervals <?php echo $own ? '<span class="cr-badge on">In use</span>' : '<span class="cr-badge off">Not in use</span>'; ?></h4>
            <div class="cr-table-wrap">
                <table class="table table-hover cr-own">
                    <thead><tr><th>Days</th><th>Hours</th><th>Minutes</th><th class="dt-right">Actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($ownList as $i) { ?>
                        <tr>
                            <td><?php echo (int) $i['days']; ?></td>
                            <td><?php echo (int) $i['hours']; ?></td>
                            <td><?php echo (int) $i['mins']; ?></td>
                            <td class="dt-right">
                                <button type="button" class="forma-button forma-button-v1" data-bs-toggle="modal" data-bs-target="#intervalModal" data-rtype="<?php echo $type; ?>" data-intervalId="<?php echo (int) $i['id']; ?>" data-days="<?php echo (int) $i['days']; ?>" data-hours="<?php echo (int) $i['hours']; ?>" data-mins="<?php echo (int) $i['mins']; ?>"><i data-lucide="pencil"></i> Edit</button>
                                <a class="forma-button__action forma-delete" href="index.php?r=alms/coursereminder/deleteInterval&amp;id=<?php echo (int) $i['id']; ?>&amp;course=<?php echo $courseId; ?>" onclick="return confirm('Are you sure you want to delete this reminder interval?')"><i data-lucide="trash-2"></i> Delete</a>
                            </td>
                        </tr>
                    <?php } ?>
                    <?php if (empty($ownList)) { ?>
                        <tr><td colspan="4"><em>No own interval yet.</em></td></tr>
                    <?php } ?>
                    </tbody>
                </table>
            </div>
            <button type="button" class="forma-button" data-bs-toggle="modal" data-bs-target="#intervalModal" data-rtype="<?php echo $type; ?>" data-intervalId="" data-days="0" data-hours="0" data-mins="0">Add Interval</button>
            <?php if ($own && empty($ownList)) { ?>
                <p class="cr-warn">This course uses its own intervals but has none, so it will get no <?php echo strtolower($label); ?>.</p>
            <?php } ?>
        </div>
    <?php } ?>
</div>
<?php include __DIR__ . '/_intervalmodal.php'; ?>
