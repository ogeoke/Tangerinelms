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

/*
 * @package  Tangerine365
 * @version  $Id: news.php 573 2006-08-23 09:38:54Z fabio $
 * @author     Fabio Pirovano <fabio [at] docebo [dot] com>
 */

if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous()) {
    accessDenied();
}

function news()
{
    checkPerm('view', false, false, 'lms');

    require_once _base_ . '/lib/lib.form.php';
    require_once _base_ . '/lib/lib.table.php';
    require_once _base_ . '/lib/lib.navbar.php';

    $mod_perm = checkPerm('mod', true, false, 'lms');
    $lang = Tangerine365Language::createInstance('admin_news', 'lms');
    $out = &$GLOBALS['page'];
    $out->setWorkingZone('content');

    $tb = new Table(Tangerine365\lib\Get::sett('visuItem'), $lang->def('_NEWS'), $lang->def('_NEWS_SUMMARY'));
    $nav_bar = new NavBar('ini', Tangerine365\lib\Get::sett('visuItem'), 0, 'link');

    $ini = $nav_bar->getSelectedElement();
    $tenant_query = getTenantQuery($GLOBALS['prefix_lms'] . "_news_internal");
    //search query
    $query_news = '
	SELECT idNews, publish_date, title, short_desc, important
	FROM ' . $GLOBALS['prefix_lms'] . "_news_internal WHERE 1 ". $tenant_query ."
	ORDER BY important DESC, publish_date DESC
	LIMIT $ini," . Tangerine365\lib\Get::sett('visuItem');

    $query_news_tot = '
	SELECT COUNT(*)
	FROM %lms_news_internal ';

    $re_news = sql_query($query_news);
    list($tot_news) = sql_fetch_row(sql_query($query_news_tot));

    $nav_bar->setElementTotal($tot_news);
    $impo_gif = '<i data-lucide="circle-alert" title="' . $lang->def('_IMPORTANT') . '" alt="' . $lang->def('_IMPORTANT') . '"></i>';

    $type_h = ['image', '', '', 'news_short_td'];
    $cont_h = [
        $impo_gif,
        $lang->def('_DATE'),
        $lang->def('_TITLE'),
        $lang->def('_SHORTDESC'),
    ];
    if ($mod_perm) {
        $cont_h[] = '<i data-lucide="users" title="' . $lang->def('_RECIPIENTS') . '" '
            . 'alt="' . $lang->def('_RECIPIENTS') . '"></i>';
        $type_h[] = 'image';
        $cont_h[] = '<i data-lucide="pencil" title="' . $lang->def('_MOD') . '" '
            . 'alt="' . $lang->def('_MOD') . '"></i>';
        $type_h[] = 'image';
        $cont_h[] = '<i data-lucide="trash-2" title="' . $lang->def('_DEL') . '" '
            . 'alt="' . $lang->def('_DEL') . '"></i>';
        $type_h[] = 'image';
    }

    $tb->setColsStyle($type_h);
    $tb->addHead($cont_h);
    while (list($id_news, $publish_date, $title, $short_desc, $impo) = sql_fetch_row($re_news)) {
        $title = !empty($title) ? Layout::cleanSlashes($title) : '';
        $short_desc = !empty($short_desc) ? Layout::cleanSlashes($short_desc) : '';
        $cont = [
            ($impo ? $impo_gif : ''),
            Format::date($publish_date),
            $title,
            Util::cut($short_desc),
        ];
        if ($mod_perm) {
            $cont[] = '<a href="index.php?modname=internal_news&amp;op=editviewer&amp;load=1&amp;id_news=' . $id_news . '" '
                . 'title="' . $lang->def('_RECIPIENTS') . ' : ' . $title . '">'
                . '<i data-lucide="users" alt="' . $lang->def('_RECIPIENTS') . ' : ' . $title . '"></i></a>';

            $cont[] = '<a href="index.php?modname=internal_news&amp;op=modnews&amp;id_news=' . $id_news . '" '
                . 'title="' . $lang->def('_MOD') . ' : ' . $title . '">'
                . '<i data-lucide="pencil" alt="' . $lang->def('_MOD') . ' : ' . $title . '"></i></a>';

            $cont[] = '<a href="index.php?modname=internal_news&amp;op=delnews&amp;id_news=' . $id_news . '" '
                . 'title="' . $lang->def('_DEL') . ' : ' . $title . '">'
                . '<i data-lucide="trash-2" alt="' . $lang->def('_DEL') . ' : ' . $title . '"></i></a>';
        }
        $tb->addBody($cont);
    }

    require_once _base_ . '/lib/lib.dialog.php';
    setupHrefDialogBox('a[href*=delnews]');

    if ($mod_perm) {
        $tb->addActionAdd(
            '<a href="index.php?modname=internal_news&amp;op=addnews" title="' . $lang->def('_NEW') . '">'
            . '<i data-lucide="file-plus-2" class="me-5" alt="' . $lang->def('_ADD') . '"></i>'
            . $lang->def('_NEW') . '</a>'
        );
    }

    $out->add(getContentHeader($lang->def('_NEWS'), [['label' => 'Contents'], ['label' => $lang->def('_NEWS')]])
        . '<div class="std_block">');
    if (isset($_GET['result'])) {
        switch ($_GET['result']) {
            case 'ok':
                $out->add(getResultUi($lang->def('_OPERATION_SUCCESSFUL')));
                break;
            case 'err':
                $out->add(getErrorUi($lang->def('_OPERATION_FAILURE')));
                break;
            case 'err_del':
                $out->add(getErrorUi($lang->def('_OPERATION_FAILURE')));
                break;
        }
    }
    if ($mod_perm) {
        $form = new Form();
        $how_much = Tangerine365\lib\Get::sett('visuNewsHomePage');
        if (isset($_POST['save_homepage'])) {
            $how_much = abs((int) $_POST['howmuch']);
            
            $query_how_news = '
			UPDATE ' . $GLOBALS['prefix_lms'] . "_setting
			SET param_value = '" . $how_much . "'
			WHERE param_name = 'visuNewsHomePage'";
            if (sql_query($query_how_news)) {
                $how_much = abs((int) $_POST['howmuch']);
                \Tangerine365\lib\Audit\AuditLog::record('News Homepage Setting Edit', [
                    'summary' => 'Number of news shown in the homepage updated',
                    'event_type' => 'news.settings_updated',
                    'category' => 'settings',
                    'resource' => \Tangerine365\lib\Audit\AuditLog::resource('news_setting', null, 'News shown in homepage'),
                    'context' => ['News shown in homepage' => $how_much],
                ]);
            }
        }
    }
    $out->add($tb->getTable()
        . $nav_bar->getNavBar($ini)
        . '</div>');
}

function editnews($load = false)
{
    checkPerm('mod', false, false, 'lms');

    require_once _base_ . '/lib/lib.form.php';

    $lang = Tangerine365Language::createInstance('admin_news', 'lms');
    $form = new Form();
    $out = &$GLOBALS['page'];
    $out->setWorkingZone('content');

    $id_news = importVar('id_news', true, 0);
    $all_languages = ['-1' => Lang::t('_ALL', 'standard')];
    $all_languages += \Tangerine365\lib\Tangerine365::langManager()->getAllLangCode();
    $tenant_query = getTenantQuery($GLOBALS['prefix_lms'] . "_news_internal");
    if ($load) {
        $query_news = '
		SELECT title, short_desc, long_desc, important, language
		FROM ' . $GLOBALS['prefix_lms'] . "_news_internal
		WHERE idNews = '" . $id_news . "'" . $tenant_query;
        list($title, $short_desc, $long_desc, $impo, $lang_sel) = sql_fetch_row(sql_query($query_news));
        $title = !empty($title) ? Layout::cleanSlashes($title) : '';
        $short_desc = !empty($short_desc) ? Layout::cleanSlashes($short_desc) : '';
        $long_desc = !empty($long_desc) ? Layout::cleanSlashes($long_desc) : '';
    } else {
        $title = $lang->def('_NOTITLE');
        $short_desc = '';
        $long_desc = '';
        $impo = 0;
        $lang_sel = Lang::get();
    }

    $page_title = [
        'index.php?modname=internal_news&amp;op=news' => $lang->def('_NEWS'),
        ($load ? $lang->def('_MOD') : $lang->def('_NEW')),
    ];
    $out->add(getContentHeader($page_title, [['label' => 'Contents'], ['label' => $lang->def('_NEWS'), 'url' => 'index.php?modname=internal_news&op=news&of_platform=lms'], ['label' => $page_title]])
        . '<div class="std_block">'
        . getBackUi('index.php?modname=internal_news&amp;op=news', $lang->def('_BACK'))

        . $form->openForm('adviceform', 'index.php?modname=internal_news&amp;op=savenews')
        . $form->getHidden('of_platform', 'of_platform', 'lms')
    );
    if ($load) {
        $out->add($form->getHidden('id_news', 'id_news', $id_news)
            . $form->getHidden('load', 'load', 1));
    }
    $out->add($form->openElementSpace()
        . $form->getTextfield($lang->def('_TITLE'), 'title', 'title', 255, $title)
        . $form->getCheckbox($lang->def('_MARK_AS_IMPORTANT'), 'impo', 'impo', 1, $impo)
        . $form->getDropdown($lang->def('_LANGUAGE'), 'language', 'language', $all_languages, ($lang_sel === 'all' ? -1 : array_search($lang_sel, $all_languages)))

        . $form->getSimpleTextarea('News Headline', 'short_desc', 'short_desc', $short_desc, false, false, false, 5, 22, '', 500)

        . $form->getTextarea('News Content', 'long_desc', 'long_desc', Layout::cleanSlashes($long_desc))

        . $form->closeElementSpace()
        . $form->openButtonSpace()
        . $form->getButton('news', 'news', ($load ? $lang->def('_SAVE') : $lang->def('_INSERT')))
        . $form->getButton('undo', 'undo', $lang->def('_UNDO'), 'forma-button forma-button-v1')
        . $form->closeButtonSpace()
        . $form->closeForm()
        . '</div>');
}

function editviewer()
{
    checkPerm('mod', false, false, 'lms');

    require_once _base_ . '/lib/lib.userselector.php';
    require_once _base_ . '/lib/lib.form.php';

    $lang = Tangerine365Language::createInstance('admin_news', 'lms');
    $form = new Form();
    $out = &$GLOBALS['page'];
    $out->setWorkingZone('content');

    $id_news = importVar('id_news', true, 0);

    $page_title = [
        'index.php?modname=internal_news&amp;op=news' => $lang->def('_NEWS'),
        $lang->def('_RECIPIENTS'),
    ];
    $acl_manager = new Tangerine365ACLManager();
    $user_select = new UserSelector();

    $user_select->show_user_selector = true;
    $user_select->show_group_selector = true;
    $user_select->show_orgchart_selector = true;
    $user_select->show_orgchart_simple_selector = false;
    //$user_select->multi_choice = TRUE;

    $query_news = '
	SELECT title, viewer
	FROM ' . $GLOBALS['prefix_lms'] . "_news_internal
	WHERE idNews = '" . $id_news . "'";
    list($title, $viewer) = sql_fetch_row(sql_query($query_news));
    // try to load previous saved
    if (isset($_GET['load'])) {
        $viewer = unserialize($viewer);
        if (is_array($viewer)) {
            $user_select->resetSelection($viewer);
        } else {
            $user_select->resetSelection([]);
        }
    }
    if (isset($_POST['cancelselector'])) {
        Util::jump_to('index.php?modname=internal_news&amp;op=news');
    }
    if (isset($_POST['okselector'])) {
        $selected = $user_select->getSelection($_POST);
        $selected = array_map('intval', (array) $selected);

        $viewer = sql_escape_string(serialize($selected));

        $query_news = '
		UPDATE ' . $GLOBALS['prefix_lms'] . "_news_internal
		SET viewer = '" . $viewer . "'
		WHERE idNews = '" . $id_news . "'";
        $re = sql_query($query_news);
        \Tangerine365\lib\Audit\AuditLog::record('News Viewers Edit', [
            'summary' => $re ? 'News viewers updated' : 'News viewers updated (operation failed)',
            'event_type' => 'news.viewers_updated',
            'category' => 'course',
            'result' => $re ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('news', $id_news, $title),
            'context' => ['Users and groups selected' => count($selected)],
        ]);

        Util::jump_to('index.php?modname=internal_news&amp;op=news&amp;result=' . ($re ? 'ok' : 'err'));
    }

    cout(getContentHeader($page_title, [['label' => 'Contents'], ['label' => $lang->def('_NEWS'), 'url' => 'index.php?modname=internal_news&op=news&of_platform=lms'], ['label' => $page_title]])
        . '<div class="std_block">');
    $user_select->addFormInfo(
        $form->getHidden('id_news', 'id_news', $id_news)
    );
    $user_select->loadSelector('index.php?modname=internal_news&amp;op=editviewer',
        false,
        false,
        true);
    cout('</div>');
}

function savenews()
{
    checkPerm('mod');

    $id_news = sanitizeInt(importVar('id_news', true, 0));
    $load = sanitizeInt(importVar('load', true, 0));
    $all_languages = \Tangerine365\lib\Tangerine365::langManager()->getAllLangCode();
    $lang = Tangerine365Language::createInstance('admin_news', 'lms');

    if ($_POST['title'] == '') {
        $_POST['title'] = $lang->def('_NOTITLE');
    }
    $lang_sel = sanitizeInt($_POST['language']);

    $title =  sql_escape_string($_POST['title']);
    $short_desc = sql_escape_string(sanitizeData($_POST['short_desc']));
    $long_desc = sql_encodeStringForDB($_POST['long_desc']);
    $important = isset($_POST['impo']) ? 1 : 0;
    $language = 'all';
    if ($lang_sel !== -1 && isset($all_languages[$lang_sel])) {
        $language = sql_escape_string($all_languages[$lang_sel]);
    }
    $tenant_query = getTenantQuery($GLOBALS['prefix_lms'] . "_news_internal");
    $old_news = [];
    if ($load == 1) {
        $old_news = sql_fetch_assoc(sql_query('SELECT title, short_desc, long_desc, important, language FROM ' . $GLOBALS['prefix_lms'] . "_news_internal WHERE idNews = '" . $id_news . "'")) ?: [];
        
        $query_insert = '
		UPDATE ' . $GLOBALS['prefix_lms'] . "_news_internal
		SET	title = '" . $title . "' ,
			short_desc = '" . $short_desc . "' ,
			long_desc = " . $long_desc . " ,
			important = '" . $important . "' ,
			language = '" . $language . "'
		WHERE idNews = '" . $id_news . "'" . $tenant_query;
        $re = sql_query($query_insert);
        \Tangerine365\lib\Audit\AuditLog::record('News Edit', [
            'summary' => $re ? 'News updated' : 'News updated (operation failed)',
            'event_type' => 'news.updated',
            'category' => 'course',
            'result' => $re ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('news', $id_news, stripslashes((string) $_POST['title'])),
            'changes' => \Tangerine365\lib\Audit\AuditLog::diff($old_news, [
                'title' => stripslashes((string) $_POST['title']),
                'short_desc' => stripslashes((string) $_POST['short_desc']),
                'long_desc' => stripslashes((string) $_POST['long_desc']),
                'important' => $important,
                'language' => $language,
            ], ['html' => ['short_desc', 'long_desc'], 'values' => ['important' => ['0' => 'No', '1' => 'Yes']]]),
        ]);
        if (!$re) {
            Util::jump_to('index.php?modname=internal_news&op=news&result=err');
        }
        Util::jump_to('index.php?modname=internal_news&op=news&result=ok');
    } else {
        $query_insert = '
		INSERT INTO ' . $GLOBALS['prefix_lms'] . "_news_internal
		( title, publish_date, short_desc,long_desc, important, language ) VALUES
		( 	'" . $title . "' ,
			'" . date('Y-m-d H:i:s') . "',
			'" . $short_desc . "' ,
			" . $long_desc . " ,
			'" . $important . "' ,
			'" . $language . "' )";

        if (!sql_query($query_insert)) {
            Util::jump_to('index.php?modname=internal_news&op=news&result=err');
        }
        $new_id_news = sql_insert_id();
        updateTenantIdAfterInsert($GLOBALS['prefix_lms'] . "_news_internal", null, 'idNews');
        \Tangerine365\lib\Audit\AuditLog::record('News Creation', [
            'summary' => 'News created',
            'event_type' => 'news.created',
            'category' => 'course',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('news', $new_id_news, stripslashes((string) $_POST['title'])),
            'context' => ['Important' => $important ? 'Yes' : '', 'Language' => $language],
        ]);
        Util::jump_to('index.php?modname=internal_news&op=news&result=ok');
    }
}

function delnews()
{
    checkPerm('mod', false, false, 'lms');

    require_once _base_ . '/lib/lib.form.php';

    $id_news = Tangerine365\lib\Get::req('id_news', DOTY_INT, 0);
    $lang = Tangerine365Language::createInstance('admin_news', 'lms');
    $tenant_query = getTenantQuery($GLOBALS['prefix_lms'] . "_news_internal");
    if (Tangerine365\lib\Get::req('confirm', DOTY_INT, 0) == 1) {
        list($deleted_title) = sql_fetch_row(sql_query('SELECT title FROM ' . $GLOBALS['prefix_lms'] . "_news_internal WHERE idNews = '" . $id_news . "'")); // read before it is deleted
        $query_news = '
		DELETE FROM ' . $GLOBALS['prefix_lms'] . "_news_internal
		WHERE idNews = '" . $id_news . "'" . $tenant_query;
        if (!sql_query($query_news)) {
            Util::jump_to('index.php?modname=internal_news&op=news&result=err_del');
        } else {
            \Tangerine365\lib\Audit\AuditLog::record('News Deletion', [
                'summary' => 'News deleted',
                'event_type' => 'news.deleted',
                'category' => 'course',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('news', $id_news, $deleted_title),
            ]);
            Util::jump_to('index.php?modname=internal_news&op=news&result=ok');
        }
    } else {
        list($title, $short_desc) = sql_fetch_row(sql_query('
		SELECT title, short_desc
		FROM ' . $GLOBALS['prefix_lms'] . "_news_internal
		WHERE idNews = '" . $id_news . "'"));

        $form = new Form();
        $page_title = [
            'index.php?modname=internal_news&amp;op=news' => $lang->def('_NEWS'),
            $lang->def('_DEL'),
        ];
        $GLOBALS['page']->add(
            getContentHeader($page_title, [['label' => 'Contents'], ['label' => $lang->def('_NEWS'), 'url' => 'index.php?modname=internal_news&op=news&of_platform=lms'], ['label' => $page_title]])
            . '<div class="std_block">'
            . $form->openForm('del_news', 'index.php?modname=internal_news&amp;op=delnews')
            . $form->getHidden('of_platform', 'of_platform', 'lms')
            . $form->getHidden('id_news', 'id_news', $id_news)
            . getDeleteUi($lang->def('_AREYOUSURE'),
                '<span>' . $lang->def('_TITLE') . ' : </span>' . $title . '<br />'
                . '<span>' . $lang->def('_SHORTDESC') . ' : </span>' . $short_desc,
                false,
                'confirm',
                'undo')
            . $form->closeForm()
            . '</div>', 'content');
    }
}

function internal_newsDispatch($op)
{
    if (isset($_POST['undo'])) {
        $op = 'news';
    }
    switch ($op) {
        case 'news':
                news();

            break;
        case 'addnews':
                editnews();

            break;
        case 'editviewer':
                editviewer();

            break;
        case 'modnews':
                editnews(true);

            break;
        case 'savenews':
                savenews();

            break;
        case 'delnews':
                delnews();
            break;
    }
}
