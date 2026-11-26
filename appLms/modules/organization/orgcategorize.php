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

function organization_categorize(&$treeView, $idItem)
{
    $idCourse = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
    $language = (isset($idCourse) && defined('LMS') ? \Tangerine365\lib\Tangerine365::course()->getValue('lang_code') : false);

    $folder = $treeView->tdb->getFolderById($idItem);
    $data = $folder->otherValues;

    $type = $data[REPOFIELDOBJECTTYPE];

    require_once _lms_ . '/lib/lib.kbres.php';
    $kbres = new KbRes();
    $r_data = $kbres->getResourceFromItem($data[REPOFIELDIDRESOURCE], $type, 'course_lo');

    if ($type == 'scormorg' && $r_data['sub_categorize'] == 1) {
        organization_jump_select_sco($treeView, $idItem, $folder, $data, $type);
    } else {
        Util::widget('kbcategorize', [
            'original_name' => $data[REPOFIELDTITLE],
            'r_item_id' => $data[REPOFIELDIDRESOURCE],
            'r_type' => $type,
            'r_env' => 'course_lo',
            'r_env_parent_id' => (int) $idCourse,
            'language' => $language,
            'back_url' => 'index.php?modname=storage&amp;op=display',
            'form_url' => 'index.php?modname=storage&amp;op=display',
            'form_extra_hidden' => [
                //'stay_on_categorize'=>1,
                'idItem' => $idItem,
            ],
        ]);
    }
}

function organization_categorize_sco()
{
    $idCourse = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
    $language = (isset($idCourse) && defined('LMS') ? \Tangerine365\lib\Tangerine365::course()->getValue('lang_code') : false);

    $idResource = Tangerine365\lib\Get::req('idResource', DOTY_INT, 0);
    $sco_id = Tangerine365\lib\Get::req('sco_id', DOTY_INT, 0);
    $idItem = Tangerine365\lib\Get::req('idItem', DOTY_INT, 0);
    $scormorg_title = Tangerine365\lib\Get::req('scormorg_title', DOTY_STRING, '');

    $back_url = 'index.php?modname=storage&amp;op=org_select_sco
		&amp;idResource=' . $idResource . '&amp;title=' . $scormorg_title;

    $form_url = 'index.php?modname=storage&amp;op=org_categorize_sco
		&amp;idResource=' . $idResource . '&amp;sco_id=' . $sco_id;
    $form_url = 'index.php?modname=storage&amp;op=display';
    $qtxt = 'SELECT idscorm_item, title, identifierref FROM
		' . $GLOBALS['prefix_lms'] . "_scorm_items WHERE idscorm_item='" . (int) $sco_id . "'
		AND idscorm_organization='" . (int) $idResource . "'";
    $q = sql_query($qtxt);

    $row = sql_fetch_assoc($q);

    Util::widget('kbcategorize', [
        'original_name' => $row['title'],
        'r_item_id' => (int) $sco_id,
        'scormorg_id' => (int) $idResource,
        'r_type' => 'scoitem',
        'r_env' => 'course_lo',
        'r_env_parent_id' => (int) $idCourse,
        'r_param' => 'chapter=' . $row['identifierref'],
        'language' => $language,
        'back_url' => $back_url,
        'form_url' => $form_url,
        'form_extra_hidden' => [
            //'stay_on_categorize'=>1,
            'idItem' => $idItem,
        ],
    ]);
}

function organization_categorize_save(&$treeView, $idItem)
{
    require_once _lms_ . '/lib/lib.kbres.php';

    $folder = $treeView->tdb->getFolderById($idItem);
    $data = $folder->otherValues;

    $res_id = Tangerine365\lib\Get::req('res_id', DOTY_INT, 0);
    $name = Tangerine365\lib\Get::req('r_name', DOTY_STRING, '');
    $original_name = Tangerine365\lib\Get::req('original_name', DOTY_STRING, '');
    $desc = Tangerine365\lib\Get::req('r_desc', DOTY_STRING, '');
    $r_item_id = Tangerine365\lib\Get::req('r_item_id', DOTY_INT, 0);
    $type = Tangerine365\lib\Get::req('r_type', DOTY_STRING, '');
    $env = Tangerine365\lib\Get::req('r_env', DOTY_STRING, '');
    $env_parent_id = Tangerine365\lib\Get::req('r_env_parent_id', DOTY_INT, 0);
    $param = ''; //Tangerine365\lib\Get::req('', DOTY_STRING, "");
    $alt_desc = '';
    $lang_id = Tangerine365\lib\Get::req('r_lang', DOTY_INT, '');
    $lang_arr = \Tangerine365\lib\Tangerine365::langManager()->getAllLangCode();
    $lang = $lang_arr[$lang_id];
    $force_visible = Tangerine365\lib\Get::req('force_visible', DOTY_INT, 0);
    $is_mobile = Tangerine365\lib\Get::req('is_mobile', DOTY_INT, 0);
    $folders = Tangerine365\lib\Get::req('h_selected_folders', DOTY_STRING, '');
    $json_tags = Util::strip_slashes(Tangerine365\lib\Get::req('tag_list', DOTY_STRING, '[]'));

    $kbres = new KbRes();
    $res_id = $kbres->saveResource($res_id, $name, $original_name, $desc, $r_item_id,
        $type, $env, $env_parent_id, $param, $alt_desc, $lang, $force_visible, $is_mobile
    );

    $json_tags = str_replace('[', '', $json_tags);
    $json_tags = str_replace(']', '', $json_tags);
    $json_tags = str_replace('"', '', $json_tags);
    $json_tags = str_replace('\\', '', $json_tags);
    $tags_arr = explode(',', $json_tags);

    if ($res_id > 0) {
        $kbres->setResourceTags($res_id, $tags_arr);
        $kbres->assignToFolders($res_id, explode(',', $folders));

        \Tangerine365\lib\Audit\AuditLog::recordLearningObject('Learning Object Categorization Update', 'Learning object categorization updated', 'learning_object.updated', (string) $data[REPOFIELDOBJECTTYPE], $idItem, $data[REPOFIELDTITLE], [
            'context' => ['Knowledge Base Resource ID' => $res_id, 'Resource Name' => $name],
        ]);
    }
}

function organization_jump_select_sco(&$treeView, $idItem, $folder = false, $data = false, $type = false)
{
    $idResource = $data[REPOFIELDIDRESOURCE];
    $url = 'index.php?modname=storage&op=org_select_sco&idResource=' . $idResource;
    $url .= '&scormorg_title=' . urlencode($data[REPOFIELDTITLE]) . '&amp;idItem=' . $idItem;
    Util::jump_to($url);
    exit();
}

function organization_select_sco()
{
    $form_url = '';
    $idResource = Tangerine365\lib\Get::req('idResource', DOTY_INT, 0);
    $idItem = Tangerine365\lib\Get::req('idItem', DOTY_INT, 0);
    $scormorg_title = Tangerine365\lib\Get::req('scormorg_title', DOTY_STRING, '');

    if (useNewUi()) {
        // 1Gov: the Teacher Area's link does not send scormorg_title, which left the header empty: the package is
        // named from the course's own tree, in a bar with the way back
        if ($scormorg_title === '') {
            $row = sql_fetch_row(sql_query('SELECT title FROM %lms_organization WHERE objectType = \'scormorg\' AND idResource = ' . (int) $idResource
                . ' AND idCourse = ' . (int) \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse')));
            $scormorg_title = $row ? (string) $row[0] : '';
        }
        cout(ogLoEditContext('Categorize', $scormorg_title, 'scormorg'));
    } else {
        $title_arr = [];
        $title_arr['index.php?modname=storage&amp;op=display'] = stripslashes($scormorg_title);
        $title_arr[] = stripslashes($scormorg_title);
        cout(getTitleArea($title_arr));
    }

    cout('<div class="std_block">');
    cout(Form::openForm('sco_res', $form_url));
    cout(getScoItemsTable($idResource, $scormorg_title, $idItem));
    cout(Form::getHidden('sco_selected', 'sco_selected', 1));
    cout(Form::getHidden('scormorg_id', 'scormorg_id', $idResource));
    cout(Form::closeForm());

    $out = '<div class="align-right">';
    $out .= '<a href="#" id="subcategorize_switch" class="ico-action subs_del"><i data-lucide="trash-2" aria-hidden="true"></i><span>' .
        Lang::t('_CATEGORIZE_WHOLE_OBJECT', 'kb') . '</span></a>';
    $out .= "</div>\n";

    $body = Form::openForm('add_res', 'index.php?modname=storage&amp;op=display')
        . Form::getHidden('org_categorize_switch_subcat', 'org_categorize_switch_subcat', '1')
        . Form::getHidden('subcategorize_switch', 'subcategorize_switch', '0')
        . Form::getHidden('idItem', 'idItem', (int) $idItem)
        . Form::closeForm();
    $body .= Lang::t('_YOU_WILL_LOSE_PREVIOUS_CATEGORIZATION', 'kb');

    $out .= Util::widget('dialog', [
        'id' => 'subcategorize_switch_dialog',
        'dynamicContent' => false,
        'dynamicAjaxUrl' => false,
        'directSubmit' => true,
        'header' => Lang::t('_AREYOUSURE', 'kb'),
        'body' => $body,
        'callback' => 'function() { this.destroy(); }',
        'callEvents' => [
            ['caller' => 'subcategorize_switch', 'event' => 'click'],
        ],
    ], true);

    cout($out);

    cout('</div>');
}

function getScoItemsTable($id_org, $scormorg_title, $idItem)
{
    require_once _base_ . '/lib/lib.table.php';
    $tb = new Table(Tangerine365\lib\Get::sett('visu_course'));

    $id_org = (int) $id_org;

    $h_type = ['', '', '', '', '', 'image'];
    $h_content = [
        Lang::t('_NAME', 'organization'),
        Lang::t('_TYPE', 'kb'),
        Lang::t('_ENVIRONMENT', 'kb'),
        Lang::t('_LANGUAGE', 'kb'),
        Lang::t('_TAGS', 'kb'),
        Lang::t('_CATEGORIZE', 'kb'),
    ];

    $tb->setColsStyle($h_type);
    $tb->addHead($h_content);

    $qry = 'SELECT t1.idscorm_item, t1.title ' .
        ' FROM %lms_scorm_items as t1 ' .
        " WHERE t1.idscorm_organization='" . $id_org . "'
		  AND t1.idscorm_resource != 0
			ORDER BY t1.idscorm_item";

    $q = sql_query($qry);
    $i = 0;
    $data = [];
    $sco_arr = [];
    while ($row = sql_fetch_assoc($q)) {
        $sco_id = $row['idscorm_item'];
        $sco_arr[] = $sco_id;

        $data[$i]['idscorm_item'] = $sco_id;
        $data[$i]['title'] = $row['title'];

        $url = 'index.php?modname=storage&amp;op=org_categorize_sco&amp;idItem=' . $idItem . '
			&amp;idResource=' . $id_org . '&amp;sco_id=' . $sco_id . '&amp;scormorg_title=' . $scormorg_title;
        $data[$i]['url'] = $url;

        ++$i;
    }

    require_once _lms_ . '/lib/lib.kbres.php';
    $kbres = new KbRes();
    $categorized_sco = $kbres->getCategorizedResources($sco_arr, 'scoitem', 'course_lo', true);
    $categorized_sco_id = (!empty($categorized_sco) ? array_keys($categorized_sco) : []);

    foreach ($data as $row) {
        $line = [];

        $sco_id = $row['idscorm_item'];

        $line[] = $row['title'];

        $categorized = false;
        if (in_array($sco_id, $categorized_sco_id)) {
            $res_id = $categorized_sco[$sco_id]['res_id'];
            $line[] = $categorized_sco[$sco_id]['r_type'];
            $line[] = $categorized_sco[$sco_id]['r_env'];
            $line[] = $categorized_sco[$sco_id]['r_lang'];
            $line[] = (isset($categorized_sco['tags'][$res_id]) ? implode(',', $categorized_sco['tags'][$res_id]) : '');
            $categorized = true;
        } else {
            array_push($line, '', '', '', '');
        }

        if ($categorized) {
            $img = '<img src="' . getPathImage() . 'standard/categorize.png"
				alt="' . Lang::t('_CATEGORIZE', 'kb') . '"
				title="' . Lang::t('_CATEGORIZE', 'kb') . '" />';
            $line[] = '<a href="' . $row['url'] . '">' . $img . '</a>';
        } else {
            $line[] = '<a class="ico-only fd_notice" title="' . Lang::t('_NOT_CATEGORIZED', 'kb') . '"
				href="' . $row['url'] . '"><i data-lucide="triangle-alert" aria-hidden="true"></i><span class="ico-label">' .
                Lang::t('_NOT_CATEGORIZED', 'kb') . '</span></a>';
        }

        $tb->addBody($line);
    }

    return $tb->getTable();
}

function organization_categorize_switch_subcat(&$treeView, $idItem)
{
    require_once _lms_ . '/lib/lib.kbres.php';
    $kbres = new KbRes();

    $folder = $treeView->tdb->getFolderById($idItem);
    $data = $folder->otherValues;
    $type = $data[REPOFIELDOBJECTTYPE];
    $r_data = $kbres->getResourceFromItem($data[REPOFIELDIDRESOURCE], $type, 'course_lo');

    $cat_sub_items = Tangerine365\lib\Get::pReq('subcategorize_switch', DOTY_INT);
    $res_id = (int) $r_data['res_id'];
    $r_env_parent_id = (int) $r_data['r_env_parent_id'];

    $kbres->saveResourceSubCategorizePref($res_id, $cat_sub_items);

    if ($cat_sub_items == 1) {
        organization_jump_select_sco($treeView, $idItem, $folder, $data, $type);
        exit();
    } else {
        organization_categorize($treeView, $idItem);
    }
}
