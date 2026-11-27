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
 * @version  $Id: webpages.php 793 2006-11-21 15:43:19Z fabio $
 * @author	 Fabio Pirovano <fabio [at] docebo [dot] com>
 */

if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous()) {
    accessDenied();
}

function webpages()
{
    checkPerm('view');
    require_once _base_ . '/lib/lib.table.php';
    require_once _base_ . '/lib/lib.form.php';

    $mod_perm = checkPerm('mod', true);

    $lang = Tangerine365Language::createInstance('admin_webpages', 'lms');
    $out = &$GLOBALS['page'];
    $out->setWorkingZone('content');

    $tb = new Table(0, $lang->def('_WEBPAGES_CAPTION'));
    $nav_bar = new NavBar('ini', Tangerine365\lib\Get::sett('visuItem'), 0, 'button');
    $ini = $nav_bar->getSelectedElement();
    $tenant_query = " WHERE 1 " . getTenantQuery('%lms_webpages');

    //search query
    $query_pages = '
	SELECT idPages, title, publish, in_home, sequence
	FROM %lms_webpages ' . $tenant_query . '
	ORDER BY sequence
	LIMIT ' . $ini . ',' . Tangerine365\lib\Get::sett('visuItem');

    $num_query_pages = '
	SELECT COUNT(*)
	FROM %lms_webpages ' . $tenant_query;
    //do query
    $re_pages = sql_query($query_pages);
    list($tot_pages) = sql_fetch_row(sql_query($num_query_pages));
    $nav_bar->setElementTotal($tot_pages);

    //-Table---------------------------------------------------------
    $cont_h = [
        $lang->def('_TITLE'),
        '<i data-lucide="house" title="' . $lang->def('_TITLE_HOME') . '"></i>',
        '<i data-lucide="eye" title="' . $lang->def('_PUBLISH') . '"></i>',
    ];
    $type_h = ['', 'image', 'image', 'image'];
    if ($mod_perm) {
        $cont_h[] = '<i data-lucide="arrow-down" title="' . $lang->def('_MOVE_DOWN') . '"></i>';
        $type_h[] = 'image';
        $cont_h[] = '<i data-lucide="arrow-up" title="' . $lang->def('_MOVE_UP') . '"></i>';
        $type_h[] = 'image';

        $cont_h[] = '<i data-lucide="pencil" title="' . $lang->def('_MOD') . '"></i>';
        $type_h[] = 'image';
        $cont_h[] = '<i data-lucide="trash-2" title="' . $lang->def('_DEL') . '"></i>';
        $type_h[] = 'image';
    }
    $tb->setColsStyle($type_h);
    $tb->addHead($cont_h);

    $i = 1;
    while (list($id, $title, $publish, $in_home) = sql_fetch_row($re_pages)) {
        $cont = [
            $title,
            ($in_home ? '<i data-lucide="house" title="' . $lang->def('_TITLE_HOME') . '"></i>' : ''),
        ];
        if ($publish) {
            $cont[] = '<a href="index.php?modname=webpages&amp;op=unpublish&of_platform=lms&amp;id_page=' . $id . '" title="' . $lang->def('_PUBLISH') . ' : ' . $title . '">'
                        . '<i data-lucide="eye" title="' . $lang->def('_PUBLISH') . ' : ' . $title . '"></i></a>';
        } else {
            $cont[] = '<a href="index.php?modname=webpages&amp;op=publish&of_platform=lms&amp;id_page=' . $id . '" title="' . $lang->def('_UNPUBLISH') . ' : ' . $title . '">'
                        . '<i data-lucide="eye-off" title="' . $lang->def('_UNPUBLISH') . ' : ' . $title . '"></i></a>';
        }
        if ($mod_perm) {
            if ($i != $tot_pages - ($ini * Tangerine365\lib\Get::sett('visuItem'))) {
                $cont[] = '<a href="index.php?modname=webpages&amp;op=movedown&of_platform=lms&amp;id_page=' . $id . '" title="' . $lang->def('_MOVE_DOWN') . ' : ' . $title . '">'
                        . '<i data-lucide="arrow-down" title="' . $lang->def('_MOVE_DOWN') . ' : ' . $title . '"></i></a>';
            } else {
                $cont[] = '&nbsp;';
            }
            if ($i != 1 || $ini != 0) {
                $cont[] = '<a href="index.php?modname=webpages&amp;op=moveup&of_platform=lms&amp;id_page=' . $id . '" title="' . $lang->def('_MOVE_UP') . ' : ' . $title . '">'
                        . '<i data-lucide="arrow-up" title="' . $lang->def('_MOVE_UP') . ' : ' . $title . '"></i></a>';
            } else {
                $cont[] = '&nbsp;';
            }

            $cont[] = '<a href="index.php?modname=webpages&amp;op=modpages&of_platform=lms&amp;id_page=' . $id . '" title="' . $lang->def('_MOD') . ' : ' . $title . '">'
                    . '<i data-lucide="pencil" title="' . $lang->def('_MOD') . ' : ' . $title . '"></i></a>';

            $cont[] = '<a href="index.php?modname=webpages&amp;op=delpages&of_platform=lms&amp;id_page=' . $id . '" title="' . $lang->def('_DEL') . ' : ' . $title . '">'
                    . '<i data-lucide="trash-2" title="' . $lang->def('_DEL') . ' : ' . $title . '"></i></a>';
        }

        $tb->addBody($cont);
        ++$i;
    }
    if ($mod_perm) {
        $tb->addActionAdd('<a href="index.php?modname=webpages&amp;op=addpages&of_platform=lms" title="' . Lang::t('_ADD', 'webpages') . '"><i data-lucide="file-plus-2" class="me-5" aria-hidden="true"></i><span>'
            . Lang::t('_ADD', 'webpages') . '</span></a>');
    }
    //visualize result
    $out->add(
        getContentHeader($lang->def('_TITLE_WEBPAGES'), [['label' => 'Contents'], ['label' => $lang->def('_TITLE_WEBPAGES')]])
        . '<div class="std_block">'
    );
    if (isset($_GET['result'])) {
        switch ($_GET['result']) {
            case 'ok': $out->add(getResultUi($lang->def('_OPERATION_SUCCESSFUL'))); break;
            case 'err': $out->add(getErrorUi($lang->def('_OPERATION_FAILURE'))); break;
            case 'err_del': $out->add(getErrorUi($lang->def('_OPERATION_FAILURE'))); break;
        }
    }
    $out->add(
        $tb->getTable()
        . Form::openForm('nav_webpages', 'index.php?modname=webpages&amp;op=webpages')
        . $nav_bar->getNavBar($ini)
        . Form::closeForm()
        . '</div>');
    if ($mod_perm) {
        require_once _base_ . '/lib/lib.dialog.php';
        setupHrefDialogBox('a[href*=delpages]');
    }
}

function editpages($load = false)
{
    checkPerm('mod');
    require_once _base_ . '/lib/lib.form.php';

    $lang = Tangerine365Language::createInstance('admin_webpages', 'lms');
    $out = &$GLOBALS['page'];
    $out->setWorkingZone('content');
    $all_languages = \Tangerine365\lib\Tangerine365::langManager()->getAllLangCode();

    $id_page = importVar('id_page', true, 0);

    $show_as_popup_exist= sql_column_exists('learning_webpages','show_as_popup');
    $popup_expires_exist= sql_column_exists('learning_webpages','popup_expires_at');

    if ($load) {
        if($show_as_popup_exist && $popup_expires_exist){
            $query_page = "
    		SELECT title, description, language, publish, in_home, show_as_popup, popup_expires_at
    		FROM %lms_webpages
    		WHERE idPages = '" . $id_page . "'";
            list($title, $description, $language, $publish, $in_home, $show_as_popup, $popup_expires_at) = sql_fetch_row(sql_query($query_page));

            $popup_expires_at = $popup_expires_at ? substr($popup_expires_at, 0, 16) : null;

        }
        else{
            $query_page = "
    		SELECT title, description, language, publish, in_home
    		FROM %lms_webpages
    		WHERE idPages = '" . $id_page . "'";
            list($title, $description, $language, $publish, $in_home) = sql_fetch_row(sql_query($query_page));

            $show_as_popup = 0;
            $popup_expires_at = null;
        }
        $title = !empty($title) ? Layout::cleanSlashes($title) : '';
        $description = !empty($description) ? Layout::cleanSlashes($description) : '';

    } else {
        $title = '';
        $description = '';
        $language = Lang::get();
        $publish = 0;
        $in_home = 0;
        $show_as_popup = 0;
        $popup_expires_at = '';
    }
    $page_title = [
        'index.php?modname=webpages&amp;op=webpages' => $lang->def('_TITLE_WEBPAGES'),
        ($load ? $lang->def('_MOD') : $lang->def('_ADD_WEBPAGES')),
    ];
    $out->add(
        getContentHeader($page_title, [['label' => 'Contents'], ['label' => $lang->def('_TITLE_WEBPAGES'), 'url' => 'index.php?modname=webpages&op=webpages&of_platform=lms'], ['label' => $page_title]])
        . '<div class="std_block">'
        . getBackUi('index.php?modname=webpages&amp;op=webpages', $lang->def('_BACK'))
        . Form::openForm('nav_webpages', 'index.php?modname=webpages&amp;op=savepages')
        . Form::getHidden('of_platform', 'of_platform', 'lms')
        . Form::openElementSpace()
    );
    if ($load) {
        $out->add(Form::getHidden('load', 'load', 1)
                . Form::getHidden('id_page', 'id_page', $id_page));
    }
    $otherFields = '';
    if($show_as_popup_exist && $popup_expires_exist){
        $otherFields = Form::getCheckbox('Show as Popup', 'show_as_popup', 'show_as_popup', 1, $show_as_popup);
        $otherFields .= Form::getLineDatetimeLocalField('Popup Expiration Date (optional)','popup_expires_at','popup_expires_at',$popup_expires_at);
    }

    $out->add(
        Form::getTextfield($lang->def('_TITLE'), 'title', 'title', 255, $title)
        . Form::getDropdown($lang->def('_LANGUAGE'), 'language', 'language', $all_languages, array_search($language, $all_languages))

        . Form::getCheckbox($lang->def('_PUBLISH'), 'publish', 'publish', 1, $publish)
        . Form::getCheckbox($lang->def('_TITLE_HOME'), 'in_home', 'in_home', 1, $in_home)
        . $otherFields
        . Form::getTextarea($lang->def('_DESCRIPTION'), 'description', 'description', $description)
        . Form::closeElementSpace()

        . Form::openButtonSpace()
        . Form::getButton('save', 'save', $lang->def('_SAVE'))
        . Form::getButton('undo', 'undo', $lang->def('_UNDO'), 'forma-button forma-button-v1')
        . Form::closeButtonSpace()
        . Form::closeForm()
        . '</div>'
    );
}

function savepages()
{
    checkPerm('mod');

    $lang = Tangerine365Language::createInstance('admin_webpages', 'lms');
    $all_languages = \Tangerine365\lib\Tangerine365::langManager()->getAllLangCode();

    $id_page = importVar('id_page', true, 0);

    if ($_POST['title'] == '') {
        $_POST['title'] = $lang->def('_NOTITLE');
    }
    $lang_sel = sanitizeData($_POST['language']);
    if (isset($_POST['in_home'])) {
        if (!sql_query("UPDATE %lms_webpages SET in_home = 0
			WHERE in_home = 1
				AND language = '" . sanitizeData($all_languages[$lang_sel]) . "'")) {
            unset($_POST['in_home']);
        }
    }

    $show_as_popup_exist= sql_column_exists('learning_webpages','show_as_popup');
    $popup_expires_exist= sql_column_exists('learning_webpages','popup_expires_at');
    $show_as_popup = (isset($_POST["show_as_popup"]) ? 1 : 0);
    $popup_expires_at = (isset($_POST["show_as_popup"]) && !empty($_POST["popup_expires_at"])) ? $_POST["popup_expires_at"] : null;
    if ($popup_expires_at) {
        $popup_expires_at = date('Y-m-d H:i:s', strtotime($popup_expires_at));
    }

    $title = sanitizeData($_POST["title"]);
    $description = sql_encodeStringForDB($_POST["description"]);
    $in_home = sanitizeData((isset($_POST["in_home"]) ? 1 : 0));
    $publish = sanitizeData((isset($_POST["publish"]) ? 1 : 0));

    if (isset($_POST['load'])) {
        $tenant_query = getTenantQuery('%lms_webpages');

        $query_insert = "
		UPDATE %lms_webpages
		SET title = '" . $title . "',
	        description = $description,
			language = '" . $all_languages[$lang_sel] . "',
			in_home = '" . $in_home . "',
			publish = '" . $publish . "'";

        if ($show_as_popup_exist && $popup_expires_exist) {
            $query_insert .= ", show_as_popup = '" . $show_as_popup . "'";
            $query_insert .= ", popup_expires_at = " . ($popup_expires_at ? "'" . $popup_expires_at . "'" : "NULL");
        }
        $query_insert .= " WHERE idPages = '" . $id_page . "'" . $tenant_query;
    } else {
        list($seq) = sql_fetch_row(sql_query('
		SELECT MAX(sequence) + 1
		FROM %lms_webpages'));

        $query_insert = "
        INSERT INTO %lms_webpages
        (title, description, language, in_home, publish, sequence";

        if ($show_as_popup_exist && $popup_expires_exist) {
            $query_insert .= ", show_as_popup, popup_expires_at";
        }

        $query_insert .= ") VALUES
		( 	'" . $title . "',
			" . $description . ",
			'" . $all_languages[$lang_sel] . "',
			'" . $in_home . "',
			'" . $publish . "',
            '" . $seq . "'";

        if ($show_as_popup_exist && $popup_expires_exist) {
            $query_insert .= ", '" . $show_as_popup . "'";
            $query_insert .= ", " . ($popup_expires_at ? "'" . $popup_expires_at . "'" : "NULL");
        }

        $query_insert .= ")";
    }
    if (!sql_query($query_insert)) {
        Util::jump_to('index.php?modname=webpages&op=webpages&result=err');
    }
    if (!isset($_POST['load'])) {
        updateTenantIdAfterInsert('%lms_webpages', null, 'idPages');
    }
    if (isset($_POST['load'])) {
        //web page modification
        Events::trigger('core.logger.activitylog', [
            'action' => 'Web page Edited',
            'details' =>"Web page modified: <br>" .
                        "Page Title: {$_POST['title']} <br>",
            'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
            'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
        ]);
    }
    else{
        //New web page cration
        Events::trigger('core.logger.activitylog', [
            'action' => 'New Web page Creation',
            'details' =>"New Web page Creation: <br>" .
                        "Page Title: {$_POST['title']} <br>",
            'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
            'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
        ]);
    }
    Util::jump_to('index.php?modname=webpages&op=webpages&result=ok');
}

function delpages()
{
    checkPerm('mod');
    require_once _base_ . '/lib/lib.form.php';

    $lang = Tangerine365Language::createInstance('admin_webpages', 'lms');
    $id_page = importVar('id_page', true, 0);
    $tenant_query = getTenantQuery($GLOBALS['prefix_lms'] . "_webpages");

    list($title, $seq) = sql_fetch_row(sql_query('
	SELECT title, sequence
	FROM ' . $GLOBALS['prefix_lms'] . "_webpages
	WHERE idPages = '" . $id_page . "'" . $tenant_query));

    if (Tangerine365\lib\Get::req('confirm', DOTY_INT, 0) == 1) {
        $query_delete = '
		DELETE FROM ' . $GLOBALS['prefix_lms'] . "_webpages
		WHERE idPages = '" . $id_page . "'" . $tenant_query;

        if (!sql_query($query_delete)) {
            Util::jump_to('index.php?modname=webpages&op=webpages&result=err');
        }

        //web page deletion
        Events::trigger('core.logger.activitylog', [
            'action' => 'Web page deletion',
            'details' =>"Web page deleted: <br>" .
                        "Page ID: $id_page <br>",
            'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
            'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
        ]);

        sql_query('
		UPDATE ' . $GLOBALS['prefix_lms'] . "_webpages
		SET sequence = sequence -1
		WHERE sequence > '" . $seq . "'");

        Util::jump_to('index.php?modname=webpages&op=webpages&result=ok');
    } else {
        $form = new Form();
        $page_title = [
            'index.php?modname=news&amp;op=news' => $lang->def('_NEWS'),
            $lang->def('_DEL'),
        ];
        $GLOBALS['page']->add(
            getContentHeader($page_title, [['label' => 'Contents'], ['label' => $lang->def('_TITLE_WEBPAGES'), 'url' => 'index.php?modname=webpages&op=webpages&of_platform=lms'], ['label' => $page_title]])
            . '<div class="std_block">'
            . $form->openForm('del_pages', 'index.php?modname=webpages&amp;op=delpages')
            . $form->getHidden('of_platform', 'of_platform', 'lms')
            . $form->getHidden('id_page', 'id_page', $id_page)
            . getDeleteUi($lang->def('_AREYOUSURE'),
                            '<span>' . $lang->def('_TITLE') . ' : </span>' . $title,
                            false,
                            'confirm',
                            'undo')
            . $form->closeForm()
            . '</div>', 'content');
    }
}

function publish($id_page, $publish)
{
    $id_page = sanitizeInt($id_page);
    $publish = sanitizeData($publish);

    checkPerm('mod');
    $tenant_query = getTenantQuery($GLOBALS['prefix_lms'] . "_webpages");

    if ($publish) {
        $query_publish = '
		UPDATE ' . $GLOBALS['prefix_lms'] . "_webpages
		SET publish = 1
		WHERE idPages = '" . $id_page . "'" . $tenant_query;
    } else {
        $query_publish = '
		UPDATE ' . $GLOBALS['prefix_lms'] . "_webpages
		SET publish = 0
		WHERE idPages = '" . $id_page . "'" . $tenant_query;
    }
    $re_publish = sql_query($query_publish);
    list($page_title) = sql_fetch_row(sql_query('SELECT title FROM ' . $GLOBALS['prefix_lms'] . "_webpages WHERE idPages = '" . $id_page . "'"));
    \Tangerine365\lib\Audit\AuditLog::record('Web Page Publication Change', [
        'summary' => $publish ? ($re_publish ? 'Web page published' : 'Web page published (operation failed)') : ($re_publish ? 'Web page unpublished' : 'Web page unpublished (operation failed)'),
        'event_type' => 'webpage.publication_changed',
        'category' => 'course',
        'result' => $re_publish ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
        'resource' => \Tangerine365\lib\Audit\AuditLog::resource('webpage', $id_page, $page_title),
        'context' => ['Published' => $publish ? 'Yes' : 'No'],
    ]);
    if (!$re_publish) {
        Util::jump_to('index.php?modname=webpages&op=webpages&result=err');
    }
    Util::jump_to('index.php?modname=webpages&op=webpages&result=ok');
}

function movepages($direction)
{
    checkPerm('mod');

    $id_page = sanitizeInt(importVar('id_page', true, 0));
    
    list($seq) = sql_fetch_row(sql_query('
	SELECT sequence
	FROM ' . $GLOBALS['prefix_lms'] . "_webpages
	WHERE idPages = '" . $id_page . "'"));
    $seq = sanitizeInt($seq);
    
    if ($direction == 'up') {
        if ($seq == 0) {
            return;
        }
        sql_query('
		UPDATE ' . $GLOBALS['prefix_lms'] . "_webpages
		SET sequence = '$seq'
		WHERE sequence = '" . ($seq - 1) . "'");
        sql_query('
		UPDATE ' . $GLOBALS['prefix_lms'] . "_webpages
		SET sequence = sequence - 1
		WHERE idPages = '" . $id_page . "'");
    }
    if ($direction == 'down') {
        sql_query('
		UPDATE ' . $GLOBALS['prefix_lms'] . "_webpages
		SET sequence = '$seq'
		WHERE sequence = '" . ($seq + 1) . "'");
        sql_query('
		UPDATE ' . $GLOBALS['prefix_lms'] . "_webpages
		SET sequence = '" . ($seq + 1) . "'
		WHERE idPages = '" . $id_page . "'");
    }
    list($page_title) = sql_fetch_row(sql_query('SELECT title FROM ' . $GLOBALS['prefix_lms'] . "_webpages WHERE idPages = '" . $id_page . "'"));
    \Tangerine365\lib\Audit\AuditLog::record('Web Page Order Change', [
        'summary' => 'Web page moved ' . ($direction == 'up' ? 'up' : 'down'),
        'event_type' => 'webpage.reordered',
        'category' => 'course',
        'resource' => \Tangerine365\lib\Audit\AuditLog::resource('webpage', $id_page, $page_title),
    ]);
    Util::jump_to('index.php?modname=webpages&op=webpages');
}

function webpagesDispatch($op)
{
    if (isset($_POST['undo'])) {
        $op = 'webpages';
    }
    switch ($op) {
        case 'webpages':
            webpages();
         break;
        case 'addpages':
            editpages();
         break;
        case 'savepages':
            savepages();
         break;

        case 'publish':
            if (isset($_GET['id_page'])) {
                publish(sanitizeInt($_GET['id_page']), true);
            }
         break;
        case 'unpublish':
            if (isset($_GET['id_page'])) {
                publish(sanitizeInt($_GET['id_page']), false);
            }
         break;

        case 'movedown':
            movepages('down');
         break;
        case 'moveup':
            movepages('up');
         break;

        case 'modpages':
            editpages(true);
         break;
        case 'delpages':
            delpages();
         break;
    }
}
