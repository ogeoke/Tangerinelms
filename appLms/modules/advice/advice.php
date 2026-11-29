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

/**
 * Escapes a value for use inside an HTML attribute or plain text.
 */
function adviceEsc($value)
{
    return htmlspecialchars(strip_tags((string) $value), ENT_QUOTES, 'UTF-8');
}

/**
 * Date as shown on the announcements pages, e.g. "24 Oct 2026, 21:46".
 */
function adviceDateLabel($posted)
{
    $time = strtotime((string) $posted);

    return $time ? date('j M Y, H:i', $time) : '';
}

/**
 * The row of actions under an announcement.
 *
 * Moving to the archive is offered only while the announcement is not archived yet.
 */
function adviceActions($idA, $title, $mod_perm, $lang, $archived = false)
{
    $safeTitle = adviceEsc($title);
    $html = '<div class="adv-actions">';

    if (!$archived) {
        $html .= '<a class="adv-action" href="index.php?modname=advice&amp;op=archiveadvice&amp;idAdvice=' . $idA . '" title="' . adviceEsc($lang->def('_ARCHIVE_THIS_ADVICE')) . ' : ' . $safeTitle . '">'
            . '<i data-lucide="archive"></i><span>' . $lang->def('_ALT_ARCHIVE') . '</span></a>';
    }
    if ($mod_perm) {
        $html .= '<a class="adv-action" href="index.php?modname=advice&amp;op=modreader&amp;id_advice=' . $idA . '&amp;load=1" title="' . adviceEsc($lang->def('_VIEW_PERMISSION')) . ' : ' . $safeTitle . '">'
            . '<i data-lucide="user-plus"></i><span>Assign user</span></a>'
            . '<a class="adv-action" href="index.php?modname=advice&amp;op=modadvice&amp;idAdvice=' . $idA . '" title="' . adviceEsc($lang->def('_MOD')) . ' : ' . $safeTitle . '">'
            . '<i data-lucide="pencil"></i><span>' . $lang->def('_MOD') . '</span></a>'
            . '<a class="adv-action adv-action-danger" href="index.php?modname=advice&amp;op=deladvice&amp;idAdvice=' . $idA . '" title="' . adviceEsc($lang->def('_DEL')) . ' : ' . $safeTitle . '">'
            . '<i data-lucide="trash-2"></i><span>' . $lang->def('_DEL') . '</span></a>';
    }

    return $html . '</div>';
}

/**
 * The status messages shown after an action (saved, failed...).
 */
function adviceResultMessage($out, $lang)
{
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
}

/**
 * Ids of the announcements the user has archived.
 */
function adviceArchivedIds()
{
    $ids = [];
    $re = sql_query("SELECT DISTINCT idAdvice FROM %lms_adviceuser
		WHERE idUser = '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "' AND COALESCE(archivied, '0') = '1'");
    foreach ($re as $row) {
        $ids[] = (int) $row['idAdvice'];
    }

    return $ids;
}

function adviceList()
{
    require_once _base_ . '/lib/lib.navbar.php';
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $lang = Tangerine365Language::createInstance('advice');
    $mod_perm = checkPerm('mod', true);
    $out = $GLOBALS['page'];
    $out->setWorkingZone('content');
    $nav_bar = new NavBar('ini', Tangerine365\lib\Get::sett('visuItem'), 0);
    $nav_bar->setLink('index.php?modname=advice&amp;op=advice&amp;tab=advice');
    $ini = $nav_bar->getSelectedElement();

    $user_idst = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getArrSt(); // $acl->getUserGroupsST(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());

    $query_my_advice = 'SELECT DISTINCT idAdvice FROM %lms_adviceuser
		WHERE ( idUser IN ( ' . implode(',', $user_idst) . " ) AND COALESCE(archivied, '0') = '0' )";

    $re_my_advice = sql_query($query_my_advice);

    $advice_all = [];
    foreach ($re_my_advice as $row) {
        $advice_all[$row['idAdvice']] = $row['idAdvice'];
    }
    $advice_arch = adviceArchivedIds();
    if (!empty($advice_arch)) {
        $advice_all = array_diff($advice_all, $advice_arch);
    }

    adviceResultMessage($out, $lang);

    $cards = '';
    $toc = '';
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

        while (list($idA, $posted, $title, $description, $impo, $author) = sql_fetch_row($re_advice)) {
            $date = adviceDateLabel($posted);
            $important = $impo
                ? '<i data-lucide="circle-alert" class="adv-important" title="' . adviceEsc($lang->def('_IMPORTANT')) . '"></i>'
                : '';

            $cards .= '<article class="adv-card" id="advice-' . (int) $idA . '">'
                . '<h3 class="adv-card-title">' . $important . $title . '</h3>'
                . '<div class="adv-meta"><span class="adv-date">' . $date . '</span>'
                . '<span class="adv-pill adv-pill-unread">Unread</span></div>'
                . '<div class="adv-body">' . $description . '</div>'
                . adviceActions($idA, $title, $mod_perm, $lang)
                . '</article>';

            $toc .= '<li><a class="adv-toc-item" href="#advice-' . (int) $idA . '"><i data-lucide="file-text"></i>'
                . '<span class="adv-toc-text"><span class="adv-toc-title">' . adviceEsc($title) . '</span>'
                . '<span class="adv-toc-date">' . $date . '</span></span></a></li>';
        }
    }

    if ($cards === '') {
        $out->add('<div class="adv-empty"><i data-lucide="megaphone"></i><p>' . 'No announcements to show.' . '</p></div>');
    } else {
        $out->add('<div class="adv-layout">'
            . '<div class="adv-main">' . $cards . '</div>'
            . '<aside class="adv-aside"><div class="adv-panel"><h3 class="adv-panel-title">On this page</h3><ul class="adv-toc">' . $toc . '</ul></div></aside>'
            . '</div>');
    }

    if ($mod_perm) {
        require_once _base_ . '/lib/lib.dialog.php';
        setupHrefDialogBox('a[href*=deladvice]');
    }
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

    $advice_arch = adviceArchivedIds();

    adviceResultMessage($out, $lang);

    $items = [];
    if (!empty($advice_arch)) {
        $query_advice = '
			SELECT idAdvice, posted, title, description, important, author
			FROM ' . $GLOBALS['prefix_lms'] . "_advice
			WHERE idCourse='" . $session->get('idCourse') . "' AND idAdvice IN ( " . implode(',', $advice_arch) . ' )
			ORDER BY posted DESC';
        $re_advice = sql_query($query_advice);
        while (list($idA, $posted, $title, $description, $impo, $author) = sql_fetch_row($re_advice)) {
            $items[] = [
                'id' => (int) $idA,
                'posted' => $posted,
                'title' => $title,
                'description' => $description,
                'important' => $impo,
            ];
        }
    }

    if (empty($items)) {
        $out->add('<div class="adv-empty"><i data-lucide="megaphone"></i><p>' . 'No announcements to show.' . '</p></div>');

        return;
    }

    $list = '';
    $details = '';
    $month = '';
    foreach ($items as $n => $item) {
        $time = strtotime((string) $item['posted']);
        $monthLabel = $time ? date('F Y', $time) : '';
        if ($monthLabel !== $month) {
            $month = $monthLabel;
            $list .= '<li class="adv-month" data-month="' . adviceEsc($month) . '">' . adviceEsc($month) . '</li>';
        }
        $date = adviceDateLabel($item['posted']);
        $snippet = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string) $item['description']), ENT_QUOTES, 'UTF-8')));
        $snippet = function_exists('mb_strimwidth') ? mb_strimwidth($snippet, 0, 80, '…', 'UTF-8') : substr($snippet, 0, 80);

        $list .= '<li class="adv-month-item"><button type="button" class="adv-list-item' . ($n === 0 ? ' is-active' : '') . '" data-target="advice-detail-' . $item['id'] . '" data-search="' . adviceEsc(strtolower($item['title'] . ' ' . $snippet)) . '">'
            . '<i data-lucide="file-text"></i>'
            . '<span class="adv-list-text"><span class="adv-list-title">' . adviceEsc($item['title']) . '</span>'
            . ($snippet !== '' ? '<span class="adv-list-snippet">' . adviceEsc($snippet) . '</span>' : '')
            . '<span class="adv-list-date">' . $date . '</span>'
            . '</span></button></li>';

        $important = $item['important']
            ? '<i data-lucide="circle-alert" class="adv-important" title="' . adviceEsc($lang->def('_IMPORTANT')) . '"></i>'
            : '';
        $details .= '<article class="adv-detail' . ($n === 0 ? ' is-active' : '') . '" id="advice-detail-' . $item['id'] . '">'
            . '<h3 class="adv-card-title">' . $important . $item['title'] . '</h3>'
            . '<div class="adv-meta"><span class="adv-date">' . $date . '</span></div>'
            . '<div class="adv-body">' . $item['description'] . '</div>'
            . adviceActions($item['id'], $item['title'], $mod_perm, $lang, true)
            . '</article>';
    }

    $count = count($items);
    $out->add('<div class="adv-history">'
        . '<div class="adv-panel adv-history-list">'
        . '<h3 class="adv-panel-title">Announcement history</h3>'
        . '<label class="adv-search"><i data-lucide="search"></i><input type="search" id="adv-search" placeholder="Search history" autocomplete="off" aria-label="Search history" /></label>'
        . '<ul class="adv-list" id="adv-list">' . $list . '</ul>'
        . '<p class="adv-nomatch" id="adv-nomatch" hidden>No announcements match your search.</p>'
        . '<p class="adv-count" id="adv-count">' . $count . ' ' . ($count === 1 ? 'announcement' : 'announcements') . '</p>'
        . '</div>'
        . '<div class="adv-panel adv-history-detail" id="adv-detail">' . $details . '</div>'
        . '</div>'
        . '<script type="text/javascript">
(function () {
	var list = document.getElementById("adv-list");
	var search = document.getElementById("adv-search");
	var detail = document.getElementById("adv-detail");
	if (!list || !detail) { return; }
	function show(id) {
		Array.prototype.forEach.call(detail.querySelectorAll(".adv-detail"), function (d) { d.classList.toggle("is-active", d.id === id); });
		Array.prototype.forEach.call(list.querySelectorAll(".adv-list-item"), function (b) { b.classList.toggle("is-active", b.getAttribute("data-target") === id); });
	}
	list.addEventListener("click", function (e) {
		var b = e.target.closest(".adv-list-item");
		if (!b) { return; }
		show(b.getAttribute("data-target"));
		if (window.matchMedia("(max-width: 991px)").matches) {
			detail.scrollIntoView({ behavior: "smooth", block: "start" });
		}
	});
	search.addEventListener("input", function () {
		var q = search.value.trim().toLowerCase();
		var shown = 0;
		var lastMonth = null, monthHasItem = false;
		Array.prototype.forEach.call(list.children, function (li) {
			if (li.classList.contains("adv-month")) {
				if (lastMonth) { lastMonth.hidden = !monthHasItem; }
				lastMonth = li; monthHasItem = false;
				return;
			}
			var match = !q || li.querySelector(".adv-list-item").getAttribute("data-search").indexOf(q) !== -1;
			li.hidden = !match;
			if (match) { shown++; monthHasItem = true; }
		});
		if (lastMonth) { lastMonth.hidden = !monthHasItem; }
		document.getElementById("adv-nomatch").hidden = shown !== 0;
		var c = document.getElementById("adv-count");
		c.textContent = shown + (shown === 1 ? " announcement" : " announcements");
	});
}());
</script>');

    if ($mod_perm) {
        require_once _base_ . '/lib/lib.dialog.php';
        setupHrefDialogBox('a[href*=deladvice]');
    }
}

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

    $subtitle = $active_tab == 'archive' ? 'Browse past course announcements.' : 'Course updates and important notices.';

    $addButton = $mod_perm
        ? '<a class="adv-add" href="index.php?modname=advice&amp;op=addadvice" title="' . adviceEsc($lang->def('_ADD_ADVICE')) . '">'
            . '<i data-lucide="circle-plus"></i><span>' . $lang->def('_ADD_ADVICE') . '</span></a>'
        : '';

    cout('<div class="adv-page">'
        . '<div class="adv-head"><div class="adv-head-text"><h1 class="adv-heading">' . $lang->def('_ADVICE') . '</h1>'
        . '<p class="adv-subtitle">' . $subtitle . '</p></div>' . $addButton . '</div>'
        . '<ul class="adv-tabs" role="tablist">'
        . '<li class="' . ($active_tab == 'advice' ? 'active' : '') . '"><a href="index.php?modname=advice&amp;op=advice&amp;tab=advice">' . Lang::t('_UNREAD', 'advice') . '</a></li>'
        . '<li class="' . ($active_tab == 'archive' ? 'active' : '') . '"><a href="index.php?modname=advice&amp;op=advice&amp;tab=archive">' . Lang::t('_HISTORY', 'advice') . '</a></li>'
        . '</ul>'
        . '<div class="adv-content">', 'content');
    switch ($active_tab) {
        case 'advice':
            adviceList();

            break;
        case 'archive':
            archiveList();

            break;
    }

    cout('</div></div>', 'content');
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
