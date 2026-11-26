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

class TextEntry_Question extends Question
{
    public function getQuestionType()
    {
        return 'text_entry';
    }

    /**
     * function create().
     *
     * @param $back_url	the url where the function retutn at the end of the operation
     *
     * @return nothing
     */
    public function create($idTest, $back_test)
    {
        $lang = Tangerine365Language::createInstance('test');

        require_once _base_ . '/lib/lib.form.php';
        $url_encode = htmlentities(urlencode($back_test));

        if (isset($_REQUEST['add_question']) || isset($_REQUEST['save_and_add_another'])) {
            //insert question
            if (substr_count($_REQUEST['title_quest'], '[answer]') != 1) {
                errorCommunication($lang->def('_OPERATION_FAILURE')
                    . getBackUi('index.php?modname=question&amp;op=create&amp;type_quest='
                    . $this->getQuestionType() . '&amp;idTest=' . $idTest . '&amp;back_test=' . $url_encode, $lang->def('_BACK')));
            }
            $idTest = sanitizeInt($idTest);
            $idCategory = sanitizeInt($_REQUEST['idCategory']);
            $type_quest = $this->getQuestionType();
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
            $sequence = isset($_REQUEST['sequence']) ? sanitizeInt($_REQUEST['sequence']) : sanitizeInt($this->_getNextSequence($idTest));
            $page = sanitizeInt($this->_getPageNumber($idTest));

            $ins_query = '
			INSERT INTO ' . $GLOBALS['prefix_lms'] . "_testquest
			( idTest, idCategory, type_quest, title_quest, difficult, time_assigned, sequence, page ) VALUES
			( 	'" . $idTest . "',
				'" . $idCategory . "',
				'" . $type_quest . "',
				'" . sanitizeData($_REQUEST['title_quest']) . "',
				'" . $difficult . "',
				'" . $time_assigned . "',
				'" . $sequence . "',
				'" . $page . "' ) ";
            if (!sql_query($ins_query)) {
                errorCommunication($lang->def('_OPERATION_FAILURE')
                    . getBackUi('index.php?modname=question&amp;op=create&amp;type_quest='
                    . $this->getQuestionType() . '&amp;idTest=' . $idTest . '&amp;back_test=' . $url_encode, $lang->def('_BACK')));
            }

            //find id of auto_increment colum
            list($idQuest) = sql_fetch_row(sql_query('SELECT LAST_INSERT_ID()'));
            if (!$idQuest) {
                errorCommunication($lang->def('_OPERATION_FAILURE')
                    . getBackUi(Util::str_replace_once('&', '&amp;', $back_test), $lang->def('_BACK')));
            }

            //insert answer
            $answer = strtolower(sanitizeData($_REQUEST['answer']));
            $comment = sanitizeData($_REQUEST['comment']);
            $score_correct = (float) $this->_checkScore($_REQUEST['score_correct']);
            $score_incorrect = (float) $this->_checkScore($_REQUEST['score_incorrect']);

            $ins_answer_query = '
			INSERT INTO ' . $GLOBALS['prefix_lms'] . "_testquestanswer
			( idQuest, is_correct, answer, comment, score_correct, score_incorrect ) VALUES
			( 	'" . $idQuest . "',
				'1',
				'" . $answer . "',
				'" . $comment . "',
				'" . $score_correct . "',
				'" . $score_incorrect . "' ) ";
            if (!sql_query($ins_answer_query)) {
                errorCommunication($lang->def('_OPERATION_FAILURE')
                    . getBackUi(Util::str_replace_once('&', '&amp;', $back_test), $lang->def('_BACK')));
            }

            $this->auditQuestion('Test Question Creation', 'Question added to test', 'learning_object.question_created', $idQuest, $idTest);
            if (isset($_REQUEST['save_and_add_another'])) {
                Util::jump_to('index.php?modname=question&op=create&type_quest=' . $this->getQuestionType() . '&idTest=' . $idTest . '&back_test=' . $url_encode);
            } else {
                Util::jump_to($back_test);
            }
        }

        Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/addons/tiny_mce/forma.js?v=' . filemtime(_base_ . '/addons/tiny_mce/forma.js'), true, true);
        Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/modules/question/question_form.js', true, true);

        //category form
        require_once _lms_ . '/lib/lib.questcategory.php';
        $categories = Questcategory::getCategory();
        $all_types = Question::getAllTypes();

        require_once _adm_ . '/lib/lib.customfield.php';
        $fman = new CustomFieldList();
        $fman->setFieldArea('LO_TEST');
        $fields_mask = $fman->playFields(0);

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
            'idTest' => $idTest,
            'idQuest' => 0,
            'is_edit' => false,
            'url_encode' => $url_encode,
            'title_quest' => isset($_POST['title_quest']) ? stripslashes($_POST['title_quest']) : '[answer]',
            'categories' => $categories,
            'idCategory' => isset($_REQUEST['idCategory']) ? (int)$_REQUEST['idCategory'] : 0,
            'difficult' => isset($_REQUEST['difficult']) ? (int)$_REQUEST['difficult'] : 3,
            'shuffle' => 0,
            'time_assigned' => $display_time,
            'sequence' => isset($_REQUEST['sequence']) ? (int)$_REQUEST['sequence'] : (int)$this->_getNextSequence($idTest),
            'answer' => isset($_REQUEST['answer']) ? $_REQUEST['answer'] : '',
            'score_correct' => isset($_REQUEST['score_correct']) ? $_REQUEST['score_correct'] : '0.0',
            'score_incorrect' => isset($_REQUEST['score_incorrect']) ? $_REQUEST['score_incorrect'] : '0.0',
            'comment' => isset($_REQUEST['comment']) ? $_REQUEST['comment'] : '',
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
     * function edit().
     *
     * @param $back_url	the url where the function retutn at the end of the operation
     *
     * @return nothing
     */
    public function edit($back_test)
    {
        $lang = Tangerine365Language::createInstance('test');

        require_once _base_ . '/lib/lib.form.php';
        $url_encode = htmlentities(urlencode($back_test));

        if (isset($_REQUEST['add_question']) || isset($_REQUEST['save_and_add_another'])) {

            // validation stays outside SQL
            if (substr_count($_REQUEST['title_quest'], '[answer]') != 1) {
                errorCommunication(
                    $lang->def('_OPERATION_FAILURE') .
                    getBackUi(
                        'index.php?modname=question&amp;op=create&amp;type_quest=' .
                        $this->getQuestionType() . '&amp;idQuest=' . $this->id . '&amp;back_test=' . $url_encode,
                        $lang->def('_BACK')
                    )
                );
            }

            $idQuest      = (int) $this->id;
            $idCategory   = (int) $_REQUEST['idCategory'];
            $typeQuest    = sanitizeData($this->getQuestionType());
            $titleQuest   = sanitizeData($_REQUEST['title_quest']);
            $difficult    = (int) $_REQUEST['difficult'];
            $raw_time     = isset($_REQUEST['time_assigned']) ? trim($_REQUEST['time_assigned']) : '0';
            $timeAssigned = 0;
            if (strpos($raw_time, ':') !== false) {
                $tparts = explode(':', $raw_time);
                if (count($tparts) === 3) {
                    $timeAssigned = ((int)$tparts[0] * 3600) + ((int)$tparts[1] * 60) + (int)$tparts[2];
                } elseif (count($tparts) === 2) {
                    $timeAssigned = ((int)$tparts[0] * 60) + (int)$tparts[1];
                }
            } else {
                $timeAssigned = (int)$raw_time;
            }
            $sequence     = isset($_REQUEST['sequence']) ? (int)$_REQUEST['sequence'] : 1;

            $updateQuest = "
                UPDATE {$GLOBALS['prefix_lms']}_testquest
                SET
                    idCategory = {$idCategory},
                    type_quest = '{$typeQuest}',
                    title_quest = '{$titleQuest}',
                    difficult = {$difficult},
                    time_assigned = {$timeAssigned},
                    sequence = {$sequence}
                WHERE idQuest = {$idQuest}
            ";

            if (!sql_query($updateQuest)) {
                errorCommunication(
                    $lang->def('_TEST_ERR_MOD_QUEST') .
                    getBackUi(
                        'index.php?modname=question&amp;op=edit&amp;type_quest=' .
                        $typeQuest . '&amp;idQuest=' . $idQuest . '&amp;back_test=' . $url_encode,
                        $lang->def('_BACK')
                    )
                );
            }

            // answer update
            $answerText     = strtolower(sanitizeData($_REQUEST['answer']));
            $commentText    = sanitizeData($_REQUEST['comment']);
            $scoreCorrect   = (float) $this->_checkScore($_REQUEST['score_correct']);
            $scoreIncorrect = (float) $this->_checkScore($_REQUEST['score_incorrect']);

            $updateAnswer = "
                UPDATE {$GLOBALS['prefix_lms']}_testquestanswer
                SET
                    answer = '{$answerText}',
                    comment = '{$commentText}',
                    score_correct = '{$scoreCorrect}',
                    score_incorrect = '{$scoreIncorrect}'
                WHERE idQuest = {$idQuest}
            ";

            if (!sql_query($updateAnswer)) {
                errorCommunication(
                    $lang->def('_OPERATION_FAILURE') .
                    getBackUi(
                        Util::str_replace_once('&', '&amp;', $back_test),
                        $lang->def('_BACK')
                    )
                );
            }

            $this->auditQuestion('Test Question Update', 'Question updated', 'learning_object.question_updated', $this->id);
            if (isset($_REQUEST['save_and_add_another'])) {
                list($idTest) = sql_fetch_row(sql_query('SELECT idTest FROM ' . $GLOBALS['prefix_lms'] . "_testquest WHERE idQuest = '" . (int)$this->id . "'"));
                Util::jump_to('index.php?modname=question&op=create&type_quest=' . $this->getQuestionType() . '&idTest=' . (int)$idTest . '&back_test=' . $url_encode);
            } else {
                Util::jump_to($back_test);
            }
        }

        Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/addons/tiny_mce/forma.js?v=' . filemtime(_base_ . '/addons/tiny_mce/forma.js'), true, true);
        Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/modules/question/question_form.js', true, true);

        //finding categories
        require_once _lms_ . '/lib/lib.questcategory.php';
        $categories = Questcategory::getCategory();
        $all_types = Question::getAllTypes();

        require_once _adm_ . '/lib/lib.customfield.php';
        $fman = new CustomFieldList();
        $fman->setFieldArea('LO_TEST');
        $fields_mask = $fman->playFields($this->id);

        //load data
        list($cat_sel, $title_quest, $diff_sel, $sel_time, $sel_sequence, $idTest) = sql_fetch_row(sql_query('
            SELECT idCategory, title_quest, difficult, time_assigned, sequence, idTest
            FROM ' . $GLOBALS['prefix_lms'] . "_testquest
            WHERE idQuest = '" . (int) $this->id . "'"));
        list($answer, $comment, $score_correct, $score_incorrect) = sql_fetch_row(sql_query('
            SELECT answer, comment, score_correct, score_incorrect
            FROM ' . $GLOBALS['prefix_lms'] . "_testquestanswer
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

        $template_data = [
            'form_action' => 'index.php?modname=question&op=edit',
            'authentic_request' => Util::getSignature(),
            'type_quest' => $this->getQuestionType(),
            'idTest' => $idTest,
            'idQuest' => (int)$this->id,
            'is_edit' => true,
            'url_encode' => $url_encode,
            'title_quest' => isset($_POST['title_quest']) ? stripslashes($_POST['title_quest']) : $title_quest,
            'categories' => $categories,
            'idCategory' => isset($_REQUEST['idCategory']) ? (int)$_REQUEST['idCategory'] : (int)$cat_sel,
            'difficult' => isset($_REQUEST['difficult']) ? (int)$_REQUEST['difficult'] : (int)$diff_sel,
            'shuffle' => 0,
            'time_assigned' => $display_time,
            'sequence' => isset($_REQUEST['sequence']) ? (int)$_REQUEST['sequence'] : (int)$sel_sequence,
            'answer' => isset($_REQUEST['answer']) ? $_REQUEST['answer'] : $answer,
            'score_correct' => isset($_REQUEST['score_correct']) ? $_REQUEST['score_correct'] : $score_correct,
            'score_incorrect' => isset($_REQUEST['score_incorrect']) ? $_REQUEST['score_incorrect'] : $score_incorrect,
            'comment' => isset($_REQUEST['comment']) ? $_REQUEST['comment'] : $comment,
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
        list($sel_cat, $quest, $sel_diff, $time_ass, $sequence, $page) = sql_fetch_row(sql_query('
		SELECT idCategory, title_quest, difficult, time_assigned, sequence, page
		FROM ' . $GLOBALS['prefix_lms'] . "_testquest
		WHERE idQuest = '" . (int) $this->id . "'"));
        //insert question
        $ins_query = '
		INSERT INTO ' . $GLOBALS['prefix_lms'] . "_testquest
		( idTest, idCategory, type_quest, title_quest, difficult, time_assigned, sequence, page ) VALUES
		( 	'" . (int) $new_id_test . "',
			'" . (int) $sel_cat . "',
			'" . $this->getQuestionType() . "',
			'" . sql_escape_string($quest) . "',
			'" . (int) $sel_diff . "',
			'" . $time_ass . "',
			'" . (int) $sequence . "',
			'" . (int) $page . "' ) ";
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

        list($id_quest, $title_quest) = sql_fetch_row(sql_query('
		SELECT idQuest, title_quest
		FROM ' . $GLOBALS['prefix_lms'] . "_testquest
		WHERE idQuest = '" . $this->id . "'"));

        $re_answer = sql_query('
		SELECT idAnswer, answer
		FROM ' . $GLOBALS['prefix_lms'] . "_testquestanswer
		WHERE idQuest = '" . (int) $this->id . "'
		ORDER BY idAnswer");

        $find_prev = false;
        $id_answer_do = 0;
        if ($id_track != 0) {
            //recover previous information
            $recover_answer = '
			SELECT more_info
			FROM ' . $GLOBALS['prefix_lms'] . "_testtrack_answer
			WHERE idQuest = '" . (int) $this->id . "' AND
				idTrack = '" . (int) $id_track . "' AND number_time =  " . $number_time;
            $re_answer_do = sql_query($recover_answer);
            if (sql_num_rows($re_answer_do)) {
                //find previous answer
                $find_prev = true;
                list($answer_do) = sql_fetch_row($re_answer_do);
            }
        }

        list($id_answer, $answer) = sql_fetch_row($re_answer);
        $text = '<input class="test_te_input" type="text" id="quest_' . $id_quest . '" name="quest[' . $id_quest . ']" '
                . 'maxlength="' . strlen($answer) . '" autocomplete="off" placeholder="' . $lang->def('_QUEST_TE_ANSWERHERE') . '" '
                . 'value="' . ($find_prev ? $answer_do : '') . '"'
                . ($find_prev && $freeze ? ' disabled="disabled"' : '')
                . ' />';

        return '<div class="play_question">' . "\n"
            . '<div>' . $lang->def('_QUEST_' . strtoupper($this->getQuestionType())) . '</div>'
            . '<div class="title_question">' . $num_quest . ') ' . $lang->def('_TEST_TE_TITLE') . '</div>' . "\n"
            . '<div class="answer_question">'
            . '<label for="quest_' . $id_quest . '">' . preg_replace('/\[answer\]/', $text, $title_quest) . '</label>'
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

        if ($this->userDoAnswer($trackTest->idTrack) && !$trackTest->getTestObj()->isRetainAnswersHistory()) {
            if ($can_overwrite) {
                return $this->updateAnswer($trackTest->idTrack, $source);
            } else {
                return false;
            }
        } elseif ($trackTest->getTestObj()->isRetainAnswersHistory() && $this->testQuestAnswerExists($trackTest)) {
            $this->deleteAnswer($trackTest->idTrack, ($trackTest->getNumberOfAttempt() + 1));
        }

        $re_answer = sql_query('
		SELECT idAnswer, answer, score_correct, score_incorrect
		FROM ' . $GLOBALS['prefix_lms'] . "_testquestanswer
		WHERE idQuest = '" . (int) $this->id . "'");
        list($id_answer, $answer, $score_corr, $score_incorr) = sql_fetch_row($re_answer);

        if (strtolower($answer) == strtolower(stripslashes($source['quest'][$this->id]))) {
            $is_correct = true;
        } else {
            $is_correct = false;
        }

        $track_query = '
		INSERT INTO ' . $GLOBALS['prefix_lms'] . "_testtrack_answer ( idTrack, idQuest, idAnswer, score_assigned, more_info, user_answer, number_time )
		VALUES (
			'" . (int) $trackTest->idTrack . "',
			'" . (int) $this->id . "',
			'" . (int) $id_answer . "',
			'" . ($is_correct ? $score_corr : -$score_incorr) . "',
			'" . $source['quest'][$this->id] . "',
			1,
			'" . (int) ($trackTest->getNumberOfAttempt() + 1) . "')";

        return sql_query($track_query);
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
    public function updateAnswer($id_track, &$source,$numberTime = null)
    {
        $re_answer = sql_query('
		SELECT idAnswer, answer, score_correct, score_incorrect
		FROM ' . $GLOBALS['prefix_lms'] . "_testquestanswer
		WHERE idQuest = '" . (int) $this->id . "'");
        list($id_answer, $answer, $score_corr, $score_incorr) = sql_fetch_row($re_answer);

        if (strtolower($answer) == strtolower(stripslashes($source['quest'][$this->id]))) {
            $is_correct = true;
        } else {
            $is_correct = false;
        }

        return sql_query('
		UPDATE ' . $GLOBALS['prefix_lms'] . "_testtrack_answer
		SET score_assigned = '" . ($is_correct ? $score_corr : -$score_incorr) . "',
			more_info = '" . $source['quest'][$this->id] . "'
		WHERE idTrack = '" . (int) $id_track . "' AND
			idQuest = '" . $this->id . "'");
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

        list($id_quest, $title_quest) = sql_fetch_row(sql_query('
		SELECT idQuest, title_quest
		FROM ' . $GLOBALS['prefix_lms'] . "_testquest
		WHERE idQuest = '" . $this->id . "'"));

        $re_answer = sql_query('
		SELECT idAnswer, answer, comment
		FROM ' . $GLOBALS['prefix_lms'] . "_testquestanswer
		WHERE idQuest = '" . (int) $this->id . "'
		ORDER BY idAnswer");

        //recover previous information
        $recover_answer = '
		SELECT more_info
		FROM ' . $GLOBALS['prefix_lms'] . "_testtrack_answer
		WHERE idQuest = '" . (int) $this->id . "' AND
			idTrack = '" . (int) $id_track . "'";
        if ($number_time != null) {
            $recover_answer .= ' AND number_time = ' . $number_time;
        } else {
            $recover_answer .= ' ORDER BY number_time DESC LIMIT 1';
        }

        list($answer_do) = sql_fetch_row(sql_query($recover_answer));

        list($id_answer, $answer, $com) = sql_fetch_row($re_answer);

        $text = '<span class="text_bold">' . (trim($answer_do) != '' ? $answer_do : $lang->def('_EMPTY_ANSWER')) . '</span>';
        if (strtolower($answer_do) == strtolower($answer)) {
            $text .= ' <strong class="test_answer_correct">' . $lang->def('_TEST_CORRECT') . '</strong>';
            $comment = $com;
        } else {
            $text .= ' <strong class="test_answer_incorrect">' . $lang->def('_TEST_INCORRECT') . '</strong>';
            if ($show_solution) {
                $com_is_correct = '<strong>' . $lang->def('_TEST_ISNOT_THECORRECT') . ' : </strong>' . $answer;
            }
            $comment = $com;
        }

        $quest = '<div class="play_question">' . "\n"
            . '<div class="title_question">' . $num_quest . ') ' . $lang->def('_TEST_TE_TITLE') . '</div>' . "\n"
            . '<div class="answer_question">'
            . str_replace('[answer]', $text, $title_quest)
            . '</div>' . "\n"
            . '</div>' . "\n";

        return ['quest' => $quest,
                        'score' => $this->userScore($id_track, $number_time),
                        'comment' => ($com_is_correct != '' ? $com_is_correct . '<br />' : '') . $comment, ];
    }

    public static function getTextEntryFromIdTrackAndIdQuest($idTrak, $idQuest)
    {
        $query_track_answer = 'SELECT more_info'
            . ' FROM %lms_testtrack_answer'
            . " WHERE idTrack = '" . $idTrak . "'"
            . " AND idQuest = '" . $idQuest . "'";

        $result_track_answer = sql_query($query_track_answer);

        $result = [];
        while (list($more_info) = sql_fetch_row($result_track_answer)) {
            $result[] = $more_info;
        }

        return $result;
    }
}
