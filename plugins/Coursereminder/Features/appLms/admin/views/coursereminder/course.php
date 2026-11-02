<?php
// Shown in the modal of the course list (see _coursemodal.php). The modal sends its forms to the AJAX entry point.
$courseId = (int) $course['idCourse'];
$courseName = htmlspecialchars((string) $course['name'], ENT_QUOTES);
$ajax = 'ajax.adm_server.php?r=alms/coursereminder/';
?>
<div class="cr-course">
    <?php echo Form::openForm('course_reminder_choice', $ajax . 'savecourse'); ?>
    <input type="hidden" name="course_id" value="<?php echo $courseId; ?>">
    <input type="hidden" name="modal" value="1">
    <div class="cr-card">
        <h3><?php echo $courseName; ?> <small>(<?php echo htmlspecialchars((string) $course['code'], ENT_QUOTES); ?>)</small></h3>
        <label class="cr-switch-row"><input type="checkbox" name="reminders_enabled" value="1" <?php echo (int) $course['reminders_enabled'] === 1 ? 'checked' : ''; ?>> <strong>Send reminders for this course</strong></label>
        <div class="cr-modes">
            <label><input type="radio" name="interval_mode" value="default" <?php echo $own ? '' : 'checked'; ?>> Use the default intervals <small>(the same for every course, set in the other tabs)</small></label>
            <label><input type="radio" name="interval_mode" value="own" <?php echo $own ? 'checked' : ''; ?>> Use this course's own intervals <small>(a list for this course only, set below)</small></label>
        </div>
        <button type="submit" class="forma-button">Save</button>
    </div>
    <?php echo Form::closeForm(); ?>

    <?php
    $tabs = [
        'course_login' => ['id' => 'login_reminder', 'name' => 'Course Login Reminder', 'help' => 'Sent to learners who have not started the course, a time after they were enrolled.'],
        'course_start' => ['id' => 'start_reminder', 'name' => 'Course Start Reminder', 'help' => 'Sent to learners a time before the course start date (if the course has one).'],
        'course_end' => ['id' => 'end_reminder', 'name' => 'Course End Reminder', 'help' => 'Sent to learners who have not finished, a time before the course end date (if the course has one).'],
    ];
    ?>
    <div class="cr-card cr-tabs-card">
        <h3>Reminder intervals <?php echo $own ? '<span class="cr-badge on">This course\'s own</span>' : '<span class="cr-badge">Default</span>'; ?></h3>
        <div id="global_conf" class="tabs-wrapper">
            <ul class="<?php echo Layout::getTabClass(); ?>">
                <?php foreach ($tabs as $type => $tab) {
                    $count = count(array_filter($rows, static function ($r) use ($type) { return $r['type'] === $type; })); ?>
                    <li class="<?php echo $activeTab === $tab['id'] ? 'active' : ''; ?>">
                        <a data-toggle="pill" href="#cr_tab_<?php echo $tab['id']; ?>" class="nav-link"><?php echo $tab['name']; ?> <span class="cr-count<?php echo $count === 0 ? ' none' : ''; ?>"><?php echo $count; ?></span></a>
                    </li>
                <?php } ?>
            </ul>
            <div class="tab-content app-card_shadow">
                <?php foreach ($tabs as $type => $tab) {
                    $group = array_values(array_filter($rows, static function ($r) use ($type) { return $r['type'] === $type; })); ?>
                    <div class="tab-pane <?php echo $activeTab === $tab['id'] ? 'active' : ''; ?>" id="cr_tab_<?php echo $tab['id']; ?>">
                        <p class="cr-help"><?php echo $tab['help']; ?></p>
                        <div class="cr-table-wrap">
                            <table class="table cr-own">
                                <thead><tr><th>Days</th><th>Hours</th><th>Minutes</th><th class="dt-right">Actions</th></tr></thead>
                                <tbody>
                                <?php foreach ($group as $i) { ?>
                                    <tr>
                                        <td><?php echo (int) $i['days']; ?></td>
                                        <td><?php echo (int) $i['hours']; ?></td>
                                        <td><?php echo (int) $i['mins']; ?></td>
                                        <td class="dt-right">
                                            <?php if ($own) { ?>
                                                <button type="button" class="forma-button forma-button-v1" data-cr-interval="edit" data-rtype="<?php echo $type; ?>" data-intervalid="<?php echo (int) $i['id']; ?>" data-days="<?php echo (int) $i['days']; ?>" data-hours="<?php echo (int) $i['hours']; ?>" data-mins="<?php echo (int) $i['mins']; ?>"><i data-lucide="pencil"></i> Edit</button>
                                                <a class="forma-button__action forma-delete cr-delete" href="<?php echo $ajax; ?>deleteInterval&amp;id=<?php echo (int) $i['id']; ?>&amp;course=<?php echo $courseId; ?>"><i data-lucide="trash-2"></i> Delete</a>
                                            <?php } else { ?>
                                                <span class="cr-chip default">Default</span>
                                            <?php } ?>
                                        </td>
                                    </tr>
                                <?php } ?>
                                <?php if (!$group) { ?>
                                    <tr><td colspan="4"><em><?php echo $own ? 'No interval, so this course gets no ' . strtolower($tab['name']) . '.' : 'No default interval is set.'; ?></em></td></tr>
                                <?php } ?>
                                </tbody>
                                <tfoot>
                                    <tr>
                                        <td colspan="4">
                                            <button type="button" class="forma-button" data-cr-interval="add" data-rtype="<?php echo $type; ?>" data-intervalid="" data-days="0" data-hours="0" data-mins="0"><i data-lucide="plus"></i> Add Interval</button>
                                        </td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                <?php } ?>
            </div>
        </div>
        <?php if (!$own) { ?>
            <p class="cr-help">Adding an interval gives this course its own list, which starts from the default intervals.</p>
        <?php } ?>

        <div class="cr-interval-form" id="cr_interval_form" hidden>
            <h4 id="cr_interval_title">Add interval</h4>
            <form method="post" action="<?php echo $ajax; ?>saveinterval">
                <input type="hidden" name="modal" value="1">
                <input type="hidden" name="course_id" value="<?php echo $courseId; ?>">
                <input type="hidden" name="interval_id" value="">
                <input type="hidden" name="ireminder_type" value="course_login">
                <div class="form-group">
                    <label for="cr_interval_type">Reminder type</label>
                    <select class="form-control" id="cr_interval_type">
                        <option value="course_login">Course Login Reminder</option>
                        <option value="course_start">Course Start Reminder</option>
                        <option value="course_end">Course End Reminder</option>
                    </select>
                </div>
                <div class="row">
                    <div class="form-group col">
                        <label for="cr_days">Days</label>
                        <input type="text" class="form-control" id="cr_days" name="days" value="0">
                    </div>
                    <div class="form-group col">
                        <label for="cr_hours">Hours</label>
                        <input type="text" class="form-control" id="cr_hours" name="hours" value="0" maxlength="2">
                    </div>
                    <div class="form-group col">
                        <label for="cr_minutes">Minutes</label>
                        <input type="text" class="form-control" id="cr_minutes" name="minutes" value="0" maxlength="2">
                    </div>
                </div>
                <p class="cr-warn" id="cr_interval_error" hidden></p>
                <button type="submit" class="forma-button">Save interval</button>
                <button type="button" class="forma-button forma-button-v1" data-cr-cancel>Cancel</button>
            </form>
        </div>
    </div>
</div>
