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

    if (use1GovBranding()) {
        // 1Gov (Gov Knowledge learner design, page 9): the introduction in a panel, or an empty state
        $canEdit = checkPerm('mod', true);
        $editLink = '<a class="btn btn-' . (trim(strip_tags((string) $textof)) === '' ? 'primary' : 'default') . '" href="index.php?modname=htmlfront&amp;op=edithtml"><i data-lucide="pencil" aria-hidden="true"></i> Edit introduction</a>';
        $GLOBALS['page']->add(
            '<div class="std_block og-panel og-intro">'
            . (isset($_GET['saveok']) ? getResultUi($lang->def('_OPERATION_SUCCESSFUL')) : '')
            . '<header class="og-panel__head"><div><h2 class="og-panel__title">Introduction</h2><p class="og-panel__sub">What this course covers, who it is for and how long it takes.</p></div>'
            . ($canEdit && trim(strip_tags((string) $textof)) !== '' ? '<div class="og-panel__actions">' . $editLink . '</div>' : '') . '</header>'
            . (trim(strip_tags((string) $textof)) !== '' || preg_match('/<(img|video|iframe)\b/i', (string) $textof)
                ? '<div class="htmlfront_container">' . $textof . '</div>'
                : '<div class="og-empty"><span class="og-empty__icon"><i data-lucide="book-open-text" aria-hidden="true"></i></span>'
                  . '<p class="og-empty__title">No introduction yet</p>'
                  . '<p class="og-empty__text">' . ($canEdit ? 'Introduce the course: what learners will cover, who it is for and how long it takes.' : 'The course introduction will appear here once it is written.') . '</p>'
                  . ($canEdit ? $editLink : '') . '</div>')
            . '</div>', 'content');

        return;
    }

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

    if (use1GovBranding()) {
        // 1Gov (Gov Knowledge learner design, page 9): same form, fields and buttons (save / undo)
        $GLOBALS['page']->add(
            '<div class="std_block og-panel og-intro og-intro--edit">'
            . Form::openForm('formnotes', 'index.php?modname=htmlfront&amp;op=edithtml')
            . '<header class="og-panel__head"><div><h2 class="og-panel__title">Edit introduction</h2><p class="og-panel__sub">This text is shown to learners on the course\'s Introduction tab.</p></div>'
            . '<div class="og-panel__actions"><a class="btn btn-default" href="index.php?modname=htmlfront&amp;op=showhtml"><i data-lucide="arrow-left" aria-hidden="true"></i> Back to course</a></div></header>'
            . ($error ? getErrorUi($lang->def('_ERROR_IN_SAVE')) : '')
            . Form::getTextarea('Text', 'description', 'description', importVar('description', false, $textof))
            . '<footer class="og-intro__footer">'
            . '<button type="submit" class="btn btn-default" id="undo" name="undo" value="1">Cancel</button>'
            . '<button type="submit" class="btn btn-primary" id="save" name="save" value="1"><i data-lucide="check" aria-hidden="true"></i> Save introduction</button>'
            . '</footer>'
            . Form::closeForm()
            . '</div>', 'content');

        return;
    }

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
