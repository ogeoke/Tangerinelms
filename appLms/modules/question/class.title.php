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

class Title_Question extends Question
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
        return 'title';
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
            $sequence = isset($_REQUEST['sequence']) ? sanitizeInt($_REQUEST['sequence']) : sanitizeInt($this->_getNextSequence($idTest));
            $page = sanitizeInt($this->_getPageNumber($idTest));

            if (!sql_query('
			INSERT INTO ' . $GLOBALS['prefix_lms'] . "_testquest
			( idTest, type_quest, title_quest, sequence, page, difficult ) VALUES
			( 	'" . $idTest . "',
				'" . $this->getQuestionType() . "',
				'" . sanitizeData($_REQUEST['title_quest']) . "',
				'" . $sequence . "',
				'" . $page . "',
				'0' ) ")) {
                errorCommunication($lang->def('_OPERATION_FAILURE')
                    . getBackUi('index.php?modname=question&amp;op=create&amp;type_quest='
                    . $this->getQuestionType() . '&amp;idTest=' . $idTest . '&amp;back_test=' . $url_encode, $lang->def('_BACK')));
            }

            $this->auditQuestion('Test Question Creation', 'Question added to test', 'learning_object.question_created', sql_insert_id(), $idTest);
            if (isset($_REQUEST['save_and_add_another'])) {
                Util::jump_to('index.php?modname=question&op=create&type_quest=' . $this->getQuestionType() . '&idTest=' . $idTest . '&back_test=' . $url_encode);
            } else {
                Util::jump_to('' . $back_test);
            }
        }

        Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/modules/question/question_form.js', true, true);
        $all_types = Question::getAllTypes();

        $template_data = [
            'form_action' => 'index.php?modname=question&op=create',
            'authentic_request' => Util::getSignature(),
            'type_quest' => $this->getQuestionType(),
            'idTest' => $idTest,
            'idQuest' => 0,
            'is_edit' => false,
            'url_encode' => $url_encode,
            'title_quest' => isset($_REQUEST['title_quest']) ? stripslashes($_REQUEST['title_quest']) : '',
            'sequence' => isset($_REQUEST['sequence']) ? (int)$_REQUEST['sequence'] : (int)$this->_getNextSequence($idTest),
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
    }

    public function edit($back_test)
    {
        $lang = Tangerine365Language::createInstance('test');

        require_once _base_ . '/lib/lib.form.php';
        $url_encode = htmlentities(urlencode($back_test));

        if (isset($_REQUEST['add_question'])) {
            $sequence = isset($_REQUEST['sequence']) ? sanitizeInt($_REQUEST['sequence']) : 0;
            if (!sql_query('
			UPDATE ' . $GLOBALS['prefix_lms'] . "_testquest
			SET title_quest = '" . sanitizeData($_REQUEST['title_quest']) . "',
			    sequence = '" . $sequence . "'
			WHERE idQuest = '" . $this->id . "'")) {
                errorCommunication($lang->def('_ERR_INS_QUEST')
                    . getBackUi('index.php?modname=question&amp;op=edit&amp;type_quest='
                    . $this->getQuestionType() . '&amp;idQuest=' . $this->id . '&amp;back_test=' . $url_encode, $lang->def('_BACK')));
            }
            $this->auditQuestion('Test Question Update', 'Question updated', 'learning_object.question_updated', $this->id);
            Util::jump_to('' . $back_test);
        }
        list($title_quest, $sequence) = sql_fetch_row(sql_query('
		SELECT title_quest, sequence
		FROM ' . $GLOBALS['prefix_lms'] . "_testquest
		WHERE idQuest = '" . $this->id . "'"));

        Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/modules/question/question_form.js', true, true);
        $all_types = Question::getAllTypes();

        $template_data = [
            'form_action' => 'index.php?modname=question&op=edit',
            'authentic_request' => Util::getSignature(),
            'type_quest' => $this->getQuestionType(),
            'idTest' => 0,
            'idQuest' => $this->id,
            'is_edit' => true,
            'url_encode' => $url_encode,
            'title_quest' => $title_quest,
            'sequence' => (int)$sequence,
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
    }

    public function del()
    {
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
        list($title_quest) = sql_fetch_row(sql_query('
		SELECT title_quest
		FROM ' . $GLOBALS['prefix_lms'] . "_testquest
		WHERE idQuest = '" . $this->id . "'"));

        return '<strong class="quest_title">' . $title_quest . '</strong>';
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

        return ['quest' => '<strong class="quest_title_review">' . $title_quest . '</strong>',
                        'score' => false,
                        'comment' => '', ];
    }
}
