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
    exit("You can't access");
}

require_once _adm_ . '/lib/lib.myfiles.php';

function fileList(&$url)
{
    checkPerm('view');

    require_once _base_ . '/lib/lib.tab.php';
    require_once _base_ . '/lib/lib.table.php';
    require_once _base_ . '/lib/lib.form.php';

    $file_man = new MyFile(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
    $tab_man = new TabView('myfiles', '');

    $lang = Tangerine365Language::createInstance('myfiles');

    $areas = $file_man->getFilesAreas();
    foreach ($areas  as $id_page => $area_name) {
        $new_tab = new TabElemDefault($id_page,
                                        $lang->def($area_name),
                                        getPathImage('fw') . 'myfiles/' . $id_page . '.gif');
        $tab_man->addTab($new_tab);
    }
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $tab_man->parseInput($_POST, $session);

    $active_tab = $tab_man->getActiveTab();
    if (!$active_tab) {
        $active_tab = importVar('working_area', false, $file_man->getDefaultArea());
        $tab_man->setActiveTab($active_tab);
    }

    $GLOBALS['page']->addStart(
        Form::openForm('tab_myfiles', $url->getUrl('op=myfiles'))
        . Form::getHidden('working_area', 'working_area', $active_tab)
        . $tab_man->printTabView_Begin('', false), 'content');

    $GLOBALS['page']->addEnd(
        $tab_man->printTabView_End()
        . Form::closeForm(), 'content');

    $tb = new Table(0,
                        $lang->def('_MYFILES_CAPTION'),
                        $lang->def('_MYFILES_SUMMARY'));

    $cont_h = [
        $lang->def('_TITLE'),
        $lang->def('_FILE_POLICY'),
        '<img src="' . getPathImage() . 'standard/edit.png" title="' . $lang->def('_MOD') . '" alt="' . $lang->def('_MOD') . '" />',
        '<img src="' . getPathImage() . 'standard/delete.png" title="' . $lang->def('_REM_FILE') . '" alt="' . $lang->def('_DEL') . '" />',
    ];
    $type_h = ['', 'image nowrap', 'image', 'image'];
    $tb->setColsStyle($type_h);
    $tb->addHead($cont_h);

    $re_files = $file_man->getFileList($active_tab, false, MYFILE_TITLE);
    while ($file_info = $file_man->fetch_row($re_files)) {
        $cont = [$file_info[MYFILE_TITLE]];
        switch ($file_info[MYFILE_POLICY]) {
            case MF_POLICY_FREE: 		$cont[] = $lang->def('_MF_POLICY_FREE'); break;
            case MF_POLICY_TEACHER: 	$cont[] = $lang->def('_MF_POLICY_TEACHER'); break;
            case MF_POLICY_FRIENDS: 	$cont[] = $lang->def('_MF_POLICY_FRIENDS'); break;
            case MF_POLICY_TEACHER_AND_FRIENDS: 	$cont[] = $lang->def('_MF_POLICY_TEACHER_AND_FRIENDS'); break;
            case MF_POLICY_NOONE: 		$cont[] = $lang->def('_MF_POLICY_NOONE'); break;
        }
        $cont[] = '<a href="' . $url->getUrl('op=modfiles&working_area=' . $active_tab . '&id_file=' . $file_info[MYFILE_ID_FILE]) . '">'
                . '<img src="' . getPathImage() . 'standard/edit.png" title="' . $lang->def('_MOD') . ' : ' . $file_info[MYFILE_TITLE] . '" alt="' . $lang->def('_MOD') . '" />'
                . '</a>';
        $cont[] = '<a href="' . $url->getUrl('op=delfiles&id_file=' . $file_info[MYFILE_ID_FILE]) . '">'
                . '<img src="' . getPathImage() . 'standard/delete.png" title="' . $lang->def('_REM_FILE') . ' : ' . $file_info[MYFILE_TITLE] . '" alt="' . $lang->def('_DEL') . '" />'
                . '</a>';
        $tb->addBody($cont);
    }
    $tb->addActionAdd('<p class="new_elem_link"><a href="' . $url->getUrl('op=modfiles&working_area=' . $active_tab) . '">'
        . $lang->def('_ADD_' . $active_tab) . '</a></p>');
    $tb->addActionAdd('<p>'
        . '<a href="'
        . $url->getUrl('modname=profile&op=profile&id_user=' . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . '&ap=view_files&type=' . $active_tab . '&from=1') . '">'
        . '<img src="' . getPathImage('fw') . 'myfiles/' . $active_tab . '.gif" title="' . $lang->def($active_tab) . '" alt="' . $lang->def('_VIEW_' . $active_tab) . '" />'
        . '</a>'
        . '<a href="'
        . $url->getUrl('modname=profile&op=profile&id_user=' . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . '&ap=view_files&type=' . $active_tab . '&from=1') . '">'
        . $lang->def('_VIEW_' . $active_tab) . '</a></p>');

    $GLOBALS['page']->add($tb->getTable(), 'content');
}

function modfiles(&$url)
{
    checkPerm('view');

    require_once _base_ . '/lib/lib.form.php';
    $file_man = new MyFile(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
    $lang = Tangerine365Language::createInstance('myfiles');

    $area = importVar('working_area', false, $file_man->getDefaultArea());
    $id_file = importVar('id_file', true, 0);
    $title = '';
    $description = '';
    $file_policy = MF_POLICY_FREE;

    if ($id_file != 0) {
        $f_info = $file_man->getFileInfo($id_file);
        $title = $f_info[MYFILE_TITLE];
        $description = $f_info[MYFILE_DESCRIPTION];
        $file_policy = $f_info[MYFILE_POLICY];
    }
    $arr_policy = [
        MF_POLICY_FREE => $lang->def('_MF_POLICY_FREE'),
        MF_POLICY_TEACHER => $lang->def('_MF_POLICY_TEACHER'),
        MF_POLICY_FRIENDS => $lang->def('_MF_POLICY_FRIENDS'),
        MF_POLICY_TEACHER_AND_FRIENDS => $lang->def('_MF_POLICY_TEACHER_AND_FRIENDS'),
        MF_POLICY_NOONE => $lang->def('_MF_POLICY_NOONE'),
    ];

    $title_page = [
        $url->getUrl('op=myfiles') => $lang->def('_MYFILE'),
        $lang->def('_ADD_' . $area),
    ];
    $GLOBALS['page']->add(
        getTitleArea($title_page, 'myfile')
        . '<div class="std_block">'
        . getBackUi($url->getUrl('op=myfiles'), $lang->def('_BACK'))

        . Form::openForm('add_file', $url->getUrl('op=savefiles'), false, false, 'multipart/form-data')
        . Form::openElementSpace()

        . Form::getHidden('id_file', 'id_file', $id_file)
        . Form::getHidden('working_area', 'working_area', $area)
        . Form::getTextfield($lang->def('_TITLE'), 'title', 'title', 255, $title)
        . Form::getFilefield($lang->def('_UPLOAD'), 'uploaded_file', 'uploaded_file')
        . Form::getDropdown($lang->def('_FILE_POLICY'),
                            'file_policy',
                            'file_policy',
                            $arr_policy,
                            $file_policy)
        . Form::getTextarea($lang->def('_DESCRIPTION'), 'description', 'description', $description)
        . Form::closeElementSpace()

        . Form::openButtonSpace()
        . Form::getButton('save', 'save', ($id_file == 0 ? $lang->def('_INSERT') : $lang->def('_SAVE')))
        . Form::getButton('undo', 'undo', $lang->def('_UNDO'))
        . Form::closeButtonSpace()
        . Form::closeForm()
        . '</div>', 'content');
}

function savefiles(&$url)
{
    checkPerm('view');

    $file_man = new MyFile(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());

    $area = importVar('working_area', false, $file_man->getDefaultArea());
    $id_file = importVar('id_file', true, 0);

    $result = $file_man->insertFile($_POST['id_file'],
                                        $_POST['working_area'],
                                        $_POST['title'],
                                        $_POST['description'],
                                        (isset($_FILES['uploaded_file']) ? $_FILES['uploaded_file'] : ''),
                                        $_POST['file_policy']);

    $auditFileId = (int) $id_file;
    \Tangerine365\lib\Audit\AuditLog::record($auditFileId > 0 ? 'My File Update' : 'My File Upload', [
        'summary' => $result ? ($auditFileId > 0 ? 'Personal file updated' : 'Personal file uploaded') : 'Personal file could not be saved',
        'event_type' => $auditFileId > 0 ? 'file.updated' : 'file.uploaded',
        'category' => 'file',
        'result' => $result ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
        'resource' => \Tangerine365\lib\Audit\AuditLog::resource('my_file', $auditFileId ?: null, stripslashes((string) $_POST['title']), ['label' => 'File']),
        'context' => ['Area' => $_POST['working_area'], 'File name' => isset($_FILES['uploaded_file']['name']) && is_string($_FILES['uploaded_file']['name']) ? $_FILES['uploaded_file']['name'] : '', 'Policy' => $_POST['file_policy'] ?? ''],
    ]);

    Util::jump_to($url->getUrl('op=myfiles&working_area=' . $_POST['working_area'] . '&result=' . ($result ? 'insert_ok' : 'insert_fail')));
}

function delfiles(&$url)
{
    checkPerm('view');

    $file_man = new MyFile(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
    $lang = Tangerine365Language::createInstance('myfiles');

    $area = importVar('working_area', false, $file_man->getDefaultArea());
    $id_file = importVar('id_file', true, 0);

    if (isset($_GET['confirm'])) {
        $auditFileInfo = $file_man->getFileInfo($id_file);
        $result = $file_man->deleteFile($id_file);
        \Tangerine365\lib\Audit\AuditLog::record('My File Deletion', [
            'summary' => $result ? 'Personal file deleted' : 'Personal file could not be deleted',
            'event_type' => 'file.deleted',
            'category' => 'file',
            'result' => $result ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('my_file', $id_file, is_array($auditFileInfo) && isset($auditFileInfo[MYFILE_TITLE]) ? stripslashes((string) $auditFileInfo[MYFILE_TITLE]) : null, ['label' => 'File']),
            'context' => ['Area' => $area],
        ]);
        Util::jump_to($url->getUrl('op=myfiles&working_area=' . $area . '&result=' . ($result ? 'delete_ok' : 'delete_fail')));
    } else {
        $f_info = $file_man->getFileInfo($id_file);

        $title_page = [
            $url->getUrl('op=myfiles') => $lang->def('_MYFILE'),
            $lang->def('_DEL') . ' : ' . $f_info[MYFILE_TITLE],
        ];
        $GLOBALS['page']->add(
            getTitleArea($title_page, 'myfile')
            . '<div class="std_block">'
            . getDeleteUi($lang->def('_AREYOUSURE'),
                            '<span>' . $lang->def('_TITLE') . ' : </span>' . $f_info[MYFILE_TITLE] . '<br />'
                            . '<span>' . $lang->def('_DESCRIPTION') . ' : </span>' . $f_info[MYFILE_DESCRIPTION],
                            true,
                            $url->getUrl('op=delfiles&id_file=' . $id_file . '&confirm=1&working_area=' . $area),
                            $url->getUrl('op=myfiles&working_area=' . $area))
            . '</div>', 'content');
    }
}

function myfilesDispatch($op)
{
    require_once _base_ . '/lib/lib.urlmanager.php';
    $url = &UrlManager::getInstance('myfiles');
    $url->setStdQuery('modname=myfiles&op=myfiles');

    if (isset($_POST['undo'])) {
        $op = 'myfiles';
    }
    switch ($op) {
        case 'myfiles':
            fileList($url);
         break;

        case 'modfiles':
            modfiles($url);
         break;
        case 'savefiles':
            savefiles($url);
         break;

        case 'delfiles':
            delfiles($url);
         break;
    }
}
