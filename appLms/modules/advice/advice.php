<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2022 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous()) {
    accessDenied();
}

/** @noinspection PhpUnusedLocalVariableInspection
 * @noinspection PhpUnusedLocalVariableInspection
 */
/**
 * Ids of the announcements addressed to the current user (or their groups) that they have not archived,
 * across courses (callers filter by course).
 */
function unreadAdviceIds()
{
    $user_idst = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getArrSt(); // $acl->getUserGroupsST(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());

    $query_my_advice = 'SELECT DISTINCT idAdvice FROM %lms_adviceuser
		WHERE ( idUser IN ( ' . implode(',', $user_idst) . " ) AND COALESCE(archivied, '0') = '0' )";

    $re_my_advice = sql_query($query_my_advice);

    $advice_all = [];
    foreach ($re_my_advice as $row) {
        $advice_all[$row['idAdvice']] = $row['idAdvice'];
    }
    $query_my_arch_advice = "SELECT DISTINCT idAdvice FROM %lms_adviceuser
		WHERE idUser = '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "' AND COALESCE(archivied, '0') = '1'";
    $re_my_arch_advice = sql_query($query_my_arch_advice);

    foreach ($re_my_arch_advice as $row) {
        $advice_arch[] = $row['idAdvice'];
    }
    if (isset($advice_arch) && is_array($advice_arch)) {
        $advice_all = array_diff($advice_all, $advice_arch);
    }

    return $advice_all;
}

/** Unread announcements of the current course (the 1Gov "Not read" tab count). */
function unreadAdviceCount()
{
    $ids = unreadAdviceIds();
    if (empty($ids)) {
        return 0;
    }
    $idCourse = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
    list($count) = sql_fetch_row(sql_query("SELECT COUNT(DISTINCT idAdvice) FROM %lms_advice WHERE idCourse='" . (int) $idCourse . "' AND idAdvice IN ( " . implode(',', array_map('intval', $ids)) . ' )'));

    return (int) $count;
}

/** 1Gov empty state for the announcement lists. */
function adviceEmptyState($title, $text, $canAdd)
{
    return '<div class="og-empty"><span class="og-empty__icon"><i data-lucide="megaphone" aria-hidden="true"></i></span>'
        . '<p class="og-empty__title">' . $title . '</p><p class="og-empty__text">' . $text . '</p>'
        . ($canAdd ? '<a class="btn btn-default" href="index.php?modname=advice&amp;op=addadvice"><i data-lucide="file-plus-2" aria-hidden="true"></i> Add announcement</a>' : '')
        . '</div>';
}

function adviceList()
{
    require_once _base_ . '/lib/lib.navbar.php';
    require_once _base_ . '/lib/lib.table.php';
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $lang = Tangerine365Language::createInstance('advice');
    $mod_perm = checkPerm('mod', true);
    $out = $GLOBALS['page'];
    $out->setWorkingZone('content');

    $nav_bar = new NavBar('ini', Tangerine365\lib\Get::sett('visuItem'), 0);
    $nav_bar->setLink('index.php?modname=advice&amp;op=advice&amp;tab=advice');
    $ini = $nav_bar->getSelectedElement();

    $advice_all = unreadAdviceIds();
    $onegov = useNewUi();

    if (isset($_GET['result'])) {
        switch ($_GET['result']) {
            case 'ok':
                $out->add(getResultUi($lang->def('_OPERATION_SUCCESSFUL')));
                break;
            case 'err':
                $out->add(getErrorUi($lang->def('_ERR_INSERT')));
                break;
            case 'err_user':
                $out->add(getErrorUi($lang->def('_OPERATION_FAILURE')));
                break;
        }
    }
    if (!empty($advice_all)) {
        $query_advice = "
			SELECT idAdvice, posted, title, description, important, author
			FROM %lms_advice
			WHERE idCourse='" . $session->get('idCourse') . "' AND idAdvice IN ( " . implode(',', $advice_all) . " )
			ORDER BY posted DESC
			OFFSET $ini ROWS FETCH NEXT " . Tangerine365\lib\Get::sett('visuItem') . " ROWS ONLY ";
        $re_advice = sql_query($query_advice);

        list($numofadvice) = sql_fetch_row(sql_query("
			SELECT COUNT(DISTINCT idAdvice)
			FROM %lms_advice
			WHERE idCourse='" . $session->get('idCourse') . "' AND idAdvice IN ( " . implode(',', $advice_all) . ' )'));
        $nav_bar->setElementTotal($numofadvice);

        if (sql_num_rows($re_advice) >= 1 && $mod_perm && !$onegov) { // 1Gov: "Add announcement" is in the panel head
            $out->add('<div class="table-container-over">'
                . '<a" href="index.php?modname=advice&amp;op=addadvice" title="' . $lang->def('_ADD_ADVICE') . '">'
                . '<i data-lucide="file-plus-2" class="me-5"></i>'
                . '<span>' . $lang->def('_ADD_ADVICE') . '</span></a>'
                . '</div>');
        }
        while (list($idA, $posted, $title, $description, $impo, $author) = sql_fetch_row($re_advice)) {
            $out->add('<div class="list_block">'
                . '<h2 class="heading">');
            if ($impo) {
                $out->add('<i data-lucide="circle-alert" class="text-warning me-1" title="' . $lang->def('_IMPORTANT') . '"></i>');
            } else {
                $out->add('');
            }
            $out->add($title . '</h2>'
                . '<div class="content"><p class="publish-date">' . Format::date($posted) . '</p>'
                . $description
                . '</div>'

                . '<div class="actions">'
                . '<ul class="link_list_inline">'
                . '<li><a href="index.php?modname=advice&amp;op=archiveadvice&amp;idAdvice=' . $idA . '" title="' . $lang->def('_ARCHIVE_THIS_ADVICE') . ' : ' . $title . '">'
                . '<i data-lucide="archive" class="me-1"></i>'
                . $lang->def('_ALT_ARCHIVE') . '</a></li>');
            if ($mod_perm) {
                $out->add('<li><a href="index.php?modname=advice&amp;op=modreader&amp;id_advice=' . $idA . '&amp;load=1" title="' . $lang->def('_VIEW_PERMISSION') . ' : ' . $title . '">'
                    . '<i data-lucide="user-plus" class="me-1"></i>Assign User</a></li>'
                    . '<li><a href="index.php?modname=advice&amp;op=modadvice&amp;idAdvice=' . $idA . '" title="' . $lang->def('_MOD') . ' : ' . $title . '">'
                    . '<i data-lucide="pencil" class="me-1"></i>'
                    . $lang->def('_MOD') . '</a></li>'
                    . '<li><a href="index.php?modname=advice&amp;op=deladvice&amp;idAdvice=' . $idA . '" title="' . $lang->def('_DEL') . ' : ' . $title . '">'
                    . '<i data-lucide="trash-2" class="me-1"></i>'
                    . $lang->def('_DEL') . '</a></li>');
            }
            $out->add(
                '</ul>'
                    . '</div>'
                    . '</div>'
            );
        }
    }

    if ($onegov && empty($numofadvice)) {
        $out->add(adviceEmptyState('You’re all caught up', 'There are no unread announcements for this course. Older ones are under History.', $mod_perm));
    }
    if ($mod_perm && !$onegov) {
        cout('<br/><div class="table-container-below">
			<a href="index.php?modname=advice&amp;op=addadvice" title="' . $lang->def('_ADD_ADVICE') . '">
			<i data-lucide="file-plus-2" class="me-1"></i><span>' . $lang->def('_ADD_ADVICE') . '</span></a>
		</div>', 'content');

        require_once _base_ . '/lib/lib.dialog.php';
        setupHrefDialogBox('a[href*=deladvice]');
    }
    if ($mod_perm && $onegov) {
        require_once _base_ . '/lib/lib.dialog.php';
        setupHrefDialogBox('a[href*=deladvice]');
    }
    $form = new Form();
    $out->add($nav_bar->getNavBar($ini));
}

function archiveList()
{
    require_once _base_ . '/lib/lib.table.php';
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $lang = Tangerine365Language::createInstance('advice');
    $mod_perm = checkPerm('mod', true);
    $out = $GLOBALS['page'];
    $out->setWorkingZone('content');

    $nav_bar = new NavBar('ini', Tangerine365\lib\Get::sett('visuItem'), 0, 'button');
    $ini = $nav_bar->getSelectedElement();

    $query_my_arch_advice = '
		SELECT DISTINCT idAdvice
		FROM ' . $GLOBALS['prefix_lms'] . "_adviceuser
		WHERE idUser = '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "' AND COALESCE(archivied, '0') = '1'";
    $re_my_arch_advice = sql_query($query_my_arch_advice);
    while (list($id) = sql_fetch_row($re_my_arch_advice)) {
        $advice_arch[] = $id;
    }


    if (isset($_GET['result'])) {
        switch ($_GET['result']) {
            case 'ok':
                $out->add(getResultUi($lang->def('_OPERATION_SUCCESSFUL')));
                break;
            case 'err':
                $out->add(getErrorUi($lang->def('_ERR_INSERT')));
                break;
            case 'err_user':
                $out->add(getErrorUi($lang->def('_OPERATION_FAILURE')));
                break;
        }
    }


    if (!empty($advice_arch)) {
        $query_advice = '
			SELECT idAdvice, posted, title, description, important, author
			FROM ' . $GLOBALS['prefix_lms'] . "_advice
			WHERE idCourse='" . $session->get('idCourse') . "' AND idAdvice IN ( " . implode(',', $advice_arch) . " )
			ORDER BY posted DESC
			LIMIT $ini," . Tangerine365\lib\Get::sett('visuItem');
        $re_advice = sql_query($query_advice);

        list($numofadvice) = sql_fetch_row(sql_query('
			SELECT COUNT(DISTINCT idAdvice)
			FROM ' . $GLOBALS['prefix_lms'] . "_advice
			WHERE idCourse='" . $session->get('idCourse') . "' AND idAdvice IN ( " . implode(',', $advice_arch) . ' )'));
        $nav_bar->setElementTotal($numofadvice);

        while (list($idA, $posted, $title, $description, $impo, $author) = sql_fetch_row($re_advice)) {
            $out->add('<div class="list_block">'
                . '<h2 class="heading">');
            if ($impo) {
                $out->add('<img src="' . getPathImage() . 'standard/important.png" alt="' . $lang->def('_IMPORTANT') . '" /> ');
            } else {
                $out->add('');
            }
            $out->add($title . '</h2>'
                . '<div class="content"><p class="publish-date">' . Format::date($posted) . '</p>'
                . $description
                . '</div>'
                . '<div class="actions">');
            if ($mod_perm) {
                $out->add(
                    '<ul class="link_list_inline">'
                        . '<li><a class="ico-action subs_users" href="index.php?modname=advice&amp;op=modreader&amp;id_advice=' . $idA . '&amp;load=1" title="' . $lang->def('_VIEW_PERMISSION') . ' : ' . $title . '"><i data-lucide="users" aria-hidden="true"></i>'
                        . '<span>' . $lang->def('_MOD') . '</span></a></li>'
                        . '<li><a class="ico-action subs_mod" href="index.php?modname=advice&amp;op=modadvice&amp;idAdvice=' . $idA . '" title="' . $lang->def('_MOD') . ' : ' . $title . '"><i data-lucide="pencil" aria-hidden="true"></i>'
                        . '<span>' . $lang->def('_MOD') . '</span></a></li>'
                        . '<li><a class="ico-action subs_del" href="index.php?modname=advice&amp;op=deladvice&amp;idAdvice=' . $idA . '" title="' . $lang->def('_DEL') . ' : ' . $title . '"><i data-lucide="trash-2" aria-hidden="true"></i>'
                        . '<span>' . $lang->def('_DEL') . '</span></a></li>'
                        . '</ul>'
                );

                require_once _base_ . '/lib/lib.dialog.php';
                setupHrefDialogBox('a[href*=deladvice]');
            }
            $out->add('</div>'
                . '</div><br />');
        }
    }

    if (useNewUi() && empty($advice_arch)) {
        $out->add(adviceEmptyState('No announcements in History', 'Announcements you have read and archived appear here.', false));
    }
    $form = new Form();
    $out->add($form->getHidden('archive_status', 'archive_status', '1')
        . $nav_bar->getNavBar($ini));
}

/** @noinspection PhpUnusedLocalVariableInspection */
function advice()
{
    checkPerm('view');

    require_once _base_ . '/lib/lib.tab.php';
    require_once _base_ . '/lib/lib.form.php';

    $active_tab = Tangerine365\lib\Get::req('tab', DOTY_ALPHANUM, 'advice');

    $lang = Tangerine365Language::createInstance('advice');
    $mod_perm = checkPerm('mod', true);
    $out = $GLOBALS['page'];
    $out->setWorkingZone('content');

    if (useNewUi()) {
        // 1Gov (Gov Knowledge learner design, page 10): one panel, segmented Not read / History tabs
        $unread = unreadAdviceCount();
        cout('<div class="std_block og-panel og-advice">'
            . '<header class="og-panel__head"><div><h2 class="og-panel__title">Announcements</h2><p class="og-panel__sub">Updates and notices shared with everyone on this course.</p></div>'
            . ($mod_perm ? '<div class="og-panel__actions"><a class="btn btn-primary" href="index.php?modname=advice&amp;op=addadvice"><i data-lucide="plus" aria-hidden="true"></i> Add announcement</a></div>' : '')
            . '</header>'
            . '<nav class="og-segmented og-advice__tabs" aria-label="Announcements">'
            . '<a href="index.php?modname=advice&amp;op=advice&amp;tab=advice"' . ($active_tab == 'advice' ? ' class="is-active" aria-current="page"' : '') . '><i data-lucide="mail" aria-hidden="true"></i> ' . Lang::t('_UNREAD', 'advice') . ' <span class="og-segmented__count">' . $unread . '</span></a>'
            . '<a href="index.php?modname=advice&amp;op=advice&amp;tab=archive"' . ($active_tab == 'archive' ? ' class="is-active" aria-current="page"' : '') . '><i data-lucide="history" aria-hidden="true"></i> ' . Lang::t('_HISTORY', 'advice') . '</a>'
            . '</nav><div class="og-advice__list">', 'content');
        $active_tab == 'archive' ? archiveList() : adviceList();
        cout('</div></div>', 'content');

        return;
    }

    $out->add(
        getTitleArea($lang->def('_ADVICE'), 'advice')
    );

    cout('<br><div class="yui-navset yui-navset-top tab_block">
		<ul class="nav nav-tabs">
			<li class="first ' . ($active_tab == 'advice' ? 'active' : '') . '">
				<a href="index.php?modname=advice&amp;op=advice&amp;tab=advice">
					<em>' . Lang::t('_UNREAD', 'advice') . '</em>
				</a>
			</li>
			<li class="' . ($active_tab == 'archive' ? 'active' : '') . '">
				<a href="index.php?modname=advice&amp;op=advice&amp;tab=archive">
					<em>' . Lang::t('_HISTORY', 'advice') . '</em>
				</a>
			</li>
		</ul>
		<div class="yui-content">');
    switch ($active_tab) {
        case 'advice':
                adviceList();

            break;
        case 'archive':
                archiveList();

            break;
    }

    cout('<div class="nofloat"></div>
		</div>
	</div>');
}

function addadvice()
{
    checkPerm('mod');
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    require_once _base_ . '/lib/lib.form.php';
    $lang = Tangerine365Language::createInstance('advice');
    $form = new Form();

    //finding group
    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
    $db_groups = $acl_man->getBasePathGroupST('/lms/course/' . $session->get('idCourse') . '/group/', true);
    $groups = [];
    $groups['me'] = $lang->def('_YOUONLY');
    foreach ($db_groups as $idst => $groupid) {
        $groupid = substr($groupid, strlen('/lms/course/' . $session->get('idCourse') . '/group/'));
        if ($groupid == 'alluser') {
            $groupid = $lang->def('_ALL');
            $sel = $idst;
        }
        $groups[$idst] = $groupid;
    }
    $groups['sel_user'] = $lang->def('_MANUAL_USER_SEL');
    $title = [
        'index.php?modname=advice&amp;op=advice' => $lang->def('_ADVICE'),
        $lang->def('_ADD_ADVICE'),
    ];

    $GLOBALS['page']->add(getTitleArea($title, 'advice')
        . '<div class="std_block">'
        . getBackUi('index.php?modname=advice&amp;op=advice', $lang->def('_BACK'))
        . $form->openForm('adviceform', 'index.php?modname=advice&amp;op=insadvice')
        . $form->openElementSpace()
        . $form->getTextfield($lang->def('_TITLE'), 'title', 'title', 255, $lang->def('_NOTITLE'))
        . $form->getCheckbox($lang->def('_MARK_AS_IMPORTANT'), 'impo', 'impo', 1)
        . $form->getTextarea($lang->def('_DESCRIPTION'), 'description', 'description', $lang->def('_DESCRIPTION'))

        . $form->getDropDown($lang->def('_RECIPIENTS'), 'group', 'idGroup', $groups, $sel)
        . $form->closeElementSpace()
        . $form->openButtonSpace()
        . $form->getButton('addadvice', 'addadvice', $lang->def('_INSERT'), false, 'onclick="showMsg(\'' . $lang->def('_WAITING') . '\');"')
        . $form->getButton('undo', 'undo', $lang->def('_UNDO'), 'forma-button forma-button-v1')
        . $form->closeButtonSpace()
        . $form->closeForm()
        . '</div>', 'content');
}

function insadvice()
{
    checkPerm('mod');
    useFilteredRequest(['title', 'description']);
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    if ($_REQUEST['title'] == '') {
        $_REQUEST['title'] = Lang::t('_NOTITLE');
    }
    if (isset($_REQUEST['impo'])) {
        $impo = 1;
    } else {
        $impo = '0';
    }

    // Fix Vulnerability CVE-2023-46693
    $_REQUEST['title'] = Tangerine365\lib\Get::filter($_REQUEST['title'], DOTY_STRING);

    $description = sql_encodeStringForDB($_REQUEST["description"]);

    $queryIns = sprintf(
        "
        INSERT INTO %s_advice
        (idCourse, author, title, description, posted, important)
        VALUES (%d, %d, '%s', %s, '%s', %d)
        ",
        $GLOBALS['prefix_lms'],
        (int)$session->get('idCourse'),
        (int)\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(),
        sanitizeData($_REQUEST['title']),
        $description,
        date('Y-m-d H:i:s'),
        (int)$impo
    );


    if (!sql_query($queryIns)) {
        Util::jump_to('index.php?modname=advice&op=advice&result=err');
    }
    list($id_advice) = sql_fetch_row(sql_query('SELECT LAST_INSERT_ID()'));

    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

    switch ($_REQUEST['idGroup']) {
        case 'sel_user':
                Util::jump_to('index.php?modname=advice&op=modreader&id_advice=' . $id_advice . '&load=1');
            break;
        case 'me':
                $members = [\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt()];
                $query_insert = '
				INSERT INTO ' . $GLOBALS['prefix_lms'] . "_adviceuser
				( idUser, idAdvice ) VALUES
				( '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "', '" . $id_advice . "' )";
                if (!sql_query($query_insert)) {
                    Util::jump_to('index.php?modname=advice&op=advice&result=err_user');
                }

            break;
        default:
                $query_insert = '
				INSERT INTO ' . $GLOBALS['prefix_lms'] . "_adviceuser
				( idUser, idAdvice ) VALUES
				( '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "', '" . $id_advice . "' )";
                if (!sql_query($query_insert)) {
                    Util::jump_to('index.php?modname=advice&op=advice&result=err_user');
                }
                $idGroup = sanitizeInt($_REQUEST['idGroup']);
                $query_insert = '
				INSERT INTO ' . $GLOBALS['prefix_lms'] . "_adviceuser
				( idUser, idAdvice ) VALUES
				( '" . $idGroup . "', '" . $id_advice . "' )";
                if (!sql_query($query_insert)) {
                    Util::jump_to('index.php?modname=advice&op=advice&result=err_user');
                }

                $members = $acl_man->getGroupAllUser($_REQUEST['idGroup']);

            break;
    }
    $members[] = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
    // the announcement is already saved: a failing alert or log entry must not turn the redirect into an error page
    try {
    require_once _base_ . '/lib/lib.eventmanager.php';

    $msg_composer = new EventMessageComposer();
    $_REQUEST['description'] = str_replace(['\r', '\n'], '', $_REQUEST['description']);
    $msg_composer->setSubjectLangText('email', '_ALERT_SUBJECT', false);
    $msg_composer->setBodyLangText('email', '_ALERT_TEXT', [
        '[url]' => Tangerine365\lib\Get::site_url(),
        '[course]' => $GLOBALS['course_descriptor']->getValue('name'),
        '[title]' => stripslashes($_REQUEST['title']),
        '[text]' => stripslashes($_REQUEST['description']),
    ]);

    $msg_composer->setBodyLangText('sms', '_ALERT_TEXT_SMS', [
        '[url]' => Tangerine365\lib\Get::site_url(),
        '[course]' => $GLOBALS['course_descriptor']->getValue('name'),
        '[title]' => stripslashes($_REQUEST['title']),
        '[text]' => stripslashes($_REQUEST['description']),
    ]);

    createNewAlert(
        'AdviceNew',
        'advice',
        'add',
        '1',
        'Inserted advice in course ' . $session->get('idCourse'),
        $members,
        $msg_composer
    );
    Events::trigger('core.logger.activitylog', [
        'action' => 'Announcement Creation',
        'details' => "Announcement Created: <br>" .
                    "Course Title:  ".$GLOBALS['course_descriptor']->getValue('name') ."<br>".
                    "Announcement Title: ". $_REQUEST['title'] . "<br>",
        'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
        'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
        'other_info' => ''
    ]);
    } catch (\Throwable $e) {
        error_log('Announcement alert failed: ' . $e->getMessage());
    }
    Util::jump_to('index.php?modname=advice&op=advice&result=ok');
}

function modadvice()
{
    checkPerm('mod');

    require_once _base_ . '/lib/lib.form.php';
    $lang = Tangerine365Language::createInstance('advice');
    $form = new Form();

    $idAdvice = (int) ($_GET['idAdvice'] ?? 0);
    $query_advice = sprintf(
        "
        SELECT title, description, important
        FROM %s_advice
        WHERE idAdvice = %d
        ",
        $GLOBALS['prefix_lms'],
        $idAdvice
    );
    list($title, $description, $impo) = sql_fetch_row(sql_query($query_advice));


    $page_title = [
        'index.php?modname=advice&amp;op=advice' => $lang->def('_ADVICE'),
        $lang->def('_MOD'),
    ];
    $GLOBALS['page']->add(
        getTitleArea($page_title, 'advice')
            . '<div class="std_block">'
            . getBackUi('index.php?modname=advice&amp;op=advice', $lang->def('_BACK'))
            . $form->openForm('adviceform', 'index.php?modname=advice&amp;op=upadvice')
            . $form->openElementSpace()
            . $form->getHidden('idAdvice', 'idAdvice', $_GET['idAdvice'])
            . $form->getTextfield($lang->def('_TITLE'), 'title', 'title', 60, $title)
            . $form->getCheckbox($lang->def('_MARK_AS_IMPORTANT'), 'impo', 'impo', 1, $impo)
            . $form->getTextarea($lang->def('_DESCRIPTION'), 'description', 'description', $description)
            . $form->closeElementSpace()
            . $form->openButtonSpace()
            . $form->getButton('addadvice', 'addadvice', $lang->def('_SAVE'))
            . $form->getButton('undo', 'undo', $lang->def('_UNDO'), 'forma-button forma-button-v1')
            . $form->closeButtonSpace()
            . $form->closeForm()
            . '</div>',
        'content'
    );
}

function upadvice()
{
    checkPerm('mod');
    useFilteredRequest(['title', 'description']);

    if ($_REQUEST['title'] == '') {
        $_REQUEST['title'] = Lang::t('_NOTITLE');
    }

    $description = sql_encodeStringForDB($_REQUEST["description"]);

    $query_advice = sprintf(
        "
        UPDATE %s_advice
        SET title = '%s',
            description = %s,
            important = %d
        WHERE idAdvice = %d
        ",
        $GLOBALS['prefix_lms'],
        sanitizeData($_REQUEST['title']),
        $description,
        isset($_REQUEST['impo']) ? 1 : 0,
        (int) $_REQUEST['idAdvice']
    );

    if (!sql_query($query_advice)) {
        Util::jump_to('index.php?modname=advice&op=advice&result=err');
    }
    Events::trigger('core.logger.activitylog', [
        'action' => 'Announcement Update',
        'details' => "Announcement Updated: <br>" .
                    "Course Title:  ".$GLOBALS['course_descriptor']->getValue('name') ."<br>".
                    "Announcement Title: ". $_REQUEST['title'] . "<br>",
        'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
        'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
        'other_info' => ''
    ]);
    Util::jump_to('index.php?modname=advice&op=advice&result=ok');
}

function modreader()
{
    checkPerm('mod');
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    require_once _base_ . '/lib/lib.userselector.php';
    $lang = Tangerine365Language::createInstance('advice', 'lms');
    $out = $GLOBALS['page'];
    $id_advice = importVar('id_advice', true, 0);

    Util::jump_to('index.php?r=adm/userselector/show&instance=advicecourse&id=' . $id_advice . '&load=1');
    //*DEPRECATED AFTER NEW USERSELECTOR /** */
    $aclManager = new Tangerine365ACLManager();
    $user_select = new UserSelector();

    $user_select->show_user_selector = true;
    $user_select->show_group_selector = true;
    $user_select->show_orgchart_selector = false;
    $user_select->show_fncrole_selector = false;
    $user_select->nFields = 0;
    $user_select->learning_filter = 'course';

    if (isset($_GET['load'])) {
        $query_reader = '
			SELECT idUser
			FROM ' . $GLOBALS['prefix_lms'] . "_adviceuser
			WHERE idAdvice = '" . $id_advice . "'";
        $re_reader = sql_query($query_reader);
        $users = [];
        $all_reader = false;
        while (list($id_user) = sql_fetch_row($re_reader)) {
            if ($id_user == 'all') {
                $all_reader = true;
            }
            $users[] = $id_user;
        }
        if ($all_reader == true) {
            $query_reader = "
				SELECT idUser
				FROM %lms_courseuser
				WHERE idCourse = '" . $session->get('idCourse') . "'";
            $re_reader = sql_query($query_reader);
            $users = [];
            foreach ($re_reader as $row) {
                $users[] = $row['idUser'];
            }
        }
        $user_select->resetSelection($users);
    }
    $arr_idstGroup = $aclManager->getGroupsIdstFromBasePath('/lms/course/' . (int) $session->get('idCourse') . '/subscribed/');
    $me = [\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt()];
    $user_select->setUserFilter('exclude', $me);
    $user_select->setUserFilter('group', $arr_idstGroup);
    $arr_idstUser = $aclManager->getAllUsersFromIdst($arr_idstGroup);
    $user_select->setUserFilter('user', $arr_idstUser);
    //$user_select->setGroupFilter('path', '/lms/course/'.SESSION['idCourse'].'/group');

    $user_select->setPageTitle(getTitleArea(
        [
            'index.php?modname=advice&amp;op=advice' => $lang->def('_ADVICE'),
            $lang->def('_VIEW_PERMISSION'),
        ],
        'advice'
    ));
    $user_select->loadSelector(
        'index.php?modname=advice&amp;op=modreader&amp;id_advice=' . $id_advice,
        $lang->def('_ADVICE'),
        $lang->def('_CHOOSE_READER'),
        true
    );
}

function updreader()
{
    checkPerm('mod');
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    require_once _base_ . '/lib/lib.userselector.php';

    $id_advice = importVar('id_advice', true, 0);

    $user_select = new UserSelector();
    $user_selected = $user_select->getSelection($_POST);

    $query_reader = '
		SELECT idUser
		FROM ' . $GLOBALS['prefix_lms'] . "_adviceuser
		WHERE idAdvice = '" . $id_advice . "'";
    $re_reader = sql_query($query_reader);
    $old_users = [];

    $found = false;
    $me = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
    while (list($id_user) = sql_fetch_row($re_reader)) {
        $old_users[] = $id_user;
        if ($id_user == $me) {
            $found = true;
        }
    }
    $add_reader = array_diff($user_selected, $old_users);
    $del_reader = array_diff($old_users, $user_selected);

    if (!$found) {
        $add_reader[] = $me;
    }

    $dest = [];
    if (is_array($add_reader)) {
        foreach ($add_reader as $idst) {
            $idst = sanitizeInt($idst);
            $query_insert = '
				INSERT INTO ' . $GLOBALS['prefix_lms'] . "_adviceuser
				( idUser, idAdvice ) VALUES
				( 	'" . $idst . "',
					'" . $id_advice . "' )";
            sql_query($query_insert);
            $dest[] = $idst;
        }
    }
    if (is_array($del_reader)) {
        foreach ($del_reader as $idst) {
            $idst = sanitizeInt($idst);
            $query_delete = '
				DELETE FROM ' . $GLOBALS['prefix_lms'] . "_adviceuser
				WHERE idUser='" . $idst . "' AND idAdvice='" . $id_advice . "'";
            sql_query($query_delete);
        }
    }
    \Tangerine365\lib\Audit\AuditLog::record('Announcement Recipients Change', [
        'summary' => 'Announcement recipients updated',
        'event_type' => 'announcement.recipients_changed',
        'category' => 'announcement',
        'resource' => \Tangerine365\lib\Audit\AuditLog::resource('announcement', $id_advice, null, ['label' => 'Announcement']),
        'related' => array_filter([\Tangerine365\lib\Audit\AuditLog::currentCourse()]),
        'related_label' => 'Course',
        'context' => ['Recipients added' => is_array($add_reader) ? count($add_reader) : 0, 'Recipients removed' => is_array($del_reader) ? count($del_reader) : 0],
    ]);
    if (is_array($dest)) {
        require_once _base_ . '/lib/lib.eventmanager.php';

        $query_advice = '
			SELECT title, description, important
			FROM ' . $GLOBALS['prefix_lms'] . "_advice
			WHERE idAdvice='" . (int) $id_advice . "'";
        list($title, $description, $impo) = sql_fetch_row(sql_query($query_advice));

        $msg_composer = new EventMessageComposer();

        $msg_composer->setSubjectLangText('email', '_ALERT_SUBJECT', false);
        $msg_composer->setBodyLangText('email', '_ALERT_TEXT', [
            '[url]' => Tangerine365\lib\Get::site_url(),
            '[course]' => $GLOBALS['course_descriptor']->getValue('name'),
            '[title]' => stripslashes($title),
            '[text]' => stripslashes($description),
        ]);

        $msg_composer->setBodyLangText('sms', '_ALERT_TEXT_SMS', [
            '[url]' => Tangerine365\lib\Get::site_url(),
            '[course]' => $GLOBALS['course_descriptor']->getValue('name'),
            '[title]' => stripslashes($title),
            '[text]' => stripslashes($description),
        ]);

        createNewAlert(
            'AdviceNew',
            'advice',
            'add',
            '1',
            'Inserted advice ' . $title . ' in course ' . $session->get('idCourse'),
            $dest,
            $msg_composer
        );
    }
    Util::jump_to('index.php?modname=advice&op=advice');
}

function deladvice()
{
    checkPerm('mod');

    require_once _base_ . '/lib/lib.form.php';

    $lang = Tangerine365Language::createInstance('advice');
    $id_advice = importVar('idAdvice', true, 0);

    if (isset($_POST['undo'])) {
        Util::jump_to('index.php?modname=advice&op=advice');
    } elseif (isset($_GET['confirm'])) {
        if (!sql_query('
			DELETE FROM ' . $GLOBALS['prefix_lms'] . "_adviceuser
			WHERE idAdvice='" . $id_advice . "'")) {
            Util::jump_to('index.php?modname=advice&op=advice&result=err_del');
        } elseif (!sql_query('
			DELETE FROM ' . $GLOBALS['prefix_lms'] . "_advice
			WHERE idAdvice='" . $id_advice . "'")) {
            Util::jump_to('index.php?modname=advice&op=advice&result=err_del');
        } else {
            Events::trigger('core.logger.activitylog', [
                'action' => 'Announcement Deletion',
                'details' => "Announcement Deleted: <br>" .
                            "Course Title:  ".$GLOBALS['course_descriptor']->getValue('name') ."<br>".
                            "Announcement ID: $id_advice<br>",
                'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
                'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
                'other_info' => ''
            ]);
            Util::jump_to('index.php?modname=advice&op=advice&result=ok');
        }
    } else {
        $idAdvice = sanitizeInt($_REQUEST['idAdvice'] ?? null);
        $query = sprintf(
            "
            SELECT title, description
            FROM %s_advice
            WHERE idAdvice = %d
            ",
            $GLOBALS['prefix_lms'],
            $idAdvice
        );
        list($advice, $text) = sql_fetch_row(sql_query($query));


        $form = new Form();
        $page_title = [
            'index.php?modname=advice&amp;op=advice' => $lang->def('_ADVICE'),
            $lang->def('_DEL'),
        ];
        $GLOBALS['page']->add(
            getTitleArea($page_title, 'advice')
                . '<div class="std_block">'
                . $form->openForm('del_advice', 'index.php?modname=advice&amp;op=deladvice')
                . $form->getHidden('idAdvice', 'idAdvice', $id_advice)
                . getDeleteUi(
                    $lang->def('_AREYOUSURE'),
                    '<span>' . $lang->def('_TITLE') . ' : </span>' . $advice . '<br />'
                        . '<span>' . $lang->def('_DESCRIPTION') . ' : </span>' . $text,
                    false,
                    'confirm',
                    'undo'
                )
                . $form->closeForm()
                . '</div>',
            'content'
        );
    }
}

function archiveadvice()
{
    checkPerm('view');

    $id_advice = importVar('idAdvice');

    $acl = \Tangerine365\lib\Tangerine365::getAcl();;
    $user_idst = $acl->getUserGroupsST(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
    $iam = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
    $user_idst[] = $iam;

    $query_my_advice = '
		SELECT DISTINCT idAdvice, idUser
		FROM %lms_adviceuser
		WHERE idUser IN ( ' . implode(',', $user_idst) . " ) AND idAdvice = '" . $id_advice . "'";
    $re_my_advice = sql_query($query_my_advice);

    if (sql_num_rows($re_my_advice)) {
        $direct = false;
        while (list($id, $id_u) = sql_fetch_row($re_my_advice)) {
            if ($id_u == $iam) {
                $direct = true;
            }
        }
        if ($direct) {
            $query_advice = '
				UPDATE ' . $GLOBALS['prefix_lms'] . "_adviceuser
				SET archivied = '1'
				WHERE idAdvice = '" . $id_advice . "' AND idUser = '" . $iam . "'";
        } else {
            $query_advice = '
				INSERT INTO ' . $GLOBALS['prefix_lms'] . "_adviceuser
				( idUser, idAdvice, archivied ) VALUES
				( '" . $iam . "', '" . $id_advice . "', '1' )";
        }
        if (!sql_query($query_advice)) {
            Util::jump_to('index.php?modname=advice&op=advice&result=err');
        }
        Events::trigger('core.logger.activitylog', [
            'action' => 'Announcement Archive',
            'details' => "Announcement Archived: <br>" .
                        "Course Title:  ".$GLOBALS['course_descriptor']->getValue('name') ."<br>".
                        "Announcement ID: $id_advice <br>",
            'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
            'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
            'other_info' => ''
        ]);
        Util::jump_to('index.php?modname=advice&op=advice&result=ok');
    } else {
        Util::jump_to('index.php?modname=advice&op=advice');
    }
}

function adviceDispatch($op)
{
    if (isset($_POST['undo'])) {
        $op = 'advice';
    }
    if (isset($_POST['okselector'])) {
        $op = 'updreader';
    }
    if (isset($_POST['cancelselector'])) {
        $op = 'advice';
    }

    switch ($op) {
        case 'advice':
                advice();

            break;
        case 'readadvice':
                readadvice();

            break;

        case 'addadvice':
                addadvice();

            break;
        case 'insadvice':
                insadvice();

            break;

        case 'modadvice':
                modadvice();

            break;
        case 'upadvice':
                upadvice();

            break;
        case 'modreader':
                modreader();

            break;
        case 'updreader':
                updreader();

            break;

        case 'deladvice':
                deladvice();

            break;

        case 'archiveadvice':
                archiveadvice();

            break;
    }
}
