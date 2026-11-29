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

class Upload_Question extends Question
{
    /**
     * function getQuestionType().
     *
     * Return the type of the question
     *
     * @return string the type of the question
     */
    public function getQuestionType()
    {
        return 'upload';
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
            $title_quest = sanitizeData($_REQUEST['title_quest']);

            if (!sql_query('
			INSERT INTO ' . $GLOBALS['prefix_lms'] . "_testquest
			( idTest, idCategory, type_quest, title_quest, difficult, time_assigned, sequence, page ) VALUES
			( 	'" . $idTest . "',
				'" . $idCategory . "',
				'" . $type_quest . "',
				'" . $title_quest . "',
				'" . $difficult . "',
				'" . $time_assigned . "',
				'" . $sequence . "',
				'" . $page . "' ) ")) {
                errorCommunication($lang->def('_OPERATION_FAILURE')
                    . getBackUi('index.php?modname=question&amp;op=create&amp;type_quest='
                    . $this->getQuestionType() . '&amp;idTest=' . $idTest . '&amp;back_test=' . $url_encode, $lang->def('_BACK')));
            }
            list($id_quest) = sql_fetch_row(sql_query('SELECT LAST_INSERT_ID()'));

            $max_score = (float) $this->_checkScore($_REQUEST['max_score']);
            
            if (!sql_query('
			INSERT INTO ' . $GLOBALS['prefix_lms'] . "_testquestanswer
			( idQuest, score_correct, is_correct ) VALUES
			( 	'" . (int)$id_quest . "',
				'" . $max_score . "',
				'1') ")) {
                errorCommunication($lang->def('_OPERATION_FAILURE')
                    . getBackUi('index.php?modname=question&amp;op=create&amp;type_quest='
                    . $this->getQuestionType() . '&amp;idTest=' . $idTest . '&amp;back_test=' . $url_encode, $lang->def('_BACK')));
            }

            $this->auditQuestion('Test Question Creation', 'Question added to test', 'learning_object.question_created', $id_quest, $idTest);
            if (isset($_REQUEST['save_and_add_another'])) {
                Util::jump_to('index.php?modname=question&op=create&type_quest=' . $this->getQuestionType() . '&idTest=' . $idTest . '&back_test=' . $url_encode);
            } else {
                Util::jump_to('' . $back_test);
            }
        }

        Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/addons/tiny_mce/forma.js?v=' . filemtime(_base_ . '/addons/tiny_mce/forma.js'), true, true);
        Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/modules/question/question_form.js', true, true);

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
            'title_quest' => isset($_POST['title_quest']) ? stripslashes($_POST['title_quest']) : '',
            'categories' => $categories,
            'idCategory' => isset($_REQUEST['idCategory']) ? (int)$_REQUEST['idCategory'] : 0,
            'difficult' => isset($_REQUEST['difficult']) ? (int)$_REQUEST['difficult'] : 3,
            'shuffle' => 0,
            'time_assigned' => $display_time,
            'sequence' => isset($_REQUEST['sequence']) ? (int)$_REQUEST['sequence'] : (int)$this->_getNextSequence($idTest),
            'max_score' => isset($_REQUEST['max_score']) ? $_REQUEST['max_score'] : '1.0',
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

    public function edit($back_test)
    {
        $lang = Tangerine365Language::createInstance('test');

        require_once _base_ . '/lib/lib.form.php';
        $url_encode = htmlentities(urlencode($back_test));

        if (isset($_REQUEST['add_question']) || isset($_REQUEST['save_and_add_another'])) {
            $idCategory = sanitizeInt($_REQUEST['idCategory']);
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
            $sequence = isset($_REQUEST['sequence']) ? (int)$_REQUEST['sequence'] : 1;
            $title_quest = sanitizeData($_REQUEST['title_quest']);
            $max_score = (float) $this->_checkScore($_REQUEST['max_score']);
            $idQuest = sanitizeInt($this->id);

            if (!sql_query('
			UPDATE ' . $GLOBALS['prefix_lms'] . "_testquest
			SET idCategory = '" . $idCategory . "',
				title_quest = '" . $title_quest . "',
				difficult = '" . $difficult . "',
				time_assigned = '" . $time_assigned . "',
				sequence = '" . $sequence . "'
			WHERE idQuest = '" . $idQuest . "'")) {
                $GLOBALS['page']->add(getErrorUi($lang->def('_ERR_INS_QUEST')
                    . getBackUi('index.php?modname=question&amp;op=edit&amp;type_quest='
                    . $this->getQuestionType() . '&amp;idQuest=' . $idQuest . '&amp;back_test=' . $url_encode, $lang->def('_BACK'))), 'content');
            }

            if (!sql_query('
			UPDATE ' . $GLOBALS['prefix_lms'] . "_testquestanswer
			SET score_correct = '" . $max_score . "'
			WHERE idQuest = '" . $idQuest . "'")) {
                $GLOBALS['page']->add(getErrorUi($lang->def('_ERR_INS_QUEST')
                    . getBackUi('index.php?modname=question&amp;op=edit&amp;type_quest='
                    . $this->getQuestionType() . '&amp;idQuest=' . $this->id . '&amp;back_test=' . $url_encode, $lang->def('_BACK'))), 'content');
            }

            $this->auditQuestion('Test Question Update', 'Question updated', 'learning_object.question_updated', $this->id);
            if (isset($_REQUEST['save_and_add_another'])) {
                list($idTest) = sql_fetch_row(sql_query('SELECT idTest FROM ' . $GLOBALS['prefix_lms'] . "_testquest WHERE idQuest = '" . (int)$this->id . "'"));
                Util::jump_to('index.php?modname=question&op=create&type_quest=' . $this->getQuestionType() . '&idTest=' . (int)$idTest . '&back_test=' . $url_encode);
            } else {
                Util::jump_to('' . $back_test);
            }
        }

        Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/addons/tiny_mce/forma.js?v=' . filemtime(_base_ . '/addons/tiny_mce/forma.js'), true, true);
        Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/modules/question/question_form.js', true, true);

        require_once _lms_ . '/lib/lib.questcategory.php';
        $categories = Questcategory::getCategory();
        $all_types = Question::getAllTypes();

        require_once _adm_ . '/lib/lib.customfield.php';
        $fman = new CustomFieldList();
        $fman->setFieldArea('LO_TEST');
        $fields_mask = $fman->playFields($this->id);

        list($title_quest, $cat_sel, $diff_sel, $sel_time, $sel_sequence, $idTest) = sql_fetch_row(sql_query('
            SELECT title_quest, idCategory, difficult, time_assigned, sequence, idTest
            FROM ' . $GLOBALS['prefix_lms'] . "_testquest
            WHERE idQuest = '" . (int)$this->id . "'"));

        list($max_score) = sql_fetch_row(sql_query('
            SELECT score_correct
            FROM ' . $GLOBALS['prefix_lms'] . "_testquestanswer
            WHERE idQuest = '" . (int)$this->id . "'"));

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
            'max_score' => isset($_REQUEST['max_score']) ? $_REQUEST['max_score'] : $max_score,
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
        require_once _base_ . '/lib/lib.upload.php';

        // delete track
        $re_path = sql_query('
		SELECT more_info
		FROM ' . $GLOBALS['prefix_lms'] . "_testtrack_answer
		WHERE idQuest = '" . $this->id . "'");

        sl_open_fileoperations();
        while (list($file_path) = sql_fetch_row($re_path)) {
            $path = '/appLms/' . Tangerine365\lib\Get::sett('pathtest');
            sl_unlink($path . $file_path);
        }
        sl_close_fileoperations();

        if (!sql_query('
		DELETE FROM ' . $GLOBALS['prefix_lms'] . "_testtrack_answer
		WHERE idQuest = '" . $this->id . "'")) {
            return false;
        }

        // delete question
        if (!sql_query('
		DELETE FROM ' . $GLOBALS['prefix_lms'] . "_testquestanswer
		WHERE idQuest = '" . $this->id . "'")) {
            return false;
        }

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
        return parent::copy($new_id_test, $back_test);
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

        list($id_quest, $title_quest) = sql_fetch_row(sql_query('
		SELECT idQuest, title_quest
		FROM ' . $GLOBALS['prefix_lms'] . "_testquest
		WHERE idQuest = '" . $this->id . "'"));

        if ($this->userDoAnswer($id_track)) {
            $find_prev = true;
        } else {
            $find_prev = false;
        }

        $acceptedTypes = explode(',', Tangerine365\lib\Get::sett('file_upload_whitelist'));
        $index = 0;
        foreach ($acceptedTypes as $acceptedType) {
            $acceptedTypes[$index] = '.' . $acceptedType;
            ++$index;
        }

        return '<div class="play_question">'
            . '<div>' . $lang->def('_QUEST_' . strtoupper($this->getQuestionType())) . '</div>'
            . '<div class="title_question">'
            . '<label for="quest_' . $id_quest . '">' . $num_quest . ') ' . stripslashes($title_quest) . '</label>'
            . '</div>'
            . '<div class="answer_question">&nbsp;'
            . '<input type="file" accept="' . implode(',', $acceptedTypes) . '" id="quest_' . $id_quest . '" name="quest[' . $id_quest . ']" '
            . ($find_prev && $freeze ? ' disabled="disabled"' : '') . '/>'
            . '</div>'
            . '</div>';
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
        require_once _base_ . '/lib/lib.upload.php';

        if ($this->userDoAnswer($trackTest->idTrack) && !$trackTest->getTestObj()->isRetainAnswersHistory()) {
            if ($can_overwrite) {
                return $this->updateAnswer($trackTest->idTrack, $source);
            } else {
                return false;
            }
        } elseif ($trackTest->getTestObj()->isRetainAnswersHistory() && $this->testQuestAnswerExists($trackTest)) {
            $this->deleteAnswer($trackTest->idTrack, ($trackTest->getNumberOfAttempt() + 1));
        }

        $savefile = '';
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $idCourse = $session->get('idCourse');

        //save file--------------------------------------------------------
        if (isset($_FILES['quest']['name'][$this->id]) && ($_FILES['quest']['name'][$this->id] != '')) {
            $path = '/appLms/' . Tangerine365\lib\Get::sett('pathtest');

            $savefile = $idCourse . '_' . $this->id . '_' . mt_rand(0, 100) . time() . '_' . sanitize_filename($_FILES['quest']['name'][$this->id]);
            if (!file_exists(_files_ . $path . $savefile)) {
                sl_open_fileoperations();
                if (!sl_upload($_FILES['quest']['tmp_name'][$this->id], $path . $savefile)) {
                    $savefile = Lang::t('_QUEST_ERR_IN_UPLOAD');
                }
                sl_close_fileoperations();
            } else {
                $savefile = Lang::t('_QUEST_ERR_IN_UPLOAD');
            }
        }
        //answer checked by the user
        $track_query = '
		INSERT INTO ' . $GLOBALS['prefix_lms'] . "_testtrack_answer ( idTrack, idQuest, idAnswer, score_assigned, more_info, user_answer, number_time )
		VALUES (
			'" . (int) $trackTest->idTrack . "',
			'" . (int) $this->id . "',
			'0',
			'0',
			'" . sanitizeData($savefile) . "',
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
    public function updateAnswer($id_track, &$source, $numberTime = null)
    {
        // if a file is send
        if ($_FILES['quest']['name'][$this->id] != '') {
            if (!$this->deleteAnswer($id_track)) {
                return false;
            } else {
                return $this->storeAnswer($id_track, $source, false);
            }
        } else {
            return true;
        }
    }

    /**
     * delete the old answer.
     *
     * @param int $id_track the relative id_track
     *
     * @return bool true if success false otherwise
     *
     * @author Fabio Pirovano (fabio@docebo.com)
     */
    public function deleteAnswer($id_track, $numberTime = '')
    {
        require_once _base_ . '/lib/lib.upload.php';

        list($file_path) = sql_fetch_row(sql_query('
		SELECT more_info
		FROM ' . $GLOBALS['prefix_lms'] . "_testtrack_answer
		WHERE idTrack = '" . (int) $id_track . "' AND
			idQuest = '" . $this->id . "'"));
        $path = '/appLms/' . Tangerine365\lib\Get::sett('pathtest');
        sl_open_fileoperations();
        sl_unlink($path . $file_path);
        sl_close_fileoperations();

        return parent::deleteAnswer($id_track, $numberTime);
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
        return 'manual';
    }

    /**
     * display the question with the result of a user.
     *
     * @param int $id_track    the test relative to this question
     * @param int $num_quest   the quest sequqnce number
     * @param int $number_time the quest attempt number
     *
     * @return array return an array with xhtml code in this way
     *               string	'quest' 			=> the quest,
     *               double	'score'				=> score obtained from this question,
     *               string	'comment'			=> relative comment to the quest
     *               bool	'manual_assigned'	=> if the score is alredy assigned manually, this is true
     *
     * @author Fabio Pirovano (fabio@docebo.com)
     */
    public function displayUserResult($id_track, $num_quest, $show_solution, $number_time = null)
    {
        $lang = Tangerine365Language::createInstance('test');

        $quest = '';
        $comment = '';

        list($id_quest, $title_quest) = sql_fetch_row(sql_query('
		SELECT idQuest, title_quest
		FROM ' . $GLOBALS['prefix_lms'] . "_testquest
		WHERE idQuest = '" . $this->id . "'"));

        $path = '/appLms/' . Tangerine365\lib\Get::sett('pathtest');

        //recover previous information
        $recover_answer = '
		SELECT more_info, manual_assigned
		FROM ' . $GLOBALS['prefix_lms'] . "_testtrack_answer
		WHERE idQuest = '" . (int) $this->id . "' AND
			idTrack = '" . (int) $id_track . "'";
        if ($number_time != null) {
            $recover_answer .= ' AND number_time = ' . $number_time;
        }

        list($answer_do, $manual_assigned) = sql_fetch_row(sql_query($recover_answer));

        $quest = '<div class="play_question">'
            . '<div class="title_question">' . $num_quest . ') ' . $title_quest . '</div>'
            . '<div class="answer_question">'
            . ($answer_do != ''
                ? ' <a href="index.php?modname=question&amp;op=quest_download&amp;type_quest=' . $this->getQuestionType()
                        . '&amp;id_quest=' . $this->id . '&amp;id_track=' . $id_track . '">'
                    . $lang->def('_DOWNLOAD') . '</a>'
                : $lang->def('_TEST_FILE_NOT_ATTACH'))
            . '</div>'
            . '</div>';

        return ['quest' => $quest,
                        'score' => $this->userScore($id_track, $number_time),
                        'comment' => '',
                        'manual_assigned' => ($manual_assigned ? true : false), ];
    }

    public function download($id_track)
    {
        require_once _base_ . '/lib/lib.download.php';

        $path = '/appLms/' . Tangerine365\lib\Get::sett('pathtest');

        //recover previous information
        $recover_answer = '
		SELECT more_info
		FROM ' . $GLOBALS['prefix_lms'] . "_testtrack_answer
		WHERE idQuest = '" . (int) $this->id . "' AND
			idTrack = '" . (int) $id_track . "'";
        list($filename) = sql_fetch_row(sql_query($recover_answer));

        if (!$filename) {
            $GLOBALS['page']->add(getErrorUi('Sorry, such file does not exist!' . $filename), 'content');

            return;
        }
        //recognize mime type
        $extens = array_pop(explode('.', $filename));
        sendFile($path, $filename, $extens);
    }
}
