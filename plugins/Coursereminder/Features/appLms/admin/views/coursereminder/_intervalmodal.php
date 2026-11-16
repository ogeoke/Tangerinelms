<div class="modal fade" id="intervalModal" tabindex="-1" role="dialog" aria-labelledby="intervalModalTitle" aria-hidden="false" style="background: hsla(0, 0%, 90%, 0.584);">
    <div class="modal-dialog modal-dialog-centered modal-md p-5" role="document">
        <div class="modal-content">
            <div class="modal-header primary-bg secondary-text">
                <h3 class="modal-title text-center" id="intervalModalTitle">Add/Edit Reminder Interval</h3>
            </div>
            <?php echo Form::openForm('intervalForm', 'index.php?r=alms/coursereminder/saveinterval')
                . Form::openElementSpace(); ?>
            <div class="modal-body">
                <input type="hidden" name="interval_id" id="interval_id" value="" />
                <input type="hidden" name="course_id" value="<?php echo (int) ($courseId ?? 0); ?>" />
                <div class="form-group">
                    <label for="remindertype"><?= help_tip_label('Reminder Type', 'The course event the reminder is based on. Choose a course login, the course start, or the course end.') ?></label>
                    <input type="hidden" name="ireminder_type" id="ireminder_type" value="course_login">
                    <select class="form-control form-select" id="remindertype">
                        <option value="course_login">Course Login Reminder</option>
                        <option value="course_start">Course Start Reminder</option>
                        <option value="course_end">Course End Reminder</option>
                    </select>
                </div>
                <div class="row">
                    <div class="form-group col">
                        <label for="badgetitle">Days</label>
                        <input type="text" class="form-control number" id="idays" name="days" value="0">
                    </div>
                    <div class="form-group col">
                        <label for="badgetitle">Hours</label>
                        <input type="text" class="form-control number" id="ihours" name="hours" value="0" maxlength="2">
                    </div>
                    <div class="form-group col">
                        <label for="badgetitle">Minutes</label>
                        <input type="text" class="form-control number" id="iminutes" name="minutes" value="00" maxlength="2">
                    </div>
                </div>
                <div id="ierror" class="alert alert-warning hidden" role="alert">Please enter a valid interval (Days, Hours, or Minutes)</div>

            </div>
            <div class="modal-footer">
                <button type="submit" id="saveButton" class="forma-button">Save changes</button>
                <button type="button" class="forma-button forma-button-v1" data-dismiss="modal">Close</button>
                <div id="loading_div" class="dialog_loading_msg hidden"><span style="float:left;">Processing please wait ...</span></div>
            </div>
            <?php echo Form::closeElementSpace() . Form::CloseForm(); ?>
        </div>
    </div>
</div>
