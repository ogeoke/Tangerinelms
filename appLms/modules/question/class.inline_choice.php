<?php

/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2023 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_FORMA') or exit('Direct access is forbidden.');

require_once \FormaLms\lib\Forma::inc(_lms_ . '/modules/question/class.question.php');

class InlineChoice_Question extends Question
{
    /**
     * this function is useful for question recognize.
     *
     * @return string return the identifier of the quetsion
     *
     * @author Fabio Pirovano (fabio@docebo.com)
     */
    public function getQuestionType()
    {
        return 'inline_choice';
    }

    /**
     * this function write a gui line for answer insertion.
     *
     * @param int $i indicate the line number
     *
     * @return nothing
     *
     * @author Fabio Pirovano (fabio@docebo.com)
     */
    public function _lineAnswer($i)
    {
        $lang = FormaLanguage::createInstance('test');
        $template = '<tr class="line_answer">'
            . '<td rowspan="2" class=" valign_top align_center">'
            . '<label for="is_correct_' . $i . '">' . $lang->def('_TEST_CORRECT') . '</label><br /><br />'
            . '<input type="radio" id="is_correct_' . $i . '" name="is_correct" value="' . $i . '"'
            . ((isset($_POST['is_correct']) && ($_POST['is_correct'] == $i)) ? ' checked="checked"' : '')
            . ' />'
            . '</td>'
            . '<td rowspan="2" class="image">'
            //answer
            . '<label for="answer_' . $i . '">' . $lang->def('_TEST_TEXT_ANSWER') . '</label>'
            . '<textarea class="test_area_answer" id="answer_' . $i . '" name="answer[' . $i . ']" cols="25" rows="3">'
            . (isset($_POST['answer'][$i]) ? stripslashes($_POST['answer'][$i]) : '')//$lang->def('_QUEST_ANSWER')
            . '</textarea>'
            . '</td>'
            . '<td rowspan="2" class="image">'
            //comment
            . '<label for="comment_' . $i . '">' . $lang->def('_COMMENTS') . '</label>'
            . '<textarea class="test_comment" id="comment_' . $i . '" name="comment[' . $i . ']" cols="14" rows="3">'
            . (isset($_POST['comment'][$i]) ? stripslashes($_POST['comment'][$i]) : '')
            . '</textarea>'
            . '</td>'
            . '<td class="test_ifcorrect">'
            . '<label for="score_correct_' . $i . '">' . $lang->def('_TEST_IFCORRECT') . '</label>'
            . '</td>'
            . '<td class="align_right">'
            //score correct
            . '<input type="text" class="test_point" id="score_correct_' . $i . '" name="score_correct[' . $i . ']" alt="' . $lang->def('_TEST_IFCORRECT') . '" size="5" value="'
            . (isset($_POST['score_correct'][$i]) ? $_POST['score_correct'][$i] : '0.0') . '" />'
            . '</td>'
            . '</tr>' . "\n"
            . '<tr class="line_answer">'
            . '<td class="test_ifcorrect">'
            . '<label for="score_incorrect_' . $i . '">' . $lang->def('_TEST_IFINCORRECT') . '</label>'
            . '</td>'
            . '<td class="align_right">'
            //score incorrect
            . '- <input type="text" class="test_point" id="score_incorrect_' . $i . '" name="score_incorrect[' . $i . ']" alt="' . $lang->def('_TEST_IFINCORRECT') . '" size="5" value="'
            . (isset($_POST['score_incorrect'][$i]) ? $_POST['score_incorrect'][$i] : '0.0') . '" />'
            . '</td>'
            . '</tr>' . "\n";

            $GLOBALS['page']->add($template, 'content');
            if($i === 0){
                $jsTemplate = '<template id="answerTemplate">'.$template.'</template>';
                $GLOBALS['page']->add($jsTemplate, 'content');
            }
    }

    /**
     * this function write a gui line for answer insertion,projected for modify.
     *
     * @param int $i indicate the line number
     *
     * @return nothing
     *
     * @author Fabio Pirovano (fabio@docebo.com)
     */
    public function _lineModAnswer($i)
    {
        $lang = FormaLanguage::createInstance('test');
        $template = '<tr class="line_answer">'
            . '<td rowspan="2" class=" valign_top align_center">'
            . '<label for="is_correct_' . $i . '">' . $lang->def('_TEST_CORRECT') . '</label><br /><br />';
        if (isset($_POST['answer_id'][$i])) {
            $GLOBALS['page']->add('<input type="hidden" id="answer_id_' . $i . '" name="answer_id[' . $i . ']" value="' . $_POST['answer_id'][$i] . '" />', 'content');
        }
        $GLOBALS['page']->add('<input type="radio" id="is_correct_' . $i . '" name="is_correct" value="' . $i . '"'
            . ((isset($_POST['is_correct']) && ($_POST['is_correct'] == $i)) ? ' checked="checked"' : '')
            . ' />'
            . '</td>'
            . '<td rowspan="2" class="image">'
            //answer
            . '<label for="answer_' . $i . '">' . $lang->def('_TEST_TEXT_ANSWER') . '</label>'
            . '<textarea class="test_area_answer" id="answer_' . $i . '" name="answer[' . $i . ']" cols="25" rows="3">'
            . (isset($_POST['answer'][$i]) ? stripslashes($_POST['answer'][$i]) : '')
            . '</textarea>'
            . '</td>'
            . '<td rowspan="2" class="image">'
            //comment
            . '<label for="comment_' . $i . '">' . $lang->def('_COMMENTS') . '</label>'
            . '<textarea class="test_comment" id="comment_' . $i . '" name="comment[' . $i . ']" cols="14" rows="3">'
            . (isset($_POST['comment'][$i]) ? stripslashes($_POST['comment'][$i]) : '')
            . '</textarea>'
            . '</td>'
            . '<td class="test_ifcorrect">'
            . '<label for="score_correct_' . $i . '">' . $lang->def('_TEST_IFCORRECT') . '</label>'
            . '</td>'
            . '<td class="align_right">'
            //score correct
            . '<input type="text" class="test_point" id="score_correct_' . $i . '" name="score_correct[' . $i . ']" alt="' . $lang->def('_TEST_IFCORRECT') . '" size="5" value="'
            . (isset($_POST['score_correct'][$i]) ? $_POST['score_correct'][$i] : '0.0') . '" />'
            . '</td>'
            . '</tr>' . "\n"
            . '<tr class="line_answer">'
            . '<td class="test_ifcorrect">'
            . '<label for="score_incorrect_' . $i . '">' . $lang->def('_TEST_IFINCORRECT') . '</label>'
            . '</td>'
            . '<td class="align_right">'
            //score incorrect
            . '- <input type="text" class="test_point" id="score_incorrect_' . $i . '" name="score_incorrect[' . $i . ']" alt="' . $lang->def('_TEST_IFINCORRECT') . '" size="5" value="'
            . (isset($_POST['score_incorrect'][$i]) ? $_POST['score_incorrect'][$i] : '0.0') . '" />'
            . '</td>'
            . '</tr>' . "\n", 'content');

            $GLOBALS['page']->add($template, 'content');
            if($i === 0){
                $jsTemplate = '<template id="answerTemplate">'.$template.'</template>';
                $GLOBALS['page']->add($jsTemplate, 'content');
            }
    }

    /**
     * this function create a new question.
     *
     * @param int    $idTest    indicates the test selected
     * @param string $back_test indicates the return url
     *
     * @return nothing
     *
     * @author Fabio Pirovano (fabio@docebo.com)
     */
    public function create($idTest, $back_test)
    {
        $lang = FormaLanguage::createInstance('test');

        require_once _base_ . '/lib/lib.form.php';
        $url_encode = htmlentities(urlencode($back_test));

        //manage number of answer
        $num_answer = importVar('num_answer', true, 2);
        if (isset($_POST['more_answer'])) {
            ++$num_answer;
        }
        if (isset($_POST['less_answer']) && ($num_answer > 1)) {
            --$num_answer;
        }

        if (isset($_POST['add_question'])) {
            //insert the new question
            if (substr_count($_POST['title_quest'], '[answer]') != 1) {
                errorCommunication($lang->def('_OPERATION_FAILURE')
                    . getBackUi('index.php?modname=question&amp;op=create&amp;type_quest='
                        . $this->getQuestionType() . '&amp;idTest=' . $idTest . '&amp;back_test=' . $url_encode, $lang->def('_BACK')));
            }

            $idTest = sanitizeInt($idTest);
            $idCategory = sanitizeInt($_REQUEST['idCategory']);
            $typeQuest = sanitizeData($this->getQuestionType());
            $titleQuest = sanitizeData($_REQUEST['title_quest']);
            $difficult = sanitizeInt($_REQUEST['difficult']);
            $timeAssigned = sanitizeInt($_REQUEST['time_assigned']);
            $sequence = sanitizeInt($this->_getNextSequence($idTest));
            $page = sanitizeInt($this->_getPageNumber($idTest));
            $shuffle = (isset($_POST['shuffle']) ? 1 : 0);

            $insertQuest = "
                INSERT INTO {$GLOBALS['prefix_lms']}_testquest
                (idTest, idCategory, type_quest, title_quest, difficult, time_assigned, sequence, page, shuffle)
                VALUES (
                    {$idTest},
                    {$idCategory},
                    '{$typeQuest}',
                    '{$titleQuest}',
                    {$difficult},
                    {$timeAssigned},
                    {$sequence},
                    {$page}
                    {$shuffle}
                )
            ";
            if (!sql_query($insertQuest)) {
                $GLOBALS['page']->add(
                    getErrorUi(
                        $lang->def('_OPERATION_FAILURE')
                        . getBackUi('index.php?modname=question&amp;op=create&amp;type_quest='
                        . $typeQuest . '&amp;idTest=' . $idTest . '&amp;back_test=' . $url_encode,
                        $lang->def('_BACK'))
                    )
                    , 'content'
                );
            }

            //find id of auto_increment colum
            list($idQuest) = sql_fetch_row(sql_query('SELECT LAST_INSERT_ID()'));
            $idQuest = (int)$idQuest;
            if (!$idQuest) {
                $GLOBALS['page']->add(getErrorUi($lang->def('_OPERATION_FAILURE') . getBackUi(Util::str_replace_once('&', '&amp;', $back_test), $lang->def('_BACK'))), 'content');
            }
            //insert answer
            if (!isset($_POST['is_correct'])) {
                $_POST['is_correct'] = -1;
            }
            for ($i = 0; $i < $num_answer; ++$i) {
                $is_correct = ($_POST['is_correct'] == $i ? 1 : 0);
                $answer = sanitizeData($_POST['answer'][$i]);
                $comment = sanitizeData($_POST['comment'][$i]);
                $score_correct = $this->_checkScore($_POST['score_correct'][$i]);
                $score_incorrect = $this->_checkScore($_POST['score_incorrect'][$i]);

                //insert answer
                $ins_answer_query = '
				INSERT INTO ' . $GLOBALS['prefix_lms'] . "_testquestanswer
				( idQuest, is_correct, answer, comment, score_correct, score_incorrect ) VALUES
				( 	'" . $idQuest . "',
					'" . $is_correct . "',
					'" . $answer . "',
					'" . $comment . "',
					'" . $score_correct . "',
					'" . $score_incorrect . "') ";
                if (!sql_query($ins_answer_query)) {
                    $GLOBALS['page']->add(getErrorUi($lang->def('_OPERATION_FAILURE') . getBackUi(Util::str_replace_once('&', '&amp;', $back_test), $lang->def('_BACK'))), 'content');
                }
            }
            //back to question list
            Util::jump_to($back_test);
        }

        //insert form
        require_once _lms_ . '/lib/lib.questcategory.php';
        $categories = Questcategory::getCategory();
        //writing difficult array
        $arr_dufficult = [5 => '5 - ' . $lang->def('_VERY_HARD'), 4 => '4 - ' . $lang->def('_HARD'), 3 => '3 - ' . $lang->def('_DIFFICULT_MEDIUM'), 2 => '2 - ' . $lang->def('_DIFFICULT_EASY'), 1 => '1 - ' . $lang->def('_DIFFICULT_VERYEASY')];

        $GLOBALS['page']->add(getTitleArea($lang->def('_TEST_SECTION'), 'test')
            . '<div class="std_block">'
            . getBackUi(Util::str_replace_once('&', '&amp;', $back_test), $lang->def('_BACK'))
            . '<div class="title_big">'
            . $lang->def('_QUEST_ACRN_' . strtoupper($this->getQuestionType())) . ' - '
            . $lang->def('_QUEST_' . strtoupper($this->getQuestionType()))
            . '</div><br />'
            . Form::openForm('form_add_quest', 'index.php?modname=question&amp;op=create')

            . Form::openElementSpace()
            . Form::getHidden('type_quest', 'type_quest', $this->getQuestionType())
            . Form::getHidden('idTest', 'idTest', $idTest)
            . Form::getHidden('back_test', 'back_test', $url_encode)
            . Form::getHidden('num_answer', 'num_answer', $num_answer)

            . Form::getTextarea($lang->def('_QUESTION'), 'title_quest', 'title_quest',
                (isset($_POST['title_quest']) ? stripslashes($_POST['title_quest']) : '[answer]')), 'content');
        if (count($categories) > 1) {
            $GLOBALS['page']->add(Form::getDropdown($lang->def('_TEST_QUEST_CATEGORY'), 'idCategory', 'idCategory', $categories,
                (isset($_POST['idCategory']) ? $_POST['idCategory'] : '')), 'content');
        }
        $GLOBALS['page']->add(Form::getDropdown($lang->def('_DIFFICULTY'), 'difficult', 'difficult', $arr_dufficult,
                (isset($_POST['difficult']) ? $_POST['difficult'] : 3))
            . Form::getCheckbox($lang->def('_TEST_QUEST_SHUFFLE'), 'shuffle', 'shuffle', '1', (isset($_POST['shuffle']) ? 1 : 0))
            . Form::getTextfield($lang->def('_TEST_QUEST_TIMEASS'), 'time_assigned', 'time_assigned', 5,
                (isset($_POST['time_assigned']) ? $_POST['time_assigned'] : '00000'), $lang->def('_TEST_QUEST_TIMEASS'),
                $lang->def('_SECONDS'))
            . '<div class="nofloat"></div><br />', 'content');

            $GLOBALS['page']->add($lang->def('_TEST_ANSWER') . '</caption>' . "\n"
            . '<table class="test_answer" cellspacing="0" summary="' . $lang->def('_TEST_ANSWER') . '">' . "\n"
            . '<tr>'
            . '<th class="image">' . $lang->def('_TEST_CORRECT') . '</th>'
            . '<th>' . $lang->def('_TEST_TEXT_ANSWER') . '</th>'
            . '<th>' . $lang->def('_COMMENTS') . '</th>'
            . '<th colspan="2">' . $lang->def('_SCORE') . '</th>'
            . '</tr>' . "\n", 'content');
        for ($i = 0; $i < $num_answer; ++$i) {
            $this->_lineAnswer($i);
        }
        $GLOBALS['page']->add('</table>'
            . Form::getButton('addAnswer', 'addAnswer', $lang->def('_TEST_ADD_ONE_ANSWER'), 'forma-button me-2', '', true, false), 'content');
        if ($num_answer > 1) {
            $GLOBALS['page']->add(Form::getButton('removeAnswer', 'removeAnswer', $lang->def('_TEST_SUB_ONE_ANSWER'), 'forma-button forma-button-v1 me-2', '', true, false), 'content');
        }
        $GLOBALS['page']->add('' // Form::getButton( 'select_from_libraries', 'select_from_libraries', $lang->def('_TEST_SEL_LIBRARIES'), 'button_nowh' )
            . Form::closeElementSpace()

            . Form::openButtonSpace()
            . Form::getButton('add_question', 'add_question', $lang->def('_SAVE'))
            . Form::closeButtonSpace()
            . Form::closeForm()
            . '</div>', 'content');
    }

    /**
     * this function modify a question.
     *
     * @param string $back_test indicates the return url
     *
     * @return nothing
     *
     * @author Fabio Pirovano (fabio@docebo.com)
     */
    public function edit($back_test)
    {
        $lang = FormaLanguage::createInstance('test');

        require_once _base_ . '/lib/lib.form.php';
        $url_encode = htmlentities(urlencode($back_test));

        //manage number of answer
        $num_answer = importVar('num_answer', true, 2);
        if (isset($_POST['more_answer'])) {
            ++$num_answer;
        }
        if (isset($_POST['less_answer']) && ($num_answer > 1)) {
            --$num_answer;
        }

        if (isset($_POST['add_question'])) {
            $idQuest      = sanitizeInt($this->id);
            $idCategory   = sanitizeInt($_POST['idCategory']);
            $typeQuest    = sanitizeData($this->getQuestionType());
            $titleQuest   = sanitizeData($_POST['title_quest']);
            $difficult    = sanitizeInt($_POST['difficult']);
            $timeAssigned = sanitizeInt($_POST['time_assigned']);
            $shuffle      = isset($_POST['shuffle']) ? 1 : 0;

            //update question
            if (substr_count($_POST['title_quest'], '[answer]') != 1) {
                $GLOBALS['page']->add(
                    getErrorUi(
                        $lang->def('_OPERATION_FAILURE') .
                        getBackUi(
                            'index.php?modname=question&amp;op=create&amp;type_quest=' .
                            $typeQuest . '&amp;idQuest=' . $idQuest . '&amp;back_test=' . $url_encode,
                            $lang->def('_BACK')
                        )
                    ),
                    'content'
                );
            }

            $updateQuestion = "
                UPDATE {$GLOBALS['prefix_lms']}_testquest
                SET
                    idCategory = {$idCategory},
                    type_quest = '{$typeQuest}',
                    title_quest = '{$titleQuest}',
                    difficult = {$difficult},
                    time_assigned = {$timeAssigned},
                    shuffle = {$shuffle}
                WHERE idQuest = {$idQuest}
            ";

            if (!sql_query($updateQuestion)) {
                $GLOBALS['page']->add(
                    getErrorUi(
                        $lang->def('_OPERATION_FAILURE') .
                        getBackUi(
                            'index.php?modname=question&amp;op=edit&amp;type_quest=' .
                            $typeQuest . '&amp;idQuest=' . $idQuest . '&amp;back_test=' . $url_encode,
                            $lang->def('_BACK')
                        )
                    ),
                    'content'
                );
            }

            //update answer
            if (!isset($_POST['is_correct'])) {
                $_POST['is_correct'] = -1;
            }

            $existent_answer = [];

            $re_answer = sql_query("
                SELECT idAnswer
                FROM {$GLOBALS['prefix_lms']}_testquestanswer
                WHERE idQuest = {$idQuest}
            ");

            while (list($id_a) = sql_fetch_row($re_answer)) {
                $existent_answer[(int) $id_a] = 1;
            }

            for ($i = 0; $i < $num_answer; ++$i) {

                $isCorrect = ($_POST['is_correct'] == $i) ? 1 : 0;
                $answerText = sanitizeData($_POST['answer'][$i]);
                $commentText = sanitizeData($_POST['comment'][$i]);
                $scoreCorrect = sanitizeInt($this->_checkScore($_POST['score_correct'][$i]));
                $scoreIncorrect = sanitizeInt($this->_checkScore($_POST['score_incorrect'][$i]));

                if (isset($_POST['answer_id'][$i])) {
                    // UPDATE
                    $idAnswer = sanitizeInt($_POST['answer_id'][$i]);

                    unset($existent_answer[$idAnswer]);

                    $updAnswer = "
                        UPDATE {$GLOBALS['prefix_lms']}_testquestanswer
                        SET
                            is_correct = {$isCorrect},
                            answer = '{$answerText}',
                            comment = '{$commentText}',
                            score_correct = {$scoreCorrect},
                            score_incorrect = {$scoreIncorrect}
                        WHERE idAnswer = {$idAnswer}
                    ";

                    if (!sql_query($updAnswer)) {
                        $GLOBALS['page']->add(getErrorUi($lang->def('_OPERATION_FAILURE') . getBackUi(Util::str_replace_once('&', '&amp;', $back_test), $lang->def('_BACK'))), 'content');
                    }
                } else {
                    // INSERT
                    $insAnswer = "
                        INSERT INTO {$GLOBALS['prefix_lms']}_testquestanswer
                        (idQuest, is_correct, answer, comment, score_correct, score_incorrect)
                        VALUES (
                            {$idQuest},
                            {$isCorrect},
                            '{$answerText}',
                            '{$commentText}',
                            {$scoreCorrect},
                            {$scoreIncorrect}
                        )
                    ";

                    if (!sql_query($insAnswer)) {
                        $GLOBALS['page']->add(getErrorUi($lang->def('_OPERATION_FAILURE') . getBackUi(Util::str_replace_once('&', '&amp;', $back_test), $lang->def('_BACK'))), 'content');
                    }
                }
            }

            foreach ($existent_answer as $idA => $v) {
                $idA = (int) $idA;

                $delAnswer = "
                    DELETE FROM {$GLOBALS['prefix_lms']}_testquestanswer
                    WHERE idQuest = {$idQuest}
                      AND idAnswer = {$idA}
                ";

                if (!sql_query($delAnswer)) {
                    $GLOBALS['page']->add(
                        getErrorUi(
                            $lang->def('_OPERATION_FAILURE') .
                            getBackUi(Util::str_replace_once('&', '&amp;', $back_test), $lang->def('_BACK'))
                        ),
                        'content'
                    );
                }
            }

            //back to question list
            Util::jump_to('' . $back_test);
        }

        //insert form
        require_once _lms_ . '/lib/lib.questcategory.php';
        $categories = Questcategory::getCategory();
        //writing difficult array
        $arr_dufficult = [5 => '5 - ' . $lang->def('_VERY_HARD'), 4 => '4 - ' . $lang->def('_HARD'), 3 => '3 - ' . $lang->def('_DIFFICULT_MEDIUM'), 2 => '2 - ' . $lang->def('_DIFFICULT_EASY'), 1 => '1 - ' . $lang->def('_DIFFICULT_VERYEASY')];

        //load data
        if (!isset($_POST['answer_id'])) {
            list($sel_cat, $quest, $sel_diff, $sel_time, $shuffle) = sql_fetch_row(sql_query('
			SELECT idCategory, title_quest, difficult, time_assigned, shuffle
			FROM ' . $GLOBALS['prefix_lms'] . "_testquest
			WHERE idQuest = '" . (int) $this->id . "'"));

            $re_answer = sql_query('
			SELECT idAnswer, is_correct, answer, comment, score_correct, score_incorrect
			FROM ' . $GLOBALS['prefix_lms'] . "_testquestanswer
			WHERE idQuest = '" . (int) $this->id . "'
			ORDER BY idAnswer");

            $i_load = 0;
            while (list(
                $_POST['answer_id'][$i_load],
                $is_correct,
                $_POST['answer'][$i_load],
                $_POST['comment'][$i_load],
                $_POST['score_correct'][$i_load],
                $_POST['score_incorrect'][$i_load]) = sql_fetch_row($re_answer)) {
                if ($is_correct) {
                    $_POST['is_correct'] = $i_load;
                }
                ++$i_load;
            }
            $num_answer = $i_load;
        }
        $GLOBALS['page']->add(getTitleArea($lang->def('_TEST_SECTION'), 'test')
            . '<div class="std_block">'
            . getBackUi(Util::str_replace_once('&', '&amp;', $back_test), $lang->def('_BACK'))
            . '<div class="title_big">'
            . $lang->def('_QUEST_ACRN_' . strtoupper($this->getQuestionType())) . ' - '
            . $lang->def('_QUEST_' . strtoupper($this->getQuestionType()))
            . '</div><br />'
            . Form::openForm('form_add_quest', 'index.php?modname=question&amp;op=edit')

            . Form::openElementSpace()
            . Form::getHidden('type_quest', 'type_quest', $this->getQuestionType())
            . Form::getHidden('idQuest', 'idQuest', $this->id)
            . Form::getHidden('back_test', 'back_test', $url_encode)
            . Form::getHidden('num_answer', 'num_answer', $num_answer)

            . Form::getTextarea($lang->def('_QUESTION'), 'title_quest', 'title_quest',
                (isset($_POST['title_quest']) ? stripslashes($_POST['title_quest']) : $quest)), 'content');
        if (count($categories) > 1) {
            $GLOBALS['page']->add(Form::getDropdown($lang->def('_TEST_QUEST_CATEGORY'), 'idCategory', 'idCategory', $categories,
                (isset($_POST['idCategory']) ? $_POST['idCategory'] : $sel_cat)), 'content');
        }
        $GLOBALS['page']->add(Form::getDropdown($lang->def('_DIFFICULTY'), 'difficult', 'difficult', $arr_dufficult,
                (isset($_POST['difficult']) ? $_POST['difficult'] : $sel_diff))
            . Form::getCheckbox($lang->def('_TEST_QUEST_SHUFFLE'), 'shuffle', 'shuffle', '1', $shuffle)
            . Form::getTextfield($lang->def('_TEST_QUEST_TIMEASS'), 'time_assigned', 'time_assigned', 5,
                (isset($_POST['time_assigned']) ? $_POST['time_assigned'] : $sel_time), $lang->def('_TEST_QUEST_TIMEASS'),
                $lang->def('_SECONDS'))
            . '<div class="nofloat"></div><br />', 'content');

            $GLOBALS['page']->add($lang->def('_TEST_ANSWER') . '</caption>' . "\n"
            . '<table class="test_answer" cellspacing="0" summary="' . $lang->def('_TEST_ANSWER') . '">' . "\n"
            . '<tr>'
            . '<th class="image">' . $lang->def('_TEST_CORRECT') . '</th>'
            . '<th>' . $lang->def('_TEST_TEXT_ANSWER') . '</th>'
            . '<th>' . $lang->def('_COMMENTS') . '</th>'
            . '<th colspan="2">' . $lang->def('_SCORE') . '</th>'
            . '</tr>' . "\n", 'content');
        for ($i = 0; $i < $num_answer; ++$i) {
            $this->_lineModAnswer($i);
        }
        $GLOBALS['page']->add('</table>'
            . Form::getButton('addAnswer', 'addAnswer', $lang->def('_TEST_ADD_ONE_ANSWER'), 'forma-button me-2', '', true, false), 'content');
        if ($num_answer > 1) {
            $GLOBALS['page']->add(Form::getButton('removeAnswer', 'removeAnswer', $lang->def('_TEST_SUB_ONE_ANSWER'), 'forma-button forma-button-v1 me-2', '', true, false), 'content');
        }
        $GLOBALS['page']->add('' // Form::getButton( 'select_from_libraries', 'select_from_libraries', $lang->def('_TEST_SEL_LIBRARIES'), 'button_nowh' )
            . Form::closeElementSpace()

            . Form::openButtonSpace()
            . Form::getButton('add_question', 'add_question', $lang->def('_SAVE'))
            . Form::closeButtonSpace()
            . Form::closeForm()
            . '</div>', 'content');
    }

    /**
     * this function delete the question with the idQuest saved in the variable $this->id.
     *
     * @return bool if the operation success return true else return false
     *
     * @author Fabio Pirovano (fabio@docebo.com)
     */
    public function del()
    {
        //delete answer
        if (!sql_query('
		DELETE FROM ' . $GLOBALS['prefix_lms'] . "_testtrack_answer
		WHERE idQuest = '" . $this->id . "'")) {
            return false;
        }

        //remove answer
        if (!sql_query('
		DELETE FROM ' . $GLOBALS['prefix_lms'] . "_testquestanswer
		WHERE idQuest = '" . $this->id . "'")) {
            return false;
        }
        //remove question
        return sql_query('
		DELETE FROM ' . $GLOBALS['prefix_lms'] . "_testquest
		WHERE idQuest = '" . $this->id . "'");
    }

    /**
     * this function create a copy of a question and return the corresponding id.
     *
     * @return int return the id of the new question if success else return false
     *
     * @author Fabio Pirovano (fabio@docebo.com)
     */
    public function copy($new_id_test, $back_test = null)
    {
        //retriving question
        list($sel_cat, $quest, $sel_diff, $time_ass, $sequence, $page, $shuffle) = sql_fetch_row(sql_query('
		SELECT idCategory, title_quest, difficult, time_assigned, sequence, page, shuffle
		FROM ' . $GLOBALS['prefix_lms'] . "_testquest
		WHERE idQuest = '" . (int) $this->id . "'"));

        //insert question
        $ins_query = '
		INSERT INTO ' . $GLOBALS['prefix_lms'] . "_testquest
		( idTest, idCategory, type_quest, title_quest, difficult, time_assigned, sequence, page, shuffle ) VALUES
		( 	'" . (int) $new_id_test . "',
			'" . (int) $sel_cat . "',
			'" . $this->getQuestionType() . "',
			'" . sql_escape_string($quest) . "',
			'" . (int) $sel_diff . "',
			'" . $time_ass . "',
			'" . (int) $sequence . "',
			'" . (int) $page . "',
			'" . (int) $shuffle . "' ) ";
        if (!sql_query($ins_query)) {
            return false;
        }
        //find id of auto_increment colum
        list($new_id_quest) = sql_fetch_row(sql_query('SELECT LAST_INSERT_ID()'));
        if (!$new_id_quest) {
            return false;
        }

        //retriving new answer
        $re_answer = sql_query('
		SELECT idAnswer, is_correct, answer, comment, score_correct, score_incorrect
		FROM ' . $GLOBALS['prefix_lms'] . "_testquestanswer
		WHERE idQuest = '" . (int) $this->id . "'
		ORDER BY idAnswer");
        while (list($idAnswer, $is_correct, $answer, $comment, $score_c, $score_inc) = sql_fetch_row($re_answer)) {
            //insert answer
            $ins_answer_query = '
			INSERT INTO ' . $GLOBALS['prefix_lms'] . "_testquestanswer
			( idQuest, is_correct, answer, comment, score_correct, score_incorrect ) VALUES
			( 	'" . (int) $new_id_quest . "',
				'" . (int) $is_correct . "',
				'" . sql_escape_string($answer) . "',
				'" . sql_escape_string($comment) . "',
				'" . $this->_checkScore($score_c) . "',
				'" . $this->_checkScore($score_inc) . "') ";
            if (!sql_query($ins_answer_query)) {
                return false;
            }
        }

        return $new_id_quest;
    }

    /**
     * display the quest for play, if.
     *
     * @param int  $num_quest      the number of the quest to display in front of the quest title
     * @param bool $shuffle_answer randomize the answer display order
     * @param int  $id_track       where find the answer, if find -> load
     * @param bool $freeze         if true, when load disable the user interaction
     *
     * @return string of html question code
     *
     * @author Fabio Pirovano (fabio@docebo.com)
     */
    public function play($num_quest, $shuffle_answer = false, $id_track = 0, $freeze = false, $number_time = null)
    {
        $lang = FormaLanguage::createInstance('test');

        $shuffle_answer = (bool) $shuffle_answer;
        $freeze = (bool) $freeze;

        list($id_quest, $title_quest, $shuffle) = sql_fetch_row(sql_query('
		SELECT idQuest, title_quest, shuffle
		FROM ' . $GLOBALS['prefix_lms'] . "_testquest
		WHERE idQuest = '" . $this->id . "'"));

        $query_answer = '
		SELECT idAnswer, answer
		FROM ' . $GLOBALS['prefix_lms'] . "_testquestanswer
		WHERE idQuest = '" . (int) $this->id . "'";
        if ($shuffle_answer || $shuffle) {
            $query_answer .= ' ORDER BY '.sql_get_random();
        } else {
            $query_answer .= ' ORDER BY idAnswer';
        }
        $re_answer = sql_query($query_answer);

        $find_prev = false;
        $id_answer_do = 0;
        if ($id_track != 0) {
            //recover previous information
            $recover_answer = '
			SELECT idAnswer
			FROM ' . $GLOBALS['prefix_lms'] . "_testtrack_answer
			WHERE idQuest = '" . (int) $this->id . "' AND
				idTrack = '" . (int) $id_track . "' AND number_time =  " . $number_time;
            $re_answer_do = sql_query($recover_answer);
            if (sql_num_rows($re_answer_do)) {
                //find previous answer
                $find_prev = true;
                list($id_answer_do) = sql_fetch_row($re_answer_do);
            }
        }

        $select = '<select class="test_inline_select" id="quest_' . $id_quest . '" name="quest[' . $id_quest . ']"'
            . ($find_prev && $freeze ? ' disabled="disabled"' : '') . '>' . "\n"
            . (FormaLms\lib\Get::sett('no_answer_in_test') == 'on' ? '<option value="0"' . ($find_prev ? '' : ' selected="selected"') . '>' . $lang->def('_NO_ANSWER') . '</option>' : '');
        while (list($id_answer, $answer) = sql_fetch_row($re_answer)) {
            $select .= '<option value="' . $id_answer . '"'
                . (($find_prev && $id_answer == $id_answer_do) ? ' selected="selected"' : '')
                . '>' . $answer . '</option>';
        }
        $select .= '</select>';

        return '<div class="play_question">' . "\n"
            . '<div>' . $lang->def('_QUEST_' . strtoupper($this->getQuestionType())) . '</div>'
            . '<div class="title_question">' . $num_quest . ') ' . $lang->def('_TEST_IC_TITLE') . '</div>' . "\n"
            . '<div class="answer_question">' . "\n"
            . '<label for="quest_' . $id_quest . '">'
            . preg_replace('/\[answer\]/', $select, $title_quest) . '</label>' . "\n"
            . '</div>' . "\n"
            . '</div>' . "\n";
    }

    /**
     * save the answer to the question in an proper format.
     *
     * @param int   $id_track      the relative id_track
     * @param array $source        source of the answer send by the user
     * @param bool  $can_overwrite if the answer for this question exists and this is true, the old answer
     *                             is updated, else the old answer will be leaved
     *
     * @return bool true if success false otherwise
     *
     * @author Fabio Pirovano (fabio@docebo.com)
     */
    public function storeAnswer(Track_Test $trackTest, &$source, $can_overwrite = false)
    {
        $result = true;

        $track_query = null;
        if ($this->userDoAnswer($trackTest->idTrack) && !$trackTest->getTestObj()->isRetainAnswersHistory()) {
            if (!$can_overwrite) {
                return true;
            }
            if (!$this->deleteAnswer($trackTest->idTrack)) {
                return false;
            }
        } elseif ($trackTest->getTestObj()->isRetainAnswersHistory() && $this->testQuestAnswerExists($trackTest)) {
            $this->deleteAnswer($trackTest->idTrack, ($trackTest->getNumberOfAttempt() + 1));
        }

        $re_answer = sql_query('
		SELECT idAnswer, is_correct, score_correct, score_incorrect
		FROM ' . $GLOBALS['prefix_lms'] . "_testquestanswer
		WHERE idQuest = '" . (int) $this->id . "'");
        while (list($id_answer, $is_correct, $score_corr, $score_incorr) = sql_fetch_row($re_answer)) {
            if (isset($source['quest'][$this->id]) && ($source['quest'][$this->id] == $id_answer)) {
                //answer checked by the user
                $track_query = '
				INSERT INTO %lms_testtrack_answer ( idTrack, idQuest, idAnswer, score_assigned, more_info, user_answer, number_time )
				VALUES (
					"' . (int) $trackTest->idTrack . '",
					"' . (int) $this->id . '",
					"' . (int) $id_answer . '",
					"' . ($is_correct ? $score_corr : -$score_incorr) . '",
					"",
					1,
					"' . (int) ($trackTest->getNumberOfAttempt() + 1) . '")';
            } elseif ($is_correct && ($score_incorr != 0)) {
                //answer correct with penality but not checked by the user
                $track_query = '
				INSERT INTO ' . $GLOBALS['prefix_lms'] . "_testtrack_answer ( idTrack, idQuest, idAnswer, score_assigned, more_info, user_answer, number_time )
				VALUES (
					'" . (int) $trackTest->idTrack . "',
					'" . (int) $this->id . "',
					'" . (int) $id_answer . "',
					'" . -$score_incorr . "',
					'',
					0,
					'" . (int) ($trackTest->getNumberOfAttempt() + 1) . "')";
            } elseif (!$is_correct && ($score_corr != 0)) {
                //answer correct with penality but not checked by the user
                $track_query = '
				INSERT INTO ' . $GLOBALS['prefix_lms'] . "_testtrack_answer ( idTrack, idQuest, idAnswer, score_assigned, more_info, user_answer, number_time )
				VALUES (
					'" . (int) $trackTest->idTrack . "',
					'" . (int) $this->id . "',
					'" . (int) $id_answer . "',
					'" . $score_corr . "',
					'',
					0,
					'" . (int) ($trackTest->getNumberOfAttempt() + 1) . "')";
            }

            if($track_query) {
                $result = sql_query($track_query);
            }

        }

        return $result;
    }

    /**
     * save the answer to the question in an proper format overwriting the old entry.
     *
     * @param int   $id_track the relative id_track
     * @param array $source   source of the answer send by the user
     *
     * @return bool true if success false otherwise
     *
     * @author Fabio Pirovano (fabio@docebo.com)
     */
    public function updateAnswer($id_track, &$source, $numberTime = null)
    {
        if (!$this->deleteAnswer($id_track)) {
            return false;
        } else {
            return $this->storeAnswer($id_track, $source, false);
        }
    }

    /**
     * get the method used to obtain result automatic or manual.
     *
     * @return string contain one of these value :
     *                'none' if the question doesn't return any score (such as title or break_page)
     *                'manual' if the score is set by a user,
     *                'auto' if the system automatical assign a result
     *
     * @author Fabio Pirovano (fabio@docebo.com)
     */
    public function getScoreSetType()
    {
        return 'auto';
    }

    /**
     * display the question with the result of a user.
     *
     * @param int $id_track    the test relative to this question
     * @param int $num_quest   the quest sequqnce number
     * @param int $number_time the quest attempt number
     *
     * @return array return an array with xhtml code in this way
     *               string    'quest'    => the quest,
     *               double    'score'        => score obtained from this question,
     *               string    'comment'    => relative comment to the quest )
     *
     * @author Fabio Pirovano (fabio@docebo.com)
     */
    public function displayUserResult($id_track, $num_quest, $show_solution, $number_time = null)
    {
        $lang = FormaLanguage::createInstance('test');

        $quest = '';
        $comment = '';
        $com_is_correct = '';

        list($id_quest, $title_quest) = sql_fetch_row(sql_query('
		SELECT idQuest, title_quest
		FROM ' . $GLOBALS['prefix_lms'] . "_testquest
		WHERE idQuest = '" . $this->id . "'"));

        $query_answer = '
		SELECT idAnswer, answer, is_correct, comment
		FROM ' . $GLOBALS['prefix_lms'] . "_testquestanswer
		WHERE idQuest = '" . (int) $this->id . "'
		ORDER BY idAnswer";
        $re_answer = sql_query($query_answer);

        //recover previous information
        $recover_answer = '
		SELECT idAnswer
		FROM ' . $GLOBALS['prefix_lms'] . "_testtrack_answer
		WHERE idQuest = '" . (int) $this->id . "' AND
			idTrack = '" . (int) $id_track . "'";
        if ($number_time != null) {
            $recover_answer .= ' AND number_time = ' . $number_time;
        }

        list($id_answer_do) = sql_fetch_row(sql_query($recover_answer));

        //**  recorver status test ** #11961 - Errata visualizzazione risposte corrette nei test
        $sql = 'select status from %lms_commontrack where idUser=' . \FormaLms\lib\FormaUser::getCurrentUser()->getIdSt() . ' and idTrack=' . $id_track;
        list($status_test) = sql_fetch_row(sql_query($sql));

        $select = (FormaLms\lib\Get::sett('no_answer_in_test') == 'on' ? '<span class="text_bold">' . $lang->def('_NO_ANSWER') . '</span>' : '');
        while (list($id_answer, $answer, $is_correct, $com) = sql_fetch_row($re_answer)) {
            if ($id_answer == $id_answer_do) {
                $select = '<span class="text_bold">' . $answer . '</span>';
                if ($is_correct) {
                    $select .= '&nbsp;<span class="test_answer_correct">' . $lang->def('_TEST_CORRECT') . '</span>';
                } else {
                    $select .= '&nbsp;<span class="test_answer_incorrect">' . $lang->def('_TEST_INCORRECT') . '</span>';
                    $comment = $com;
                }
                //	} elseif($is_correct && $show_solution) {
            } elseif (($status_test == 'passed' && $show_solution == 2 && $is_correct) || ($show_solution == 1 && $is_correct)) {
                $com_is_correct = '<span class="text_bold">' . $lang->def('_TEST_NOT_THECORRECT') . ' : </span>' . $answer . '<br />';
            }
        }

        $quest = '<div class="play_question">' . "\n"
            . '<div class="title_question">' . $num_quest . ') ' . $lang->def('_TEST_IC_TITLE') . '</div>' . "\n"
            . '<div class="answer_question">' . "\n"
            . '<label for="quest_' . $id_quest . '">'
            . preg_replace('/\[answer\]/', $select, $title_quest) . '</label>' . "\n"
            . '</div>' . "\n"
            . '</div>' . "\n";

        return ['quest' => $quest,
            'score' => $this->userScore($id_track, $number_time),
            'comment' => ($com_is_correct != '' ? $com_is_correct . '<br />' : '') . $comment, ];
    }
}
