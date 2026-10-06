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

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
require_once _adm_ . '/lib/lib.sessionsave.php';
if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous()) {
    exit("You can't access");
}

// XXX: save status in session
function saveTestStatus($save_this)
{
    $save = new Session_Save();
    $save_name = $save->getName('test');

    $save->save($save_name, $save_this);

    return $save_name;
}

function loadTestStatus($save_name)
{
    $save = new Session_Save();

    return $save->load($save_name);
}

// XXX: one-time creation tokens, the same creation form can only ever create one test
define('TEST_CREATE_TOKENS', 'test_create_tokens');
define('TEST_CREATE_TOKENS_MAX', 20);

function issueTestCreateToken()
{
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $tokens = $session->get(TEST_CREATE_TOKENS, []);

    $token = bin2hex(random_bytes(16));
    $tokens[$token] = 0; // 0 = not used yet, otherwise the id of the test it created
    $tokens = array_slice($tokens, -TEST_CREATE_TOKENS_MAX, null, true);

    $session->set(TEST_CREATE_TOKENS, $tokens);
    $session->save();

    return $token;
}

// XXX: addtest
function addtest($object_test)
{
    checkPerm('view', false, 'storage');

    $lang = Tangerine365Language::createInstance('test');
    if (!is_a($object_test, 'Learning_Test')) {
        \Tangerine365\lib\Tangerine365::addError($lang->def('_OPERATION_FAILURE'));
        Util::jump_to('' . $object_test->back_url . '&amp;create_result=0');
    }

    require_once _base_ . '/lib/lib.form.php';
    $url_encode = htmlentities(urlencode($object_test->back_url));

    $GLOBALS['page']->add(getTitleArea($lang->def('_TEST_SECTION'), 'test')
        . '<div class="std_block">'
        . getBackUi(Util::str_replace_once('&', '&amp;', $object_test->back_url) . '&amp;create_result=0', $lang->def('_BACK'))
        . Form::getFormHeader($lang->def('_TEST_ADD_FORM'))
        . Form::OpenForm('addtest_form', 'index.php?modname=test&amp;op=instest')

        . Form::openElementSpace()
        . Form::getHidden('back_url', 'back_url', htmlentities(urlencode($object_test->back_url)))
        . Form::getHidden('obj_type', 'obj_type', $object_test->getObjectType())
        . Form::getHidden('create_token', 'create_token', issueTestCreateToken())
        . Form::getTextfield($lang->def('_TITLE'), 'title', 'title', '255')
        . Form::getTextarea($lang->def('_DESCRIPTION'), 'textof', 'textof')
        . Form::closeElementSpace()

        . Form::openButtonSpace()
        . Form::getButton('button_ins', 'button_ins', $lang->def('_TEST_INSERT'), 'forma-button')
        . Form::closeButtonSpace()

        . Form::closeForm()
        . '</div>'
        . '<script type="text/javascript">
        (function () {
            var form = document.getElementById("addtest_form");
            var button = document.getElementById("button_ins");
            if (!form || !button) return;
            var label = button.value;

            function reset() {
                form.removeAttribute("data-submitting");
                button.disabled = false;
                button.value = label;
                if (typeof hideLoadingModal === "function") hideLoadingModal();
            }

            // the submit event only fires once browser validation has passed
            form.addEventListener("submit", function (e) {
                if (form.hasAttribute("data-submitting")) {
                    e.preventDefault();
                    return;
                }
                form.setAttribute("data-submitting", "1");
                button.disabled = true;
                button.value = "Creating...";
                if (typeof showLoadingModal === "function") showLoadingModal("Creating Test. Please Wait...");
            });

            // page restored from the back/forward cache: allow a new attempt
            window.addEventListener("pageshow", function (e) {
                if (e.persisted) reset();
            });
        })();
        </script>', 'content');
}

// XXX: instest
function instest()
{
    checkPerm('view', false, 'storage');

    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/class.module/learning.test.php');

    $lang = Tangerine365Language::createInstance('test');

    if (trim($_REQUEST['title']) == '') {
        $_REQUEST['title'] = $lang->def('_NOTITLE');
    }

    // a creation form already processed (double submit, replayed request) must not create another test:
    // answer with the outcome of the first submission instead
    $create_token = Tangerine365\lib\Get::req('create_token', DOTY_ALPHANUM, '');
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $create_tokens = $session->get(TEST_CREATE_TOKENS, []);
    if ($create_token !== '' && !empty($create_tokens[$create_token])) {
        Util::jump_to('' . urldecode($_REQUEST['back_url']) . '&id_lo=' . (int)$create_tokens[$create_token] . '&create_result=1');
    }

    $ins_query = '
    INSERT INTO ' . $GLOBALS['prefix_lms'] . "_test
    ( author, title, description, obj_type)
        VALUES
    ( '" . (int)\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "', '" . sanitizeData($_REQUEST['title']) . "', '" . sanitizeData($_REQUEST['textof']) . "', '" . $_REQUEST['obj_type'] . "' )";

    if (!sql_query($ins_query)) {
        \Tangerine365\lib\Tangerine365::addError($lang->def('_OPERATION_FAILURE'));
        Util::jump_to('' . urldecode($_REQUEST['back_url']) . '&create_result=0');
    }

    list($id_test) = sql_fetch_row(sql_query('SELECT LAST_INSERT_ID()'));

    // bind the token to the new test in the same session write that follows the check above, so a concurrent
    // duplicate request (serialized by the session lock) sees it as already used
    if ($create_token !== '' && array_key_exists($create_token, $create_tokens) && $id_test > 0) {
        $create_tokens[$create_token] = (int)$id_test;
        $session->set(TEST_CREATE_TOKENS, $create_tokens);
        $session->save();
    }

    \Tangerine365\lib\Audit\AuditLog::recordLearningObject('Test Object Creation', 'Test created', 'learning_object.created', 'test', $id_test, $_REQUEST['title'] ?? null);

    $test = Learning_Test::load($id_test);

    Events::trigger('lms.test.create', ['object_test' => $test]);

    if ($id_test > 0) {
        Util::jump_to('' . urldecode($_REQUEST['back_url']) . '&id_lo=' . $id_test . '&create_result=1');
    } else {
        Util::jump_to('' . urldecode($_REQUEST['back_url']) . '&create_result=0');
    }
}

// XXX: modtest
function modtest()
{
    checkPerm('view', false, 'storage');
    $lang = Tangerine365Language::createInstance('test');

    $id_test = importVar('idTest', true, 0);
    $back_url = urldecode(importVar('back_url'));
    $url_encode = htmlentities(urlencode($back_url));

    Util::jump_to('index.php?modname=test&op=modtestgui&idTest=' . $id_test . '&back_url=' . $url_encode . '&open_edit_title=1');
}

// XXX: uptest
function uptest(Learning_Test $obj_test = null)
{
    checkPerm('view', false, 'storage');
    $lang = Tangerine365Language::createInstance('test');

    $id_test = isset($obj_test) && is_object($obj_test) ? $obj_test->getId() : importVar('idTest', true, 0);
    $back_url = urldecode(importVar('back_url'));
    $url_encode = htmlentities(urlencode($back_url));

    if (trim($_REQUEST['title']) == '') {
        $_REQUEST['title'] = $lang->def('_NOTITLE');
    }

    if ($id_test > 0) {
        $mod_query = '
            UPDATE ' . $GLOBALS['prefix_lms'] . "_test
            SET title = '" . sanitizeData($_REQUEST['title']) . "',
                description = '" . sanitizeData($_REQUEST['textof']) . "'
            WHERE idTest = '" . (int)$id_test . "'";

        if (!sql_query($mod_query)) {
            errorCommunication($lang->def('_OPERATION_FAILURE')
                . getBackUi('index.php?modname=test&amp;op=modtestgui&amp;idTest=' . $id_test . '&amp;back_url=' . $url_encode, $lang->def('_BACK')));

            return;
        }

        \Tangerine365\lib\Audit\AuditLog::recordLearningObject('Test Object Update', 'Test title/description updated', 'learning_object.updated', 'test', $id_test, $_REQUEST['title'] ?? null);

        if (isset($obj_test) && is_object($obj_test)) {
            require_once _lms_ . '/class.module/track.object.php';
            Track_Object::updateObjectTitle($id_test, $obj_test->getObjectType(), $_REQUEST['title']);
        }
    }

    \Tangerine365\lib\Tangerine365::addSuccess($lang->def('_OPERATION_SUCCESSFUL'));
    Util::jump_to('index.php?modname=test&op=modtestgui&idTest=' . $id_test . '&back_url=' . $url_encode);
}

// XXX: getTestHeaderData
function getTestHeaderData($idTest, $back_url, $active_tab = 'test_options')
{
    $url_encode = urlencode($back_url);
    list($test_title, $test_desc) = sql_fetch_row(sql_query('SELECT title, description FROM %lms_test WHERE idTest = ' . (int)$idTest));

    $re_quest = sql_query('SELECT type_quest, COUNT(*) as cnt FROM %lms_testquest WHERE idTest = ' . (int)$idTest . ' GROUP BY type_quest ORDER BY cnt DESC');
    $num_quest = 0;
    $num_types = 0;
    if ($re_quest && sql_num_rows($re_quest) > 0) {
        $num_types = sql_num_rows($re_quest);
        while ($row = sql_fetch_assoc($re_quest)) {
            $num_quest += (int)$row['cnt'];
        }
    }

    return [
        'back_url' => $back_url,
        'back_url_encoded' => $url_encode,
        'uri_back' => '&back_url=' . $url_encode,
        'idTest' => (int)$idTest,
        'test_title' => $test_title ?: 'Test',
        'test_description' => $test_desc ?: '',
        'edit_title_url' => 'index.php?modname=test&op=modtest&idTest=' . (int)$idTest . '&back_url=' . $url_encode,
        'total_questions' => $num_quest,
        'total_question_types' => $num_types,
        'active_tab' => $active_tab,
        'tab_urls' => [
            'defmodality' => 'index.php?modname=test&op=modtestgui&idTest=' . (int)$idTest . '&back_url=' . $url_encode,
            'deftime' => 'index.php?modname=test&op=deftime&idTest=' . (int)$idTest . '&back_url=' . $url_encode,
            'defpoint' => 'index.php?modname=test&op=defpoint&idTest=' . (int)$idTest . '&back_url=' . $url_encode,
            'feedbackman' => 'index.php?modname=test&op=feedbackman&idTest=' . (int)$idTest . '&back_url=' . $url_encode,
        ],
    ];
}

// XXX: modtestgui
function modtestgui($object_test)
{
    checkPerm('view', false, 'storage');
    $lang = Tangerine365Language::createInstance('test');

    if (!is_a($object_test, 'Learning_Test')) {
        \Tangerine365\lib\Tangerine365::addError($lang->def('_OPERATION_FAILURE'));
        Util::jump_to('' . $object_test->back_url . '&amp;create_result=0');
    }

    if (\Tangerine365\lib\Tangerine365::errorsExists()) {
        UIFeedback::error(\Tangerine365\lib\Tangerine365::getFormattedErrors(true));
    }

    $url_encode = urlencode($object_test->back_url);
    $uri_back = '&back_url=' . $url_encode;

    list($test_title) = sql_fetch_row(sql_query('
    SELECT title
    FROM ' . $GLOBALS['prefix_lms'] . "_test
    WHERE idTest = '" . $object_test->getId() . "'"));

    $re_quest = sql_query('
    SELECT tq.idQuest, tq.type_quest, tq.title_quest, tq.sequence, tq.page, tq.idCategory, qc.name AS category
    FROM %lms_testquest AS tq
    LEFT JOIN ' . $GLOBALS['prefix_lms'] . "_quest_category qc ON qc.idCategory = tq.idCategory
    WHERE tq.idTest = '" . $object_test->getId() . "'
    ORDER BY tq.sequence");

    $num_quest = sql_num_rows($re_quest);
    $questions_data = [];
    $type_counts = [];
    $correct_sequence = 1;
    $seq_error_detected = false;

    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/question/class.question.php');
    $all_canonical_types = Question::getAllTypes();

    $type_acronyms = [
        'choice' => 'SC',
        'choice_multiple' => 'MC',
        'extended_text' => 'ET',
        'text_entry' => 'TE',
        'inline_choice' => 'IC',
        'upload' => 'UP',
        'associate' => 'AS',
        'title' => 'TL',
        'break_page' => 'BR',
    ];

    while (list($id_quest, $type, $title, $sequence, $page, $idCategory, $category_name) = sql_fetch_row($re_quest)) {
        $clean_title = strip_tags($title);
        if (empty($clean_title)) {
            $clean_title = $title;
        }

        $type_name = $all_canonical_types[$type] ?? $lang->def('_QUEST_' . strtoupper($type));
        if (empty($type_name) || strpos($type_name, '_QUEST_') === 0) {
            $type_name = ucfirst(str_replace('_', ' ', $type));
        }

        if (!isset($type_counts[$type])) {
            $type_counts[$type] = 0;
        }
        $type_counts[$type]++;

        $questions_data[] = [
            'idQuest' => (int)$id_quest,
            'type_quest' => $type,
            'type_name' => $type_name,
            'category' => !empty($category_name) ? $category_name : 'General',
            'title_quest' => $clean_title,
            'title_quest_raw' => htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            'sequence' => (int)$sequence,
            'page' => (int)$page,
        ];

        if ($sequence != $correct_sequence) {
            $seq_error_detected = true;
        }
        ++$correct_sequence;
    }


    // Available question types for Add Question dropdown
    $available_types = [];
    $re_type = sql_query('SELECT type_quest FROM %lms_quest_type ORDER BY sequence');
    if ($re_type && sql_num_rows($re_type) > 0) {
        while (list($tq) = sql_fetch_row($re_type)) {
            $acrn = $type_acronyms[$tq] ?? strtoupper(substr($tq, 0, 2));
            $tname = $all_canonical_types[$tq] ?? $lang->def('_QUEST_' . strtoupper($tq));
            if (empty($tname) || strpos($tname, '_QUEST_') === 0) {
                $tname = ucfirst(str_replace('_', ' ', $tq));
            }
            $available_types[$tq] = [
                'key' => $tq,
                'acronym' => $acrn,
                'name' => $tname,
            ];
        }
    } else {
        foreach ($all_canonical_types as $tq => $tname) {
            $available_types[$tq] = [
                'key' => $tq,
                'acronym' => $type_acronyms[$tq] ?? strtoupper(substr($tq, 0, 2)),
                'name' => $tname,
            ];
        }
    }

    // Enqueue test.js
    cout(Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/modules/test/test.js', true, true), 'page_head');

    // Operation feedback message
    if (isset($_GET['mod_operation'])) {
        if ($_GET['mod_operation']) {
            $GLOBALS['page']->add(getResultUi($lang->def('_OPERATION_SUCCESSFUL')), 'content');
        } else {
            $GLOBALS['page']->add(getResultUi($lang->def('_QUEST_ERR_MODIFY')), 'content');
        }
    }

    if ($seq_error_detected) {
        $GLOBALS['page']->add(
            '<div class="alert alert-warning mb-3"><a href="index.php?modname=test&op=fixsequence&idTest=' . $object_test->getId() . $uri_back . '" class="text-white text-decoration-underline">'
            . $lang->def('_FIX_SEQUENCE') . '</a></div>',
            'content'
        );
    }

    $header_data = getTestHeaderData($object_test->getId(), $object_test->back_url, 'test_options');
    $template_data = array_merge($header_data, [
        'available_types' => $available_types,
        'questions' => $questions_data,
        'authentic_request' => Util::getSignature(),
    ]);

    $rendered_html = \Tangerine365\appCore\Template\TwigManager::getInstance()->render(
        'test_questions_list.html.twig',
        $template_data,
        _templates_ . '/standard/layout/appLms/test'
    );

    $GLOBALS['page']->add('<div class="p-3">' . $rendered_html . '</div>', 'content');
}

// XXX: movequestion
function movequestion($direction)
{
    checkPerm('view', false, 'storage');
    $lang = Tangerine365Language::createInstance('test');

    $idQuest = importVar('idQuest', true, 0);
    $back_url = urldecode(importVar('back_url'));
    $back_coded = htmlentities(urlencode($back_url));

    list($seq, $idTest) = sql_fetch_row(sql_query('
    SELECT sequence, idTest
    FROM ' . $GLOBALS['prefix_lms'] . "_testquest
    WHERE idQuest = '$idQuest'"));

    if ($direction == 'up') {
        sql_query('
        UPDATE ' . $GLOBALS['prefix_lms'] . "_testquest
        SET sequence = '$seq'
        WHERE idTest = '$idTest' AND sequence = '" . ($seq - 1) . "'");
        sql_query('
        UPDATE ' . $GLOBALS['prefix_lms'] . "_testquest
        SET sequence = sequence - 1
        WHERE idTest = '$idTest' AND idQuest = '$idQuest'");
    }
    if ($direction == 'down') {
        sql_query('
        UPDATE ' . $GLOBALS['prefix_lms'] . "_testquest
        SET sequence = '$seq'
        WHERE idTest = '$idTest' AND sequence = '" . ($seq + 1) . "'");
        sql_query('
        UPDATE ' . $GLOBALS['prefix_lms'] . "_testquest
        SET sequence = '" . ($seq + 1) . "'
        WHERE idTest = '$idTest' AND idQuest = '$idQuest'");
    }
    fixPageSequence($idTest);
    Util::jump_to('index.php?modname=test&op=modtestgui&idTest=' . $idTest . '&back_url=' . $back_coded);
}

// XXX: movequestion from to
function movequest()
{
    checkPerm('view', false, 'storage');
    $lang = Tangerine365Language::createInstance('test');

    $idTest = importVar('idTest', true, 0);
    $back_url = urldecode(importVar('back_url'));
    $back_coded = htmlentities(urlencode($back_url));
    $source_seq = importVar('source_quest', true, 0);
    $dest_seq = importVar('dest_quest', true, 0);

    list($idQuest) = sql_fetch_row(sql_query('
    SELECT idQuest
    FROM ' . $GLOBALS['prefix_lms'] . "_testquest
    WHERE idTest = '$idTest' AND sequence = '$source_seq'"));

    if ($source_seq < $dest_seq) {
        sql_query('
        UPDATE ' . $GLOBALS['prefix_lms'] . "_testquest
        SET sequence = sequence - 1
        WHERE idTest = '$idTest' AND sequence > '" . ($source_seq) . "'  AND sequence < '" . ($dest_seq) . "'");
        sql_query('
        UPDATE ' . $GLOBALS['prefix_lms'] . "_testquest
        SET sequence = '" . ($dest_seq - 1) . "'
        WHERE idQuest = '$idQuest'");
    } else {
        sql_query('
        UPDATE ' . $GLOBALS['prefix_lms'] . "_testquest
        SET sequence = sequence + 1
        WHERE idTest = '$idTest' AND sequence >= '" . ($dest_seq) . "'  AND sequence < '" . ($source_seq) . "'");

        sql_query('
        UPDATE ' . $GLOBALS['prefix_lms'] . "_testquest
        SET sequence = '$dest_seq'
        WHERE idQuest = '$idQuest'");
    }
    fixPageSequence($idTest);
    Util::jump_to('index.php?modname=test&op=modtestgui&idTest=' . $idTest . '&back_url=' . $back_coded);
}

function fixQuestSequence($redirect = true)
{
    checkPerm('view', false, 'storage');

    $idTest = importVar('idTest', true, 0);
    $back_url = urldecode(importVar('back_url'));
    $back_coded = htmlentities(urlencode($back_url));

    $re_quest = sql_query('
    SELECT idQuest, sequence
    FROM ' . $GLOBALS['prefix_lms'] . "_testquest
    WHERE idTest = '$idTest'
    ORDER BY page, sequence");
    $seq = 1;
    while (list($id_quest) = sql_fetch_row($re_quest)) {
        sql_query('
        UPDATE ' . $GLOBALS['prefix_lms'] . "_testquest
        SET sequence = '$seq'
        WHERE idQuest = '$id_quest'");
        ++$seq;
    }
    fixPageSequence($idTest);

    if ($redirect) {
        Util::jump_to('index.php?modname=test&op=modtestgui&idTest=' . $idTest . '&back_url=' . $back_coded);
    }
}

// XXX: fixPageSequence
function fixPageSequence($id_test)
{
    checkPerm('view', false, 'storage');
    $lang = Tangerine365Language::createInstance('test');

    list($tot_quest) = sql_fetch_row(sql_query('
    SELECT COUNT(*)
    FROM ' . $GLOBALS['prefix_lms'] . "_testquest
    WHERE idTest = '" . $id_test . "'"));

    $re_break_page = sql_query('
    SELECT sequence
    FROM ' . $GLOBALS['prefix_lms'] . "_testquest
    WHERE idTest = '" . $id_test . "' AND type_quest = 'break_page'
    ORDER BY sequence");

    $page_num = 1;
    //first page
    $ini_seq = 0;
    while (list($break_sequence) = sql_fetch_row($re_break_page)) {
        sql_query('
        UPDATE ' . $GLOBALS['prefix_lms'] . "_testquest
        SET page = '" . (int)$page_num . "'
        WHERE idTest = '" . (int)$id_test . "' AND
            sequence > '" . (int)$ini_seq . "' AND sequence <= '" . (int)$break_sequence . "'");
        $ini_seq = $break_sequence;
        ++$page_num;
    }
    sql_query('
    UPDATE ' . $GLOBALS['prefix_lms'] . "_testquest
    SET page = '" . (int)$page_num . "'
    WHERE idTest = '" . (int)$id_test . "' AND
        sequence > '" . (int)$ini_seq . "' AND sequence <= '" . (int)$tot_quest . "'");
}

function istanceQuest($type_of_quest, $id)
{
    checkPerm('view', false, 'storage');
    $lang = Tangerine365Language::createInstance('test');

    $re_quest = sql_query('
    SELECT type_file, type_class
    FROM ' . $GLOBALS['prefix_lms'] . "_quest_type
    WHERE type_quest = '" . $type_of_quest . "'");
    if (!sql_num_rows($re_quest)) {
        return;
    }
    list($type_file, $type_class) = sql_fetch_row($re_quest);

    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/question/' . $type_file);
    $quest_obj = new $type_class($id);

    return $quest_obj;
}

// XXX: addquest
function addquest()
{
    checkPerm('view', false, 'storage');
    $lang = Tangerine365Language::createInstance('test');

    $idTest = importVar('idTest', true, 0);

    if ($idTest) {
        $max_score = _getTestMaxScore($idTest);
        if ($max_score !== false) {
            $query = 'UPDATE %lms_test SET score_max=' . (int)$max_score . ' WHERE idTest=' . (int)$idTest;
            $res = sql_query($query);
        }
    }
    if (isset($_REQUEST['add_test_quest'])) {
        //first enter
        $type_quest = importVar('add_test_quest');
        $var_to_safe = [
            'idQuest' => 0,
            'type_quest' => $type_quest,
            'idTest' => $idTest,
            'back_url' => urldecode(importVar('back_url')),
        ];
        $var_save = saveTestStatus($var_to_safe);
    } else {
        //other enter
        $var_save = importVar('test_saved');
        $var_loaded = loadTestStatus($var_save);

        $idTest = $var_loaded['idTest'];
        $type_quest = $var_loaded['type_quest'];
    }

    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/question/question.php');

    quest_create($type_quest, $idTest, 'index.php?modname=test&op=modtestgui&test_saved=' . $var_save);
}

// XXX: modquest
function modquest()
{
    checkPerm('view', false, 'storage');
    $lang = Tangerine365Language::createInstance('test');

    $idQuest = importVar('idQuest', true, 0);

    list($idTest, $type_quest) = sql_fetch_row(sql_query('
    SELECT idTest, type_quest
    FROM ' . $GLOBALS['prefix_lms'] . "_testquest
    WHERE idQuest = '" . $idQuest . "'"));

    if ($idTest) {
        $max_score = _getTestMaxScore($idTest);
        if ($max_score !== false) {
            $query = 'UPDATE %lms_test SET score_max=' . (int)$max_score . ' WHERE idTest=' . (int)$idTest;
            $res = sql_query($query);
        }
    }

    if (!isset($_POST['back_url'])) {
        //first enter
        $var_to_safe = [
            'idQuest' => $idQuest,
            'type_quest' => $type_quest,
            'idTest' => $idTest,
            'back_url' => urldecode(importVar('back_url')),
        ];
        $var_save = saveTestStatus($var_to_safe);
    } else {
        //other enter
        $var_save = importVar('test_saved');
        $var_loaded = loadTestStatus($var_save);

        $idQuest = $var_loaded['idQuest'];
        $type_quest = $var_loaded['type_quest'];
    }

    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/question/question.php');

    quest_edit($type_quest, $idQuest, 'index.php?modname=test&op=modtestgui&test_saved=' . $var_save);
}

// XXX: deletequest
function delquest()
{
    checkPerm('view', false, 'storage');

    $lang = Tangerine365Language::createInstance('test');

    $idQuest = importVar('idQuest', true, 0);
    $back_url = urldecode(importVar('back_url'));
    $url_coded = htmlentities(urlencode($back_url));

    list($idTest, $title_quest, $type_quest, $seq) = sql_fetch_row(sql_query('
    SELECT idTest, title_quest, type_quest, sequence
    FROM ' . $GLOBALS['prefix_lms'] . "_testquest
    WHERE idQuest = '" . $idQuest . "'"));

    $quest_obj = istanceQuest($type_quest, $idQuest);
    if (!$quest_obj->del()) {
        errorCommunication($lang->def('_OPERATION_FAILURE') . 'index.php?modname=test&amp;op=delquest&amp;idTest=' . $idTest . '&amp;back_url='
            . $url_coded, $lang->def('_BACK'));

        return;
    }
    Notification::success("Question deleted successfully!");
    sql_query('
        UPDATE ' . $GLOBALS['prefix_lms'] . "_testquest
        SET sequence = sequence -1
        WHERE sequence > '$seq'");
    fixPageSequence($idTest);

    $max_score = _getTestMaxScore($idTest);
    if ($max_score !== false) {
        $query = 'UPDATE %lms_test SET score_max=' . (int)$max_score . ' WHERE idTest=' . (int)$idTest;
        $res = sql_query($query);
    }
    triggerEvent($idTest, "Question: $title_quest");
    Util::jump_to('index.php?modname=test&op=modtestgui&idTest=' . $idTest . '&back_url=' . $url_coded);
}

// XXX: defmodality
function defmodality()
{
    checkPerm('view', false, 'storage');

    $lang = Tangerine365Language::createInstance('test');

    require_once _base_ . '/lib/lib.form.php';
    require_once _base_ . '/lib/lib.json.php';

    $idTest = importVar('idTest', true, 0);
    $db = \Tangerine365\db\DbConn::getInstance();
    $res = $db->query("SELECT obj_type FROM %lms_test WHERE idTest = '" . (int)$idTest . "'");
    $test_type = sql_fetch_assoc($res);
    $object_test = createLO($test_type['obj_type'], $idTest);

    $back_url = urldecode(importVar('back_url'));
    $url_coded = htmlentities(urlencode($back_url));

    $result = sql_fetch_assoc(sql_query("
    SELECT title, description, display_type, order_type, shuffle_answer, question_random_number,
        save_keep, mod_doanswer, can_travel,
        show_score, show_score_cat, show_doanswer, show_solution,
        max_attempt, hide_info,
        order_info, cf_info, use_suspension, suspension_num_attempts, suspension_num_hours, suspension_prerequisites, mandatory_answer, retain_answers_history
    FROM %lms_test
    WHERE idTest = '" . $idTest . "'"));

    extract($result);

    [$tot_quest] = sql_fetch_row(sql_query('
    SELECT COUNT(*)
    FROM ' . $GLOBALS['prefix_lms'] . "_testquest
    WHERE idTest = '" . (int)$idTest . "' AND type_quest <> 'title' AND type_quest <> 'break_page'"));

    $re_quest = sql_query('
    SELECT idQuest
    FROM ' . $GLOBALS['prefix_lms'] . "_testquest
    WHERE idTest = '" . (int)$idTest . "' AND type_quest <> 'title' AND type_quest <> 'break_page'");
    while (list($idQuest) = sql_fetch_row($re_quest)) {
        $arr_id_quest[] = $idQuest;
    }

    $GLOBALS['page']->add(
        getTitleArea($lang->def('_TEST_SECTION'), 'test')
        . '<div class="std_block">'
        . '<div class="title_big">' . $lang->def('_TEST_MODALITY') . '</div>'
        . getBackUi('index.php?modname=test&amp;op=modtestgui&amp;idTest=' . $idTest . '&amp;back_url=' . $url_coded, $lang->def('_BACK'))

        . Form::openForm('defmodality', 'index.php?modname=test&amp;op=updatemodality')

        . Form::getOpenFieldset($lang->def('_TEST_MM_ONE'))

        . Form::getHidden('idTest', 'idTest', $idTest)
        . Form::getHidden('back_url', 'back_url', $url_coded)
        . Form::getRadio($lang->def('_TEST_MM1_GROUPING'), 'display_type_page', 'display_type', 0, !$display_type)
        . Form::getRadio($lang->def('_TEST_MM1_ONEFORPAGE'), 'display_type_one', 'display_type', 1, $display_type)
        . '<br />',
        'content'
    );
    //-order-----------------------------------------------------

    $cat_info = [];
    if ($order_info != '') {
        require_once _base_ . '/lib/lib.json.php';
        $json = new Services_JSON(SERVICES_JSON_LOOSE_TYPE);
        $arr = $json->decode($order_info);
        if (is_array($arr)) {
            foreach ($arr as $value) {
                $cat_info[$value['id_category']] = $value['selected'];
            }
        }
    }

    $has_categories = false;
    $categories = [];
    $query = 'SELECT tq.idCategory, qc.name, COUNT(tq.idcategory) FROM %lms_testquest AS tq LEFT JOIN %lms_quest_category AS qc '
        . " ON tq.idCategory = qc.idCategory WHERE idTest='" . (int)$idTest . "' GROUP BY tq.idCategory, qc.name";
    $res = sql_query($query);
    if (sql_num_rows($res) > 0) {
        $has_categories = true;
        while (list($id_cat, $name_cat, $num_quest) = sql_fetch_row($res)) {
            if ($id_cat == 0) {
                $name_cat = $lang->def('_NO_CATEGORY');
            }
            if (isset($cat_info[$id_cat])) {
                $selected = $cat_info[$id_cat];
            } else {
                $selected = '0';
            }
            $categories[$id_cat] = ['name' => $name_cat, 'total' => $num_quest, 'selected' => (int)$selected];
        }
    }

    $script = '';
    if ($has_categories) {
        $GLOBALS['page']->add('<script type="text/javascript">
                function toggleCategoryList(o) {
                    var ul = document.getElementById(\'category_list\'), radio = document.getElementById(\'order_type_random_category\');
                    if (ul && radio) {
                        if (radio.checked) ul.style.display = "block"; else ul.style.display = "none";
                    }
                }
            </script>', 'page_head');
        $script = 'onclick="toggleCategoryList();"';
    }

    $GLOBALS['page']->add(
        '<div class="text_bold">' . $lang->def('_ORDER_BY') . '</div>'
        . Form::getRadio($lang->def('_TEST_MM1_SEQUENCE'), 'order_type_seq', 'order_type', 0, $order_type == 0)
        . Form::getRadio($lang->def('_TEST_MM1_RANDOM'), 'order_type_random', 'order_type', 1, $order_type == 1),
        'content'
    );
    //-random question
    $input_field = Form::getInputTextfield('textfield_nowh', 'question_random_number', 'question_random_number', $question_random_number, 4, '', '');
    $label = str_replace('[random_quest]', '</label>' . $input_field . '<label for="question_random_number">', $lang->def('_TEST_MM1_QUESTION_RANDOM_NUMBER'));

    $GLOBALS['page']->add(
        Form::openFormLine()
        . Form::getInputRadio('order_type_random_quest', 'order_type', 2, $order_type == 2, '')
        . '<label for="order_type_random_quest">' . $lang->def('_ORDER_TYPE_RANDOM') . '</label> - '
        . '<label for="question_random_number">'
        . str_replace('[tot_quest]', $tot_quest, $label)
        . '</label>'
        . Form::closeFormLine(),
        'content'
    );

    //------------------------------------------------------------------------------
    $label = '';

    $category_selector = '<ul id="category_list" style="display:' . ($order_type == 3 ? 'block' : 'none') . '">';
    foreach ($categories as $key => $value) {
        $input_field = Form::getInputTextfield('textfield_nowh', 'question_random_category_' . $key, 'question_random_category[' . $key . ']', $value['selected'], 4, '', '');

        $category_selector .= '<li><label for="question_random_category_' . $key . '">' . $value['name'] . ':</label> '
            . str_replace(['[random_quest]', '[tot_quest]'], [$input_field, $value['total']], $lang->def('_TEST_MM1_QUESTION_RANDOM_NUMBER'))
            . '</li>';
    }

    $category_selector .= '</ul>';

    $GLOBALS['page']->add(
        Form::openFormLine()
        . Form::getInputRadio('order_type_random_category', 'order_type', 3, $order_type == 3, $script)
        . '<label for="order_type_random_category">' . $lang->def('_ORDER_TYPE_CATEGORY') . '</label>'
        . $category_selector
        . Form::closeFormLine()
        . '<br />',
        'content'
    );

    //Tabella Categorie
    require_once _adm_ . '/lib/lib.customfield.php';
    $fman = new CustomFieldList();
    $fman->setFieldArea('LO_TEST');
    $fields_mask = $fman->playFieldsFlat();

    $cust_info = [];
    if ($cf_info != '') {
        require_once _base_ . '/lib/lib.json.php';
        $json = new Services_JSON(SERVICES_JSON_LOOSE_TYPE);
        $arr = $json->decode($cf_info);
        if (is_array($arr)) {
            foreach ($arr as $value) {
                $cust_info[$value['id_cf_son']] = $value['selected'];
            }
        }
    }

    $cust_order_type = 4;

    foreach ($fields_mask as $field) {
        $cust_order_type = $cust_order_type + 1;
        $category_selector = '<ul id="customfield_' . $field['id'] . '_list" style="display:' . '"block"' . '">';
        foreach ($field['value'] as $key => $value) {
            $tot_quest = $fman->getNumberOfObjFieldEntryData($field['id'], $key, $arr_id_quest);
            $sel_quest = $cust_info[$key];
            $input_field = Form::getInputTextfield('textfield_nowh', 'question_random_customfield_' . $key, 'question_random_customfield[' . $key . ']', $sel_quest, $cust_order_type, '', '');
            $category_selector .= '<li><label for="question_random_customfield_' . $key . '">' . $value . ':</label> '
                . str_replace(['[random_quest]', '[tot_quest]'], [$input_field, $tot_quest], $lang->def('_TEST_MM1_QUESTION_RANDOM_NUMBER'))
                . '</li>';
        }
        $category_selector .= '</ul>';
        $GLOBALS['page']->add(
            Form::openFormLine()
            . Form::getInputRadio('order_type_random_customfield' . $field['id'] . '', 'order_type', $cust_order_type, $order_type == $cust_order_type, '')
            . '<label for="order_type_random_customfield' . $field['id'] . '">' . $field['name'] . '</label>'
            . $category_selector
            . Form::closeFormLine()
            . '<br />',
            'content'
        );
    }

    //------------------------------------------------------------------------------
    /*
    $chart_options_decoded = new stdClass();
    if ($chart_options!="") {
        $json = new Services_JSON(SERVICES_JSON_LOOSE_TYPE);
        $decoded = $json->decode($chart_options);
    }
    $chart_options_decoded->use_charts = (isset($decoded['use_charts']) ? (bool)$decoded['use_charts'] : false);
    $chart_options_decoded->selected_chart = (isset($decoded['selected_chart']) ? (string)$decoded['selected_chart'] : 'column');
    $chart_options_decoded->show_mode = (isset($decoded['show_mode']) ? $decoded['show_mode'] : 'teacher');

    $chart_list = array(
            'stacked' => $lang->def('_STACKED_CHART'),
            'bar' => $lang->def('_BAR_CHART'),
            //'radar' => $lang->def('_RADAR_CHART'),
            'column' => $lang->def('_COLUMN_CHART')
        );

    $chart_show = array(
            'teacher' => $lang->def('_SHOWMODE_TEACHER'),
            'course' => $lang->def('_SHOWMODE_COURSE')
        );

    $chart_list = array_flip($chart_list);
    $chart_show = array_flip($chart_show);
    */
    //-order-answer----------------------------------------------
    $GLOBALS['page']->add(
        '<div class="text_bold">' . $lang->def('_TEST_MM1_ANSWER_ORDER') . '</div>'
        . Form::getRadio($lang->def('_TEST_MM1_ANSWER_SEQUENCE'), 'shuffle_answer_seq', 'shuffle_answer', 0, !$shuffle_answer)
        . Form::getRadio($lang->def('_TEST_MM1_ANSWER_RANDOM'), 'shuffle_answer_random', 'shuffle_answer', 1, $shuffle_answer) . Form::getCloseFieldset()

        . Form::getOpenFieldset($lang->def('_TEST_MM_TWO'))
        //visualization of the info
        . Form::getCheckBox($lang->def('_MANDATORY_ANSWER'), 'mandatory_answer', 'mandatory_answer', 1, $mandatory_answer)
        . $lang->def('_TEST_MM2_HIDE_INFO') . '<br />'
        . '<input class="valign_middle" type="radio" id="mod_hide_info_no" name="mod_hide_info" value="0"'
        . (!$hide_info ? '  checked="checked"' : '') . ' /> '
        . '<label for="mod_doanswer_no">' . $lang->def('_NO') . '</label>&nbsp;&nbsp;'
        . '<input class="valign_middle" type="radio" id="mod_hide_info_yes" name="mod_hide_info" value="1"'
        . ($hide_info ? '  checked="checked"' : '') . ' /> '
        . '<label for="mod_doanswer_yes">' . $lang->def('_YES') . '</label>'
        . '<br /><br />'
        //can modify answer
        . $lang->def('_TEST_MM2_MODANSWER') . '<br />'
        . '<input class="valign_middle" type="radio" id="mod_doanswer_no" name="mod_doanswer" value="0"'
        . (!$mod_doanswer ? '  checked="checked"' : '') . ' /> '
        . '<label for="mod_doanswer_no">' . $lang->def('_NO') . '</label>&nbsp;&nbsp;'
        . '<input class="valign_middle" type="radio" id="mod_doanswer_yes" name="mod_doanswer" value="1"'
        . ($mod_doanswer ? '  checked="checked"' : '') . ' /> '
        . '<label for="mod_doanswer_yes">' . $lang->def('_YES') . '</label>'
        . '<br /><br />'
        // can travel trought page
        . $lang->def('_TEST_MM2_CANTRAVEL') . '<br />'
        . '<input class="valign_middle" type="radio" id="can_travel_no" name="can_travel" value="0"'
        . (!$can_travel ? '  checked="checked"' : '') . ' /> '
        . '<label for="can_travel_no">' . $lang->def('_NO') . '</label>&nbsp;&nbsp;'
        . '<input class="valign_middle" type="radio" id="can_travel_yes" name="can_travel" value="1"'
        . ($can_travel ? '  checked="checked"' : '') . ' /> '
        . '<label for="can_travel_yes">' . $lang->def('_YES') . '</label>'
        . '<br /><br />'
        //can freeze
        . $lang->def('_TEST_MM2_SAVEKEEP') . '<br />'
        . '<input class="valign_middle" type="radio" id="save_keep_no" name="save_keep" value="0"'
        . ($save_keep == 0 ? '  checked="checked"' : '') . ' /> '
        . '<label for="save_keep_no">' . $lang->def('_NO') . '</label>&nbsp;&nbsp;'
        . '<input class="valign_middle" type="radio" id="save_keep_yes" name="save_keep" value="1"'
        . ($save_keep == 1 ? '  checked="checked"' : '') . ' /> '
        . '<label for="save_keep_yes">' . $lang->def('_YES') . '</label>'
        . '<br /><br />',
        'content'
    );

    $section_str = '';
    $section_str .= Form::getTextfield($lang->def('_MAX_ATTEMPT'), 'max_attempt', 'max_attempt', 3, $max_attempt);
    $section_str .= Form::getCheckBox($lang->def('_RETAIN_ANSWERS_HISTORY'), 'retain_answers_history', 'retain_answers_history', 1, $retain_answers_history);
    $section_str .= Form::getCheckbox($lang->def('_USE_SUSPENSION'), 'use_suspension', 'use_suspension', 1, $use_suspension, 'onclick="setSuspension();"');
    $section_str .= Form::getTextfield($lang->def('_SUSPENSION_NUM_ATTEMPTS'), 'suspension_num_attempts', 'suspension_num_attempts', 5, $suspension_num_attempts);
    $section_str .= Form::getTextfield($lang->def('_SUSPENSION_NUM_HOURS'), 'suspension_num_hours', 'suspension_num_hours', 5, $suspension_num_hours);
    $section_str .= Form::getCheckBox($lang->def('_SUSPENSION_PREREQUISITES'), 'suspension_prerequisites', 'suspension_prerequisites', 1, $suspension_prerequisites);
    $section_str .= '<br /><br />';
    $section_str .= Form::getCloseFieldset();

    $section_str .= Form::getOpenFieldset($lang->def('_TEST_MM_FOUR'));
    $section_str .= $lang->def('_TEST_MM4_SHOWTOT') . '<br />';
    $section_str .= '<input class="valign_middle" type="radio" id="show_tot_no" name="show_tot" value="0"' . (!$show_score ? '  checked="checked"' : '') . ' /> ';
    $section_str .= '<label for="show_tot_no">' . $lang->def('_NO') . '</label>&nbsp;&nbsp;';
    $section_str .= '<input class="valign_middle" type="radio" id="show_tot_yes" name="show_tot" value="1"' . ($show_score ? '  checked="checked"' : '') . ' /> ';
    $section_str .= '<label for="show_tot_yes">' . $lang->def('_YES') . '</label>';
    $section_str .= '<br /><br />';

    $section_str .= $lang->def('_TEST_MM4_SHOWCAT') . '<br />';
    $section_str .= '<input class="valign_middle" type="radio" id="show_cat_no" name="show_cat" value="0"' . (!$show_score_cat ? '  checked="checked"' : '') . ' /> ';
    $section_str .= '<label for="show_cat_no">' . $lang->def('_NO') . '</label>&nbsp;&nbsp;';
    $section_str .= '<input class="valign_middle" type="radio" id="show_cat_yes" name="show_cat" value="1"' . ($show_score_cat ? '  checked="checked"' : '') . ' /> ';
    $section_str .= '<label for="show_cat_yes">' . $lang->def('_YES') . '</label>';
    $section_str .= '<br /><br />';

    $section_str .= $lang->def('_TEST_MM4_SHOWDOANSWER') . '<br />';
    $section_str .= '<input class="valign_middle" type="radio" id="show_doanswer_no" name="show_doanswer" value="0"' . ($show_doanswer == 0 ? '  checked="checked"' : '') . ' /> ';
    $section_str .= '<label for="show_doanswer_no">' . $lang->def('_NO') . '</label>&nbsp;&nbsp;';
    $section_str .= '<input class="valign_middle" type="radio" id="show_doanswer_yes" name="show_doanswer" value="1"' . ($show_doanswer == 1 ? '  checked="checked"' : '') . ' /> ';
    $section_str .= '<label for="show_doanswer_yes">' . $lang->def('_YES') . '</label>&nbsp;&nbsp;';
    $section_str .= '<input class="valign_middle" type="radio" id="show_doanswer_yes_if_passed" name="show_doanswer" value="2"' . ($show_doanswer == 2 ? '  checked="checked"' : '') . ' /> ';
    $section_str .= '<label for="show_doanswer_yes_if_passed">' . $lang->def('_YES_IF_PASSED') . '</label>';
    $section_str .= '<br /><br />';

    $section_str .= $lang->def('_TEST_MM4_SHOWSOL') . '<br />';
    $section_str .= '<input class="valign_middle" type="radio" id="show_solution_no" name="show_solution" value="0"' . ($show_solution == 0 ? '  checked="checked"' : '') . ' /> ';
    $section_str .= '<label for="show_solution_no">' . $lang->def('_NO') . '</label>&nbsp;&nbsp;';
    $section_str .= '<input class="valign_middle" type="radio" id="show_solution_yes" name="show_solution" value="1"' . ($show_solution == 1 ? '  checked="checked"' : '') . ' /> ';
    $section_str .= '<label for="show_solution_yes">' . $lang->def('_YES') . '</label>&nbsp;&nbsp;';
    $section_str .= '<input class="valign_middle" type="radio" id="show_solution_yes_if_passed" name="show_solution" value="2"' . ($show_solution == 2 ? '  checked="checked"' : '') . ' /> ';
    $section_str .= '<label for="show_solution_yes_if_passed">' . $lang->def('_YES_IF_PASSED') . '</label>';
    $section_str .= '<br /><br />';
    $section_str .= Form::getCloseFieldset();

    //Handle proctoring plugin for individual test
    $pg = new PluginManager('Proctoring');
    $proctoringPlugin = $pg->get_plugin("Proctoring");
    if ($proctoringPlugin !== false) {
        $section_str .= $proctoringPlugin->getSettingGui($idTest);
    }

    $eventResult = Events::trigger('lms.defmodality.updating', ['idTest' => $idTest]);
    $section_str .= $eventResult['htmlData'];

    $GLOBALS['page']->add($section_str, 'content');
    $GLOBALS['page']->add(
        '<br /><br />'
        . Form::getCloseFieldset(),
        'content'
    );

    //}

    $GLOBALS['page']->add(
        '<div class="align_right">'
        . '<input class="forma-button" type="submit" value="' . $lang->def('_SAVE') . '" />'
        . '</div>'
        . Form::closeForm()
        . getBackUi('index.php?modname=test&amp;op=modtestgui&amp;idTest=' . $idTest . '&amp;back_url=' . $url_coded, $lang->def('_BACK'))
        . '</div>',
        'content'
    );

    //----------------------------------------------------------------------------
    $script = '<script type="text/javascript">
            function setSuspension() {/*
                if (document.getElementById("use_suspension").checked) {
                    document.getElementById("suspension_num_attempts").disabled = false;
                    document.getElementById("suspension_num_hours").disabled = false;
                    document.getElementById("suspension_prerequisites").disabled = false;
                } else {
                    document.getElementById("suspension_num_attempts").disabled = true;
                    document.getElementById("suspension_num_hours").disabled = true;
                    document.getElementById("suspension_prerequisites").disabled = true;
                }
            */}
        </script>';
    cout($script, 'content');
}

// XXX: updatemodality
function updatemodality()
{
    checkPerm('view', false, 'storage');

    require_once _base_ . '/lib/lib.json.php';
    $json = new Services_JSON();
    $lang = Tangerine365Language::createInstance('test');

    $idTest = importVar('idTest', true, 0);
    $back_url = urldecode(importVar('back_url'));
    $url_coded = htmlentities(urlencode($back_url));

    list($time_dependent) = sql_fetch_row(sql_query('
    SELECT time_dependent
    FROM ' . $GLOBALS['prefix_lms'] . "_test
    WHERE idTest = '" . $idTest . "'"));

    $order_info = '';
    if ($_REQUEST['order_type'] == 3) {
        $arr = [];
        if (isset($_REQUEST['question_random_category']) && is_array($_REQUEST['question_random_category'])) {
            foreach ($_REQUEST['question_random_category'] as $key => $value) {
                if ((int)$value > 0) {
                    $arr[] = ['id_category' => $key, 'selected' => (int)$value];
                }
            }
        }
        $order_info = $json->encode($arr);
    }

    $cf_info = '';
    if ($_REQUEST['order_type'] > 4) {
        $arr = [];
        if (isset($_REQUEST['question_random_customfield']) && is_array($_REQUEST['question_random_customfield'])) {
            foreach ($_REQUEST['question_random_customfield'] as $key => $value) {
                if ((int)$value > 0) {
                    $arr[] = ['id_cf_son' => $key, 'selected' => (int)$value];
                }
            }
        }
        $cf_info = $json->encode($arr);
    }

    //Handle proctoring plugin for individual test
    $pg = new PluginManager('Proctoring');
    $proctoringQuery = "";
    if ($pg::is_plugin_active("Proctoring")) {
        $proctoringQuery = isset($_REQUEST['enable_proctoring']) ? " ,enable_proctoring = '" . $_REQUEST['enable_proctoring'] . "' " : '';
    }

    $queryString = '
    UPDATE ' . $GLOBALS['prefix_lms'] . "_test
    SET display_type = '" . ($_REQUEST['display_type'] ? 1 : 0) . "',
        order_type = '" . $_REQUEST['order_type'] . "',
        shuffle_answer = '" . ($_REQUEST['shuffle_answer'] ? 1 : 0) . "',
        question_random_number = '" . ($_REQUEST['order_type'] == 2 ? $_REQUEST['question_random_number'] : 0) . "',
        save_keep = '" . ($_REQUEST['save_keep'] ? 1 : 0) . "',
        hide_info = '" . ($_REQUEST['mod_hide_info'] ? 1 : 0) . "',
        order_info = '" . $order_info . "',
        cf_info = '" . $cf_info . "',
        mod_doanswer = '" . ($_REQUEST['mod_doanswer'] ? 1 : 0) . "',
        can_travel = '" . ($_REQUEST['can_travel'] ? 1 : 0) . "',
        show_score = '" . ($_REQUEST['show_tot'] ? 1 : 0) . "',
        show_score_cat = '" . ($_REQUEST['show_cat'] ? 1 : 0) . "',
        show_doanswer = '" . $_REQUEST['show_doanswer'] . "',
        show_solution = '" . $_REQUEST['show_solution'] . "',
        retain_answers_history = '" . ($_REQUEST['retain_answers_history'] ? 1 : 0) . "',
        max_attempt = '" . (int)$_REQUEST['max_attempt'] . "'"
        . ($time_dependent == 2 && $_REQUEST['display_type'] == 0 ? ' ,time_dependent = 0 ' : '')
        . ' ,use_suspension = ' . Tangerine365\lib\Get::req('use_suspension', DOTY_INT, 0) .
        " ,suspension_num_attempts = '" . Tangerine365\lib\Get::req('suspension_num_attempts', DOTY_INT, 0) . "' " .
        " ,suspension_num_hours = '" . Tangerine365\lib\Get::req('suspension_num_hours', DOTY_INT, 0) . "' " .
        ' ,suspension_prerequisites = ' . Tangerine365\lib\Get::req('suspension_prerequisites', DOTY_INT, 0) . ' ' .
        ' ,mandatory_answer = ' . Tangerine365\lib\Get::req('mandatory_answer', DOTY_INT, 0) . $proctoringQuery .
        " WHERE idTest = '$idTest'";

    Events::trigger('lms.defmodality.updated', ['idTest' => $idTest, 'tutorComment' => $_REQUEST['tutor_comment'], 'showTutorComment' => $_REQUEST['show_tutor_comment']]);

    if (!sql_query($queryString)) {
        \Tangerine365\lib\Tangerine365::addError($lang->def('_OPERATION_FAILURE'));
    }

    Util::jump_to('index.php?modname=test&op=modtestgui&idTest=' . $idTest . '&back_url=' . $url_coded);
}

// XXX: deftime
function deftime()
{
    checkPerm('view', false, 'storage');

    $lang = Tangerine365Language::createInstance('test');

    require_once _base_ . '/lib/lib.form.php';

    $idTest = importVar('idTest', true, 0);
    $back_url = urldecode(importVar('back_url'));
    $url_coded = htmlentities(urlencode($back_url));

    list(
        $time_dependent,
        $time_assigned,
        $penality_test,
        $penality_time_test,
        $penality_quest,
        $penality_time_quest
        ) = sql_fetch_row(sql_query('
    SELECT time_dependent, time_assigned,
        penality_test, penality_time_test, penality_quest, penality_time_quest
    FROM ' . $GLOBALS['prefix_lms'] . "_test
    WHERE idTest = '$idTest'"));

    if (isset($_REQUEST['undo'])) {
        Util::jump_to('index.php?modname=test&op=modtestgui&idTest=' . $idTest . '&back_url=' . $url_coded);
    }
    if (isset($_REQUEST['settime_button'])) {
        // second step, ask for time
        switch ($_REQUEST['time_limit']) {
            case 0:
                $update_query = '
                UPDATE ' . $GLOBALS['prefix_lms'] . "_test
                SET time_dependent = 0,
                    time_assigned = '" . (int)$_REQUEST['time_assigned'] . "'
                WHERE idTest = '$idTest'";
                if (!sql_query($update_query)) {
                    errorCommunication($lang->def('_OPERATION_FAILURE')
                        . getBackUi('index.php?modname=test&amp;op=deftime&amp;idTest=' . $idTest . '&amp;back_url=' . $url_coded, $lang->def('_BACK')));

                    return;
                }
                Util::jump_to('index.php?modname=test&op=modtestgui&idTest=' . $idTest . '&back_url=' . $url_coded . '&mod_operation=1');

                break;
            case 1:
                $hours = floor($time_assigned / 3600);
                $minutes = floor(($time_assigned % 3600) / 60);
                $seconds = $time_assigned % 60;

                $header_data = getTestHeaderData($idTest, $back_url, 'deftime');
                $template_data = array_merge($header_data, [
                    'step' => 2,
                    'time_limit' => 1,
                    'actual_tot_time' => (int)$time_assigned,
                    'hours' => $hours,
                    'minutes' => $minutes,
                    'seconds' => $seconds,
                ]);

                $rendered_html = \Tangerine365\appCore\Template\TwigManager::getInstance()->render(
                    'test_time_management.html.twig',
                    $template_data,
                    _templates_ . '/standard/layout/appLms/test'
                );

                $GLOBALS['page']->add('<div class="p-3">' . $rendered_html . '</div>', 'content');

                break;
            case 2:
                list($actual_tot_time) = sql_fetch_row(sql_query('
                SELECT SUM(time_assigned)
                FROM ' . $GLOBALS['prefix_lms'] . "_testquest
                WHERE idTest = '$idTest'"));

                $hours = floor($actual_tot_time / 3600);
                $minutes = floor(($actual_tot_time % 3600) / 60);
                $seconds = $actual_tot_time % 60;

                $header_data = getTestHeaderData($idTest, $back_url, 'deftime');
                $template_data = array_merge($header_data, [
                    'step' => 2,
                    'time_limit' => 2,
                    'actual_tot_time' => (int)$actual_tot_time,
                    'hours' => $hours,
                    'minutes' => $minutes,
                    'seconds' => $seconds,
                ]);

                $rendered_html = \Tangerine365\appCore\Template\TwigManager::getInstance()->render(
                    'test_time_management.html.twig',
                    $template_data,
                    _templates_ . '/standard/layout/appLms/test'
                );

                $GLOBALS['page']->add('<div class="p-3">' . $rendered_html . '</div>', 'content');

                break;
        }
    } else {
        $header_data = getTestHeaderData($idTest, $back_url, 'deftime');
        $template_data = array_merge($header_data, [
            'step' => 1,
            'time_dependent' => (int)$time_dependent,
        ]);

        $rendered_html = \Tangerine365\appCore\Template\TwigManager::getInstance()->render(
            'test_time_management.html.twig',
            $template_data,
            _templates_ . '/standard/layout/appLms/test'
        );

        $GLOBALS['page']->add('<div class="p-3">' . $rendered_html . '</div>', 'content');
    }
}

// XXX: updatetime
function updatetime()
{
    $lang = Tangerine365Language::createInstance('test');

    $idTest = importVar('idTest', true, 0);
    $back_url = urldecode(importVar('back_url'));
    $url_coded = htmlentities(urlencode($back_url));

    if (isset($_REQUEST['undo'])) {
        Util::jump_to('index.php?modname=test&op=modtestgui&idTest=' . $idTest . '&back_url=' . $url_coded);
    }

    $hours = isset($_POST['time_hours']) ? (int)$_POST['time_hours'] : 0;
    $minutes = isset($_POST['time_minutes']) ? (int)$_POST['time_minutes'] : 0;
    $seconds = isset($_POST['time_seconds']) ? (int)$_POST['time_seconds'] : 0;

    $time_assigned = ($hours * 3600) + ($minutes * 60) + $seconds;

    $update_query = '
    UPDATE ' . $GLOBALS['prefix_lms'] . "_test
    SET time_dependent = '" . $_REQUEST['time_limit'] . "',
        time_assigned = '" . $time_assigned . "' "
        . ($_REQUEST['time_limit'] == 2 ? ' ,display_type = 1 ' : '')
        . " WHERE idTest = '$idTest'";

    $error = false;
    if (!sql_query($update_query)) {
        \Tangerine365\lib\Tangerine365::addError($lang->def('_OPERATION_FAILURE'));
        $error = true;
    }

    if ($_REQUEST['time_limit'] == 2 && !$error) {
        $hours = isset($_POST['time_hours']) ? (int)$_POST['time_hours'] : 0;
        $minutes = isset($_POST['time_minutes']) ? (int)$_POST['time_minutes'] : 0;
        $seconds = isset($_POST['time_seconds']) ? (int)$_POST['time_seconds'] : 0;

        $new_time = ($hours * 3600) + ($minutes * 60) + $seconds;
        Util::jump_to('index.php?modname=test&op=modassigntime&idTest=' . $idTest . '&back_url=' . $url_coded
            . '&point_assignement=' . $_REQUEST['point_assignement'] . '&new_time=' . $new_time);
    }
    Util::jump_to('index.php?modname=test&op=modtestgui&idTest=' . $idTest . '&back_url=' . $url_coded . '&mod_operation=1');
}

// XXX: modassignedtime
function modassigntime()
{
    checkPerm('view', false, 'storage');

    $lang = Tangerine365Language::createInstance('test');

    require_once _base_ . '/lib/lib.form.php';
    require_once _base_ . '/lib/lib.table.php';

    $idTest = importVar('idTest', true, 0);
    $back_url = urldecode(importVar('back_url'));
    $url_coded = htmlentities(urlencode($back_url));

    //save new time -------------------------------------------------
    if (isset($_REQUEST['saveandexit'])) {
        $re = sql_query("
        UPDATE %lms_test
        SET display_type = '1'
        WHERE idTest = '" . $idTest . "'");
        if ($re) {
            foreach ($_REQUEST['new_difficult_quest'] as $idQuest => $difficult) {
                $re = sql_query("
                UPDATE %lms_testquest
                SET difficult = '" . $difficult . "',
                    time_assigned = '" . $_REQUEST["new_time_quest"][$idQuest] . "'
                WHERE idTest = '" . $idTest . "' AND idQuest = '" . (int)$idQuest . "'");
            }
        }
        Util::jump_to('index.php?modname=test&op=modtestgui&idTest=' . $idTest . '&back_url=' . $url_coded . '&mod_operation=' . ($re ? 1 : 0));
    }

    list($test_title) = sql_fetch_row(sql_query('
    SELECT title
    FROM ' . $GLOBALS['prefix_lms'] . "_test
    WHERE idTest = '" . $idTest . "'"));

    list($tot_quest, $tot_difficult, $actual_tot_time) = sql_fetch_row(sql_query('
    SELECT COUNT(*), SUM(difficult), SUM(time_assigned)
    FROM ' . $GLOBALS['prefix_lms'] . "_testquest
    WHERE idTest = '$idTest' AND type_quest <> 'break_page' AND type_quest <> 'title'"));

    $re_quest = sql_query('
    SELECT idQuest, type_quest, title_quest, difficult, time_assigned
    FROM ' . $GLOBALS['prefix_lms'] . "_testquest
    WHERE idTest = '" . $idTest . "'
    ORDER BY sequence");

    $GLOBALS['page']->add(
        getTitleArea($lang->def('_TEST_SECTION'), 'test')
        . '<div class="std_block">'
        . getBackUi('index.php?modname=test&amp;op=deftime&amp;idTest=' . $idTest . '&amp;back_url=' . $url_coded, $lang->def('_BACK'))

        . '<form method="post" action="index.php?modname=test&amp;op=modassigntime">'
        . '<input type="hidden" id="authentic_request_test" name="authentic_request" value="' . Util::getSignature() . '" />'

        . '<fieldset class="fieldset_std">'
        . '<legend>' . $lang->def('_TEST_TM2_CAPTIONSETTIME') . '</legend>'
        . '<input type="hidden" name="idTest" value="' . $idTest . '" />'
        . '<input type="hidden" name="back_url" value="' . $url_coded . '" />',
        'content'
    );

    //table header---------------------------------------------------
    $tab_quest = new Table(0, $lang->def('_TEST_SUMMARY'), $lang->def('_TEST_SUMMARY'));
    $tab_quest->setColsStyle(['image', 'image', '', 'image', 'image']);
    $tab_quest->addHead([
        $lang->def('_TEST_QUEST_ORDER'),
        $lang->def('_TYPE'),
        $lang->def('_QUESTION'),
        $lang->def('_DIFFICULTY'),
        $lang->def('_TEST_QUEST_TIME_ASSIGNED') . ' (' . $lang->def('_SECONDS') . ')',
    ]);

    $i = 1;
    $effective_time = $effective_difficult = 0;
    //tabel body--------------------------------------------------------
    while (list($idQuest, $type_quest, $title_quest, $difficult, $time_assigned) = sql_fetch_row($re_quest)) {
        if (isset($_REQUEST['new_difficult_quest'][$idQuest])) {
            //loading new time form previous page
            $difficult = $_REQUEST['new_difficult_quest'][$idQuest];
            $new_time = $_REQUEST['new_time_quest'][$idQuest];
        } elseif (isset($_GET['point_assignement'])) {
            //calculate new time from deftime page
            switch ($_GET['point_assignement']) {
                case '0':
                    $new_time = (int)(($_GET['new_time'] / $tot_difficult) * $difficult);

                    break;
                case '1':
                    $new_time = (int)($_GET['new_time'] / $tot_quest);

                    break;
                case '2':
                    $new_time = (int)($time_assigned);

                    break;
            }
        }

        $content = [
            $i++,
            $lang->def('_QUEST_ACRN_' . strtoupper($type_quest)),
            $title_quest,
            ($difficult ?
                '<label for="new_difficult_quest_' . $idQuest . '">' . $lang->def('_QUEST_TM2_SETDIFFICULT') . '</label>'
                . Form::getInputDropdown(
                    '',
                    'new_difficult_quest_' . $idQuest,
                    'new_difficult_quest[' . $idQuest . ']',
                    [1 => 1, 2, 3, 4, 5],
                    $difficult,
                    ''
                ) :
                '&nbsp;'),
            ($difficult ?
                '<label for="new_time_quest_' . $idQuest . '">' . $lang->def('_QUEST_TM2_SETTIME') . '</label>' .
                '<input type="text" id="new_time_quest_' . $idQuest . '" name="new_time_quest[' . $idQuest . ']" value="' . $new_time . '" size="5" maxlength="4" alt="' . $lang->def('_QUEST_TM2_SETTIME') . '" />' :
                '&nbsp;'),
        ];
        if ($difficult != 0) {
            $effective_time += $new_time;
            $effective_difficult += $difficult;
        }
        $tab_quest->addBody($content);
    }
    $tab_quest->addBodyCustom('<tr class="line-top-bordered">'
        . '<td colspan="3" class="align_right">' . $lang->def('TOTAL') . '</td>'
        . '<td class="align_center">' . $effective_difficult . '</td>'
        . '<td class="align_center">' . $effective_time . '</td>'
        . '</tr>');

    $GLOBALS['page']->add($tab_quest->getTable(), 'content');
    //command for this page---------------------------------------------
    if (isset($_GET['new_time'])) {
        $previous_time = $_GET['new_time'];
    } else {
        $previous_time = $previous_time = $_REQUEST['previous_time'];
    }
    $time_difference = $effective_time - $previous_time;
    $GLOBALS['page']->add('</fieldset>'
        . '<div class="set_time_row">'
        . '<input type="hidden" name="previous_time" value="' . $effective_time . '">'
        . str_replace('[time_difference]', $time_difference, $lang->def('_QUEST_TM2_DIFFERENCE_FROM_PREVIOUS'))
        . '&nbsp;&nbsp;&nbsp;'
        . '<input class="forma-button" type="submit" name="settime" value="' . $lang->def('_TEST_TM2_SETTIME') . '" />'
        . '</div><br />'
        . '<div class="align_right">'
        . '<input class="forma-button" type="submit" name="saveandexit" value="' . $lang->def('_SAVE') . '" />'
        . '</div>'
        . '</form>'
        . '</div>', 'content');
}

// XXX: defpoint
function defpoint()
{
    checkPerm('view', false, 'storage');

    $lang = Tangerine365Language::createInstance('test');

    require_once _base_ . '/lib/lib.form.php';

    $idTest = importVar('idTest', true, 0);
    $back_url = urldecode(importVar('back_url'));
    $url_coded = htmlentities(urlencode($back_url));

    list($title, $description, $point_type, $point_required) = sql_fetch_row(sql_query('
    SELECT title, description, point_type, point_required
    FROM ' . $GLOBALS['prefix_lms'] . "_test
    WHERE idTest = '" . $idTest . "'"));

    $query_question = '
    SELECT q.idQuest, q.type_quest, t.type_file, t.type_class, q.title_quest, q.difficult
    FROM %lms_testquest AS q JOIN ' . $GLOBALS['prefix_lms'] . "_quest_type AS t
    ON q.type_quest = t.type_quest
    WHERE q.idTest = '" . (int)$idTest . "' ";
    $query_question .= ' ORDER BY q.sequence';
    $re_quest = sql_query($query_question);

    $max_score = 0;
    while (list($idQuest, $type_quest, $type_file, $type_class, $title_quest, $difficult) = sql_fetch_row($re_quest)) {
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/question/' . $type_file);
        $quest_obj = new $type_class($idQuest);

        $max_score += $quest_obj->getMaxScore();
    }

    $header_data = getTestHeaderData($idTest, $back_url, 'defpoint');
    $template_data = array_merge($header_data, [
        'point_required' => $point_required ? $point_required : '0.0',
        'point_type' => (int)$point_type,
        'max_score' => $max_score,
    ]);

    $rendered_html = \Tangerine365\appCore\Template\TwigManager::getInstance()->render(
        'test_scores_management.html.twig',
        $template_data,
        _templates_ . '/standard/layout/appLms/test'
    );

    $GLOBALS['page']->add('<div class="p-3">' . $rendered_html . '</div>', 'content');
}

// XXX: updatemodality
function updatepoint()
{
    checkPerm('view', false, 'storage');

    $lang = Tangerine365Language::createInstance('test');

    $idTest = importVar('idTest', true, 0);
    $back_url = urldecode(importVar('back_url'));
    $url_coded = htmlentities(urlencode($back_url));
    $max_score = _getTestMaxScore($idTest);

    if (!sql_query('
    UPDATE ' . $GLOBALS['prefix_lms'] . "_test
    SET point_required = '" . $_REQUEST['point_required'] . "',
        point_type = '" . ($_REQUEST['point_type'] ? $_REQUEST['point_type'] : 0) . "' ,
        score_max = " . (int)$max_score . "
    WHERE idTest = '$idTest'")) {
        UIFeedback::error($lang->def('_OPERATION_FAILURE'));
        defpoint();

        return;
    }

    Util::jump_to('index.php?modname=test&op=modtestgui&idTest=' . $idTest . '&back_url=' . $url_coded);
}

// XXX: modassignpoint
function modassignpoint()
{
    checkPerm('view', false, 'storage');

    $lang = Tangerine365Language::createInstance('test');

    require_once _base_ . '/lib/lib.table.php';
    require_once _base_ . '/lib/lib.form.php';

    $idTest = importVar('idTest', true, 0);
    $back_url = urldecode(importVar('back_url'));
    $url_coded = htmlentities(urlencode($back_url));

    //jump back
    if (isset($_REQUEST['back_to_home'])) {
        Util::jump_to('index.php?modname=test&op=modtestgui&idTest=' . $idTest . '&back_url=' . $url_coded);
    }

    //save new score ------------------------------------------------
    if (isset($_REQUEST['saveandexit'])) {
        $query_question = '
        SELECT q.idQuest, q.type_quest, t.type_file, t.type_class
        FROM %lms_testquest AS q JOIN ' . $GLOBALS['prefix_lms'] . "_quest_type AS t
        ON q.type_quest = t.type_quest
        WHERE q.idTest = '" . (int)$idTest . "'";
        $query_question .= ' ORDER BY q.sequence';
        $re_quest = sql_query($query_question);

        $score_assign = [];
        while (list($idQuest, $type_quest, $type_file, $type_class) = sql_fetch_row($re_quest)) {
            sql_query('
            UPDATE ' . $GLOBALS['prefix_lms'] . "_testquest
            SET difficult = '" . (int)$_REQUEST['new_difficult_quest'][$idQuest] . "'
            WHERE idTest = '" . $idTest . "' AND idQuest = '" . (int)$idQuest . "'");

            require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/question/' . $type_file);
            $quest_obj = new $type_class($idQuest);
            $score_assign[$idQuest] = $quest_obj->setMaxScore($_REQUEST['new_score_quest'][$idQuest]);
        }
    }

    list($test_title) = sql_fetch_row(sql_query('
    SELECT title
    FROM ' . $GLOBALS['prefix_lms'] . "_test
    WHERE idTest = '" . $idTest . "'"));

    list($tot_quest, $tot_difficult) = sql_fetch_row(sql_query('
    SELECT COUNT(*), SUM(difficult)
    FROM ' . $GLOBALS['prefix_lms'] . "_testquest
    WHERE idTest = '$idTest' AND type_quest <> 'break_page' AND type_quest <> 'title'"));

    $query_question = '
    SELECT q.idQuest, q.type_quest, t.type_file, t.type_class, q.title_quest, q.difficult
    FROM %lms_testquest AS q JOIN ' . $GLOBALS['prefix_lms'] . "_quest_type AS t
    ON  q.type_quest = t.type_quest
    WHERE q.idTest = '" . (int)$idTest . "'";
    $query_question .= ' ORDER BY q.sequence';
    $re_quest = sql_query($query_question);

    $GLOBALS['page']->add(getTitleArea($lang->def('_TEST_SECTION'), 'test')
        . '<div class="std_block">'
        . getBackUi('index.php?modname=test&amp;op=defpoint&amp;idTest=' . $idTest . '&amp;back_url=' . $url_coded, $lang->def('_BACK'))

        . '<form method="post" action="index.php?modname=test&amp;op=modassignpoint">'
        . '<input type="hidden" id="authentic_request_test" name="authentic_request" value="' . Util::getSignature() . '" />'

        . '<fieldset class="fieldset_std">'
        . '<legend>' . $lang->def('_TEST_TM2_CAPTIONSETTIME') . '</legend>'
        . '<div class="row"><div class="col-md-12">'
        . '<input type="hidden" name="idTest" value="' . $idTest . '" />'
        . '<input type="hidden" name="back_url" value="' . $url_coded . '" />', 'content');

    //table header---------------------------------------------------
    $tab_quest = new Table(0, $lang->def('_TEST_SUMMARY'), $lang->def('_TEST_SUMMARY'));
    $tab_quest->setColsStyle(['image', 'image', '', 'image', 'image']);
    $tab_quest->addHead([
        $lang->def('_TEST_QUEST_ORDER'),
        $lang->def('_TYPE'),
        $lang->def('_QUESTION'),
        $lang->def('_DIFFICULTY'),
        $lang->def('_SCORE'),
    ]);

    $i = 1;
    $effective_tot_score = $effective_difficult = 0;
    //table body--------------------------------------------------------

    while (list($idQuest, $type_quest, $type_file, $type_class, $title_quest, $difficult) = sql_fetch_row($re_quest)) {
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/question/' . $type_file);
        $quest_obj = new $type_class($idQuest);

        if (isset($_REQUEST['new_score_quest'][$idQuest])) {
            //loading new time form previous page
            $difficult = $_REQUEST['new_difficult_quest'][$idQuest];
            $quest_score = $quest_obj->getRealMaxScore($_REQUEST['new_score_quest'][$idQuest], true);
        } elseif (isset($_REQUEST['point_assignement'])) {
            //calculate new time from deftime page
            switch ($_REQUEST['point_assignement']) {
                case '0':
                    $quest_score = $quest_obj->getRealMaxScore(round(round((float)$_REQUEST['new_assigned_score'] / $tot_difficult, 2) * $difficult), 2);
                    //$quest_score = (( $_REQUEST['new_assigned_score'] / $tot_difficult ) * $difficult ), 2;

                    break;
                case '1':
                    $quest_score = $quest_obj->getRealMaxScore(round((float)$_REQUEST['new_assigned_score'] / $tot_quest, 2));
                    //$quest_score = round(( $_REQUEST['new_assigned_score'] / $tot_quest ), 2);

                    break;
                case '2':
                    $quest_score = $quest_obj->getMaxScore();

                    break;
            }
        }

        $content = [
            $i++,
            $lang->def('_QUEST_ACRN_' . strtoupper($type_quest)),
            $title_quest,
        ];

        if (isset($score_assign)) {
            $content[] = ($difficult ? $difficult : '&nbsp;');

            if ($difficult) {
                $content[] = ($score_assign[$idQuest] != $_REQUEST['new_score_quest'][$idQuest] ? $score_assign[$idQuest] . '&nbsp;<span class="font_red">*</span>' : $score_assign[$idQuest]);
            } else {
                $content[] = '&nbsp;';
            }
        } else {
            $content[] = ($difficult ?
                '<label for="new_difficult_quest_' . $idQuest . '">' . $lang->def('_QUEST_TM2_SETDIFFICULT') . '</label>'
                . Form::getInputDropdown(
                    '',
                    'new_difficult_quest_' . $idQuest,
                    'new_difficult_quest[' . $idQuest . ']',
                    [1 => 1, 2, 3, 4, 5],
                    $difficult,
                    ''
                ) :
                '&nbsp;');
            $content[] = ($difficult ?
                '<label for="new_difficult_quest_' . $idQuest . '">' . $lang->def('_QUEST_TM2_SETSCORE') . '</label>'
                . '<input type="text" id="new_score_quest_' . $idQuest . '" name="new_score_quest[' . $idQuest . ']" value="'
                . $quest_score . '" size="5" maxlength="200" alt="' . $lang->def('_QUEST_TM2_SETSCORE') . '" />' :
                '&nbsp;');
        }
        if ($difficult != 0) {
            $effective_difficult += $difficult;

            if (isset($score_assign)) {
                $effective_tot_score = round($effective_tot_score + $score_assign[$idQuest], 2);
            } else {
                $effective_tot_score = round($effective_tot_score + $quest_score, 2);
            }
        }
        $tab_quest->addBody($content);
    }
    $tab_quest->addBodyCustom('<tr class="line-top-bordered">'
        . '<td colspan="3" class="align_right">' . $lang->def('TOTAL') . '</td>'
        . '<td class="align_center">' . $effective_difficult . '</td>'
        . '<td class="align_center">' . $effective_tot_score . '</td>'
        . '</tr>');
    $GLOBALS['page']->add($tab_quest->getTable(), 'content');

    //command for this page---------------------------------------------
    if (isset($_REQUEST['new_assigned_score'])) {
        $previous_score = (float)$_REQUEST['new_assigned_score'];
        if ($previous_score < 0) {
            $previous_score = 0;
        }
        if ($previous_score > 100) {
            $previous_score = 100;
        }
    } else {
        $previous_score = (float)$_REQUEST['previous_score'];
    }
    $score_difference = round($effective_tot_score - $previous_score, 2);

    if ($score_difference < 0) {
        $score_difference = '<strong class="font_red">' . $score_difference . '<strong>';
    } else {
        $score_difference = '<strong>' . $score_difference . '<strong>';
    }

    $GLOBALS['page']->add('</div></div></fieldset>', 'content');
    if (!isset($score_assign)) {
        $GLOBALS['page']->add(
            '<div class="set_time_row">'
            . Form::getHidden('previous_score', 'previous_score', $effective_tot_score)
            . str_replace('[score_difference]', $score_difference, $lang->def('_QUEST_TM2_SCORE_DIFFERENCE_FROM_PREVIOUS'))
            . Form::getButton('setpoint', 'setpoint', $lang->def('_PREVIEW'), 'forma-button ')
            . '</div>'
            . Form::openButtonSpace()
            . Form::getButton('saveandexit', 'saveandexit', $lang->def('_SAVE'), 'forma-button')
            . Form::getButton('back_to_home', 'back_to_home', $lang->def('_UNDO'), 'forma-button')
            . Form::closeButtonSpace()
            . '</form>',
            'content'
        );
    } else {
        $GLOBALS['page']->add(
            '<div class="set_time_row">'
            . Form::getHidden('previous_score', 'previous_score', $effective_tot_score)
            . str_replace('[score_difference]', $score_difference, $lang->def('_QUEST_TM2_SCORE_DIFFERENCE_FROM_PREVIOUS'))
            . '</div>'
            . Form::openButtonSpace()
            . Form::getHidden('point_manual', 'point_assignement', 2)
            . Form::getButton('setpoint', 'setpoint', $lang->def('_TEST_BACK_TO_SETTIME'), 'forma-button')
            . Form::getButton('back_to_home', 'back_to_home', $lang->def('_SAVE'), 'forma-button')
            . Form::closeButtonSpace(),
            'content'
        );
    }

    $GLOBALS['page']->add('</div>', 'content');
}

function importquest()
{
    checkPerm('view', false, 'storage');
    $lang = Tangerine365Language::createInstance('test');

    $idTest = importVar('idTest', true, 0);
    $back_url = urldecode(importVar('back_url'));
    $back_coded = htmlentities(urlencode($back_url));

    $header_data = getTestHeaderData($idTest, $back_url, 'importquest');

    $template_data = array_merge($header_data, [
        'idTest' => $idTest,
        'back_url' => $back_url,
        'back_url_encoded' => $back_coded,
        'test_return_url' => 'index.php?modname=test&op=modtestgui&idTest=' . $idTest . '&back_url=' . $back_coded,
        'sample_template_url' => 'index.php?modname=test&op=download_csvtemplate&idTest=' . $idTest . '&back_url=' . $back_coded,
        'authentic_request' => Util::getSignature(),
    ]);

    $rendered_html = \Tangerine365\appCore\Template\TwigManager::getInstance()->render(
        'test_import.html.twig',
        $template_data,
        _templates_ . '/standard/layout/appLms/test'
    );

    $GLOBALS['page']->add('<div class="p-3">' . $rendered_html . '</div>', 'content');
}

function doimportquest()
{
    checkPerm('view', false, 'storage');
    $lang = Tangerine365Language::createInstance('test');

    $idTest = importVar('idTest', true, 0);
    $back_url = urldecode(importVar('back_url'));
    $back_coded = htmlentities(urlencode($back_url));

    require_once _lms_ . '/lib/lib.quest_bank.php';

    $qb_man = new QuestBankMan();

    $file_format = Tangerine365\lib\Get::req('file_format', DOTY_INT, 0);
    $file_encode = Tangerine365\lib\Get::req('file_encode', DOTY_ALPHANUM, 'utf-8');
    $autocreate_categories = Tangerine365\lib\Get::req('autocreate_categories', DOTY_BOOL, false);
    $import_file = !empty($_FILES['import_file']['tmp_name']) ? $_FILES['import_file']['tmp_name'] : null;

    if (!isset($_FILES['import_file']) || $_FILES['import_file']['error'] !== UPLOAD_ERR_OK) {
        \Tangerine365\lib\Tangerine365::addError('Please select a valid file to upload.');
        Util::jump_to('index.php?modname=test&op=importquest&idTest=' . $idTest . '&back_url=' . $back_coded);
    }

    $extension = strtolower(pathinfo($_FILES['import_file']['name'], PATHINFO_EXTENSION));
    if ($extension === 'csv') {
        $file_format = 1;
    } elseif ($extension === 'gift') {
        $file_format = 0;
    } elseif ($extension === 'zip') {
        $file_format = 1;
    }

    $import_result = $qb_man->import_quest($import_file, $file_format, $idTest, null, $autocreate_categories);
    fixQuestSequence();

    if (isset($import_result['error']) && $import_result['error'] === true) {
        \Tangerine365\lib\Tangerine365::addError(htmlspecialchars($import_result['message']));
        Util::jump_to('index.php?modname=test&op=importquest&idTest=' . $idTest . '&back_url=' . $back_coded);
    } else {
        $total_success = 0;
        if (is_array($import_result)) {
            foreach ($import_result as $i_result) {
                if (isset($i_result['success'])) {
                    $total_success += (int)$i_result['success'];
                }
            }
        }
        if ($total_success > 0) {
            \Tangerine365\lib\Tangerine365::addSuccess('Successfully imported ' . $total_success . ' questions.');
        } else {
            \Tangerine365\lib\Tangerine365::addSuccess('Questions imported successfully.');
        }
        Util::jump_to('index.php?modname=test&op=modtestgui&idTest=' . $idTest . '&back_url=' . $back_coded);
    }
}

function exportquest()
{
    checkPerm('view', false, 'storage');
    $lang = Tangerine365Language::createInstance('test');

    $idTest = importVar('idTest', true, 0);
    $back_url = urldecode(importVar('back_url'));
    $back_coded = htmlentities(urlencode($back_url));

    require_once _lms_ . '/lib/lib.quest_bank.php';
    $qb_man = new QuestBankMan();

    $file_format = Tangerine365\lib\Get::req('export_quest_select', DOTY_INT, 0);

    $quests = [];

    $re_quest = sql_query('
    SELECT idQuest, type_quest
    FROM ' . $GLOBALS['prefix_lms'] . "_testquest
    WHERE idTest = '$idTest'
    ORDER BY page, sequence");
    while (list($id_quest, $type_quest) = sql_fetch_row($re_quest)) {
        $quests[$id_quest] = $type_quest;
    }

    $quest_export = $qb_man->export_quest($quests, $file_format);

    $extension = $file_format === 0 ? '.txt' : '.csv';

    require_once _base_ . '/lib/lib.download.php';
    sendStrAsFile($quest_export, 'export_' . date('Y-m-d') . $extension);
}

function exportquestqb()
{
    checkPerm('view', false, 'storage');
    $lang = Tangerine365Language::createInstance('test');

    $idTest = importVar('idTest', true, 0);
    $back_url = urldecode(importVar('back_url'));
    $back_coded = htmlentities(urlencode($back_url));

    require_once _base_ . '/lib/lib.form.php';

    $form = new Form();
    require_once _lms_ . '/lib/lib.quest_bank.php';
    $qb_man = new QuestBankMan();
    $supported_format = $qb_man->supported_format();

    unset($supported_format[-1]);

    require_once _lms_ . '/lib/lib.questcategory.php';
    $quest_categories = [
        0 => $lang->def('_NONE'),
    ];
    $cman = new Questcategory();
    $arr = $cman->getCategory();
    foreach ($arr as $id_category => $name_category) {
        $quest_categories[$id_category] = $name_category;
    }
    unset($arr);

    $title = ['index.php?modname=test&op=modtestgui&idTest=' . $idTest . '&back_url=' . $back_coded => $lang->def('_TEST_SECTION'), $lang->def('_EXPORT')];
    cout(
        getTitleArea($title, 'quest_bank')
        . '<div class="std_block">'

        . $form->openForm('import_form', 'index.php?modname=test&op=doexportquestqb', false, false, 'multipart/form-data')

        . $form->openElementSpace()
        . '<input type="hidden" name="idTest" value="' . $idTest . '" />'
        . '<input type="hidden" name="back_url" value="' . $back_coded . '" />'
        . $lang->def('_EXPORT_TO_QUESTION_BANK')
        //.$form->getDropdown($lang->def('_QUEST_CATEGORY'), 'quest_category', 'quest_category', $quest_categories)
        . $form->closeElementSpace()

        . $form->openButtonSpace()
        . $form->getButton('save', 'save', $lang->def('_EXPORT'))
        . $form->getButton('undo', 'undo', $lang->def('_UNDO'))
        . $form->closeButtonSpace()
        . $form->closeForm()

        . '</div>',
        'content'
    );
}

function doexportquestqb()
{
    require_once _lms_ . '/lib/lib.quest_bank.php';

    $lang = Tangerine365Language::createInstance('test');
    $back_url = urldecode(importVar('back_url'));
    $back_coded = htmlentities(urlencode($back_url));
    $qb_man = new QuestBankMan();

    $quest_category = Tangerine365\lib\Get::req('quest_category', DOTY_INT, 0);
    $id_test = Tangerine365\lib\Get::pReq('idTest', DOTY_INT);

    if (isset($_REQUEST['undo'])) {
        Util::jump_to('index.php?modname=test&op=modtestgui&idTest=' . $id_test . '&back_url=' . $back_coded);
    }

    // Get quest from id test
    $reQuest = sql_query(' SELECT q.idQuest FROM %lms_testquest AS q WHERE q.idTest = ' . $id_test);

    while (list($idQuest) = sql_fetch_row($reQuest)) {
        $quest_selection[] = $idQuest;
    }

    if (is_array($quest_selection) && !empty($quest_selection)) {
        //Insert the question for the test
        $reQuest = sql_query('
                        SELECT q.idQuest, q.type_quest, t.type_file, t.type_class
                        FROM %lms_testquest AS q JOIN %lms_quest_type AS t
                        ON q.type_quest = t.type_quest
                        WHERE q.idQuest IN (' . implode(',', $quest_selection) . ')');

        while (list($idQuest, $type_quest, $type_file, $type_class) = sql_fetch_row($reQuest)) {
            require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/question/' . $type_file);
            $quest_obj = new $type_class($idQuest);
            $new_id = $quest_obj->copy(0);
        }
    }

    Util::jump_to('index.php?modname=test&op=modtestgui&idTest=' . $id_test . '&back_url=' . $back_coded);
}

function _getTestMaxScore($idTest)
{
    if ($idTest <= 0) {
        return false;
    }

    $query_question = 'SELECT q.idQuest, q.type_quest, t.type_file, t.type_class, q.title_quest, q.difficult '
        . ' FROM %lms_testquest AS q JOIN %lms_quest_type AS t ON q.type_quest = t.type_quest '
        . " WHERE q.idTest = '" . (int)$idTest . "' ORDER BY q.sequence";
    $re_quest = sql_query($query_question);

    $max_score = 0;
    while (list($idQuest, $type_quest, $type_file, $type_class, $title_quest, $difficult) = sql_fetch_row($re_quest)) {
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/question/' . $type_file);
        $quest_obj = new $type_class($idQuest);
        $max_score += $quest_obj->getMaxScore();
    }

    return $max_score;
}

function _adjustAllTestMaxScore()
{
    $query = 'SELECT * FROM %lms_test';
    $res = sql_query($query);
    if (!$res) {
        return;
    }

    while ($obj = sql_fetch_object($res)) {
        if ($obj->idTest) {
            $max_score = _getTestMaxScore($obj->idTest);
            if ($max_score !== false) {
                $query = 'UPDATE %lms_test SET score_max=' . (int)$max_score . ' WHERE idTest=' . (int)$obj->idTest;
                $res2 = sql_query($query);
            }
        }
    }
}

function feedbackman()
{
    checkPerm('view', false, 'storage');
    $res = '';

    require_once _lms_ . '/lib/lib.questcategory.php';
    require_once _lms_ . '/lib/lib.assessment_rule.php';

    $id_test = Tangerine365\lib\Get::gReq('idTest', DOTY_INT, 0);
    $back_url = urldecode(Tangerine365\lib\Get::gReq('back_url', DOTY_STRING));
    $url_encode = htmlentities(urlencode($back_url));
    $back_link_url = 'index.php?modname=test&amp;op=modtestgui&amp;idTest=' . $id_test . '&amp;back_url=' . $url_encode;
    $url_base = 'index.php?modname=test&idTest=' . $id_test . '&back_url=' . $url_encode . '&op=';

    $categories = Questcategory::getTestQuestionsCategories($id_test);
    unset($categories[0]);
    $categories[0] = Lang::t('_TEST_TOTAL_SCORE', 'test');

    $categories_data = [];
    if (!empty($categories)) {
        $asrule = new AssessmentRuleManager($id_test);
        $data = $asrule->getRules();

        foreach ($categories as $cat_id => $category_name) {
            $cat_rules = [];
            if (isset($data[$cat_id])) {
                foreach ($data[$cat_id] as $row) {
                    $cat_rules[] = [
                        'rule_id' => $row['rule_id'],
                        'from_score' => $row['from_score'],
                        'to_score' => $row['to_score'],
                        'feedback_txt' => stripslashes($row['feedback_txt']),
                        'edit_url' => $url_base . 'editfbkrule&item_id=' . $row['rule_id'],
                        'del_url' => $url_base . 'delfbkrule&item_id=' . $row['rule_id'] . '&confirm=1',
                    ];
                }
            }

            $categories_data[] = [
                'id' => $cat_id,
                'name' => $category_name,
                'add_url' => $url_base . 'addfbkrule&cat_id=' . $cat_id,
                'rules' => $cat_rules,
            ];
        }
    }

    $header_data = getTestHeaderData($id_test, $back_url, 'feedbackman');
    $template_data = array_merge($header_data, [
        'categories' => $categories_data,
    ]);

    $rendered_html = \Tangerine365\appCore\Template\TwigManager::getInstance()->render(
        'test_feedback_management.html.twig',
        $template_data,
        _templates_ . '/standard/layout/appLms/test'
    );

    $GLOBALS['page']->add('<div class="p-3">' . $rendered_html . '</div>', 'content');
}

function coursereportMan()
{
    checkPerm('view', false, 'storage');

    $lang = Tangerine365Language::createInstance('test');

    require_once _base_ . '/lib/lib.form.php';
    require_once _base_ . '/lib/lib.json.php';

    $idTest = importVar('idTest', true, 0);

    $back_url = urldecode(importVar('back_url'));
    $url_coded = htmlentities(urlencode($back_url));

    $GLOBALS['page']->add(
        getTitleArea($lang->def('_TEST_SECTION'), 'test')
        . '<div class="std_block">'
        . '<div class="title_big">' . $lang->def('_COURSEREPORT_MANAGEMENT') . '</div>'
        . getBackUi('index.php?modname=test&amp;op=modtestgui&amp;idTest=' . $idTest . '&amp;back_url=' . $url_coded, $lang->def('_BACK'))

        . Form::openForm('coursereportman', 'index.php?modname=test&amp;op=updatecoursereport')

        . Form::getOpenFieldset($lang->def('_TEST_MM_FIVE'))
        . Form::getHidden('idTest', 'idTest', $idTest)
        . Form::getHidden('back_url', 'back_url', $url_coded)
        . Form::getCloseFieldset()

        . '<br />',
        'content'
    );

    $GLOBALS['page']->add(
        '<div class="align_right">'
        . '<input class="button" type="submit" value="' . $lang->def('_SAVE') . '" />'
        . '</div>'
        . Form::closeForm()
        . getBackUi('index.php?modname=test&amp;op=modtestgui&amp;idTest=' . $idTest . '&amp;back_url=' . $url_coded, $lang->def('_BACK'))
        . '</div>',
        'content'
    );
}

function updatecoursereport()
{
    $lang = Tangerine365Language::createInstance('test');

    $idTest = importVar('idTest', true, 0);
    $back_url = urldecode(importVar('back_url'));
    $url_coded = htmlentities(urlencode($back_url));

    if (!$queryResponse) {
        \Tangerine365\lib\Tangerine365::addError($lang->def('_OPERATION_FAILURE'));
    }

    Util::jump_to('index.php?modname=test&op=modtestgui&idTest=' . $idTest . '&back_url=' . $url_coded);
}

function addfbkrule()
{
    checkPerm('view', false, 'storage');
    $res = '';

    require_once _lms_ . '/lib/lib.questcategory.php';
    require_once _lms_ . '/lib/lib.assessment_rule.php';

    $id_test = Tangerine365\lib\Get::gReq('idTest', DOTY_INT, 0);
    $cat_id = Tangerine365\lib\Get::gReq('cat_id', DOTY_INT, 0);
    $back_url = urldecode(Tangerine365\lib\Get::gReq('back_url', DOTY_STRING));
    $url_encode = htmlentities(urlencode($back_url));
    $url_base = 'index.php?modname=test&idTest=' . $id_test . '&back_url=' . $url_encode . '&op=';
    $back_link_url = $url_base . 'feedbackman';

    $asrule = new AssessmentRuleManager($id_test);

    $save = Tangerine365\lib\Get::pReq('save', DOTY_INT, 0);
    if ($save) {
        $asrule->save();
        Util::jump_to($url_base . 'feedbackman');
        exit();
    }

    $res .= getTitleArea([
            $back_link_url => Lang::t('_TEST_SECTION', 'test'),
            $url_base . 'feedbackman' => Lang::t('_FEEDBACK_MANAGEMENT', 'test'),
            Lang::t('_ADD_FEEDBACK_RULE', 'test'),
        ], 'test')
        . '<div class="std_block">'
        . getBackUi($back_link_url, Lang::t('_BACK'));

    $form_url = '';

    $data = [];
    $data['rule_id'] = false;
    $data['test_id'] = $id_test;
    $data['category_id'] = $cat_id;

    $res .= $asrule->getAddEditForm($form_url, $data);

    $res .= getBackUi($back_link_url, Lang::t('_BACK'))
        . '</div>';

    $GLOBALS['page']->add($res, 'content');
}

function editfbkrule()
{
    checkPerm('view', false, 'storage');
    $res = '';

    require_once _lms_ . '/lib/lib.questcategory.php';
    require_once _lms_ . '/lib/lib.assessment_rule.php';

    $rule_id = Tangerine365\lib\Get::gReq('item_id', DOTY_INT, 0);
    $id_test = Tangerine365\lib\Get::gReq('idTest', DOTY_INT, 0);
    $cat_id = Tangerine365\lib\Get::gReq('cat_id', DOTY_INT, 0);
    $back_url = urldecode(Tangerine365\lib\Get::gReq('back_url', DOTY_STRING));
    $url_encode = htmlentities(urlencode($back_url));
    $url_base = 'index.php?modname=test&idTest=' . $id_test . '&back_url=' . $url_encode . '&op=';
    $back_link_url = $url_base . 'feedbackman';

    $asrule = new AssessmentRuleManager($id_test);

    $save = Tangerine365\lib\Get::pReq('save', DOTY_INT, 0);
    if ($save) {
        $asrule->save();
        Util::jump_to($url_base . 'feedbackman');
        exit();
    }

    $res .= getTitleArea([
            $back_link_url => Lang::t('_TEST_SECTION', 'test'),
            $url_base . 'feedbackman' => Lang::t('_FEEDBACK_MANAGEMENT', 'test'),
            Lang::t('_MOD', 'test'),
        ], 'test')
        . '<div class="std_block">'
        . getBackUi($back_link_url, Lang::t('_BACK'));

    $form_url = '';

    $data = $asrule->getRuleInfo($rule_id);
    $res .= $asrule->getAddEditForm($form_url, $data);

    $res .= getBackUi($back_link_url, Lang::t('_BACK'))
        . '</div>';

    $GLOBALS['page']->add($res, 'content');
}

function delfbkrule()
{
    checkPerm('view', false, 'storage');
    $res = '';

    require_once _lms_ . '/lib/lib.questcategory.php';
    require_once _lms_ . '/lib/lib.assessment_rule.php';

    $rule_id = Tangerine365\lib\Get::gReq('item_id', DOTY_INT, 0);
    $id_test = Tangerine365\lib\Get::gReq('idTest', DOTY_INT, 0);
    $back_url = urldecode(Tangerine365\lib\Get::gReq('back_url', DOTY_STRING));
    $url_encode = htmlentities(urlencode($back_url));
    $url_base = 'index.php?modname=test&idTest=' . $id_test . '&back_url=' . $url_encode . '&op=';

    $asrule = new AssessmentRuleManager($id_test);

    if (Tangerine365\lib\Get::gReq('confirm', DOTY_INT, 0)) { //TODO: change me
        $asrule->delete($rule_id);
        Util::jump_to($url_base . 'feedbackman');
        exit();
    }
}

function deleteSelectedQuestions()
{
    checkPerm('view', false, 'storage');

    $lang = Tangerine365Language::createInstance('test');
    $getIdQuest = importVar('idQuest');
    $idQuestArray = (explode(",", $getIdQuest));
    $idQuestList = implode(',', array_map('intval', $idQuestArray));
    $idTest = importVar('idTest', true, 0);
    $back_url = urldecode(importVar('back_url'));
    $back_coded = htmlentities(urlencode($back_url));
    $get_questions = sql_query('SELECT idTest, idQuest, title_quest, type_quest, sequence
    FROM ' . $GLOBALS['prefix_lms'] . "_testquest
    WHERE idQuest  IN ($idQuestList) ORDER BY sequence DESC");

    while ($row = sql_fetch_assoc($get_questions)) {
        $seq = $row['sequence'];
        $quest = istanceQuest($row['type_quest'], $row['idQuest']);
        $quest->del();
        sql_query('
        UPDATE ' . $GLOBALS['prefix_lms'] . "_testquest
        SET sequence = sequence -1
        WHERE sequence > $seq");
    }

    fixPageSequence($idTest);

    $max_score = _getTestMaxScore($idTest);
    if ($max_score !== false) {
        $query = 'UPDATE %lms_test SET score_max=' . (int)$max_score . ' WHERE idTest=' . (int)$idTest;
        $res = sql_query($query);
    }
    triggerEvent($idTest, "Deleted Selected Questions");
    Util::jump_to('index.php?modname=test&op=modtestgui&idTest=' . $idTest . '&back_url=' . $back_coded);
}

function triggerEvent($idTest, $operation)
{
    $test_title = sql_fetch_row(sql_query("SELECT title FROM %lms_test WHERE idTest = '" . (int)$idTest . "'"));
    \Tangerine365\lib\Audit\AuditLog::recordLearningObject('Test Question Deletion', 'Questions removed from test', 'learning_object.question_deleted', 'test', (int)$idTest, $test_title[0] ?? null, [
        'context' => ['Operation' => $operation],
    ]);

}

function deleteAllQuestions()
{
    checkPerm('view', false, 'storage');

    $lang = Tangerine365Language::createInstance('test');

    $idTest = importVar('idTest', true, 0);
    $back_url = urldecode(importVar('back_url'));
    $back_coded = htmlentities(urlencode($back_url));

    $re_quest = sql_query('
    SELECT idTest, idQuest, title_quest, type_quest, sequence
    FROM ' . $GLOBALS['prefix_lms'] . "_testquest
    WHERE idTest = '$idTest'
    ORDER BY page, sequence");

    while ($row = sql_fetch_assoc($re_quest)) {
        $quest_obj = istanceQuest($row['type_quest'], $row['idQuest']);
        $quest_obj->del();
    }
    $max_score = _getTestMaxScore($idTest);
    if ($max_score !== false) {
        $query = 'UPDATE %lms_test SET score_max=' . (int)$max_score . ' WHERE idTest=' . (int)$idTest;
        $res = sql_query($query);
    }
    triggerEvent($idTest, "Deleted All Questions");
    Util::jump_to('index.php?modname=test&op=modtestgui&idTest=' . $idTest . '&back_url=' . $back_coded);
}

function downloadCSV()
{

    $idTest = importVar('idTest', true, 0);
    $back_url = urldecode(importVar('back_url'));
    $back_coded = htmlentities(urlencode($back_url));
    $file = Tangerine365\lib\Get::rel_path('files_lms') . "/templates/test_question_template.csv";
    if (file_exists($file)) {
        require_once _base_ . '/lib/lib.download.php';
        $csv = file_get_contents($file);
        if ($csv !== false) {
            sendStrAsFile($csv, basename($file), 'UTF-8');
        }
    }

    Util::jump_to('index.php?modname=test&op=modtestgui&idTest=' . $idTest . '&back_url=' . $back_coded);
}

// XXX: switch

if (isset($_REQUEST['import_quest'])) {
    $GLOBALS['op'] = 'importquest';
}
if (isset($_REQUEST['export_quest'])) {
    $GLOBALS['op'] = 'exportquest';
}
if (array_key_exists('export_quest_select', $_REQUEST) && $_REQUEST['export_quest_select'] == 5) {
    $GLOBALS['op'] = 'exportquestqb';
}

switch ($GLOBALS['op']) {
    case 'instest':
        instest();

        break;

    case 'modtest':
        modtest();

        break;
    case 'uptest':
        $idTest = importVar('idTest', true, 0);
        $db = \Tangerine365\db\DbConn::getInstance();
        $res = $db->query("SELECT obj_type FROM %lms_test WHERE idTest = '" . (int)$idTest . "'");
        $test_type = $db->fetch_row($res);
        $object_test = createLO($test_type[0], $idTest);
        uptest($object_test ? $object_test : null);

        break;

    case 'modtestgui':
        Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/lib/lib.elem_selector.js', true, true);
        if (isset($_GET['test_saved']) || isset($_REQUEST['test_saved'])) {
            //other enter
            $var_save = importVar('test_saved');
            $var_loaded = loadTestStatus($var_save);

            $idTest = $var_loaded['idTest'];
            $back_url = urlencode($var_loaded['back_url']);
            fixPageSequence($idTest);
        } else {
            $idTest = importVar('idTest', true, 0);
            $back_url = importVar('back_url');
        }
        $test_type = importVar('test_type', false, 'test');
        $db = \Tangerine365\db\DbConn::getInstance();
        $res = $db->query("SELECT obj_type FROM %lms_test WHERE idTest = '" . (int)$idTest . "'");
        $test_type = $db->fetch_row($res);
        $object_test = createLO($test_type[0], $idTest);

        $object_test->edit($idTest, urldecode($back_url));

        break;
    case 'coursereportman':
        coursereportMan();

        break;
    case 'updatecoursereport':
        updatecoursereport();

        break;
    case 'movequest':
        movequest();

        break;

    case 'movedown':
        movequestion('down');

        break;
    case 'moveup':
        movequestion('up');

        break;
    case 'fixsequence':
        fixQuestSequence();
        break;

    case 'addquest':
        addquest();

        break;
    case 'modquest':
        modquest();

        break;
    case 'delquest':
        delquest();

        break;

    //modality setting
    case 'defmodality':
        defmodality();

        break;
    case 'updatemodality':
        updatemodality();

        break;

    //time setting
    case 'deftime':
        deftime();

        break;
    case 'updatetime':
        updatetime();

        break;
    case 'modassigntime':
        modassigntime();

        break;

    //point setting
    case 'defpoint':
        defpoint();

        break;
    case 'updatepoint':
        updatepoint();

        break;
    case 'modassignpoint':
        modassignpoint();

        break;

    case 'importquest':
        importquest();

        break;
    case 'doimportquest':
        doimportquest();

        break;

    case 'exportquest':
        exportquest();

        break;

    case 'exportquestqb':
        exportquestqb();

        break;

    case 'doexportquestqb':
        doexportquestqb();

        break;

    case 'feedbackman':
        feedbackman();

        break;

    case 'addfbkrule':
        addfbkrule();

        break;

    case 'editfbkrule':
        editfbkrule();

        break;

    case 'delfbkrule':
        delfbkrule();

        break;

    case 'defrelation':
        defrelation();

        break;

    case 'clearquest':
        deleteAllQuestions();
        break;

    case 'deleteselectedquest':
        deleteSelectedQuestions();
        break;

    case 'download_csvtemplate':
        downloadCSV();
        break;


}
