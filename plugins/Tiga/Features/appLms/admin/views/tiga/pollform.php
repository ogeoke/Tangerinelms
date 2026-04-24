<?php
    $action = (isset($action) && $action == 'edit' ? 'Edit' : 'Create');

    echo getContentHeader($action . ' Poll',
    [
      ['label' => 'Gamification Configuration', 'url' => 'index.php?r=alms/tiga/gamification'],
      ['label'=> 'Polls','url'=> 'index.php?r=alms/tiga/gamification&active_tab=polls'],
      ['label' => $action . ' Poll'],
    ]);
?>
<div class="box">
    <div class="box-body">
        <?php echo Form::openForm('gamification_poll', 'index.php?r=alms/tiga/savepoll', false, false, "multipart/form-data") ?>
        <div class="form_elem mt-3">
            <?php echo isset($action) && $action == 'edit' ? '<input type="hidden" name="pollid" id="pollid" value="' . $polldata['id'] . '"/>' : ''; ?>
            <div class="form-group row">
                <label for="question" class="col-sm-2 col-form-label">Question</label>
                <div class="col-sm-10">
                    <input type="text" name="question" class="form-control" id="question"
                        placeholder="What would you like to ask? "
                        value="<?php echo isset($polldata['question']) ? $polldata['question'] : ''; ?>" required>
                </div>
            </div>
            <div class="form-group row">
                <label for="startdate" class="col-sm-2 col-form-label">Start Date</label>
                <div class="col-sm-10">
                    <input type="datetime-local" class="form-control" id="startdate" name="startdate"
                        value="<?php echo isset($polldata['startdate']) ? $polldata['startdate'] : ''; ?>" required>
                </div>
            </div>
            <div class="form-group row">
                <label for="enddate" class="col-sm-2 col-form-label">End Date</label>
                <div class="col-sm-10">
                    <input type="datetime-local" class="form-control" id="enddate" name="enddate"
                        value="<?php echo isset($polldata['enddate']) ? $polldata['enddate'] : ''; ?>" required>
                </div>
            </div>
            <div class="form-group row">
                <div class="col-12">
                    <div class="accordion" id="optionsAccordion">
                        <div class="accordion-item">
                            <h2 class="accordion-header mt-0" id="headingOptions">
                                <button class="accordion-button primary-light-bg primary-color" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#optionsdiv" aria-expanded="true" aria-controls="optionsdiv">
                                    Options
                                </button>
                            </h2>
                            <div id="optionsdiv" class="accordion-collapse collapse show" aria-labelledby="headingOptions"
                                data-bs-parent="#optionsAccordion">
                                <div class="accordion-body">
                                    <input type="hidden" id="optionCount"
                                        value="<?php echo isset($polldata['options']) && is_array($polldata['options']) ? max(count($polldata['options']), 2) : 2; ?>"/>
                                    <div id="options" class="pt-2">
                                        <?php
                                        if (isset($polldata['options']) && is_array($polldata['options']) && count($polldata['options']) > 0) {
                                            foreach($polldata['options'] as $index => $option_text){
                                                $num = $index + 1;
                                                ?>
                                                <div class="option-group d-flex align-items-center mb-2 gap-2">
                                                    <label style="flex: 0 0 120px;">Option <?php echo $num; ?></label>
                                                    <input type="text" name="option_text[]" class="form-control" placeholder="Add Option" value="<?php echo $option_text['option_text']; ?>" style="flex: 1;">
                                                    <button type="button" class="forma-button__action forma-delete remove-btn" title="Remove Option" onclick="removeOption(this)"><i class="fa fa-close"></i> </button>
                                                </div>
                                                <?php
                                            }
                                        } else {
                                            for ($i = 1; $i <= 2; $i++) { ?>
                                                <div class="option-group d-flex align-items-center mb-2 gap-2">
                                                    <label style="flex: 0 0 120px;">Option <?php echo $i; ?></label>
                                                    <input type="text" name="option_text[]" class="form-control" placeholder="Add Option" style="flex: 1;">
                                                    <button type="button" class="forma-button__action forma-delete remove-btn" title="Remove Option" onclick="removeOption(this)"><i class="fa fa-close"></i> </button>
                                                </div>
                                            <?php }
                                        }
                                        ?>
                                    </div>

                                    <div class="form-group row mt-2">
                                        <div class="col-sm-12 col-md-9 col-lg-12">
                                            <button type="button" class="forma-button" onclick="addOption()">Add Option
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="form-group row" style="margin-top: 10px;">
                <label for="status" class="col-sm-2 col-form-label">Status</label>
                <div class="col-sm-10">
                    <select id="status" name="status" class="form-control form-select">
                        <option value="0" <?php echo isset($polldata['status']) && $polldata['status'] == 0 ? ' selected ' : ''; ?>>
                            Pending
                        </option>
                        <option value="1" <?php echo isset($polldata['status']) && $polldata['status'] == 1 ? ' selected ' : ''; ?>>
                            In-Progress
                        </option>
                        <option value="2" <?php echo isset($polldata['status']) && $polldata['status'] == 2 ? ' selected ' : ''; ?>>
                            Completed
                        </option>
                    </select>
                </div>
            </div>
            <div class="form-group row">
                <div class="col-sm-12 col-md-9 col-lg-12">
                    <input type="submit" class="forma-button" name="submit"
                        value="<?php echo(isset($action) && $action == 'edit' ? 'Update' : 'Create'); ?> poll"> Or <a
                            href="index.php?r=alms/tiga/gamification&active_tab=polls">Cancel</a>
                </div>
            </div>
        </div>
    </div>
    <?php echo Form::closeForm(); ?>
</div>
