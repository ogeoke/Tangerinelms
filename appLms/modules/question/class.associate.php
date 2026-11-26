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

class Associate_Question extends Question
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
        return 'associate';
    }

    public function create($idTest, $back_test)
    {
        $lang = Tangerine365Language::createInstance('test');

        require_once _base_ . '/lib/lib.form.php';
        $url_encode = htmlentities(urlencode($back_test));

        if (isset($_POST['add_question']) || isset($_POST['save_and_add_another'])) {
            // STEP 2 SUBMISSION (SAVE FINAL QUESTION AND PAIRS)
            $idQuest = sanitizeInt($_POST['idQuest']);

            // Insert second group (Group B)
            $id_assigned = [];
            if (isset($_POST['elem_b']) && is_array($_POST['elem_b'])) {
                foreach ($_POST['elem_b'] as $j => $val_b) {
                    $content = base64_decode($val_b);
                    if ($content != '') {
                        $ins_answer_query = '
                        INSERT INTO ' . $GLOBALS['prefix_lms'] . "_testquestanswer_associate
                        ( idQuest, answer ) VALUES
                        ( 	'" . $idQuest . "',
                            '" . sanitizeData($content) . "') ";
                        if (!sql_query($ins_answer_query)) {
                            errorCommunication($lang->def('_OPERATION_FAILURE') . getBackUi(Util::str_replace_once('&', '&amp;', $back_test), $lang->def('_BACK')));
                        }
                        list($id_a) = sql_fetch_row(sql_query('SELECT LAST_INSERT_ID()'));
                        $id_assigned[$j] = $id_a;
                    }
                }
            }

            // Insert first group (Group A)
            if (isset($_POST['elem_a']) && is_array($_POST['elem_a'])) {
                foreach ($_POST['elem_a'] as $i => $val_a) {
                    $elemAsso       = isset($_POST['associate_b'][$i]) ? (int)$_POST['associate_b'][$i] : 0;
                    $isCorrect      = isset($id_assigned[$elemAsso]) ? (int)$id_assigned[$elemAsso] : 0;
                    $answerText     = sanitizeData(base64_decode($val_a));
                    $commentText    = isset($_POST['comment'][$i]) ? sanitizeData($_POST['comment'][$i]) : '';
                    $scoreCorrect   = isset($_POST['score_correct'][$i]) ? (float) $this->_checkScore($_POST['score_correct'][$i]) : '1.0';
                    $scoreIncorrect = isset($_POST['score_incorrect'][$i]) ? (float) $this->_checkScore($_POST['score_incorrect'][$i]) : '0.0';

                    $insertAnswer = "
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

                    if (!sql_query($insertAnswer)) {
                        errorCommunication(
                            $lang->def('_OPERATION_FAILURE') .
                            getBackUi(
                                Util::str_replace_once('&', '&amp;', $back_test),
                                $lang->def('_BACK')
                            )
                        );
                    }
                }
            }

            $this->auditQuestion('Test Question Creation', 'Question added to test', 'learning_object.question_created', $idQuest, $idTest);
            if (isset($_POST['save_and_add_another'])) {
                Util::jump_to('index.php?modname=question&op=create&type_quest=' . $this->getQuestionType() . '&idTest=' . (int)$idTest . '&back_test=' . $url_encode);
            } else {
                Util::jump_to('' . $back_test);
            }
        } elseif (isset($_POST['do_association'])) {
            // STEP 1 SUBMISSION: Insert testquest record and proceed to Step 2
            $idTest        = (int) $idTest;
            $idCategory    = isset($_POST['idCategory']) ? (int) $_POST['idCategory'] : 0;
            $typeQuest     = sanitizeData($this->getQuestionType());
            $titleQuest    = sanitizeData($_POST['title_quest']);
            $difficult     = isset($_POST['difficult']) ? (int) $_POST['difficult'] : 3;
            $raw_time      = isset($_POST['time_assigned']) ? trim($_POST['time_assigned']) : '0';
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
            $sequence      = isset($_POST['sequence']) ? (int)$_POST['sequence'] : (int) $this->_getNextSequence($idTest);
            $page          = (int) $this->_getPageNumber($idTest);
            $shuffle       = isset($_POST['shuffle']) ? 1 : 0;

            $ins_query = "
                INSERT INTO {$GLOBALS['prefix_lms']}_testquest
                (idTest, idCategory, type_quest, title_quest, difficult, time_assigned, sequence, page, shuffle)
                VALUES (
                    {$idTest},
                    {$idCategory},
                    '{$typeQuest}',
                    '{$titleQuest}',
                    {$difficult},
                    {$time_assigned},
                    {$sequence},
                    {$page},
                    {$shuffle}
                )
            ";

            if (!sql_query($ins_query)) {
                errorCommunication($lang->def('_OPERATION_FAILURE')
                    . getBackUi('index.php?modname=question&amp;op=create&amp;type_quest='
                        . $this->getQuestionType() . '&amp;idTest=' . $idTest . '&amp;back_test=' . $url_encode, $lang->def('_BACK')));
            }
            list($idQuest) = sql_fetch_row(sql_query('SELECT LAST_INSERT_ID()'));
            if (!$idQuest) {
                errorCommunication($lang->def('_OPERATION_FAILURE') . getBackUi(Util::str_replace_once('&', '&amp;', $back_test), $lang->def('_BACK')));
            }

            // Build Group A and Group B for Step 2
            $step2_elem_a = [];
            $step2_elem_b = [];
            $idx_a = 0;
            if (isset($_POST['elem_a']) && is_array($_POST['elem_a'])) {
                foreach ($_POST['elem_a'] as $k => $val_a) {
                    $val_a = trim($val_a);
                    if ($val_a !== '') {
                        $step2_elem_a[] = [
                            'text' => stripslashes($val_a),
                            'encoded' => base64_encode($val_a),
                            'id' => 0,
                            'matched_b' => $idx_a,
                            'score_correct' => '1.0',
                            'score_incorrect' => '0.0',
                            'comment' => '',
                        ];
                        $idx_a++;
                    }
                }
            }
            if (isset($_POST['elem_b']) && is_array($_POST['elem_b'])) {
                foreach ($_POST['elem_b'] as $k => $val_b) {
                    $val_b = trim($val_b);
                    if ($val_b !== '') {
                        $step2_elem_b[] = [
                            'text' => stripslashes($val_b),
                            'encoded' => base64_encode($val_b),
                            'id' => 0,
                        ];
                    }
                }
            }

            Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/modules/question/question_form.js', true, true);
            $all_types = Question::getAllTypes();

            $template_data = [
                'form_action' => 'index.php?modname=question&op=create',
                'authentic_request' => Util::getSignature(),
                'type_quest' => $this->getQuestionType(),
                'idTest' => $idTest,
                'idQuest' => (int)$idQuest,
                'is_edit' => false,
                'is_associate_step2' => true,
                'url_encode' => $url_encode,
                'title_quest' => stripslashes($_POST['title_quest']),
                'num_answer' => count($step2_elem_a),
                'step2_elem_a' => $step2_elem_a,
                'step2_elem_b' => $step2_elem_b,
                'all_types' => $all_types,
                'categories' => [],
                'custom_fields' => '',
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
        } else {
            // STEP 1 INITIAL FORM
            Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/addons/tiny_mce/forma.js?v=' . filemtime(_base_ . '/addons/tiny_mce/forma.js'), true, true);
            Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/modules/question/question_form.js', true, true);

            require_once _lms_ . '/lib/lib.questcategory.php';
            $categories = Questcategory::getCategory();
            $all_types = Question::getAllTypes();

            require_once _adm_ . '/lib/lib.customfield.php';
            $fman = new CustomFieldList();
            $fman->setFieldArea('LO_TEST');
            $fields_mask = $fman->playFields(0);

            $pairs = [
                ['elem_a' => '', 'elem_b' => '', 'elem_a_id' => 0, 'elem_b_id' => 0],
                ['elem_a' => '', 'elem_b' => '', 'elem_a_id' => 0, 'elem_b_id' => 0],
            ];

            $template_data = [
                'form_action' => 'index.php?modname=question&op=create',
                'authentic_request' => Util::getSignature(),
                'type_quest' => $this->getQuestionType(),
                'idTest' => $idTest,
                'idQuest' => 0,
                'is_edit' => false,
                'is_associate_step2' => false,
                'url_encode' => $url_encode,
                'title_quest' => isset($_POST['title_quest']) ? stripslashes($_POST['title_quest']) : '',
                'categories' => $categories,
                'idCategory' => isset($_REQUEST['idCategory']) ? (int)$_REQUEST['idCategory'] : 0,
                'difficult' => isset($_REQUEST['difficult']) ? (int)$_REQUEST['difficult'] : 3,
                'shuffle' => isset($_REQUEST['shuffle']) ? 1 : 0,
                'time_assigned' => '00:00:00',
                'sequence' => isset($_REQUEST['sequence']) ? (int)$_REQUEST['sequence'] : (int)$this->_getNextSequence($idTest),
                'pairs' => $pairs,
                'num_answer' => count($pairs),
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
    }

    public function edit($back_test)
    {
        $lang = Tangerine365Language::createInstance('test');

        require_once _base_ . '/lib/lib.form.php';
        $url_encode = htmlentities(urlencode($back_test));

        if (isset($_POST['add_question']) || isset($_POST['save_and_add_another'])) {
            // STEP 2 SUBMISSION (UPDATE QUESTION PAIRS AND ANSWERS)
            $existent_associate = [];
            $re_answer_asso = sql_query('
			SELECT idAnswer
			FROM ' . $GLOBALS['prefix_lms'] . "_testquestanswer_associate
			WHERE idQuest = '" . (int) $this->id . "'");
            while (list($id_aa) = sql_fetch_row($re_answer_asso)) {
                $existent_associate[$id_aa] = 1;
            }

            $id_assigned = [];
            if (isset($_POST['elem_b']) && is_array($_POST['elem_b'])) {
                foreach ($_POST['elem_b'] as $j => $val_b) {
                    $content = base64_decode($val_b);
                    if ($content != '') {
                        if (isset($_POST['elem_b_id'][$j]) && ($_POST['elem_b_id'][$j] != 0)) {
                            // update
                            $id_old_a = (int)$_POST['elem_b_id'][$j];
                            if (isset($existent_associate[$id_old_a])) {
                                unset($existent_associate[$id_old_a]);
                            }

                            $upd_ans_query = '
                            UPDATE ' . $GLOBALS['prefix_lms'] . "_testquestanswer_associate
                            SET answer = '" . sanitizeData($content) . "'
                            WHERE idAnswer = '" . $id_old_a . "'";
                            if (!sql_query($upd_ans_query)) {
                                errorCommunication($lang->def('_OPERATION_FAILURE') . getBackUi(Util::str_replace_once('&', '&amp;', $back_test), $lang->def('_BACK')));
                            }
                            $id_assigned[$j] = $id_old_a;
                        } else {
                            // insert new
                            $ins_answer_query = '
                            INSERT INTO ' . $GLOBALS['prefix_lms'] . "_testquestanswer_associate
                            ( idQuest, answer ) VALUES
                            ( 	'" . (int) $this->id . "',
                                '" . sanitizeData($content) . "' ) ";
                            if (!sql_query($ins_answer_query)) {
                                errorCommunication($lang->def('_OPERATION_FAILURE') . getBackUi(Util::str_replace_once('&', '&amp;', $back_test), $lang->def('_BACK')));
                            }
                            $lastInsertId = sql_fetch_row(sql_query('SELECT LAST_INSERT_ID()'));
                            $id_assigned[$j] = $lastInsertId[0];
                        }
                    }
                }
            }

            foreach ($existent_associate as $id_aa => $v) {
                // delete removed associate answers
                $del_answer_query = '
				DELETE FROM ' . $GLOBALS['prefix_lms'] . "_testquestanswer_associate
				WHERE idQuest = '" . (int) $this->id . "' AND idAnswer = '" . (int) $id_aa . "'";
                if (!sql_query($del_answer_query)) {
                    errorCommunication($lang->def('_OPERATION_FAILURE') . getBackUi(Util::str_replace_once('&', '&amp;', $back_test), $lang->def('_BACK')));
                }
            }

            // first group (elem_a)
            $existent_answer = [];
            $re_answer = sql_query('
			SELECT idAnswer
			FROM ' . $GLOBALS['prefix_lms'] . "_testquestanswer
			WHERE idQuest = '" . (int) $this->id . "'");
            while (list($id_a) = sql_fetch_row($re_answer)) {
                $existent_answer[$id_a] = 1;
            }

            if (isset($_POST['elem_a']) && is_array($_POST['elem_a'])) {
                foreach ($_POST['elem_a'] as $i => $val_a) {
                    $content = base64_decode($val_a);
                    $elem_asso = isset($_POST['associate_b'][$i]) ? (int)$_POST['associate_b'][$i] : 0;
                    $comment = isset($_POST['comment'][$i]) ? sanitizeData($_POST['comment'][$i]) : '';
                    $score_correct = isset($_POST['score_correct'][$i]) ? (float) $this->_checkScore($_POST['score_correct'][$i]) : '1.0';
                    $score_incorrect = isset($_POST['score_incorrect'][$i]) ? (float) $this->_checkScore($_POST['score_incorrect'][$i]) : '0.0';
                    $matched_b_id = isset($id_assigned[$elem_asso]) ? (int)$id_assigned[$elem_asso] : 0;

                    if ($content != '') {
                        if (isset($_POST['elem_a_id'][$i]) && ($_POST['elem_a_id'][$i] != 0)) {
                            // update
                            $idAnswer = (int)$_POST['elem_a_id'][$i];
                            if (isset($existent_answer[$idAnswer])) {
                                unset($existent_answer[$idAnswer]);
                            }

                            $upd_ans_query = '
                            UPDATE ' . $GLOBALS['prefix_lms'] . "_testquestanswer
                            SET is_correct = '" . $matched_b_id . "',
                                answer = '" . sanitizeData($content) . "',
                                comment = '" . $comment . "',
                                score_correct = '" . $score_correct . "',
                                score_incorrect = '" . $score_incorrect . "'
                            WHERE idAnswer = '" . $idAnswer . "'";
                            if (!sql_query($upd_ans_query)) {
                                errorCommunication($lang->def('_OPERATION_FAILURE') . getBackUi(Util::str_replace_once('&', '&amp;', $back_test), $lang->def('_BACK')));
                            }
                        } else {
                            // insert new
                            $ins_answer_query = '
                            INSERT INTO ' . $GLOBALS['prefix_lms'] . "_testquestanswer
                            ( idQuest, is_correct, answer, comment, score_correct, score_incorrect ) VALUES
                            ( 	'" . (int)$this->id . "',
                                '" . $matched_b_id . "',
                                '" . sanitizeData($content) . "',
                                '" . $comment . "',
                                '" . $score_correct . "',
                                '" . $score_incorrect . "') ";
                            if (!sql_query($ins_answer_query)) {
                                errorCommunication($lang->def('_OPERATION_FAILURE') . getBackUi(Util::str_replace_once('&', '&amp;', $back_test), $lang->def('_BACK')));
                            }
                        }
                    }
                }
            }

            foreach ($existent_answer as $idA => $v) {
                // delete removed answers
                $del_answer_query = '
				DELETE FROM ' . $GLOBALS['prefix_lms'] . "_testquestanswer
				WHERE idQuest = '" . (int) $this->id . "' AND idAnswer = '" . (int) $idA . "'";
                if (!sql_query($del_answer_query)) {
                    errorCommunication($lang->def('_OPERATION_FAILURE') . getBackUi(Util::str_replace_once('&', '&amp;', $back_test), $lang->def('_BACK')));
                }
            }

            $this->auditQuestion('Test Question Update', 'Question updated', 'learning_object.question_updated', $this->id);
            if (isset($_POST['save_and_add_another'])) {
                list($idTest) = sql_fetch_row(sql_query('SELECT idTest FROM ' . $GLOBALS['prefix_lms'] . "_testquest WHERE idQuest = '" . (int)$this->id . "'"));
                Util::jump_to('index.php?modname=question&op=create&type_quest=' . $this->getQuestionType() . '&idTest=' . (int)$idTest . '&back_test=' . $url_encode);
            } else {
                Util::jump_to('' . $back_test);
            }
        } elseif (isset($_POST['do_association'])) {
            // STEP 1 SUBMISSION IN EDIT MODE: Update question and proceed to Step 2
            $title_quest = sanitizeData($_POST['title_quest']);
            $difficulty = isset($_POST['difficult']) ? (int)$_POST['difficult'] : 3;
            $raw_time = isset($_POST['time_assigned']) ? trim($_POST['time_assigned']) : '0';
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
            $shuffle = (isset($_POST['shuffle']) ? 1 : 0);
            $idCategory = isset($_POST['idCategory']) ? (int)$_POST['idCategory'] : 0;
            $id = (int)$this->id;
            $sequence = isset($_POST['sequence']) ? (int)$_POST['sequence'] : 0;

            $ins_query = '
			UPDATE ' . $GLOBALS['prefix_lms'] . "_testquest
			SET idCategory = '" . $idCategory . "',
				type_quest = '" . $this->getQuestionType() . "',
				title_quest = '" . $title_quest . "',
				difficult = '" . $difficulty . "',
				time_assigned = '" . $time_assigned . "',
				sequence = '" . $sequence . "',
				shuffle = '" . $shuffle . "'
			WHERE idQuest = '" . $id . "'";
            if (!sql_query($ins_query)) {
                errorCommunication($lang->def('_OPERATION_FAILURE')
                    . getBackUi('index.php?modname=question&amp;op=edit&amp;type_quest='
                        . $this->getQuestionType() . '&amp;idQuest=' . $this->id . '&amp;back_test=' . $url_encode, $lang->def('_BACK')));
            }

            // Load existing answers to pre-fill Step 2
            $existing_answers_map = [];
            $re_a = sql_query('SELECT idAnswer, is_correct, comment, score_correct, score_incorrect FROM ' . $GLOBALS['prefix_lms'] . "_testquestanswer WHERE idQuest = '" . (int)$this->id . "'");
            while ($row = sql_fetch_assoc($re_a)) {
                $existing_answers_map[$row['idAnswer']] = $row;
            }

            $step2_elem_a = [];
            $step2_elem_b = [];

            if (isset($_POST['elem_b']) && is_array($_POST['elem_b'])) {
                foreach ($_POST['elem_b'] as $j => $val_b) {
                    $val_b = trim($val_b);
                    if ($val_b !== '') {
                        $b_id = isset($_POST['elem_b_id'][$j]) ? (int)$_POST['elem_b_id'][$j] : 0;
                        $step2_elem_b[] = [
                            'text' => stripslashes($val_b),
                            'encoded' => base64_encode($val_b),
                            'id' => $b_id,
                        ];
                    }
                }
            }

            if (isset($_POST['elem_a']) && is_array($_POST['elem_a'])) {
                foreach ($_POST['elem_a'] as $i => $val_a) {
                    $val_a = trim($val_a);
                    if ($val_a !== '') {
                        $a_id = isset($_POST['elem_a_id'][$i]) ? (int)$_POST['elem_a_id'][$i] : 0;
                        $existing = isset($existing_answers_map[$a_id]) ? $existing_answers_map[$a_id] : null;

                        // Find matched index in step2_elem_b based on is_correct (which stores elem_b_id)
                        $matched_b = $i; // default
                        if ($existing && $existing['is_correct']) {
                            foreach ($step2_elem_b as $b_idx => $b_item) {
                                if ($b_item['id'] && (int)$b_item['id'] === (int)$existing['is_correct']) {
                                    $matched_b = $b_idx;
                                    break;
                                }
                            }
                        }

                        $step2_elem_a[] = [
                            'text' => stripslashes($val_a),
                            'encoded' => base64_encode($val_a),
                            'id' => $a_id,
                            'matched_b' => $matched_b,
                            'score_correct' => $existing ? $existing['score_correct'] : '1.0',
                            'score_incorrect' => $existing ? $existing['score_incorrect'] : '0.0',
                            'comment' => $existing ? $existing['comment'] : '',
                        ];
                    }
                }
            }

            Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/modules/question/question_form.js', true, true);
            $all_types = Question::getAllTypes();

            list($idTest) = sql_fetch_row(sql_query('SELECT idTest FROM ' . $GLOBALS['prefix_lms'] . "_testquest WHERE idQuest = '" . (int)$this->id . "'"));

            $template_data = [
                'form_action' => 'index.php?modname=question&op=edit',
                'authentic_request' => Util::getSignature(),
                'type_quest' => $this->getQuestionType(),
                'idTest' => (int)$idTest,
                'idQuest' => (int)$this->id,
                'is_edit' => true,
                'is_associate_step2' => true,
                'url_encode' => $url_encode,
                'title_quest' => stripslashes($_POST['title_quest']),
                'num_answer' => count($step2_elem_a),
                'step2_elem_a' => $step2_elem_a,
                'step2_elem_b' => $step2_elem_b,
                'all_types' => $all_types,
                'categories' => [],
                'custom_fields' => '',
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
        } else {
            // STEP 1 INITIAL FORM IN EDIT MODE
            require_once _lms_ . '/lib/lib.questcategory.php';
            $categories = Questcategory::getCategory();
            $all_types = Question::getAllTypes();

            require_once _adm_ . '/lib/lib.customfield.php';
            $fman = new CustomFieldList();
            $fman->setFieldArea('LO_TEST');
            $fields_mask = $fman->playFields($this->id);

            list($sel_cat, $quest, $sel_diff, $sel_time, $sel_seq, $shuffle, $idTest) = sql_fetch_row(sql_query('
				SELECT idCategory, title_quest, difficult, time_assigned, sequence, shuffle, idTest
				FROM ' . $GLOBALS['prefix_lms'] . "_testquest
				WHERE idQuest = '" . (int) $this->id . "'"));

            $group_a = [];
            $re_answer = sql_query('
				SELECT idAnswer, answer
				FROM ' . $GLOBALS['prefix_lms'] . "_testquestanswer
				WHERE idQuest = '" . (int) $this->id . "'
				ORDER BY idAnswer");
            while ($row = sql_fetch_assoc($re_answer)) {
                $group_a[] = $row;
            }

            $group_b = [];
            $re_answer_2 = sql_query('
				SELECT idAnswer, answer
				FROM ' . $GLOBALS['prefix_lms'] . "_testquestanswer_associate
				WHERE idQuest = '" . (int) $this->id . "'
				ORDER BY idAnswer");
            while ($row = sql_fetch_assoc($re_answer_2)) {
                $group_b[] = $row;
            }

            $pairs_count = max(count($group_a), count($group_b), 2);
            $pairs = [];
            for ($i = 0; $i < $pairs_count; $i++) {
                $pairs[] = [
                    'elem_a' => isset($group_a[$i]['answer']) ? $group_a[$i]['answer'] : '',
                    'elem_a_id' => isset($group_a[$i]['idAnswer']) ? (int)$group_a[$i]['idAnswer'] : 0,
                    'elem_b' => isset($group_b[$i]['answer']) ? $group_b[$i]['answer'] : '',
                    'elem_b_id' => isset($group_b[$i]['idAnswer']) ? (int)$group_b[$i]['idAnswer'] : 0,
                ];
            }

            $display_time = '00:00:00';
            if (!empty($sel_time)) {
                if (is_numeric($sel_time)) {
                    $s = (int)$sel_time;
                    $display_time = sprintf('%02d:%02d:%02d', floor($s / 3600), floor(($s % 3600) / 60), $s % 60);
                } else {
                    $display_time = $sel_time;
                }
            }

            Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/addons/tiny_mce/forma.js?v=' . filemtime(_base_ . '/addons/tiny_mce/forma.js'), true, true);
            Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/modules/question/question_form.js', true, true);

            $template_data = [
                'form_action' => 'index.php?modname=question&op=edit',
                'authentic_request' => Util::getSignature(),
                'type_quest' => $this->getQuestionType(),
                'idTest' => (int)$idTest,
                'idQuest' => (int)$this->id,
                'is_edit' => true,
                'is_associate_step2' => false,
                'url_encode' => $url_encode,
                'title_quest' => isset($_POST['title_quest']) ? stripslashes($_POST['title_quest']) : $quest,
                'categories' => $categories,
                'idCategory' => isset($_REQUEST['idCategory']) ? (int)$_REQUEST['idCategory'] : (int)$sel_cat,
                'difficult' => isset($_REQUEST['difficult']) ? (int)$_REQUEST['difficult'] : (int)$sel_diff,
                'shuffle' => $shuffle,
                'time_assigned' => $display_time,
                'sequence' => isset($_REQUEST['sequence']) ? (int)$_REQUEST['sequence'] : (int)$sel_seq,
                'pairs' => $pairs,
                'num_answer' => count($pairs),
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
		DELETE FROM ' . $GLOBALS['prefix_lms'] . "_testquestanswer_associate
		WHERE idQuest = '" . $this->id . "'")) {
            return false;
        }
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
			'" . (int) $shuffle . "') ";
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
		SELECT idAnswer, answer
		FROM ' . $GLOBALS['prefix_lms'] . "_testquestanswer_associate
		WHERE idQuest = '" . (int) $this->id . "'
		ORDER BY idAnswer");
        $new_correct = [];
        while (list($idAnswer, $answer) = sql_fetch_row($re_answer)) {
            //insert answer
            $ins_answer_query = '
			INSERT INTO ' . $GLOBALS['prefix_lms'] . "_testquestanswer_associate
			( idQuest, answer ) VALUES
			( 	'" . (int) $new_id_quest . "',
				'" . sql_escape_string($answer) . "' ) ";
            if (!sql_query($ins_answer_query)) {
                return false;
            }

            list($new_correct[$idAnswer]) = sql_fetch_row(sql_query('SELECT LAST_INSERT_ID()'));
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
				'" . (int) $new_correct[$is_correct] . "',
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

        $re_associate = sql_query('
		SELECT idAnswer, answer
		FROM ' . $GLOBALS['prefix_lms'] . "_testquestanswer_associate
		WHERE idQuest = '" . (int) $this->id . "'
		ORDER BY idAnswer");

        $answer_do = [];
        $find_prev = false;
        if ($id_track != 0) {
            //recover previous information
            $recover_answer = '
			SELECT idAnswer, more_info
			FROM ' . $GLOBALS['prefix_lms'] . "_testtrack_answer
			WHERE idQuest = '" . (int) $this->id . "' AND
				idTrack = '" . (int) $id_track . "' AND number_time =  " . $number_time;
            $re_answer_do = sql_query($recover_answer);
            if (sql_num_rows($re_answer_do)) {
                //find previous answer
                $find_prev = true;
                while (list($id_a, $id_sel) = sql_fetch_row($re_answer_do)) {
                    $answer_do[$id_a] = $id_sel;
                }
            }
        }

        $option_associate = [];
        $option_associate[0]['prefix'] = '<option value="0"';
        $option_associate[0]['suffix'] = '>' . $lang->def('_NO_ANSWER') . '</option>';
        while (list($id_aa, $answer_associate) = sql_fetch_row($re_associate)) {
            $option_associate[$id_aa]['prefix'] = '<option value="' . $id_aa . '"';
            $option_associate[$id_aa]['suffix'] = '>' . $answer_associate . '</option>';
        }

        $content = '<div class="play_question">'
            . '<div>' . $lang->def('_QUEST_' . strtoupper($this->getQuestionType())) . '</div>'
            . '<div class="title_question">' . $num_quest . ') ' . $title_quest . '</div>'
            . '<div class="answer_question">';
        while (list($id_answer, $answer) = sql_fetch_row($re_answer)) {
            $content .= '<div class="form_line_l">'
                . '<label  for="quest_' . $id_quest . '_' . $id_answer . '">' . $answer . '</label>'
                . '&nbsp;<select class="test_as_select" id="quest_' . $id_quest . '_' . $id_answer . '" '
                . 'name="quest[' . $id_quest . '][' . $id_answer . ']"'
                . ($find_prev && $freeze ? ' disabled="disabled"' : '') . '>';
            foreach ($option_associate as $id_aa => $text) {
                $content .= $text['prefix']
                    . (($find_prev && $answer_do[$id_answer] == $id_aa) ? ' selected="selected"' : '')
                    . $text['suffix'];
            }
            $content .= '</select></div>';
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

        $re_answer = sql_query('
		SELECT idAnswer, is_correct, score_correct, score_incorrect
		FROM ' . $GLOBALS['prefix_lms'] . "_testquestanswer
		WHERE idQuest = '" . (int) $this->id . "'");
        while (list($id_answer, $is_correct, $score_corr, $score_incorr) = sql_fetch_row($re_answer)) {
            if (isset($source['quest'][$this->id][$id_answer])) {
                //answer checked by the user
                $track_query = '
				INSERT INTO ' . $GLOBALS['prefix_lms'] . "_testtrack_answer ( idTrack, idQuest, idAnswer, score_assigned, more_info, number_time )
				VALUES (
					'" . (int) $trackTest->idTrack . "',
					'" . (int) $this->id . "',
					'" . (int) $id_answer . "',
					'" . ($source['quest'][$this->id][$id_answer] == $is_correct ? $score_corr : -$score_incorr) . "',
					'" . (int) $source['quest'][$this->id][$id_answer] . "',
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
     * set the maximum score for the question.
     *
     * @param float $score the score that you want to set
     *
     * @return float return the effective point that will be assigned to the question
     *
     * @author Fabio Pirovano (fabio@docebo.com)
     */
    public function getRealMaxScore($score)
    {
        list($num_correct) = sql_fetch_row(sql_query('
		SELECT COUNT(*)
		FROM ' . $GLOBALS['prefix_lms'] . "_testquestanswer
		WHERE idQuest = '" . (int) $this->id . "'"));

        if (!$num_correct) {
            $score_assigned = 0;
        } else {
            $score_assigned = round($score / $num_correct, 3);
        }

        return round($score_assigned * $num_correct, 2);
    }

    /**
     * set the maximum score for the question.
     *
     * @param float $score the score assigned to the question
     * @param float $try   if true the function return the effective point that will be assigned
     *
     * @return float contain the new maximum score for the question, can be different from the param $score
     *               because can be round
     *
     * @author Fabio Pirovano (fabio@docebo.com)
     */
    public function setMaxScore($score, $try = false)
    {
        list($num_correct) = sql_fetch_row(sql_query('
		SELECT COUNT(*)
		FROM ' . $GLOBALS['prefix_lms'] . "_testquestanswer
		WHERE idQuest = '" . (int) $this->id . "'"));

        if (!$num_correct) {
            $score_assigned = 0;
        } else {
            $score_assigned = round($score / $num_correct, 3);
        }

        if ($try) {
            return round($score_assigned * $num_correct, 2);
        }

        $re_assign = sql_query('
		UPDATE ' . $GLOBALS['prefix_lms'] . "_testquestanswer
		SET score_correct = '" . $score_assigned . "'
		WHERE idQuest = '" . (int) $this->id . "'");
        if (!$re_assign) {
            return 0;
        } else {
            return round($score_assigned * $num_correct, 2);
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
        $lang = Tangerine365Language::createInstance('test');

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

        $re_associate = sql_query('
		SELECT idAnswer, answer
		FROM ' . $GLOBALS['prefix_lms'] . "_testquestanswer_associate
		WHERE idQuest = '" . (int) $this->id . "'
		ORDER BY idAnswer");

        //recover previous information
        $recover_answer = '
		SELECT idAnswer, more_info
		FROM ' . $GLOBALS['prefix_lms'] . "_testtrack_answer
		WHERE idQuest = '" . (int) $this->id . "' AND
			idTrack = '" . (int) $id_track . "'";
        if ($number_time != null) {
            $recover_answer .= ' AND number_time = ' . $number_time;
        }

        $re_answer_do = sql_query($recover_answer);
        if (sql_num_rows($re_answer_do)) {
            while (list($id_a, $id_sel) = sql_fetch_row($re_answer_do)) {
                $answer_do[$id_a] = $id_sel;
            }
        }

        $option_associate = [];
        $option_associate[0] = $lang->def('_NO_ANSWER');
        while (list($id_aa, $answer_associate) = sql_fetch_row($re_associate)) {
            $option_associate[$id_aa] = $answer_associate;
        }

        $quest = '<div class="play_question">'
            . '<div class="title_question">' . $num_quest . ') ' . $title_quest . '</div>'
            . '<div class="answer_question">';
        while (list($id_answer, $answer, $is_correct, $comm) = sql_fetch_row($re_answer)) {
            $comm_corret = '';
            $answer_comment = '';

            $quest .= '<div>'
                . '<div class="associate_colum_float">' . $answer . '</div>'
                . '<div class="associate_colum_float">';
            foreach ($option_associate as $id_aa => $text) {
                if (isset($answer_do[$id_answer]) && $answer_do[$id_answer] == $id_aa) {
                    if ($is_correct == $id_aa) {
                        $quest .= $text . '&nbsp;<span class="test_answer_correct">' . $lang->def('_TEST_CORRECT') . '</span>';
                    } else {
                        $quest .= $text . '&nbsp;<span class="test_answer_incorrect">' . $lang->def('_TEST_INCORRECT') . '</span>';
                        $answer_comment = $comm;
                    }
                } elseif ($id_aa == $is_correct && $show_solution) {
                    $comm_corret = $answer . '&nbsp;<span class="text_bold">' . $lang->def('_TEST_NOT_AS_THECORRECT') . ' : </span>' . $text;
                }
            }
            if ($comm_corret != '') {
                $comment .= '<br />' . $comm_corret . ($answer_comment != '' ? '<br />' : '') . $answer_comment . '<br />';
            }
            $quest .= '</div></div><div class="nofloat"></div>';
        }
        $quest .= '</div>'
            . '</div>';

        return ['quest' => $quest,
            'score' => $this->userScore($id_track, $number_time),
            'comment' => $comment, ];
    }

    public function importFromRaw($raw_quest, $id_test = false)
    {
        if ($id_test === false) {
            $id_test = 0;
        }

        $quest_text = sql_encodeStringForDB($raw_quest->quest_text);
        //insert question
        $ins_query = '
		INSERT INTO ' . $GLOBALS['prefix_lms'] . "_testquest
		( idQuest, idTest, idCategory, type_quest, title_quest, difficult, time_assigned, sequence, page ) VALUES
		( 	NULL,
			'" . (int) $id_test . "',
			'" . (int) $raw_quest->id_category . "',
			'" . $this->getQuestionType() . "',
            $quest_text,
			'" . (int) $raw_quest->difficult . "',
			'" . $raw_quest->time_assigned . "',
			'1',
			'1' ) ";
        if (!sql_query($ins_query)) {
            return false;
        }

        //find id of auto_increment colum
        list($new_id_quest) = sql_fetch_row(sql_query('SELECT LAST_INSERT_ID()'));
        if (!$new_id_quest) {
            return false;
        }

        if (!is_array($raw_quest->answers)) {
            return $new_id_quest;
        }

        //retriving new answer
        reset($raw_quest->extra_info);
        foreach ($raw_quest->extra_info as $k => $raw_answer) {
            $quest_text2 = sql_encodeStringForDB($raw_quest->quest_text);
            //insert answer
            $ins_answer_query = '
			INSERT INTO ' . $GLOBALS['prefix_lms'] . "_testquestanswer_associate
			( idQuest, answer ) VALUES
			( 	'" . (int) $new_id_quest . "',
				$quest_text2 ) ";
            if (!sql_query($ins_answer_query)) {
                return false;
            }
            list($new_correct[$k]) = sql_fetch_row(sql_query('SELECT LAST_INSERT_ID()'));
        }

        reset($raw_quest->answers);
        foreach ($raw_quest->answers as $k => $raw_answer) {
            $answer_text = sql_encodeStringForDB($raw_answer->text);
            $comment = sql_encodeStringForDB($raw_answer->comment);
            //insert answer
            $ins_answer_query = '
			INSERT INTO ' . $GLOBALS['prefix_lms'] . "_testquestanswer
			( idQuest, is_correct, answer, comment, score_correct, score_incorrect ) VALUES
			( 	'" . (int) $new_id_quest . "',
				'" . (int) $new_correct[$k] . "',
				$answer_text,
				$comment,
				'" . $this->_checkScore($raw_answer->score_correct) . "',
				'" . $this->_checkScore($raw_answer->score_penalty) . "') ";
            if (!sql_query($ins_answer_query)) {
                return false;
            }
        }

        return $new_id_quest;
    }

    public function exportToRaw($id_test = false)
    {
        //retriving question information
        list($idCategory, $type_quest, $title_quest, $difficult, $time_assigned) = sql_fetch_row(sql_query('
		SELECT idCategory, type_quest, title_quest, difficult, time_assigned
		FROM ' . $GLOBALS['prefix_lms'] . "_testquest
		WHERE idQuest = '" . (int) $this->id . "'"));

        //insert the question copy
        $oQuest = new QuestionRaw();
        $oQuest->id = $this->id;
        $oQuest->qtype = $this->getQuestionType();

        $oQuest->id_category = $this->getCategoryName($idCategory);
        $oQuest->quest_text = $title_quest;
        $oQuest->difficult = $difficult;
        $oQuest->time_assigned = $time_assigned;

        $oQuest->answers = [];
        $oQuest->extra_info = [];

        //retriving new answer
        $i = 0;
        $corres = [];
        $re_answer = sql_query('
		SELECT idAnswer, is_correct, answer, comment, score_correct, score_incorrect
		FROM ' . $GLOBALS['prefix_lms'] . "_testquestanswer
		WHERE idQuest = '" . (int) $this->id . "'
		ORDER BY idAnswer");
        while (list($idAnswer, $is_correct, $answer, $comment, $score_c, $score_inc) = sql_fetch_row($re_answer)) {
            $oAnswer = new AnswerRaw();
            $oAnswer->id_answer = $idAnswer;
            $oAnswer->is_correct = $is_correct;
            $oAnswer->text = $answer;
            $oAnswer->comment = $comment;
            $oAnswer->score_correct = $score_c;
            $oAnswer->score_penalty = $score_inc;

            $oQuest->answers[$i] = $oAnswer;
            $corres[$is_correct] = $i;
            ++$i;
        }

        //retriving new answer
        $re_answer = sql_query('
		SELECT idAnswer, answer
		FROM ' . $GLOBALS['prefix_lms'] . "_testquestanswer_associate
		WHERE idQuest = '" . (int) $this->id . "'
		ORDER BY idAnswer");

        $oQuest->extra_info = [];
        while (list($idAnswer, $answer) = sql_fetch_row($re_answer)) {
            $oAnswer = new AnswerRaw();
            $oAnswer->text = $answer;

            $oQuest->extra_info[$corres[$idAnswer]] = $oAnswer;
        }

        return $oQuest;
    }

    public function userScore($id_track, $number_time = null)
    {
        $score = 0;
        $query = 'SELECT score_assigned
		FROM ' . $GLOBALS['prefix_lms'] . "_testtrack_answer
		WHERE idQuest = '" . (int) $this->id . "'
		AND idTrack = '" . (int) $id_track . "'";
        if ($number_time != null) {
            $query .= ' AND number_time = ' . $number_time;
        }
        $query .= ' ORDER BY number_time DESC';
        $re_answer = sql_query($query);
        if (!sql_num_rows($re_answer)) {
            return $score;
        }
        while (list($score_assigned) = sql_fetch_row($re_answer)) {
            $score = round($score + $score_assigned, 2);
        }

        return $score;
    }
}
