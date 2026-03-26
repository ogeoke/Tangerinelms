<?php
    $action = (isset($action) && $action == 'edit' ? 'Edit' : 'Create');

    echo getContentHeader($action . ' Quiz',
    [
        ['label' => 'Gamification Configuration', 'url' => 'index.php?r=alms/tiga/gamification'],
        ['label' => 'Quiz', 'url' => 'index.php?r=alms/tiga/gamification&active_tab=quiz'],
        ['label' => $action . ' Quiz'],
    ]);
?>
<div class="box">
    <div class="box-body">
        <?php echo Form::openForm('gamification_quiz', 'index.php?r=alms/tiga/savequiz',false,false,"multipart/form-data") ?>
            <div class="form_elem mt-3">
                <?php echo isset($action) && $action == 'edit' ? '<input type="hidden" name="quizid" id="quizid" value="'.$quizdata['id'].'"/>' : ''; ?>
                <div class="form-group row">
                    <label for="title" class="col-sm-2 col-form-label">Title</label>
                    <div class="col-sm-10">
                    <input type="text" name="title" class="form-control" id="title" placeholder="Quiz title " value="<?php echo isset($quizdata['title']) ? $quizdata['title'] : ''; ?>" required>
                    </div>
                </div>
                <div class="form-group row">
                    <label for="description" class="col-sm-2 col-form-label">Description</label>
                    <div class="col-sm-10">
                        <textarea row="5" name="description" class="form-control" id="description" placeholder="Quiz Description"><?php echo isset($quizdata['description']) ? $quizdata['description'] : ''; ?></textarea>
                    </div>
                </div>
                <div class="form-group row">
                    <label for="startdate" class="col-sm-2 col-form-label">Start Date</label>
                    <div class="col-sm-10">
                        <input type="datetime-local" class="form-control" id="startdate" name="startdate" value="<?php echo isset($quizdata['startdate']) ? $quizdata['startdate'] : ''; ?>" required>
                    </div>
                </div>
                <div class="form-group row">
                    <label for="enddate" class="col-sm-2 col-form-label">End Date</label>
                    <div class="col-sm-10">
                        <input type="datetime-local" class="form-control" id="enddate" name="enddate" value="<?php echo isset($quizdata['enddate']) ? $quizdata['enddate'] : ''; ?>" required>
                    </div>
                </div>
                <div class="form-group row">
                    <label for="pass_mark" class="col-sm-2 col-form-label">Pass Mark(%)</label>
                    <div class="col-sm-10">
                    <input type="number" name="pass_mark" class="form-control" id="pass_mark"
                        placeholder=""
                        min="0" max="100"
                        value="<?php echo isset($quizdata['pass_mark']) ? $quizdata['pass_mark'] : ''; ?>"
                        required
                        oninput="if(this.value < 0) this.value = 0; if(this.value > 100) this.value = 100;">

                    </div>
                </div>
                <div class="form-group row">
                    <label for="point_incentive" class="col-sm-2 col-form-label">Gamification Point<small> (Digits)</small></label>
                    <div class="col-sm-10">
                    <input type="text" name="point_incentive" class="form-control number" id="point_incentive" placeholder="" value="<?php echo isset($quizdata['point_incentive']) ? $quizdata['point_incentive'] : ''; ?>" required>
                    </div>
                </div>
                <div class="form-group row" style="margin-top: 10px;">
                    <label for="status" class="col-sm-2 col-form-label">Status</label>
                    <div class="col-sm-10">
                    <select id="status" name="status" class="form-control form-select">
                        <option value="3" <?php echo isset($quizdata['status']) && $quizdata['status'] == 3 ? ' selected ': ''; ?>>Draft</option>
                        <option value="0" <?php echo isset($quizdata['status']) && $quizdata['status'] == 0 ? ' selected ': ''; ?>>Pending</option>
                        <option value="1" <?php echo isset($quizdata['status']) && $quizdata['status'] == 1 ? ' selected ': ''; ?>>In-Progress</option>
                        <option value="2" <?php echo isset($quizdata['status']) && $quizdata['status'] == 2 ? ' selected ': ''; ?>>Completed</option>
                    </select>
                    </div>
                </div>
                <div class="form-group row">
                    <div class="col-sm-12 col-md-9 col-lg-12">
                        <input type="submit" class="forma-button" name="submit" value="<?php echo (isset($action) && $action == 'edit' ? 'Update' : 'Create'); ?> quiz"> Or <a href="index.php?r=alms/tiga/gamification&active_tab=quiz">Cancel</a>
                    </div>
                </div>
            </div>
            <?php echo Form::closeForm();?>
    </div>
</div>
