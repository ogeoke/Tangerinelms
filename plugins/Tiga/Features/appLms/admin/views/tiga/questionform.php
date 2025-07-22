<?php
    \FormaLms\lib\Get::title([
        'index.php?r=alms/tiga/gamification&active_tab=quiz'=> 'Quiz',
        'index.php?r=alms/tiga/manage_questions&quizid='.$quizdata['id'] => $quizdata['title'],
        isset($action) && $action == 'edit' ? 'Edit Question' : 'Add Question'
    ]);
?>

<div class="container-back">
    <a href="index.php?r=alms/tiga/manage_questions&quizid=<?php echo $quizdata['id']; ?>">&lt;&lt; Back</a>
</div>
<hr>
<div class="std_block app-card_shadow">
<?php echo Form::openForm('gamification_quiz', 'index.php?r=alms/tiga/save_question',false,false,"multipart/form-data", 'onsubmit="return validateQuestionForm()"') ?>
    <div class="form_elem mt-3">
        <input type="hidden" name="quizid" id="quizid" value="<?php echo $quizdata['id']; ?>"/>
        <?php echo isset($action) && $action == 'edit' ? '<input type="hidden" name="qid" id="qid" value="'.$questiondata['question_id'].'"/>' : ''; ?>
        <div class="form-group row">
            <label for="question" class="col-sm-2 col-form-label">Question</label>
            <div class="col-sm-8 col-md-6 col-lg-5">
            <input type="text" name="question" class="form-control" id="question" placeholder="What would you like to ask? " value="<?php echo isset($questiondata['question_text']) ? $questiondata['question_text'] : ''; ?>" required>
            </div>
        </div>
        <div class="form-group row">
            <div class="col-sm-10 col-md-8 col-lg-7">
            <div id="optionsdiv" class="panel-collapse collapse show" aria-expanded="true">
                <div class="panel-body py-0">
                    <input type="hidden" id="optionCount" value="<?php echo isset($questiondata['options']) && is_array($questiondata['options']) ? max(count($questiondata['options']), 2) : 2; ?>"/>
                    <div id="options" class="pt-2">
                        <?php
                        if (isset($questiondata['options']) && is_array($questiondata['options']) && count($questiondata['options']) > 0) {
                                foreach ($questiondata['options'] as $index => $option_text) {
                                    echo '<div class="form-group row option-group d-flex align-items-center">
                                    <label class="col-md-3 col-form-label" for="option_text_' . ($index + 1) . '">Option ' . ($index + 1) . '</label>
                                    <div class="col-md-6 ps-lg-5">
                                        <div class="input-group">
                                            <input type="text" name="option_text[]" id="option_text_' . ($index + 1) . '" class="form-control" placeholder="Add Option" value="' . $option_text['option_text'] . '" required>
                                            <div class="input-group-btn">
                                                <button type="button" class="forma-button forma-button-v1 igrup-btn remove-btn" onclick="removeOption(this)">Remove</button>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="correct_option" id="correct_option_' . ($index + 1) . '" value="' . ($index + 1) . '" '.($option_text['is_correct'] == '1' ? 'checked' : '').'>
                                            <label class="form-check-label" for="correct_option_' . ($index + 1) . '">Correct Answer</label>
                                        </div>
                                    </div>
                                </div>';
                                }
                            } else { ?>
                                <div class="form-group row option-group d-flex align-items-center">
                                    <label class="col-md-3 col-form-label" for="option_text_1">Option 1</label>
                                    <div class="col-md-6 ps-lg-5">
                                        <div class="input-group">
                                            <input type="text" name="option_text[]" id="option_text_1" class="form-control" placeholder="Add Option" required>
                                            <div class="input-group-btn">
                                                <button type="button" class="forma-button forma-button-v1 igrup-btn remove-btn" onclick="removeOption(this)">Remove</button>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="correct_option" id="correct_option_1" value="1">
                                            <label class="form-check-label" for="correct_option_1">Correct Answer</label>
                                        </div>
                                    </div>
                                </div>
                                <div class="form-group row option-group d-flex align-items-center">
                                    <label class="col-md-3 col-form-label" for="option_text_2">Option 2</label>
                                    <div class="col-md-6 ps-lg-5">
                                        <div class="input-group">
                                            <input type="text" name="option_text[]" id="option_text_2" class="form-control" placeholder="Add Option" required>
                                            <div class="input-group-btn">
                                                <button type="button" class="forma-button forma-button-v1 igrup-btn remove-btn" onclick="removeOption(this)">Remove</button>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="correct_option" id="correct_option_2" value="2">
                                            <label class="form-check-label" for="correct_option_2">Correct Answer</label>
                                        </div>
                                    </div>
                                </div>
                            <?php } ?>
                    </div>
                    <div class="form-group row">
                        <div class="col-md-9 offset-md-3 ps-lg-5">
                            <button type="button" class="forma-button" onclick="addOption(true)">Add Option</button>
                        </div>
                    </div>
                </div>
            </div>
            </div>
        </div>
        <div class="form-group row">
            <div class="col-sm-12 col-md-9 col-lg-12">
                <input type="submit" class="forma-button" name="submit" value="<?php echo (isset($action) && $action == 'edit' ? 'Update' : 'Save'); ?> question"> Or <a href="index.php?r=alms/tiga/manage_questions&quizid=<?php echo $quizdata['id']; ?>">Cancel</a>
            </div>
        </div>
    </div>
    <?php echo Form::closeForm();?>
</div>
