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

if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous()) {
    exit('You cannot access as anonymous');
}

function showhtml()
{
    checkPerm('view');

    $lang = Tangerine365Language::createInstance('htmlfront', 'lms');
    $idCourse = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
    $query = '
	SELECT textof
	FROM ' . $GLOBALS['prefix_lms'] . "_htmlfront
	WHERE id_course = '" . $idCourse . "'";
    $re_htmlfront = sql_query($query);
    list($textof) = sql_fetch_row($re_htmlfront);

    $GLOBALS['page']->add(
        getTitleArea($lang->def('_HTMLFRONT'), 'htmlfront')
        . '<div class="std_block">'
        . (isset($_GET['saveok'])
            ? getResultUi($lang->def('_OPERATION_SUCCESSFUL'))
            : '')
        . '<div class="htmlfront_container">'
        . $textof
        . '</div>'

        . (checkPerm('mod', true)
            ? '<p class="table-container-below">'
                . '<a class="infomod" href="index.php?modname=htmlfront&amp;op=edithtml" title="' . $lang->def('_MOD') . '">'
                . '<i data-lucide="pencil" class="me-1"></i>'
                . $lang->def('_MOD') . '</a></p>'
            : '')
        . '</div>', 'content');
}

function edithtml()
{
    checkPerm('mod');

    require_once _base_ . '/lib/lib.form.php';
    $idCourse = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
    $query = '
	SELECT textof
	FROM ' . $GLOBALS['prefix_lms'] . "_htmlfront
	WHERE id_course = '" . $idCourse . "'";
    $re_htmlfront = sql_query($query);

    $error = false;
    if (isset($_REQUEST['save'])) {
        useFilteredRequest(['description']);
        if (sql_num_rows($re_htmlfront) > 0) {
            $upd_query = '
			UPDATE ' . $GLOBALS['prefix_lms'] . "_htmlfront
			SET textof = '" . sanitizeData($_REQUEST['description']) . "'
			WHERE id_course = '" . $idCourse . "'";
            $re = sql_query($upd_query);
        } else {
            $ins_query = '
			INSERT INTO ' . $GLOBALS['prefix_lms'] . "_htmlfront
			( id_course, textof) VALUES
			( 	'" . $idCourse . "',
				'" . sanitizeData($_REQUEST['description']) . "' )";
            $re = sql_query($ins_query);
        }
        if ($re) {
            Events::trigger('core.logger.activitylog', [
                'action' => 'HTML Front Introduction Learning Object Creation',
                'details' => "HTML Front Introduction Learning Object Created: <br>" .
                            "Course ID: $idCourse <br>",
                'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
                'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
                'other_info' => ''
        ]);
            Util::jump_to('index.php?modname=htmlfront&amp;op=showhtml&amp;saveok=1');
        } else {
            $error = true;
        }
    }

    $lang = Tangerine365Language::createInstance('htmlfront', 'lms');

    list($textof) = sql_fetch_row($re_htmlfront);

    $title_page = [
        'index.php?modname=htmlfront&amp;op=showhtml' => $lang->def('_HTMLFRONT'),
        $lang->def('_MOD'),
    ];
    $GLOBALS['page']->add(
        getTitleArea($title_page, 'htmlfront')
        . '<div class="std_block">'
        . getBackUi('index.php?modname=htmlfront&amp;op=showhtml', $lang->def('_BACK'))
        . ($error
            ? getErrorUi($lang->def('_ERROR_IN_SAVE'))
            : '')
        . Form::openForm('formnotes', 'index.php?modname=htmlfront&amp;op=edithtml')
        . Form::openElementSpace()
        . Form::getTextarea($lang->def('_TEXTOF'), 'description', 'description',
            importVar('description', false, $textof))
        . Form::closeElementSpace()

        . Form::openButtonSpace()
        . Form::getButton('save', 'save', $lang->def('_SAVE'))
        . Form::getButton('undo', 'undo', $lang->def('_UNDO'))
        . Form::closeButtonSpace()
        . Form::closeForm()
        . '</div>', 'content');
}

// dispatch function ================================================== //

function htmlfrontDispatch($op)
{
    if (isset($_POST['undo'])) {
        $op = 'showhtml';
    }

    switch ($op) {
        case 'showhtml': showhtml(); break;
        case 'edithtml': edithtml(); break;
    }
}
