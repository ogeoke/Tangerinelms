<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2023 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/question/class.question.php');

class ChoiceMultiple_Question extends Question
{
    /**
     * only the correct answers count towards the maximum score of the question.
     */
    public function getMaxScore()
    {
        return $this->getCorrectAnswersMaxScore();
    }

    /**
     * this function is useful for question recognize.
     *
     * @return string return the identifier of the quetsion
     *
     * @author Fabio Pirovano (fabio@docebo.com)
     */
    public function getQuestionType()
    {
        return 'choice_multiple';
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
        $lang = Tangerine365Language::createInstance('test');
        $template = '<tr class="line_answer">'
            . '<td rowspan="2" class=" valign_top align_center">'
            . '<label for="is_correct_' . $i . '">' . $lang->def('_TEST_CORRECT') . '</label><br /><br />'
            . '<input type="checkbox" id="is_correct_' . $i . '" name="is_correct[' . $i . ']" value="1"'
            . (isset($_REQUEST['is_correct'][$i]) ? ' checked="checked"' : '') . ' />'
            . '</td>'
            . '<td rowspan="2" class="image">'
            //answer
            . '<label class="access-only" for="answer_' . $i . '">' . $lang->def('_TEST_TEXT_ANSWER') . '</label>'
            //.Form::getTextarea('', 'answer_'.$i, 'answer['.$i.']', ( isset($_REQUEST['answer'][$i]) ? stripslashes($_REQUEST['answer'][$i]) : ''),false,'','form_line_l','floating','textarea',true)

            . loadHtmlEditor('',
                            'answer_' . $i,
                            'answer[' . $i . ']',
                            (isset($_REQUEST['answer'][$i]) ? stripslashes($_REQUEST['answer'][$i]) : ''),
                            false,
                            '',
                            true)


            . '</td>'
            . '<td rowspan="2" class="image">'
            //comment
            . '<label class="access-only" for="comment_' . $i . '">' . $lang->def('_COMMENTS') . '</label>'
            . '<textarea class="test_comment" id="comment_' . $i . '" name="comment[' . $i . ']" rows="6">'
            . (isset($_REQUEST['comment'][$i]) ? stripslashes($_REQUEST['comment'][$i]) : '')
            . '</textarea>'
            . '</td>'
            . '<td class="test_ifcorrect">'
            . '<label for="score_correct_' . $i . '">' . $lang->def('_TEST_IFCORRECT') . '</label>'
            . '</td>'
            . '<td class="align_right">'
            //score correct
            . '<input type="text" class="test_point" id="score_correct_' . $i . '" name="score_correct[' . $i . ']" alt="' . $lang->def('_TEST_IFCORRECT') . '" size="5" value="'
            . (isset($_REQUEST['score_correct'][$i]) ? $_REQUEST['score_correct'][$i] : '0.0') . '" />'
            . '</td>'
            . '</tr>' . "\n"
            . '<tr class="line_answer">'
            . '<td class="test_ifcorrect">'
            . '<label for="score_incorrect_' . $i . '">' . $lang->def('_TEST_IFINCORRECT') . '</label>'
            . '</td>'
            . '<td class="align_right">'
            //score incorrect
            . '- <input type="text" class="test_point" id="score_incorrect_' . $i . '" name="score_incorrect[' . $i . ']" alt="' . $lang->def('_TEST_IFINCORRECT') . '" size="5" value="'
            . (isset($_REQUEST['score_incorrect'][$i]) ? $_REQUEST['score_incorrect'][$i] : '0.0') . '" />'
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
        $lang = Tangerine365Language::createInstance('test');
        $template = '<tr class="line_answer">'
            . '<td rowspan="2" class=" valign_top align_center">'
            . '<label for="is_correct_' . $i . '">' . $lang->def('_TEST_CORRECT') . '</label><br /><br />';
        if (isset($_REQUEST['answer_id'][$i])) {
            $GLOBALS['page']->add('<input type="hidden" id="answer_id_' . $i . '" name="answer_id[' . $i . ']" value="' . $_REQUEST['answer_id'][$i] . '" />', 'content');
        }
        $GLOBALS['page']->add('<input type="checkbox" id="is_correct_' . $i . '" name="is_correct[' . $i . ']" value="1"'
            . (isset($_REQUEST['is_correct'][$i]) ? ' checked="checked"' : '') . ' />'
            . '</td>'
            . '<td rowspan="2" class="image">'
            //answer
            . '<label class="access-only" for="answer_' . $i . '">' . $lang->def('_TEST_TEXT_ANSWER') . '</label>'


            . loadHtmlEditor('',
                            'answer_' . $i,
                            'answer[' . $i . ']',
                            (isset($_REQUEST['answer'][$i]) ? stripslashes($_REQUEST['answer'][$i]) : ''),
                            false,
                            '',
                            true)


            . '</td>'
            . '<td rowspan="2" class="image">'
            //comment
            . '<label class="access-only" for="comment_' . $i . '">' . $lang->def('_COMMENTS') . '</label>'
            . '<textarea class="test_comment" id="comment_' . $i . '" name="comment[' . $i . ']" rows="6">'
            . (isset($_REQUEST['comment'][$i]) ? stripslashes($_REQUEST['comment'][$i]) : '')
            . '</textarea>'
            . '</td>'
            . '<td class="test_ifcorrect">'
            . '<label for="score_correct_' . $i . '">' . $lang->def('_TEST_IFCORRECT') . '</label>'
            . '</td>'
            . '<td class="align_right">'
            //score correct
            . '<input type="text" class="test_point" id="score_correct_' . $i . '" name="score_correct[' . $i . ']" alt="' . $lang->def('_TEST_IFCORRECT') . '" size="5" value="'
            . (isset($_REQUEST['score_correct'][$i]) ? $_REQUEST['score_correct'][$i] : '0.0') . '" />'
            . '</td>'
            . '</tr>' . "\n"
            . '<tr class="line_answer">'
            . '<td class="test_ifcorrect">'
            . '<label for="score_incorrect_' . $i . '">' . $lang->def('_TEST_IFINCORRECT') . '</label>'
            . '</td>'
            . '<td class="align_right">'
            //score incorrect
            . '- <input type="text" class="test_point" id="score_incorrect_' . $i . '" name="score_incorrect[' . $i . ']" alt="' . $lang->def('_TEST_IFINCORRECT') . '" size="5" value="'
            . (isset($_REQUEST['score_incorrect'][$i]) ? $_REQUEST['score_incorrect'][$i] : '0.0') . '" />'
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
        $idTest = sanitizeInt($idTest);
        $lang = Tangerine365Language::createInstance('test');
        $db = \Tangerine365\db\Dbconn::getInstance();

        require_once _base_ . '/lib/lib.form.php';
        $url_encode = htmlentities(urlencode($back_test));

        //manage number of answer
        $num_answer = importVar('num_answer', true, 2);
        if (isset($_REQUEST['more_answer'])) {
            ++$num_answer;
        }
        if (isset($_REQUEST['less_answer']) && ($num_answer > 1)) {
            --$num_answer;
        }
        $id_category = sanitizeInt($_REQUEST['idCategory']);
        $difficult = sanitizeInt($_REQUEST['difficult']);
        $raw_time = isset($_REQUEST['time_assigned']) ? trim($_REQUEST['time_assigned']) : '0';
        $time_assigned = 0;
        if (strpos($raw_time, ':') !== false) {
            $tparts = explode(':', $raw_time);
            if (count($tparts) === 3) {
                $time_assigned = ((int)$tparts[0] * 3600) + ((int)$tparts[1] * 60) + (int)$tparts[2];
            } elseif (count($tparts) === 2) {
                $time_assigned = ((int)$tparts[0] * 60) + (int)$tparts[1];
            }
        } else {
            $time_assigned = (int)$raw_time;
        }
        $sequence = sanitizeInt($_REQUEST['sequence']);
        if (isset($_REQUEST['add_question']) || isset($_REQUEST['save_and_add_another'])) {
            //insert the new question
            $ins_query = '
			INSERT INTO ' . $GLOBALS['prefix_lms'] . "_testquest
			( idTest, idCategory, type_quest, title_quest, difficult, time_assigned, sequence, page, shuffle ) VALUES
			( 	'" . $idTest . "',
				'" . $id_category . "',
				'" . $this->getQuestionType() . "',
				'" . $db->real_escape_string($_REQUEST['title_quest']) . "',
				'" . $difficult . "',
				'" . $time_assigned . "',
				'" . $sequence . "',
				'" . $this->_getPageNumber($idTest) . "',
				'" . (isset($_REQUEST['shuffle']) ? 1 : 0) . "' ) ";
            if (!sql_query($ins_query)) {
                errorCommunication($lang->def('_OPERATION_FAILURE')
                    . getBackUi('index.php?modname=question&amp;op=create&amp;type_quest='
                    . $this->getQuestionType() . '&amp;idTest=' . $idTest . '&amp;back_test=' . $url_encode, $lang->def('_BACK')));
            }
            //find id of auto_increment colum
            list($idQuest) = sql_fetch_row(sql_query('SELECT LAST_INSERT_ID()'));

            // Salvataggio CustomField
            require_once _adm_ . '/lib/lib.customfield.php';
            $extra_field = new CustomFieldList();
            $extra_field->setFieldArea('LO_TEST');
            $extra_field->storeFieldsForObj($idQuest);

            if (!$idQuest) {
                errorCommunication($lang->def('_OPERATION_FAILURE') . getBackUi(Util::str_replace_once('&', '&amp;', $back_test), $lang->def('_BACK')));
            }
            //insert answer
            for ($i = 0; $i < $num_answer; ++$i) {
                $ans = isset($_REQUEST['answer'][$i]) ? $_REQUEST['answer'][$i] : '';
                $comment = isset($_REQUEST['comment'][$i]) ? $_REQUEST['comment'][$i] : '';
                $scoreCorrectRaw = isset($_REQUEST['score_correct'][$i]) ? $_REQUEST['score_correct'][$i] : '1.0';
                $scoreIncorrectRaw = isset($_REQUEST['score_incorrect'][$i]) ? $_REQUEST['score_incorrect'][$i] : '0.0';
                $score_correct = is_numeric($scoreCorrectRaw) ? (float)$this->_checkScore($scoreCorrectRaw) : 1.0;
                $score_incorrect = is_numeric($scoreIncorrectRaw) ? (float)$this->_checkScore($scoreIncorrectRaw) : 0.0;
                $isCorrect = (isset($_REQUEST['is_correct'][$i]) && $_REQUEST['is_correct'][$i]) ? 1 : 0;

                $ins_answer_query = '
				INSERT INTO ' . $GLOBALS['prefix_lms'] . "_testquestanswer
				( idQuest, is_correct, answer, comment, score_correct, score_incorrect ) VALUES
				( 	'" . $idQuest . "',
					'" . $isCorrect . "',
					'" . $db->real_escape_string($ans) . "',
					'" . $db->real_escape_string($comment) . "',
					'" . $this->_checkScore($score_correct) . "',
					'" . $this->_checkScore($score_incorrect) . "') ";
                if (!sql_query($ins_answer_query)) {
                    errorCommunication($lang->def('_OPERATION_FAILURE') . getBackUi(Util::str_replace_once('&', '&amp;', $back_test), $lang->def('_BACK')));
                }
            }
            $this->auditQuestion('Test Question Creation', 'Question added to test', 'learning_object.question_created', $idQuest, $idTest);
            //back to question list
            if (isset($_REQUEST['save_and_add_another'])) {
                Util::jump_to('index.php?modname=question&op=create&type_quest=' . $this->getQuestionType() . '&idTest=' . $idTest . '&back_test=' . $url_encode);
            } else {
                Util::jump_to('' . $back_test);
            }
        }

        Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/addons/tiny_mce/forma.js', true, true);
        Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/modules/question/question_form.js', true, true);

        // Populate categories
        require_once _lms_ . '/lib/lib.questcategory.php';
        $categories = Questcategory::getCategory();

        $all_types = Question::getAllTypes();

        // Visualizzazione CustomFields
        require_once _adm_ . '/lib/lib.customfield.php';
        $fman = new CustomFieldList();
        $fman->setFieldArea('LO_TEST');
        $fields_mask = $fman->playFields(0);

        // Answers array (default 4 rows matching mockup)
        $num_answer = max(4, (int)$num_answer);
        $answers = [];
        for ($i = 0; $i < $num_answer; ++$i) {
            $answers[] = [
                'id' => $i,
                'answer' => isset($_REQUEST['answer'][$i]) ? stripslashes($_REQUEST['answer'][$i]) : '',
                'is_correct' => isset($_REQUEST['is_correct'][$i]) && $_REQUEST['is_correct'][$i],
                'comment' => isset($_REQUEST['comment'][$i]) ? stripslashes($_REQUEST['comment'][$i]) : '',
                'score_correct' => isset($_REQUEST['score_correct'][$i]) ? $_REQUEST['score_correct'][$i] : '1.0',
                'score_incorrect' => isset($_REQUEST['score_incorrect'][$i]) ? $_REQUEST['score_incorrect'][$i] : '0.0',
            ];
        }

        $display_time = '00:00:00';
        if (!empty($_REQUEST['time_assigned'])) {
            if (is_numeric($_REQUEST['time_assigned'])) {
                $s = (int)$_REQUEST['time_assigned'];
                $display_time = sprintf('%02d:%02d:%02d', floor($s / 3600), floor(($s % 3600) / 60), $s % 60);
            } else {
                $display_time = $_REQUEST['time_assigned'];
            }
        }

        $template_data = [
            'form_action' => 'index.php?modname=question&op=create',
            'authentic_request' => Util::getSignature(),
            'type_quest' => $this->getQuestionType(),
            'is_multiple' => true,
            'idTest' => $idTest,
            'idQuest' => 0,
            'is_edit' => false,
            'url_encode' => $url_encode,
            'title_quest' => isset($_REQUEST['title_quest']) ? stripslashes($_REQUEST['title_quest']) : '',
            'categories' => $categories,
            'idCategory' => $id_category,
            'difficult' => $difficult ?: 3,
            'shuffle' => isset($_REQUEST['shuffle']) ? (int)$_REQUEST['shuffle'] : 0,
            'time_assigned' => $display_time,
            'sequence' => $sequence ?: (int)$this->_getNextSequence($idTest),
            'answers' => $answers,
            'all_types' => $all_types,
            'custom_fields' => $fields_mask,
        ];

        $rendered_html = \Tangerine365\appCore\Template\TwigManager::getInstance()->render(
            'question_form.html.twig',
            $template_data,
            _templates_ . '/standard/layout/appLms/question'
        );

        $GLOBALS['page']->add(
            getTitleArea($lang->def('_TEST_SECTION'), 'test')
            . '<div class="std_block">'
            . getBackUi(Util::str_replace_once('&', '&amp;', $back_test), $lang->def('_BACK'))
            . $rendered_html
            . '</div>',
            'content'
        );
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
        $lang = Tangerine365Language::createInstance('test');
        $db = \Tangerine365\db\Dbconn::getInstance();

        require_once _base_ . '/lib/lib.form.php';
        $url_encode = htmlentities(urlencode($back_test));

        //manage number of answer
        $num_answer = importVar('num_answer', true, 2);
        if (isset($_REQUEST['more_answer'])) {
            ++$num_answer;
        }
        if (isset($_REQUEST['less_answer']) && ($num_answer > 1)) {
            --$num_answer;
        }
        $id_category = sanitizeInt($_REQUEST['idCategory']);
        $difficult = sanitizeInt($_REQUEST['difficult']);
        $raw_time = isset($_REQUEST['time_assigned']) ? trim($_REQUEST['time_assigned']) : '0';
        $time_assigned = 0;
        if (strpos($raw_time, ':') !== false) {
            $tparts = explode(':', $raw_time);
            if (count($tparts) === 3) {
                $time_assigned = ((int)$tparts[0] * 3600) + ((int)$tparts[1] * 60) + (int)$tparts[2];
            } elseif (count($tparts) === 2) {
                $time_assigned = ((int)$tparts[0] * 60) + (int)$tparts[1];
            }
        } else {
            $time_assigned = (int)$raw_time;
        }
        $sequence = sanitizeInt($_REQUEST['sequence']);
        if (isset($_REQUEST['add_question']) || isset($_REQUEST['save_and_add_another'])) {
            //update question
            $ins_query = '
			UPDATE ' . $GLOBALS['prefix_lms'] . "_testquest
			SET idCategory = '" . $id_category . "',
				type_quest = '" . $this->getQuestionType() . "',
				title_quest = '" . $db->real_escape_string($_REQUEST['title_quest']) . "',
				difficult = '" . $difficult . "',
				time_assigned = '" . $time_assigned . "',
				sequence = '" . $sequence . "',
				shuffle = '" . (isset($_REQUEST['shuffle']) ? 1 : 0) . "'
			WHERE idQuest = '" . (int) $this->id . "'";
            if (!sql_query($ins_query)) {
                errorCommunication($lang->def('_OPERATION_FAILURE')
                    . getBackUi('index.php?modname=question&amp;op=edit&amp;type_quest='
                    . $this->getQuestionType() . '&amp;idQuest=' . $this->id . '&amp;back_test=' . $url_encode, $lang->def('_BACK')));
            }

            // Salvataggio CustomField
            require_once _adm_ . '/lib/lib.customfield.php';
            $extra_field = new CustomFieldList();
            $extra_field->setFieldArea('LO_TEST');
            $extra_field->storeFieldsForObj($this->id);

            //find saved answer
            $re_answer = sql_query('
			SELECT idAnswer
			FROM ' . $GLOBALS['prefix_lms'] . "_testquestanswer
			WHERE idQuest = " . (int) $this->id);
            $existent_answer = [];
            while (list($id_a) = sql_fetch_row($re_answer)) {
                $existent_answer[$id_a] = 1;
            }

            for ($i = 0; $i < $num_answer; ++$i) {
                $idQuest = (int)$this->id;
                $isCorrect = (isset($_REQUEST['is_correct'][$i]) && $_REQUEST['is_correct'][$i]) ? 1 : 0;

                $ans = isset($_REQUEST['answer'][$i]) ? $_REQUEST['answer'][$i] : '';
                $comment = isset($_REQUEST['comment'][$i]) ? $_REQUEST['comment'][$i] : '';

                $scoreCorrectRaw = isset($_REQUEST['score_correct'][$i]) ? $_REQUEST['score_correct'][$i] : '1.0';
                $scoreIncorrectRaw = isset($_REQUEST['score_incorrect'][$i]) ? $_REQUEST['score_incorrect'][$i] : '0.0';

                $score_correct = is_numeric($scoreCorrectRaw)
                    ? (float)$this->_checkScore($scoreCorrectRaw)
                    : 1.0;

                $score_incorrect = is_numeric($scoreIncorrectRaw)
                    ? (float)$this->_checkScore($scoreIncorrectRaw)
                    : 0.0;

                //scanning answer
                if (isset($_REQUEST['answer_id'][$i]) && !empty($_REQUEST['answer_id'][$i])) {
                    $idAnswer = (int)$_REQUEST['answer_id'][$i];
                    if (isset($existent_answer[$idAnswer])) {
                        unset($existent_answer[$idAnswer]);
                    }

                    $upd_ans_query = '
					UPDATE ' . $GLOBALS['prefix_lms'] . "_testquestanswer
					SET is_correct = '" . $isCorrect . "',
						answer = '" . $db->real_escape_string($ans) . "',
						comment = '" . $db->real_escape_string($comment) . "',
						score_correct = '" . $this->_checkScore($score_correct) . "',
						score_incorrect = '" . $this->_checkScore($score_incorrect) . "'
					WHERE idAnswer = '" . $idAnswer . "'";
                    if (!sql_query($upd_ans_query)) {
                        errorCommunication($lang->def('_OPERATION_FAILURE') . getBackUi(Util::str_replace_once('&', '&amp;', $back_test), $lang->def('_BACK')));
                    }
                } else {
                    //insert new answer
                    $ins_answer_query = "
					INSERT INTO {$GLOBALS['prefix_lms']}_testquestanswer
					(idQuest, is_correct, answer, comment, score_correct, score_incorrect)
					VALUES (
						{$idQuest},
						{$isCorrect},
						'" . $db->real_escape_string($ans) . "',
						'" . $db->real_escape_string($comment) . "',
						{$score_correct},
						{$score_incorrect}
					)";
                    if (!sql_query($ins_answer_query)) {
                        errorCommunication($lang->def('_OPERATION_FAILURE') . getBackUi(Util::str_replace_once('&', '&amp;', $back_test), $lang->def('_BACK')));
                    }
                }
            }
            foreach ($existent_answer as $idA => $v) {
                //i must delete these answer
                $del_answer_query = '
				DELETE FROM ' . $GLOBALS['prefix_lms'] . "_testquestanswer
				WHERE idQuest = '" . (int) $this->id . "' AND idAnswer = '" . (int) $idA . "'";
                if (!sql_query($del_answer_query)) {
                    errorCommunication($lang->def('_OPERATION_FAILURE') . getBackUi(Util::str_replace_once('&', '&amp;', $back_test), $lang->def('_BACK')));
                }
            }
            $this->auditQuestion('Test Question Update', 'Question updated', 'learning_object.question_updated', $this->id);
            //back to question list
            if (isset($_REQUEST['save_and_add_another'])) {
                list($idTest) = sql_fetch_row(sql_query('SELECT idTest FROM ' . $GLOBALS['prefix_lms'] . "_testquest WHERE idQuest = '" . (int)$this->id . "'"));
                Util::jump_to('index.php?modname=question&op=create&type_quest=' . $this->getQuestionType() . '&idTest=' . (int)$idTest . '&back_test=' . $url_encode);
            } else {
                Util::jump_to('' . $back_test);
            }
        }

        Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/addons/tiny_mce/forma.js', true, true);
        Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/modules/question/question_form.js', true, true);

        // Populate categories
        require_once _lms_ . '/lib/lib.questcategory.php';
        $categories = Questcategory::getCategory();

        $all_types = Question::getAllTypes();

        // Visualizzazione CustomFields
        require_once _adm_ . '/lib/lib.customfield.php';
        $fman = new CustomFieldList();
        $fman->setFieldArea('LO_TEST');
        $fields_mask = $fman->playFields($this->id);

        //load data
        list($sel_cat, $quest, $sel_diff, $sel_time, $sel_sequence, $shuffle, $idTest) = sql_fetch_row(sql_query('
        SELECT idCategory, title_quest, difficult, time_assigned, sequence, shuffle, idTest
        FROM ' . $GLOBALS['prefix_lms'] . "_testquest
        WHERE idQuest = '" . (int) $this->id . "'"));

        $display_time = '00:00:00';
        $time_val = isset($_REQUEST['time_assigned']) ? $_REQUEST['time_assigned'] : $sel_time;
        if (!empty($time_val)) {
            if (is_numeric($time_val)) {
                $s = (int)$time_val;
                $display_time = sprintf('%02d:%02d:%02d', floor($s / 3600), floor(($s % 3600) / 60), $s % 60);
            } else {
                $display_time = $time_val;
            }
        }

        $answers = [];
        if (isset($_REQUEST['answer']) && is_array($_REQUEST['answer'])) {
            foreach ($_REQUEST['answer'] as $i => $ansText) {
                $answers[] = [
                    'id' => $i,
                    'answer_id' => isset($_REQUEST['answer_id'][$i]) ? (int)$_REQUEST['answer_id'][$i] : 0,
                    'answer' => stripslashes($ansText),
                    'is_correct' => isset($_REQUEST['is_correct'][$i]) && $_REQUEST['is_correct'][$i],
                    'comment' => isset($_REQUEST['comment'][$i]) ? stripslashes($_REQUEST['comment'][$i]) : '',
                    'score_correct' => isset($_REQUEST['score_correct'][$i]) ? $_REQUEST['score_correct'][$i] : '1.0',
                    'score_incorrect' => isset($_REQUEST['score_incorrect'][$i]) ? $_REQUEST['score_incorrect'][$i] : '0.0',
                ];
            }
        } else {
            $re_answer = sql_query('
            SELECT idAnswer, is_correct, answer, comment, score_correct, score_incorrect
            FROM ' . $GLOBALS['prefix_lms'] . "_testquestanswer
            WHERE idQuest = '" . (int) $this->id . "'
            ORDER BY idAnswer");

            $i_load = 0;
            while (list($idAnswer, $is_correct, $ans, $comment, $score_c, $score_inc) = sql_fetch_row($re_answer)) {
                $answers[] = [
                    'id' => $i_load,
                    'answer_id' => $idAnswer,
                    'answer' => stripslashes($ans),
                    'is_correct' => (bool)$is_correct,
                    'comment' => stripslashes($comment),
                    'score_correct' => $score_c,
                    'score_incorrect' => $score_inc,
                ];
                ++$i_load;
            }
        }

        if (count($answers) === 0) {
            for ($i = 0; $i < 4; ++$i) {
                $answers[] = [
                    'id' => $i,
                    'answer_id' => 0,
                    'answer' => '',
                    'is_correct' => false,
                    'comment' => '',
                    'score_correct' => '1.0',
                    'score_incorrect' => '0.0',
                ];
            }
        }

        $template_data = [
            'form_action' => 'index.php?modname=question&op=edit',
            'authentic_request' => Util::getSignature(),
            'type_quest' => $this->getQuestionType(),
            'is_multiple' => true,
            'idTest' => $idTest,
            'idQuest' => (int)$this->id,
            'is_edit' => true,
            'url_encode' => $url_encode,
            'title_quest' => isset($_REQUEST['title_quest']) ? stripslashes($_REQUEST['title_quest']) : $quest,
            'categories' => $categories,
            'idCategory' => isset($_REQUEST['idCategory']) ? sanitizeInt($_REQUEST['idCategory']) : $sel_cat,
            'difficult' => isset($_REQUEST['difficult']) ? sanitizeInt($_REQUEST['difficult']) : ($sel_diff ?: 3),
            'shuffle' => isset($_REQUEST['shuffle']) ? (int)$_REQUEST['shuffle'] : (int)$shuffle,
            'time_assigned' => $display_time,
            'sequence' => isset($_REQUEST['sequence']) ? sanitizeInt($_REQUEST['sequence']) : (int)$sel_sequence,
            'answers' => $answers,
            'all_types' => $all_types,
            'custom_fields' => $fields_mask,
        ];

        $rendered_html = \Tangerine365\appCore\Template\TwigManager::getInstance()->render(
            'question_form.html.twig',
            $template_data,
            _templates_ . '/standard/layout/appLms/question'
        );

        $GLOBALS['page']->add(
            getTitleArea($lang->def('_TEST_SECTION'), 'test')
            . '<div class="std_block">'
            . getBackUi(Util::str_replace_once('&', '&amp;', $back_test), $lang->def('_BACK'))
            . $rendered_html
            . '</div>',
            'content'
        );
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
        $lang = Tangerine365Language::createInstance('test');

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
				idTrack = '" . (int) $id_track . "' AND ( user_answer = 1 OR user_answer IS NULL ) AND number_time =  " . $number_time;
            $re_answer_do = sql_query($recover_answer);
            if (sql_num_rows($re_answer_do)) {
                //find previous answer
                $find_prev = true;
                while (list($id_a) = sql_fetch_row($re_answer_do)) {
                    $answer_do[$id_a] = 1;
                }
            }
        }

        $content = '<div class="play_question">'
            . '<div>' . $lang->def('_QUEST_' . strtoupper($this->getQuestionType())) . '</div>'
            . '<div class="title_question">' . $num_quest . ') ' . $title_quest . '</div>'
            . '<div class="answer_question">';
        while (list($id_answer, $answer) = sql_fetch_row($re_answer)) {

            // wrapping checkbox: mod by Andrea Fiadone - 10/03/2016
            $content .= '<div class="answer-item"><div class="input-wrapper input-wrapper-checkbox">'
                . '<input type="checkbox" id="quest_' . $id_quest . '_' . $id_answer . '" '
                . 'name="quest[' . $id_quest . '][' . $id_answer . ']" value="1"'
                . (($find_prev && isset($answer_do[$id_answer])) ? ' checked="checked"' : '')
                . ($find_prev && $freeze ? ' disabled="disabled"' : '') . ' /> '
                . '<i data-lucide="check" aria-hidden="true"></i>'
                . '</div>'
                . '<label class="text_answer" for="quest_' . $id_quest . '_' . $id_answer . '">' . $answer . '</label><br /></div>';
        }
        $content .= '</div>'
            . '</div>';

        return $content;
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

        $re_answer = sql_query("
		SELECT idAnswer, is_correct, score_correct, score_incorrect
		FROM %lms_testquestanswer
		WHERE idQuest = '" . (int) $this->id . "'");
        while (list($id_answer, $is_correct, $score_corr, $score_incorr) = sql_fetch_row($re_answer)) {
            if (isset($source['quest'][$this->id][$id_answer])) {
                //answer checked by the user
                $track_query = '
				INSERT INTO ' . $GLOBALS['prefix_lms'] . "_testtrack_answer ( idTrack, idQuest, idAnswer, score_assigned, more_info, user_answer, number_time )
				VALUES (
					'" . (int) $trackTest->idTrack . "',
					'" . (int) $this->id . "',
					'" . (int) $id_answer . "',
					'" . ($is_correct ? $score_corr : -$score_incorr) . "',
					'',
					1,
					'" . (int) ($trackTest->getNumberOfAttempt() + 1) . "')";
                $result = $result && sql_query($track_query);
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
                $result = $result && sql_query($track_query);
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
                $result = $result && sql_query($track_query);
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
        if (!$this->deleteAnswer($id_track,$numberTime)) {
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
     *               string	'quest' 	=> the quest,
     *               double	'score'		=> score obtained from this question,
     *               string	'comment'	=> relative comment to the quest )
     *
     * @author Fabio Pirovano (fabio@docebo.com)
     */
    public function displayUserResult($id_track, $num_quest, $show_solution, $number_time = null)
    {
        $lang = Tangerine365Language::createInstance('test');

        $quest = '';
        $comment = '';
        $com_is_correct = '';

        // extraction of the question
        list($id_quest, $title_quest) = sql_fetch_row(sql_query('
		SELECT idQuest, title_quest
		FROM ' . $GLOBALS['prefix_lms'] . "_testquest
		WHERE idQuest = '" . $this->id . "'"));

        // selection of the right answers to the question
        $query_answer = '
		SELECT idAnswer, is_correct, answer, comment
		FROM ' . $GLOBALS['prefix_lms'] . "_testquestanswer
		WHERE idQuest = '" . (int) $this->id . "'
		ORDER BY idAnswer";
        $re_answer = sql_query($query_answer);

        // the user_answer = NULL is for backward compatibility
        $recover_answer = '
		SELECT idAnswer
		FROM %lms_testtrack_answer
		WHERE idQuest = ' . (int) $this->id . ' AND
			idTrack = ' . (int) $id_track . ' AND ( user_answer = 1 OR user_answer = NULL ) ';
        if ($number_time != null) {
            $recover_answer .= ' AND number_time = ' . $number_time;
        } else {
            $recover_answer .= ' AND number_time = ( SELECT MAX(number_time) FROM learning_testtrack_answer WHERE idQuest = ' . (int) $this->id . ' AND idTrack = ' . (int) $id_track . ' )';
        }

        //**  recorver status test ** #11961 - Errata visualizzazione risposte corrette nei test
        $sql = 'SELECT status from %lms_commontrack where idUser=' . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . ' AND idTrack=' . $id_track;
        list($status_test) = sql_fetch_row(sql_query($sql));

        $re_answer_do = sql_query($recover_answer);
        while (list($id_a) = sql_fetch_row($re_answer_do)) {
            $answer_do[$id_a] = 1;
        }

        $quest =
            '<div class="play_question">'
            . '<div class="title_question">' . $num_quest . ') ' . $title_quest . '</div>'
            . '<div class="answer_question">';
        while (list($id_answer, $is_correct, $answer, $comm) = sql_fetch_row($re_answer)) {
            if (isset($answer_do[$id_answer])) {
                $quest .= '<img src="' . getPathImage() . 'standard/dot_sel.png" title="' . $lang->def('_TEST_ANSWER_CHECK') . '" '
                        . 'alt="' . $lang->def('_TEST_ANSWER_CHECK') . '" />&nbsp;'
                    . $answer . '&nbsp;';
                if ($is_correct) {
                    $quest .= '<span class="test_answer_correct">' . $lang->def('_TEST_CORRECT') . '</span>';
                    $comment .= '<br />' . $comm . '<br />';
                } else {
                    $quest .= '<span class="test_answer_incorrect">' . $lang->def('_TEST_INCORRECT') . '</span>';
                    $comment .= '<br />' . $answer . ' <span class="text_bold">' . $lang->def('_TEST_NOT_MC_THECORRECT') . ' : </span>'
                            . $comm . '<br />';
                }
                $quest .= '<br />';
            } else {
                //if($is_correct && $show_solution) {
                if (($status_test == 'passed' && $show_solution == 2 && $is_correct) || ($show_solution == 1 && $is_correct)) {
                    $com_is_correct .= '<span class="text_bold">' . $lang->def('_TEST_NOT_THECORRECT') . ' : </span>' . $answer . '<br />';
                }
                $quest .= '<img src="' . getPathImage() . 'standard/dot_uns.png" title="' . $lang->def('_TEST_ANSWER_NOTCHECK') . '" '
                    . 'alt="' . $lang->def('_TEST_ANSWER_NOTCHECK') . '" />&nbsp;'
                    . $answer . '<br />';
            }
        }
        $quest .= '</div>'
            . '</div>';

        return ['quest' => $quest,
                        'score' => $this->userScore($id_track, $number_time),
                        'comment' => $com_is_correct . $comment, ];
    }

    public function userScore($id_track, $number_time = null)
    {
        $score = 0;
        $query = 'SELECT SUM(score_assigned)
		FROM ' . $GLOBALS['prefix_lms'] . "_testtrack_answer
		WHERE idQuest = '" . (int) $this->id . "'
		AND idTrack = '" . (int) $id_track . "'";
        if ($number_time != null) {
            $query .= ' AND number_time = ' . $number_time;
        }
        $query .= ' GROUP BY number_time ORDER BY number_time DESC LIMIT 1';
        $re_answer = sql_query($query);
        if (!sql_num_rows($re_answer)) {
            return $score;
        }
        while (list($score_assigned) = sql_fetch_row($re_answer)) {
            $score = round($score + $score_assigned, 2);
        }



        return $score;
    }

    public function userZeroScore($id_track, $number_time = null)
    {
        $res = 0;
        $score = 0;
        $query = 'SELECT COUNT(tta.idAnswer)
		FROM %lms_testtrack_answer AS tta
		INNER JOIN ' . $GLOBALS['prefix_lms'] . "_testquestanswer tqa ON tqa.idAnswer = tta.idAnswer
		WHERE tta.idQuest = '" . (int) $this->id . "'
		AND tta.idTrack = '" . (int) $id_track . "'
		AND tqa.is_correct = 0";
        if ($number_time != null) {
            $query .= ' AND tta.number_time = ' . $number_time;
        }
        $query .= ' GROUP BY tta.number_time ORDER BY tta.number_time DESC LIMIT 1';

        $re_answer = sql_query($query);
        if (!sql_num_rows($re_answer)) {
            return $res;
        }
        while (list($score_assigned) = sql_fetch_row($re_answer)) {
            $res = round($score + $score_assigned, 2);
        }

        return $res;
    }
}
