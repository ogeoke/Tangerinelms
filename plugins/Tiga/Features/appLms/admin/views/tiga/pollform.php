<h1> <?php echo (isset($action) && $action == 'edit' ? 'Edit' : 'Create'); ?> Poll </h1>
<div class="container-back">
    <a href="index.php?r=alms/tiga/gamification&active_tab=polls">&lt;&lt; Back</a>
</div>
<hr>
<div class="std_block app-card_shadow">
<?php echo Form::openForm('gamification_poll', 'index.php?r=alms/tiga/savepoll',false,false,"multipart/form-data") ?>
    <div class="form_elem mt-3">
        <?php echo isset($action) && $action == 'edit' ? '<input type="hidden" name="pollid" id="pollid" value="'.$polldata['id'].'"/>' : ''; ?>
        <div class="form-group row">
            <label for="question" class="col-sm-2 col-form-label">Question</label>
            <div class="col-sm-8 col-md-6 col-lg-5">
            <input type="text" name="question" class="form-control" id="question" placeholder="What would you like to ask? " value="<?php echo isset($polldata['question']) ? $polldata['question'] : ''; ?>" required>
            </div>
        </div>
        <div class="form-group row">
            <label for="startdate" class="col-sm-2 col-form-label">Start Date</label>
            <div class="col-sm-8 col-md-6 col-lg-5">
                <input type="datetime-local" class="form-control" id="startdate" name="startdate" value="<?php echo isset($polldata['startdate']) ? $polldata['startdate'] : ''; ?>" required>
            </div>
        </div>
        <div class="form-group row">
            <label for="enddate" class="col-sm-2 col-form-label">End Date</label>
            <div class="col-sm-8 col-md-6 col-lg-5">
                <input type="datetime-local" class="form-control" id="enddate" name="enddate" value="<?php echo isset($polldata['enddate']) ? $polldata['enddate'] : ''; ?>" required>
            </div>
        </div>
        <div class="form-group row">
            <div class="col-sm-10 col-md-8 col-lg-7">
            <div class="panel panel-default">
                <div class="panel-heading">
                    <h4 class = "panel-title" style="color:var(--color-primary);">
                        <a data-toggle = "collapse" href = "#optionsdiv">Options</a>
                    </h4>
                    <div class="pull right">
                        <a href="#" data-perform="panel-collapse">
                        </a>
                    </div>
                </div>
                <div id = "optionsdiv" class = "panel-collapse collapse in " aria-expanded="true">
                    <div class="panel-body">
                        <input type="hidden" id="optionCount" value="<?php echo $pollOptionsount; ?>"/>
                        <input type="hidden" id="optionCount" value="<?php echo isset($polldata['options']) && is_array($polldata['options']) ? max(count($polldata['options']), 2) : 2; ?>"/>
                        <div id="options" class="pt-2">
                            <?php
                                if (isset($polldata['options']) && is_array($polldata['options']) && count($polldata['options']) > 0) {
                                    foreach($polldata['options'] as $option_text){
                                        echo '<div class="form-group row option-group">
                                        <label class="col-md-3 col-form-label">Option 1</label>
                                        <div class="col-md-9 ps-lg-5">
                                            <div class="input-group">
                                                <input type="text" name="option_text[]" class="form-control" placeholder="Add Option" value="'.$option_text['option_text'].'">
                                                <div class="input-group-btn">
                                                <button type="button" class="forma-button forma-button-v1 igrup-btn remove-btn" onclick="removeOption(this)">Remove</button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>';
                                    }
                                }
                                else{ ?>
                                    <div class="form-group row option-group">
                                        <label class="col-md-3 col-form-label">Option 1</label>
                                        <div class="col-md-9 ps-lg-5">
                                            <div class="input-group">
                                                <input type="text" name="option_text[]" class="form-control" placeholder="Add Option">
                                                <div class="input-group-btn">
                                                <button type="button" class="forma-button forma-button-v1 igrup-btn remove-btn" onclick="removeOption(this)">Remove</button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="form-group row option-group">
                                        <label class="col-md-3 col-form-label">Option 2</label>
                                        <div class="col-md-9 ps-lg-5">
                                            <div class="input-group">
                                                <input type="text" name="option_text[]" class="form-control" placeholder="Add Option">
                                                <div class="input-group-btn">
                                                <button type="button" class="forma-button forma-button-v1 igrup-btn remove-btn" onclick="removeOption(this)">Remove</button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php }
                            ?>
                        </div>
                        <div class="form-group row">
                            <div class="col-sm-12 col-md-9 col-lg-12">
                                <button type="button" class="forma-button" onclick="addOption()">Add Option</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            </div>
        </div>
        <div class="form-group row" style="margin-top: 10px;">
            <label for="status" class="col-sm-2 col-form-label">Status</label>
            <div class="col-sm-8 col-md-6 col-lg-5">
            <select id="status" name="status" class="form-control form-select">
                <option value="0" <?php echo isset($polldata['status']) && $polldata['status'] == 0 ? ' selected ': ''; ?>>Pending</option>
                <option value="1" <?php echo isset($polldata['status']) && $polldata['status'] == 1 ? ' selected ': ''; ?>>In-Progress</option>
                <option value="2" <?php echo isset($polldata['status']) && $polldata['status'] == 2 ? ' selected ': ''; ?>>Completed</option>
            </select>
            </div>
        </div>
        <div class="form-group row">
            <div class="col-sm-12 col-md-9 col-lg-12">
                <input type="submit" class="forma-button" name="submit" value="<?php echo (isset($action) && $action == 'edit' ? 'Update' : 'Create'); ?> poll"> Or <a href="index.php?r=alms/tiga/gamification&active_tab=polls">Cancel</a>
            </div>
        </div>
    </div>
    <?php echo Form::closeForm();?>
</div>