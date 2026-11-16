<?php

use Tangerine365\lib\Domain\DomainHandler;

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

require_once _lms_ . '/lib/lib.light_repo.php';
require_once _lms_ . '/lib/lib.forum_ui.php'; // shared 1Gov list/empty-state/action renderers

function repoList(&$url)
{
    checkPerm('view');

    $lang = Tangerine365Language::createInstance('light_repo');
    $idCourse = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');

    $file_man = new LightRepoManager(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), $idCourse);

    $mod_perm = checkPerm('mod', true);

    $repositories = $file_man->getRepoList(!$mod_perm);

    if ($repositories !== false && sql_num_rows($repositories) == 1 && !$mod_perm) {
        $repo = sql_fetch_row($repositories);

        return repoMyDetails($url, $repo[LR_ID]);
    }
    if (use1GovBranding()) {
        ogRepoList($url, $file_man, $repositories, $mod_perm, $lang);

        return;
    }
    $newRepoButton = $mod_perm
        ? '<a class="fm-btn fm-btn-primary" href="' . $url->getUrl('op=mod_repo') . '" title="' . $lang->def('_NEW_REPOSITORY') . '">'
            . '<i data-lucide="circle-plus"></i><span>' . $lang->def('_NEW_REPOSITORY') . '</span></a>'
        : '';
    cout(
        '<div id="light_repo_block" class="std_block fm-page fm-repo-page">'
        . '<div class="fm-head"><div class="fm-head-text"><h1 class="fm-heading">' . $lang->def('_TITLE_LIGHT_REPO') . '</h1></div>'
        . $newRepoButton . '</div>', 'content');

    if ($repositories !== false && sql_num_rows($repositories) > 0) {
        if (isset($_GET['result'])) {
            switch ($_GET['result']) {
                case 'ok_mod':  UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'light_repo')); break;
                case 'ok_del':  UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'light_repo')); break;
            }
        }
    } else {
        cout($lang->def('_NO_REPOSITORY_FOUND'), 'content');
    }

    while ($repo = sql_fetch_row($repositories)) {
        $last_enter = $file_man->getUserLastEnterInRepo($repo[LR_ID]);
        $new_file = $file_man->getNumberOfFileInReport($repo[LR_ID], $last_enter);
        cout(
            '<article class="fm-repo-card list_block" id="repo_container_' . $repo[LR_ID] . '">'
            . '<h2 class="fm-repo-title heading"><a href="' . $url->getUrl('op=' . ($mod_perm ? 'repo_manager_details' : 'repo_my_details') . '&id_repo=' . $repo[LR_ID]) . '">'
                . $repo[LR_TITLE]
            . '</a></h2>'
            . '<div class="fm-repo-body content">' . $repo[LR_DESCR] . '</div>'
            . '<p class="fm-repo-files"><i data-lucide="file-text"></i><span>' . $lang->def('_FILE_COUNT') . ': ' . $repo[LR_FILECOUNT] . '</span></p>', 'content');
        if ($mod_perm) {
            if (isset($new_file) && $new_file !== '0') {
                cout('<b>(' . $new_file . ' ' . $lang->def('_REPO_NEW_FILE') . ')</b>', 'content');
            }

            cout('<div class="fm-actions actions">'
                . '<ul class="link_list_inline">'
                . '<li>'
                . '<a href="' . $url->getUrl('op=mod_repo&id_repo=' . $repo[LR_ID]) . '" title="' . $lang->def('_MOD') . '">'
                . '<i data-lucide="pencil" class="me-1"></i><span>' . $lang->def('_MOD') . '</span></a>'
                . '</li>'
                . '<li>'
                . '<a href="' . $url->getUrl('op=del_repo&id_repo=' . $repo[LR_ID]) . '" title="' . $lang->def('_DEL') . ' : ' . $repo[LR_TITLE] . '">'
                . '<i data-lucide="trash-2" class="me-1"></i><span>' . $lang->def('_DEL') . '</span></a>'
                . '</li>'
                . '</ul></div>', 'content');
        }

        cout('</article>', 'content');
    }
    if ($mod_perm) {
        require_once _base_ . '/lib/lib.dialog.php';
        setupHrefDialogBox('a[href*=del_repo]');
    }
    cout('</div>', 'content');
}

function modRepo(&$url)
{
    checkPerm('mod');

    require_once _base_ . '/lib/lib.form.php';
    $idCourse = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
    $lang = Tangerine365Language::createInstance('light_repo');
    $file_man = new LightRepoManager(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), $idCourse);

    $id_repo = importVar('id_repo', true, 0);

    // recovering file repository information
    $repo = false;
    $operation = 'Creation';
    if ($id_repo != 0) {
        $operation = "Update";
        $repo = $file_man->getRepoDetails($id_repo);
    }
    if ($repo == false) {
        $repo[LR_TITLE] = '';
        $repo[LR_DESCR] = '';
        $repo[LR_TEACHER_ALERT] = false;
    }

    if (!use1GovBranding()) {
    cout(
        '<div class="std_block fm-page fm-form-page fm-repo-form">'
        . '<div class="fm-crumbs"><a href="index.php?r=lms/dashboard/show">Dashboard</a><span>&rsaquo;</span><a href="' . $url->getUrl() . '">' . $lang->def('_TITLE_LIGHT_REPO') . '</a></div>'
        . '<h1 class="fm-heading">' . ($id_repo == 0 ? $lang->def('_NEW_REPOSITORY') : $lang->def('_MOD') . ' ' . $lang->def('_TITLE_LIGHT_REPO')) . '</h1>'
        . ($id_repo == 0 ? '' : '<p class="fm-subtitle">' . $repo[LR_TITLE] . '</p>')
        . '<a class="fm-back" href="' . $url->getUrl() . '"><i data-lucide="arrow-left"></i><span>Back to ' . $lang->def('_TITLE_LIGHT_REPO') . '</span></a>', 'content');
    }

    // save modification if needed
    if (isset($_POST['save'])) {
        $data[LR_IDCOURSE] = $idCourse;
        $data[LR_TITLE] = importVar('repo_title', false, '');
        $data[LR_DESCR] = importVar('repo_descr', false, '');
        $data[LR_TEACHER_ALERT] = (int) importVar('repo_teacher_alert');

        if (trim($data[LR_TITLE]) == '') {
            $data[LR_TITLE] = $lang->def('_NOTITLE');
        }

        if (!$file_man->saveRepo($id_repo, $data)) {
            cout(Tangerine365\lib\Get::append_alert($lang->def('_ERR_MOD_REPO')), 'content');
        } else {
            Events::trigger('core.logger.activitylog', [
                'action' => "New Repository $operation",
                'details' => "New Repository $operation:<br>" .
                "Course ID:  $idCourse <br>".
                "repository Name: ".$data[LR_TITLE] . "<br>",
                'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
                'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
                'other_info' => ''
            ]);
            Util::jump_to($url->getUrl('result=ok_mod'));
        }
    }

    if (use1GovBranding()) {
        ogRepoForm($url, $id_repo, $repo, $lang);

        return;
    }
    // form for input
    cout(''
        . Form::openForm('mod_repo_form', $url->getUrl('op=mod_repo'))

        . Form::openElementSpace()
        . Form::getHidden('id_repo', 'id_repo', $id_repo)
        . Form::getTextfield($lang->def('_TITLE'),
                                'repo_title',
                                'repo_title',
                                255,
                                importVar('repo_title', false, $repo[LR_TITLE]))
        . Form::getTextarea($lang->def('_DESCRIPTION'),
                                'repo_descr',
                                'repo_descr',
                                importVar('repo_descr', false, $repo[LR_DESCR]))

        . Form::closeElementSpace()
        . Form::openButtonSpace()
        . Form::getCheckbox($lang->def('_TEACHER_ALERT', 'light_repo'),
                                'repo_teacher_alert',
                                'repo_teacher_alert',
                                importVar('repo_teacher_alert', false, 1))
        . Form::getButton('save', 'save', $lang->def('_SAVE'))
        . Form::getButton('undo', 'undo', $lang->def('_UNDO'))

        . Form::closeButtonSpace()
        . Form::closeForm(), 'content');

    cout('</div>', 'content');
}

function delRepo(&$url)
{
    checkPerm('mod');

    require_once _lms_ . '/lib/lib.light_repo.php';
    $idCourse = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
    $re = false;
    if (!isset($_GET['confirm']) && use1GovBranding()) {
        // reached without the JavaScript dialog (which adds confirm=1): ask here instead of silently reporting an error
        $id_repo = Tangerine365\lib\Get::req('id_repo', DOTY_INT, 0);
        $repo = (new LightRepoManager(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), $idCourse))->getRepoDetails($id_repo);
        if (empty($repo)) {
            Util::jump_to($url->getUrl('op=repolist&result=err'));
        }
        $GLOBALS['page']->add(getContentHeader('Delete repository', [['label' => 'Repository', 'url' => $url->getUrl('op=repolist')], ['label' => strip_tags((string) $repo[LR_TITLE])]])
            . '<div class="std_block">'
            . ogForumConfirmUi('Delete this repository?', '<p class="og-confirm__subject">' . ogForumE(strip_tags((string) $repo[LR_TITLE])) . '</p>', true,
                $url->getUrl('op=del_repo&id_repo=' . $id_repo . '&confirm=1'), $url->getUrl('op=repolist'),
                'Delete repository', 'All files in it, uploaded by any learner, are deleted too. This cannot be undone.')
            . '</div>', 'content');

        return;
    }
    if (isset($_GET['confirm'])) {
        $id_repo = Tangerine365\lib\Get::req('id_repo', DOTY_INT, 0);
        $file_man = new LightRepoManager(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), $idCourse);
        $re = $file_man->deleteRepo($id_repo);
        Events::trigger('core.logger.activitylog', [
            'action' => "Repository Deletion",
            'details' => "Repository Deleted:<br>" .
            "Course ID:  $idCourse <br>".
            "repository ID: $id_repo<br>",
            'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
            'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
            'other_info' => ''
        ]);
    }
    Util::jump_to($url->getUrl('op=repolist&result=' . ($re ? 'ok_del' : 'err')));
}

function repoMyDetails(&$url, $passed_repo = 0)
{
    checkPerm('view');

    require_once _base_ . '/lib/lib.table.php';
    $idCourse = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
    $lang = Tangerine365Language::createInstance('light_repo');
    $file_man = new LightRepoManager(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), $idCourse);
    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

    $id_repo = importVar('id_repo', true, $passed_repo);
    // recovering file repository information
    $repo = $file_man->getRepoDetails($id_repo);

    $file_man->setUserLastEnterInRepo($id_repo);

    $of_user = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
    $page_title = [$url->getUrl() => $lang->def('_TITLE_LIGHT_REPO'), $repo[LR_TITLE]];

    $file_list = $file_man->getRepoFileListOfAuthor($id_repo, $of_user);

    if (use1GovBranding()) {
        ogRepoFiles($url, $file_man, $id_repo, $repo, $file_list, false, $lang);

        return;
    }
    cout(
        getTitleArea($page_title, 'light_repo')
        . '<div class="std_block" id="light_repo_block">', 'content');

    if (isset($_GET['result'])) {
        switch ($_GET['result']) {
                case 'file_ok':  UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'light_repo')); break;
                case 'file_err':  UIFeedback::error(Lang::t('_FILE_ERR', 'light_repo')); break;
            }
    }

    $table = new Table(0, $lang->def('_CAPTION_USER_FILE_LIST'), $lang->def('_SUMMARY_USER_FILE_LIST'));

    $content_h = [
        $lang->def('_FILENAME'),
        $lang->def('_DESCRIPTION'),
        $lang->def('_DATE'),
        '<img src="' . getPathImage() . 'standard/edit.png" alt="' . $lang->def('_MOD') . '" />',
        '<img src="' . getPathImage() . 'standard/delete.png" alt="' . $lang->def('_DEL') . '" />',
    ];
    $type_h = ['', '', '', 'image', 'image'];
    $table->addHead($content_h, $type_h);

    $url->addToStdQuery('id_repo=' . $id_repo);

    while ($file = sql_fetch_row($file_list)) {
        // convert filename
        $file[LR_FILE_NAME] = implode('_', array_slice(explode('_', $file[LR_FILE_NAME]), 3));

        $content = [];

        $content[] = ''
            . '<a href="' . $url->getUrl('op=download_file&id_repo=' . $id_repo . '&id_file=' . $file[LR_FILE_ID]) . '" title="' . $lang->def('_DOWNLOAD') . '' . strip_tags($file[LR_FILE_NAME]) . '">'
                . '<img src="' . getPathImage() . 'standard/download.png" alt="' . $lang->def('_DOWNLOAD') . '" /> ' . $file[LR_FILE_NAME]
            . '</a>';

        $content[] = $file[LR_FILE_DESCR];

        $content[] = Format::date($file[LR_FILE_POSTDATE], 'datetime');
        //$content[] = $file[LR_FILE_DESCR];

        $content[] = ''
            . '<a href="' . $url->getUrl('op=mod_file&id_repo=' . $id_repo . '&id_file=' . $file[LR_FILE_ID]) . '"' .
                    ' title="' . $lang->def('_MOD') . '' . strip_tags($file[LR_FILE_NAME]) . '">'
                . '<img src="' . getPathImage('fw') . 'standard/edit.png" alt="' . $lang->def('_MOD') . ' : ' . strip_tags($file[LR_FILE_NAME]) . '" />'
            . '</a>';

        $content[] = ''
            . '<a href="' . $url->getUrl('op=del_file&id_repo=' . $id_repo . '&id_file=' . $file[LR_FILE_ID]) . '"' .
                    ' title="' . $lang->def('_DEL') . '' . strip_tags($file[LR_FILE_NAME]) . '">'
                . '<img src="' . getPathImage('fw') . 'standard/delete.png" alt="' . $lang->def('_DEL') . ' : ' . strip_tags($file[LR_FILE_NAME]) . '" />'
            . '</a>';

        $table->addBody($content, false, false, 'file_container_' . $file[LR_FILE_ID]);
    }
    $table->addActionAdd('<a class="dd_link" href="' . $url->getUrl('op=mod_file&id_repo=' . $id_repo) . '" title="' . $lang->def('_ADD_FILE') . '">'
            . $lang->def('_UPLOAD')
        . '</a>');

    require_once _base_ . '/lib/lib.dialog.php';
    setupHrefDialogBox('a[href*=del_file]');

    cout($table->getTable(), 'content');

    cout('</div>', 'content');
}

/**
 * A learner (no "mod") may only edit or delete a file they uploaded. modFile() and delFile() took any id_file:
 * a learner could open another learner's file, overwrite its description and take it over (id_author), or
 * delete it, just by changing id_file in the URL. Same rule as downloadFile().
 */
function lightRepoOwnsFile($file_man, int $id_file): bool
{
    if ($id_file === 0) {
        return true;
    }
    $re = $file_man->getFileInfo($id_file);
    $file = $re ? sql_fetch_row($re) : false;
    // the file must belong to a repository of the current course (getRepoDetails is course-scoped): staff with "mod"
    // used to pass for any id_file, so a teacher could edit or delete another course's files by changing the URL
    if (!$file || !$file_man->getRepoDetails((int) $file[LR_FILE_ID_REPO])) {
        return false;
    }

    return checkPerm('mod', true) || (int) $file[LR_FILE_AUTHOR] === (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
}

function modFile(&$url)
{
    checkPerm('view');
    $mod_perm = checkPerm('mod', true);

    require_once _base_ . '/lib/lib.form.php';
    $idCourse = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
    $lang = Tangerine365Language::createInstance('light_repo');
    $file_man = new LightRepoManager(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), $idCourse);

    $id_repo = importVar('id_repo', true, 0);
    $id_file = importVar('id_file', true, 0);
    if (!lightRepoOwnsFile($file_man, (int) $id_file)) {
        Util::jump_to($url->getUrl('op=repo_my_details&id_repo=' . $id_repo . '&result=file_err'));
    }

    if (isset($_POST['undo'])) {
        Util::jump_to($url->getUrl('op=' . ($mod_perm ? 'repo_manager_details' : 'repo_my_details') . '&id_repo=' . $id_repo));
    }
    if (isset($_POST['save'])) {
        // save changes
        $file_info[LR_FILE_ID_REPO] = $id_repo;
        $file_info[LR_FILE_NAME] = (isset($_FILES['file_name']) ? $_FILES['file_name'] : false);
        $file_info[LR_FILE_DESCR] = $_POST['file_descr'];
        $file_info[LR_FILE_AUTHOR] = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        $file_info[LR_FILE_POSTDATE] = date('Y-m-d H:i:s');

        $re = $file_man->saveFile($id_file, $file_info);

        $repo = $file_man->getRepoDetails($id_repo);
        \Tangerine365\lib\Audit\AuditLog::recordLearningObject($id_file == 0 ? 'Repository File Upload' : 'Repository File Update', $id_file == 0 ? 'File uploaded to course repository' : 'File of course repository updated', $id_file == 0 ? 'learning_object.created' : 'learning_object.updated', 'light_repo', $id_repo, $repo[LR_TITLE], [
            'result' => $re ? 'success' : 'failed',
            'context' => ['File ID' => $id_file ?: null, 'File Name' => !empty($_FILES['file_name']['name']) ? $_FILES['file_name']['name'] : null, 'File Size' => !empty($_FILES['file_name']['size']) ? $_FILES['file_name']['size'] . ' bytes' : null],
        ]);
        if ((int) $repo[LR_TEACHER_ALERT]) {
            $mailer = Tangerine365\lib\Mailer\Tangerine365Mailer::getInstance();
            $teachers = Man_Course::getIdUserOfLevel($idCourse, '6');
            $courseInfo = Man_Course::getCourseInfo($idCourse);
            $userId = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst();
            $teacherRecipients = [];
            //pick the parmas for translations
            $arraySubst = [
                '[repo_name]' => $repo[LR_TITLE],
                '[course_name]' => $courseInfo['name'],
                '[user_id]' => $userId,
            ];
            $subject = Lang::t('_TEACHER_ALERT_SUBJECT', 'light_repo', $arraySubst);
            $baseBody = Lang::t('_TEACHER_ALERT_BODY', 'light_repo', $arraySubst);
            $attachments = [];
            $userManager = new Tangerine365ACLManager();
            foreach ($teachers as $teacher) {
                $userInfo = $userManager->getUser($teacher, false);
                $teacherRecipient = $userInfo[ACL_INFO_EMAIL];
                $mailer->SendMail(
                    [$teacherRecipient],
                    $subject,
                    $baseBody,
                    DomainHandler::getInstance()->getMailerField('sender_mail_system'),
                    $attachments,
                    [
                        MAIL_REPLYTO => DomainHandler::getInstance()->getMailerField('replyto_mail'),
                        MAIL_SENDER_ACLNAME => DomainHandler::getInstance()->getMailerField('sender_name_system'),
                    ]
                );
            }
        }

        Util::jump_to($url->getUrl('op=' . ($mod_perm ? 'repo_manager_details' : 'repo_my_details') . '&id_repo=' . $id_repo . '&result=' . ($re ? 'file_ok' : 'file_err')));
    }

    $repo = $file_man->getRepoDetails($id_repo);
    $page_title = [$url->getUrl() => $lang->def('_TITLE_LIGHT_REPO'), $url->getUrl('op=' . ($mod_perm ? 'repo_manager_details' : 'repo_my_details') . '&id_repo=' . $id_repo) => $repo[LR_TITLE]];

    if ($id_file == 0) {
        $page_title[] = $lang->def('_UPLOAD');
        $file = [];
        $file[LR_FILE_NAME] = false;
        $file[LR_FILE_DESCR] = '';
    } else {
        $file = sql_fetch_row($file_man->getFileInfo($id_file));
        $page_title[] = implode('_', array_slice(explode('_', $file[LR_FILE_NAME]), 3));
    }

    if (use1GovBranding()) {
        ogRepoFileForm($url, $id_repo, $id_file, $repo, $file, $mod_perm, $lang);

        return;
    }
    cout(
        getTitleArea($page_title, 'light_repo')
        . '<div class="std_block">', 'content');

    cout(
        Form::openForm('mod_file', $url->getUrl('op=mod_file&id_repo=' . $id_repo), false, false, 'multipart/form-data')
        . Form::openElementSpace()

        . Form::getHidden('id_file', 'id_file', $id_file)
        . Form::getHidden('id_repo', 'id_repo', $id_repo)
        . Form::getExtendedFileField($lang->def('_UPLOAD'),
                                        'file_name',
                                        'file_name',
                                        $file[LR_FILE_NAME],
                                        implode('_', array_slice(explode('_', $file[LR_FILE_NAME]), 3)),
                                        true,
                                        false
                                    )
        . Form::getTextarea($lang->def('_DESCRIPTION'), 'file_descr', 'file_descr', importVar('file_descr', false, $file[LR_FILE_DESCR], true))

        . Form::closeElementSpace()

        . Form::openButtonSpace()
        . Form::getButton('save', 'save', $lang->def('_SAVE'))
        . Form::getButton('undo', 'undo', $lang->def('_UNDO'))
        . Form::closeButtonSpace()
        . Form::closeForm(), 'content');

    cout('</div>', 'content');
}

function delFile(&$url)
{
    checkPerm('view');
    $mod_perm = checkPerm('mod', true);

    require_once _lms_ . '/lib/lib.light_repo.php';
    $idCourse = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
    $re = false;
    $id_repo = Tangerine365\lib\Get::req('id_repo', DOTY_INT, 0); // read before the branch: the final redirect needs it either way
    if (!isset($_GET['confirm']) && use1GovBranding()) {
        // reached without the JavaScript dialog (which adds confirm=1): ask here instead of reporting "file error"
        $id_file = Tangerine365\lib\Get::req('id_file', DOTY_INT, 0);
        $file_man = new LightRepoManager(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), $idCourse);
        $back = $url->getUrl('op=' . ($mod_perm ? 'repo_manager_details' : 'repo_my_details') . '&id_repo=' . $id_repo);
        if (!lightRepoOwnsFile($file_man, (int) $id_file)) {
            Util::jump_to($url->getUrl('op=repo_my_details&id_repo=' . $id_repo . '&result=file_err'));
        }
        $info = sql_fetch_row($file_man->getFileInfo($id_file));
        $name = $info ? implode('_', array_slice(explode('_', (string) $info[LR_FILE_NAME]), 3)) : '';
        $GLOBALS['page']->add(getContentHeader('Delete file', [['label' => 'Repository', 'url' => $url->getUrl('op=repolist')], ['label' => 'Files', 'url' => $back]])
            . '<div class="std_block">'
            . ogForumConfirmUi('Delete this file?', '<p class="og-confirm__subject">' . ogForumE($name) . '</p>', true,
                $url->getUrl('op=del_file&id_repo=' . $id_repo . '&id_file=' . $id_file . '&confirm=1'), $back,
                'Delete file', 'This cannot be undone.')
            . '</div>', 'content');

        return;
    }
    if (isset($_GET['confirm'])) {
        $id_file = Tangerine365\lib\Get::req('id_file', DOTY_INT, 0);

        $file_man = new LightRepoManager(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), $idCourse);
        if (!lightRepoOwnsFile($file_man, (int) $id_file)) {
            Util::jump_to($url->getUrl('op=repo_my_details&id_repo=' . $id_repo . '&result=file_err'));
        }
        $old_file = sql_fetch_row($file_man->getFileInfo($id_file));
        $re = $file_man->deleteFile($id_file);
        $repo = $file_man->getRepoDetails($id_repo);
        \Tangerine365\lib\Audit\AuditLog::recordLearningObject('Repository File Deletion', 'File removed from course repository', 'learning_object.deleted', 'light_repo', $id_repo, $repo[LR_TITLE] ?? null, [
            'result' => $re ? 'success' : 'failed',
            'context' => ['File ID' => $id_file, 'File Name' => $old_file ? implode('_', array_slice(explode('_', $old_file[LR_FILE_NAME]), 3)) : null],
        ]);
    }
    Util::jump_to($url->getUrl('op=' . ($mod_perm ? 'repo_manager_details' : 'repo_my_details') . '&id_repo=' . $id_repo . '&result=' . ($re ? 'file_ok' : 'file_err')));
}

function repoManagerDetails(&$url)
{
    checkPerm('mod');

    require_once _base_ . '/lib/lib.table.php';

    $lang = Tangerine365Language::createInstance('light_repo');
    $idCourse = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
    $file_man = new LightRepoManager(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), $idCourse);

    $id_repo = importVar('id_repo', true, 0);

    // recovering file repository information
    $repo = $file_man->getRepoDetails($id_repo);

    $file_man->setUserLastEnterInRepo($id_repo);

    if (use1GovBranding()) {
        $last_enter = $file_man->getUserLastEnterInRepo($id_repo);
        ogRepoManager($url, $id_repo, $repo, $file_man->getRepoUserListWithFileCount($id_repo, $last_enter), $lang);

        return;
    }
    cout(
        getTitleArea([$url->getUrl() => $lang->def('_TITLE_LIGHT_REPO'), $repo[LR_TITLE]], 'light_repo')
        . '<div class="std_block">', 'content');

    $last_enter = $file_man->getUserLastEnterInRepo($id_repo);
    $file_list = $file_man->getRepoUserListWithFileCount($id_repo, $last_enter);

    $table = new Table(0, $lang->def('_CAPTION_USER_FILE_LIST'), $lang->def('_SUMMARY_USER_FILE_LIST'));

    $content_h = [
        $lang->def('_USERNAME'),
        $lang->def('_LOADED_FILE'),
        $lang->def('_VIEW'),
    ];
    $type_h = ['', '', 'image'];
    $table->addHead($content_h, $type_h);

    $url->addToStdQuery('id_repo=' . $id_repo);

    foreach ($file_list as $file) {
        $content = [];
        $content[] = $file['username'];
        $content[] = (isset($file['file_count']) ? $file['file_count'] : '0')
            . (isset($file['file_new']) ? '<b>(' . $file['file_new'] . $lang->def('_REPO_NEW_FILE') . ' )</b> ' : '');

        if (isset($file['file_count'])) {
            $content[] = ''
            . '<a href="' . $url->getUrl('op=repo_user_details&id_user=' . $file['id_user']) . '" title="' . $lang->def('_VIEW_USER_FILE_LIST') . '' . strip_tags($file['username']) . '">'
                . '<img src="' . getPathImage() . 'standard/view.png" alt="' . $lang->def('_VIEW_USER_FILE_LIST') . '' . strip_tags($file['username']) . '" />'
            . '</a>';
        } else {
            $content[] = '';
        }

        $table->addBody($content);
    }
    cout($table->getTable(), 'content');

    cout('</div>', 'content');
}

function repoUserDetails(&$url, $passed_repo = 0)
{
    checkPerm('view');

    require_once _base_ . '/lib/lib.table.php';

    $lang = Tangerine365Language::createInstance('light_repo');
    $idCourse = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
    $file_man = new LightRepoManager(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), $idCourse);
    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

    $id_repo = importVar('id_repo', true, $passed_repo);
    $of_user = importVar('id_user', true, 0);
    // recovering file repository information
    $repo = $file_man->getRepoDetails($id_repo);

    if (checkPerm('mod', true)) {
        $page_title = [
            $url->getUrl() => $lang->def('_TITLE_LIGHT_REPO'),
            $url->getUrl('op=repo_manager_details&id_repo=' . $id_repo) => $repo[LR_TITLE],
            $acl_man->getUserName($of_user),
        ];
    } else {
        $of_user = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        $page_title = [$url->getUrl() => $lang->def('_TITLE_LIGHT_REPO'), $repo[LR_TITLE]];
    }
    $file_list = $file_man->getRepoFileListOfAuthor($id_repo, $of_user);

    if (use1GovBranding()) {
        ogRepoFiles($url, $file_man, $id_repo, $repo, $file_list, checkPerm('mod', true) ? (int) $of_user : false, $lang);

        return;
    }
    cout(
        getTitleArea($page_title, 'light_repo')
        . '<div class="std_block">', 'content');

    $table = new Table(0, $lang->def('_CAPTION_USER_FILE_LIST'), $lang->def('_SUMMARY_USER_FILE_LIST'));

    $content_h = [
        $lang->def('_FILENAME'),
        $lang->def('_DESCRIPTION'),
        $lang->def('_DATE'),
        '<img src="' . getPathImage() . 'standard/download.png" alt="' . $lang->def('_DOWNLOAD') . '" />',
        '<img src="' . getPathImage() . 'standard/delete.png" alt="' . $lang->def('_DEL') . '" />',
    ];
    $type_h = ['', '', '', 'image', 'image'];
    $table->addHead($content_h, $type_h);

    $url->addToStdQuery('id_repo=' . $id_repo);

    while ($file = sql_fetch_row($file_list)) {
        $content = [];
        $content[] = implode('_', array_slice(explode('_', $file[LR_FILE_NAME]), 3));

        $content[] = $file[LR_FILE_DESCR];

        $content[] = Format::date($file[LR_FILE_POSTDATE], 'datetime');
        //$content[] = $file[LR_FILE_DESCR];

        $content[] = ''
            . '<a href="' . $url->getUrl('op=download_file&id_file=' . $file[LR_FILE_ID]) . '" title="' . $lang->def('_DOWNLOAD') . '' . strip_tags($file[LR_FILE_NAME]) . '">'
                . '<img src="' . getPathImage() . 'standard/download.png" alt="' . $lang->def('_DOWNLOAD') . '' . strip_tags($file[LR_FILE_NAME]) . '" />'
            . '</a>';

        $content[] = ''
            . '<a href="' . $url->getUrl('op=del_file&id_repo=' . $id_repo . '&id_file=' . $file[LR_FILE_ID]) . '"' .
                    ' title="' . $lang->def('_DEL') . '' . strip_tags($file[LR_FILE_NAME]) . '">'
                . '<img src="' . getPathImage('fw') . 'standard/delete.png" alt="' . $lang->def('_DEL') . ' : ' . strip_tags($file[LR_FILE_NAME]) . '" />'
            . '</a>';

        $table->addBody($content);
    }
    cout($table->getTable(), 'content');

    require_once _base_ . '/lib/lib.dialog.php';
    setupHrefDialogBox('a[href*=del_file]');

    cout('</div>', 'content');
}

function downloadFile(&$url)
{
    checkPerm('view');

    // retrive file info
    $id_file = importVar('id_file', true, 0);
    $idCourse = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
    $file_man = new LightRepoManager(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), $idCourse);

    $file = $file_man->getFileInfo($id_file);
    if ($file !== false) {
        $file = sql_fetch_row($file);
    }

    if (!checkPerm('mod', true) && ($file[LR_FILE_AUTHOR] != \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt())) {
        Util::jump_to($url->getUrl());
    }
    require_once _base_ . '/lib/lib.download.php';
    sendFile($file_man->getFilePath(), $file[LR_FILE_NAME]);
}

// ---------------------------------------------------------------------------------------------------------
// 1Gov (Gov Knowledge) views of the course repository. Same data (LightRepoManager), same ops and URL
// parameters, same permission checks (done by the callers above); only the presentation differs.
// ---------------------------------------------------------------------------------------------------------

function ogRepoE($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8', false);
}

/** Stored names are "<idst>_<rand>_<time>_<name>": the name the user uploaded. */
function ogRepoFileName(string $stored): string
{
    return implode('_', array_slice(explode('_', $stored), 3));
}

/** [lucide icon, type label] from the file extension. */
function ogRepoFileType(string $name): array
{
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $map = [
        'pdf' => ['file-text', 'PDF'], 'doc' => ['file-text', 'Word'], 'docx' => ['file-text', 'Word'], 'odt' => ['file-text', 'Document'],
        'txt' => ['file-text', 'Text'], 'rtf' => ['file-text', 'Document'],
        'xls' => ['file-spreadsheet', 'Excel'], 'xlsx' => ['file-spreadsheet', 'Excel'], 'csv' => ['file-spreadsheet', 'CSV'], 'ods' => ['file-spreadsheet', 'Spreadsheet'],
        'ppt' => ['presentation', 'PowerPoint'], 'pptx' => ['presentation', 'PowerPoint'], 'odp' => ['presentation', 'Presentation'],
        'png' => ['file-image', 'Image'], 'jpg' => ['file-image', 'Image'], 'jpeg' => ['file-image', 'Image'], 'gif' => ['file-image', 'Image'], 'svg' => ['file-image', 'Image'], 'webp' => ['file-image', 'Image'],
        'mp4' => ['file-video', 'Video'], 'mov' => ['file-video', 'Video'], 'avi' => ['file-video', 'Video'], 'webm' => ['file-video', 'Video'],
        'mp3' => ['file-audio', 'Audio'], 'wav' => ['file-audio', 'Audio'], 'm4a' => ['file-audio', 'Audio'],
        'zip' => ['file-archive', 'Archive'], 'rar' => ['file-archive', 'Archive'], '7z' => ['file-archive', 'Archive'],
    ];

    return $map[$ext] ?? ['file', $ext !== '' ? strtoupper($ext) : 'File'];
}

function ogRepoSize(?int $bytes): string
{
    if ($bytes === null) {
        return '';
    }
    $units = ['B', 'KB', 'MB', 'GB'];
    $i = 0;
    $n = (float) $bytes;
    while ($n >= 1024 && $i < 3) {
        $n /= 1024;
        ++$i;
    }

    return ($i === 0 ? (int) $n : number_format($n, 1)) . ' ' . $units[$i];
}

function ogRepoBack(string $href, string $label): string
{
    return '<p class="og-forum__back"><a class="og-link" href="' . $href . '"><i data-lucide="arrow-left" aria-hidden="true"></i> ' . ogRepoE($label) . '</a></p>';
}

function ogRepoNotice(): string
{
    switch ($_GET['result'] ?? '') {
        case 'ok_mod':
        case 'ok_del':
        case 'file_ok':
            return '<div class="og-repo__notice is-ok" role="status"><i data-lucide="circle-check" aria-hidden="true"></i> ' . Lang::t('_OPERATION_SUCCESSFUL', 'light_repo') . '</div>';
        case 'file_err':
        case 'err':
            return '<div class="og-repo__notice is-err" role="alert"><i data-lucide="circle-alert" aria-hidden="true"></i> ' . Lang::t('_FILE_ERR', 'light_repo') . '</div>';
    }

    return '';
}

/** Repository cards: name, description, file count (staff: all files, learners: their own), new files for staff. */
function ogRepoList($url, $file_man, $repositories, bool $mod_perm, $lang): void
{
    $cards = '';
    $n = 0;
    while ($repositories && ($repo = sql_fetch_row($repositories))) {
        ++$n;
        $open = $url->getUrl('op=' . ($mod_perm ? 'repo_manager_details' : 'repo_my_details') . '&id_repo=' . $repo[LR_ID]);
        $new = $mod_perm ? (int) $file_man->getNumberOfFileInReport($repo[LR_ID], $file_man->getUserLastEnterInRepo($repo[LR_ID])) : 0;
        $descr = trim(html_entity_decode(strip_tags((string) $repo[LR_DESCR]), ENT_QUOTES, 'UTF-8'));
        $count = (int) $repo[LR_FILECOUNT];
        $cards .= '<li class="og-repo__card">'
            . '<a class="og-repo__card-link" href="' . $open . '"><span class="og-repo__card-icon"><i data-lucide="folder" aria-hidden="true"></i></span>'
            . '<span class="og-repo__card-title">' . ogRepoE(strip_tags((string) $repo[LR_TITLE])) . '</span></a>'
            . ($descr !== '' ? '<p class="og-repo__card-text">' . ogRepoE(mb_strimwidth($descr, 0, 160, '…')) . '</p>' : '')
            . '<div class="og-repo__card-foot"><span class="og-badge og-badge--info">' . $count . ' ' . ($count === 1 ? 'file' : 'files') . ($mod_perm ? '' : ' uploaded by you') . '</span>'
            . ($new > 0 ? '<span class="og-badge og-badge--success">' . $new . ' new</span>' : '')
            . ($mod_perm
                ? '<span class="og-forum__actions">'
                    . ogForumAct($url->getUrl('op=mod_repo&id_repo=' . $repo[LR_ID]), 'pencil', $lang->def('_MOD') . ': ' . strip_tags((string) $repo[LR_TITLE]))
                    . ogForumAct($url->getUrl('op=del_repo&id_repo=' . $repo[LR_ID]), 'trash-2', $lang->def('_DEL') . ' : ' . strip_tags((string) $repo[LR_TITLE]), true)
                    . '</span>'
                : '')
            . '</div></li>';
    }
    if ($mod_perm) {
        require_once _base_ . '/lib/lib.dialog.php';
        setupHrefDialogBox('a[href*=del_repo]');
    }
    cout(getContentHeader('Course repository', [], $mod_perm
            ? 'Spaces where learners hand in files for this course.'
            : 'Hand in files for this course. Only you and the course staff can see what you upload.',
            $mod_perm ? [['label' => $lang->def('_NEW_REPOSITORY'), 'url' => $url->getUrl('op=mod_repo'), 'icon' => '<i data-lucide="folder-plus" aria-hidden="true"></i>']] : [])
        . '<div class="std_block og-repo">' . ogRepoNotice()
        . ($n > 0
            ? '<ul class="og-repo__grid">' . $cards . '</ul>'
            : ogForumEmpty('folder-open', 'No repositories yet', $mod_perm
                ? 'Create a repository so learners can hand in files for this course.'
                : 'When the course staff open a repository, you can upload your files here.'))
        . '</div>', 'content');
}

/**
 * Files of one author in a repository. $of_user false: the learner's own files (upload, edit, delete);
 * an idst: a staff member looking at that learner's files (download, delete), as repoUserDetails().
 */
function ogRepoFiles($url, $file_man, int $id_repo, $repo, $file_list, $of_user, $lang): void
{
    $staff = $of_user !== false;
    $rows = '';
    $n = 0;
    $total = 0;
    $dir = $GLOBALS['where_files_relative'] . $file_man->getFilePath();
    while ($file_list && ($file = sql_fetch_row($file_list))) {
        ++$n;
        $name = ogRepoFileName((string) $file[LR_FILE_NAME]);
        [$icon, $type] = ogRepoFileType($name);
        $path = $dir . $file[LR_FILE_NAME];
        $bytes = ($file[LR_FILE_NAME] !== '' && is_file($path)) ? (int) filesize($path) : null;
        $total += (int) $bytes;
        $dl = $url->getUrl('op=download_file&id_repo=' . $id_repo . '&id_file=' . $file[LR_FILE_ID]);
        $descr = trim(strip_tags((string) $file[LR_FILE_DESCR]));
        $acts = '<a class="btn btn-default btn-sm" href="' . $dl . '" title="' . ogRepoE($lang->def('_DOWNLOAD') . ' ' . $name) . '"><i data-lucide="download" aria-hidden="true"></i> ' . $lang->def('_DOWNLOAD') . '</a>';
        if (!$staff) {
            $acts .= ogForumAct($url->getUrl('op=mod_file&id_repo=' . $id_repo . '&id_file=' . $file[LR_FILE_ID]), 'pencil', $lang->def('_MOD') . ' ' . $name);
        }
        $acts .= ogForumAct($url->getUrl('op=del_file&id_repo=' . $id_repo . '&id_file=' . $file[LR_FILE_ID]), 'trash-2', $lang->def('_DEL') . ' ' . $name, true);
        $rows .= '<li class="og-repo__file" data-name="' . ogRepoE(mb_strtolower($name . ' ' . $descr)) . '">'
            . '<span class="og-repo__file-icon"><i data-lucide="' . $icon . '" aria-hidden="true"></i></span>'
            . '<div class="og-repo__file-main"><a class="og-repo__file-name" href="' . $dl . '">' . ogRepoE($name !== '' ? $name : 'Untitled file') . '</a>'
            . ($descr !== '' ? '<p class="og-repo__file-descr">' . ogRepoE($descr) . '</p>' : '')
            . '<p class="og-repo__file-meta">' . ogRepoE($type) . ($bytes !== null ? ' · ' . ogRepoSize($bytes) : ' · file missing on the server')
            . ' · ' . Format::date($file[LR_FILE_POSTDATE], 'datetime') . '</p></div>'
            . '<div class="og-repo__file-acts og-forum__actions">' . $acts . '</div></li>';
    }
    require_once _base_ . '/lib/lib.dialog.php';
    setupHrefDialogBox('a[href*=del_file]');

    $title = strip_tags((string) $repo[LR_TITLE]);
    $who = $staff ? \Tangerine365\lib\Tangerine365::getAclManager()->getUserName($of_user) : '';
    $descr = trim(html_entity_decode(strip_tags((string) $repo[LR_DESCR]), ENT_QUOTES, 'UTF-8'));
    $actions = $staff ? [] : [['label' => $lang->def('_UPLOAD'), 'url' => $url->getUrl('op=mod_file&id_repo=' . $id_repo), 'icon' => '<i data-lucide="upload" aria-hidden="true"></i>']];
    $filter = $n > 1
        ? '<div class="og-input-icon og-repo__filter"><i data-lucide="search" aria-hidden="true"></i><input class="form-control" type="search" id="og_repo_filter" placeholder="Filter files" aria-label="Filter files by name or description"></div>'
        : '';
    cout(getContentHeader($staff ? 'Files from ' . $who : $title, [], $staff ? $title : ($descr !== '' ? mb_strimwidth($descr, 0, 180, '…') : 'Your files in this repository.'), $actions)
        . '<div class="std_block og-repo">'
        . ogRepoBack($staff ? $url->getUrl('op=repo_manager_details&id_repo=' . $id_repo) : $url->getUrl(), $staff ? 'All learners' : 'All repositories')
        . ogRepoNotice()
        . ogForumListPanel($staff ? 'Uploaded files' : 'Your files', $n . ' ' . ($n === 1 ? 'file' : 'files') . ($total > 0 ? ' · ' . ogRepoSize($total) : ''),
            $n > 0
                ? '<ul class="og-repo__files" id="og_repo_files">' . $rows . '</ul><p class="og-repo__nomatch" id="og_repo_nomatch" hidden>No files match your filter.</p>'
                : ogForumEmpty('file-up', $staff ? 'No files yet' : 'You have not uploaded any files', $staff ? 'This learner has not handed in anything here.' : 'Upload a file to hand it in to the course staff.',
                    $staff ? '' : '<a class="btn btn-primary" href="' . $url->getUrl('op=mod_file&id_repo=' . $id_repo) . '"><i data-lucide="upload" aria-hidden="true"></i> ' . $lang->def('_UPLOAD') . '</a>'),
            $filter)
        . '</div>'
        . ($filter !== '' ? '<script>(function () {
            var q = document.getElementById("og_repo_filter"), list = document.getElementById("og_repo_files"), none = document.getElementById("og_repo_nomatch");
            if (!q || !list) { return; }
            q.addEventListener("input", function () {
                var t = q.value.trim().toLowerCase(), shown = 0;
                list.querySelectorAll(".og-repo__file").forEach(function (li) { var ok = !t || li.dataset.name.indexOf(t) !== -1; li.hidden = !ok; if (ok) { shown++; } });
                none.hidden = shown !== 0;
            });
        })();</script>' : ''), 'content');
}

/** Staff view of a repository: every learner of the course with their file count and new files. */
function ogRepoManager($url, int $id_repo, $repo, array $users, $lang): void
{
    $rows = '';
    $handed = 0;
    $files = 0;
    foreach ($users as $u) {
        $count = (int) ($u['file_count'] ?? 0);
        $files += $count;
        $handed += $count > 0 ? 1 : 0;
        $view = $url->getUrl('op=repo_user_details&id_repo=' . $id_repo . '&id_user=' . $u['id_user']);
        $rows .= '<tr><th scope="row"><span class="og-repo__user"><img src="' . ogRepoE(getUserProfilePicture((int) $u['id_user'])) . '" alt=""> ' . ogRepoE(strip_tags((string) $u['username'])) . '</span></th>'
            . '<td class="text-center"><span class="og-count og-count--threads">' . $count . '</span>'
            . (!empty($u['file_new']) ? '<span class="og-count__new">' . (int) $u['file_new'] . ' new</span>' : '') . '</td>'
            . '<td class="text-end">' . ($count > 0
                ? '<a class="btn btn-default btn-sm" href="' . $view . '" title="' . ogRepoE($lang->def('_VIEW_USER_FILE_LIST') . ' ' . strip_tags((string) $u['username'])) . '"><i data-lucide="eye" aria-hidden="true"></i> View files</a>'
                : '<span class="og-forum__last-meta">Nothing yet</span>') . '</td></tr>';
    }
    $title = strip_tags((string) $repo[LR_TITLE]);
    cout(getContentHeader($title, [], 'Who has handed in files to this repository.',
            [['label' => $lang->def('_MOD'), 'class' => 'btn btn-default', 'url' => $url->getUrl('op=mod_repo&id_repo=' . $id_repo), 'icon' => '<i data-lucide="pencil" aria-hidden="true"></i>']])
        . '<div class="std_block og-repo">'
        . ogRepoBack($url->getUrl(), 'All repositories')
        . ogRepoNotice()
        . ogForumListPanel('Learners', count($users) . ' ' . (count($users) === 1 ? 'learner' : 'learners') . ' · ' . $handed . ' handed in · ' . $files . ' ' . ($files === 1 ? 'file' : 'files'),
            $users
                ? '<div class="table-responsive"><table class="table table-hover align-middle og-repo__table"><caption class="screenreader">Files handed in by each learner</caption>'
                    . '<thead><tr><th scope="col">' . $lang->def('_USERNAME') . '</th><th scope="col" class="text-center">' . $lang->def('_LOADED_FILE') . '</th><th scope="col"><span class="screenreader">' . $lang->def('_VIEW') . '</span></th></tr></thead>'
                    . '<tbody>' . $rows . '</tbody></table></div>'
                : ogForumEmpty('users', 'No learners to show', 'Learners enrolled on this course will appear here.'))
        . '</div>', 'content');
}

/** Create / edit a repository. Same form id, action, field and button names as modRepo(). */
function ogRepoForm($url, int $id_repo, $repo, $lang): void
{
    $title = (string) importVar('repo_title', false, $repo[LR_TITLE]);
    $alert = isset($_POST['save']) ? isset($_POST['repo_teacher_alert']) : (bool) $repo[LR_TEACHER_ALERT];
    cout(getContentHeader($id_repo == 0 ? $lang->def('_NEW_REPOSITORY') : 'Edit repository', [], $id_repo == 0 ? 'Open a space where learners hand in files.' : strip_tags($title))
        . '<div class="std_block og-pform og-repo-form">'
        . ogRepoBack($url->getUrl(), 'All repositories')
        . Form::openForm('mod_repo_form', $url->getUrl('op=mod_repo'), 'og-pform__form')
        . Form::getHidden('id_repo', 'id_repo', $id_repo)
        . '<section class="og-pform__section"><div class="og-pform__fields og-pform__fields--wide">'
        . '<div class="og-pform__field"><label for="repo_title">' . $lang->def('_TITLE') . '</label>'
        . '<input type="text" class="form-control" id="repo_title" name="repo_title" maxlength="255" value="' . ogRepoE($title) . '"></div>'
        . '<div class="og-pform__field og-forum-form__editor"><label for="repo_descr">' . $lang->def('_DESCRIPTION') . '</label>'
        . loadHtmlEditor('', 'repo_descr', 'repo_descr', importVar('repo_descr', false, $repo[LR_DESCR]), 'textarea')
        . '<small class="og-pform__hint">Tell learners what to hand in here.</small></div>'
        . '<label class="og-forum-form__option" for="repo_teacher_alert"><input type="checkbox" id="repo_teacher_alert" name="repo_teacher_alert" value="1"' . ($alert ? ' checked' : '') . '>'
        . '<span><strong>' . $lang->def('_TEACHER_ALERT', 'light_repo') . '</strong><small>The course teachers get an e-mail when a learner uploads a file.</small></span></label>'
        . '</div></section>'
        . '<div class="og-pform__actions"><button type="submit" class="btn btn-primary" id="save" name="save" value="1"><i data-lucide="save" aria-hidden="true"></i> ' . $lang->def('_SAVE') . '</button>'
        . '<button type="submit" class="btn btn-default" id="undo" name="undo" value="1" formnovalidate>Cancel</button></div>'
        . Form::closeForm() . '</div>', 'content');
}

/** Upload / replace a file. Same form id, action, field (file_name, file_descr) and button names as modFile(). */
function ogRepoFileForm($url, int $id_repo, int $id_file, $repo, $file, bool $mod_perm, $lang): void
{
    $current = $id_file ? ogRepoFileName((string) $file[LR_FILE_NAME]) : '';
    $max = min(iniSizeToMb(ini_get('post_max_size')), iniSizeToMb(ini_get('upload_max_filesize')));
    $back = $url->getUrl('op=' . ($mod_perm ? 'repo_manager_details' : 'repo_my_details') . '&id_repo=' . $id_repo);
    cout(getContentHeader($id_file ? 'Edit file' : 'Upload a file', [], strip_tags((string) $repo[LR_TITLE]))
        . '<div class="std_block og-pform og-repo-form">'
        . ogRepoBack($back, strip_tags((string) $repo[LR_TITLE]))
        . Form::openForm('mod_file', $url->getUrl('op=mod_file&id_repo=' . $id_repo), 'og-pform__form', false, 'multipart/form-data')
        . Form::getHidden('id_file', 'id_file', $id_file)
        . Form::getHidden('id_repo', 'id_repo', $id_repo)
        . '<section class="og-pform__section"><div class="og-pform__fields og-pform__fields--wide">'
        . '<div class="og-pform__field"><span class="og-forum-form__label">' . ($id_file ? 'Replace the file' : 'File') . '</span>'
        . '<label class="og-pform__drop" for="file_name"><i data-lucide="upload" aria-hidden="true"></i><strong>' . ($id_file ? 'Choose a new file' : 'Choose a file') . '</strong>'
        . '<span id="og-repo-file-label">' . ($current !== '' ? 'Current: ' . ogRepoE($current) . ' · ' : '') . 'up to ' . (int) $max . ' MB</span></label>'
        . '<input type="file" id="file_name" name="file_name" class="og-pform__file"' . ($id_file ? '' : ' required') . '></div>'
        . '<div class="og-pform__field og-forum-form__editor"><label for="file_descr">' . $lang->def('_DESCRIPTION') . '</label>'
        . loadHtmlEditor('', 'file_descr', 'file_descr', importVar('file_descr', false, $file[LR_FILE_DESCR], true), 'textarea') . '</div>'
        . '</div></section>'
        . '<div class="og-pform__actions"><button type="submit" class="btn btn-primary" id="save" name="save" value="1"><i data-lucide="' . ($id_file ? 'save' : 'upload') . '" aria-hidden="true"></i> ' . ($id_file ? $lang->def('_SAVE') : $lang->def('_UPLOAD')) . '</button>'
        . '<button type="submit" class="btn btn-default" id="undo" name="undo" value="1" formnovalidate>Cancel</button></div>'
        . Form::closeForm() . '</div>'
        . '<script>(function () { var f = document.getElementById("file_name"), l = document.getElementById("og-repo-file-label");
            if (f && l) { f.addEventListener("change", function () { if (f.files[0]) { l.textContent = f.files[0].name; } }); } })();</script>', 'content');
}

function lightrepoDispatch($op)
{
    require_once _base_ . '/lib/lib.urlmanager.php';
    $url = UrlManager::getInstance('light_repo');
    $url->setStdQuery('modname=light_repo&op=repolist');

    if (isset($_POST['undo'])) {
        $op = 'repolist';
    }
    switch ($op) {
        case 'repolist':
            repoList($url);
         break;
        case 'mod_repo':
            modRepo($url);
         break;
        case 'del_repo':
            delRepo($url);
         break;

        case 'repo_my_details':
            repoMyDetails($url);
         break;
        case 'mod_file':
            modFile($url);
         break;
        case 'del_file':
            delFile($url);
         break;

        case 'repo_manager_details':
            repoManagerDetails($url);
         break;
        case 'repo_user_details':
            repoUserDetails($url);
         break;
        case 'download_file':
            downloadFile($url);
         break;
    }
}
