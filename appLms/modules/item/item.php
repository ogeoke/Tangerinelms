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

if (!\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous()) {
    // XXX: additem
    function additem($object_item)
    {
        //checkPerm('view', false, 'storage');
        $lang = Tangerine365Language::createInstance('item');

        require_once _base_ . '/lib/lib.form.php';

        /*$GLOBALS['page']->add(getTitleArea($lang->def('_SECTIONNAME_ITEM'), 'item')
            .'<div class="std_block">'
            .getBackUi( Util::str_replace_once('&', '&amp;', $object_item->back_url).'&amp;create_result=0', $lang->def('_BACK') )

            .Form::openForm('itemform', 'index.php?modname=item&amp;op=insitem', 'std_form', 'post', 'multipart/form-data')
            .Form::openElementSpace()

            .Form::getHidden('back_url', 'back_url', htmlentities(urlencode($object_item->back_url)))
            .Form::getTextfield($lang->def('_TITLE'), 'title', 'title', 100, '', '', '', '', 'placeholder="' . $lang->def('_TITLE') . '"')
            .Form::getFilefield($lang->def('_FILE'), 'file', 'attach')

            .Form::getTextarea($lang->def('_DESCRIPTION'), 'description', 'description', $lang->def('_DESCRIPTION'))
            .Form::closeElementSpace()
            .Form::openButtonSpace()
            .Form::getButton('additem', 'additem', $lang->def('_INSERT'))
            .Form::closeButtonSpace()
            .Form::closeForm()
            .'</div>', 'content');
    */

        $GLOBALS['page']->add(Tangerine365\appCore\Template\TwigManager::getInstance()->render('upload-file.html.twig', ['back_url' => $object_item->back_url, 'op' => 'insitem', 'id_comm' => $object_item->id], _lms_ . '/views/lo'), 'content');
    }

    function insitem()
    {
        require_once _base_ . '/lib/lib.upload.php';
        $response = [];
        $response['status'] = true;
        $back_url = Tangerine365\lib\Get::pReq('back_url', DOTY_MIXED, '');
        //checkPerm('view', false, 'storage');

        $idCourse = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');

        try {
            $filesInfo = json_decode($_REQUEST['info'], true);
        } catch (JsonException $e) {
            $response['status'] = false;
            $response['errors'][] = Lang::t('_INPUT_IS_NOT_VALID', 'item');
            echo json_encode($response);
            exit();
        }
        if (isset($idCourse) && defined('LMS')) {
            $quota = $GLOBALS['course_descriptor']->getQuotaLimit();

            $used = $GLOBALS['course_descriptor']->getUsedSpace();

            $totalSize = 0;
            foreach ($filesInfo as $index => $fileItem) {
                $index = sanitizeData($index);
                $file = $_FILES['file' . $index];

                $totalSize += Tangerine365\lib\Get::dir_size($file['tmp_name']);
            }
            if (Util::exceed_quota('', $quota, $used, $totalSize)) {
                $response['errors']['quota'] = Lang::t('_QUOTA_EXCEDED', 'item');
                echo json_encode($response);
                exit();
            }
        }

        $idLessons = [];
        foreach ($filesInfo as $index => $fileItem) {
            $fileIndex = 'file' . $index;
            $error = false;
            // plain text like the form's own title and description fields
            $fileItem['title'] = Tangerine365\lib\Get::filter((string) ($fileItem['title'] ?? ''), DOTY_STRING);
            $fileItem['description'] = Tangerine365\lib\Get::filter((string) ($fileItem['description'] ?? ''), DOTY_STRING);
            if (empty(trim($fileItem['title']))) {
                $response['status'] = false;
                $response['errors']['files'][$fileIndex] = Lang::t('_ITEM_DOES_NOT_HAVE_TITLE', 'item');
                $error = true;
            }

            $file = $_FILES[$fileIndex];

            if (empty($file['name'])) {
                $response['status'] = false;
                $response['errors']['files'][$fileIndex] = Lang::t('_FILE_IS_UNSPECIFIED', 'item');
                $error = true;
            }

            if(Validator::isExecutableOrWebAppFile($file['tmp_name'])){
                $response['status'] = false;
                $response['errors']['files'][$fileIndex] = 'Suspicious File Type Detected';
                $error = true;
            }

            // the stored name is sanitized, which removes inner extensions, so check the name the user sent
            if (!$error && ($rejection = Validator::strictUploadRejection($file['tmp_name'], $file['name'])) !== null) {
                $response['status'] = false;
                $response['errors']['files'][$fileIndex] = "Error: The file type is not allowed. Please upload a valid file. ($rejection)";
                $error = true;
            }

//            if(!Validator::validateFile($file['tmp_name'])){
//                $response['status'] = false;
//                $response['errors']['files'][$fileIndex] = 'Invalid File Type Specified';
//                $error = true;
//            }

            if (!$error) {
                $path = '/' . _folder_lms_ . '/' . Tangerine365\lib\Get::sett('pathlesson');
                $savefile = ($idCourse ?? '0') . '_' . random_int(0, 100) . '_' . time() . '_' . sanitize_filename($file['name']);
                $savefile = str_replace("'", "\'", $savefile); //Patch file con apostrofo
                $strategy = UploadStrategyFactory::getStrategy();
                $uploaded = false;
                if ($strategy instanceof LocalUploadStrategy && file_exists(_files_ . $path . $savefile)) {
                    $response['status'] = false;
                    $response['errors']['files'][$fileIndex] = Lang::t('_FILE_ERROR_UPLOAD', 'item');
                }else{
                    $uploadResult = $strategy->upload($file['tmp_name'], $path . $savefile);
                    if(!$uploadResult['success']){
                        $response['status'] = false;
                        $response['errors']['files'][$fileIndex] = itemUploadError($uploadResult);
                    } else {
                        $uploaded = true;
                    }
                }

                $idLesson = 0;
                if ($uploaded) {
                    $idUser = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
                    $title = sanitizeData($fileItem['title']);
                    $desc = sanitizeData($fileItem['description']);
                    $insert_query = "INSERT INTO %lms_materials_lesson  (author,title,description,path)VALUES('" . $idUser . "','" . $title . "','" . $desc . "','$savefile')";

                    if (!sql_query($insert_query)) {
                        sl_unlink($path . $savefile);
                        $response['errors']['files'][$fileIndex] = Lang::t('_FILE_OPERATION_FAILURE', 'item');
                    } else {
                        if (isset($idCourse) && defined('LMS')) {
                            $GLOBALS['course_descriptor']->addFileToUsedSpace(_files_ . $path . $savefile);
                        }
                        list($idLesson) = sql_fetch_row(sql_query('SELECT LAST_INSERT_ID()'));
                        $idLessons[] = $idLesson;
                    }
                }

                \Tangerine365\lib\Audit\AuditLog::recordLearningObject('File Learning Object Creation', empty($response['errors']['files'][$fileIndex]) ? 'File uploaded' : 'File upload failed', 'learning_object.created', 'item', $idLesson, $fileItem['title'], [
                    'result' => empty($response['errors']['files'][$fileIndex]) ? 'success' : 'failed',
                    'context' => ['File Name' => $file['name'], 'File Size' => ($file['size'] ?? 0) . ' bytes'],
                ]);
            }
        }

        $response['back_url'] = str_replace('&amp;', '&', $back_url . '&id_los=' . implode(',', $idLessons) . '&create_result=3');

        echo json_encode($response);
        exit();
    }

    /** The message for a failed upload; the queued error is dropped so it cannot resurface on a later page. */
    function itemUploadError(array $uploadResult): string
    {
        \Tangerine365\lib\Tangerine365::removeErrors();
        $message = $uploadResult['message'] ?? '';

        return $message === '' || $message === 'ERR_UPLOAD_FAILED' ? Lang::t('_ERROR_UPLOAD', 'standard') : $message;
    }

    //= XXX: edit=====================================================================

    function moditem($object_item)
    {
        //checkPerm('view', false, 'storage');
        $units = ['B', 'KB', 'MB', 'GB', 'TB', 'PB', 'EB', 'ZB', 'YB'];
        require_once _base_ . '/lib/lib.form.php';
        $lang = Tangerine365Language::createInstance('item');

        $back_coded = htmlentities(urlencode($object_item->back_url));

        list($filename, $title, $description) = sql_fetch_row(sql_query('SELECT path, title, description'
        . ' FROM %lms_materials_lesson'
        . ' WHERE idLesson = ' . (int) $object_item->id . ''));

        $file['name'] = $title;
        $file['description'] = $description;
        $file['size'] = filesize(_base_ . '/files/appLms/' . Tangerine365\lib\Get::sett('pathlesson') . $filename);

        $power = $file['size'] > 0 ? floor(log($file['size'], 1024)) : 0;
        $file['size_label'] = number_format($file['size'] / pow(1024, $power), 2, '.', ',') . ' ' . $units[$power];
        $files[] = $file;

        /*
            $GLOBALS['page']->add(getTitleArea($lang->def('_SECTIONNAME_ITEM'), 'item')
                . '<div class="std_block">'
                . getBackUi(Util::str_replace_once('&', '&amp;', $object_item->back_url) . '&amp;mod_result=0', $lang->def('_BACK'))

                . Form::openForm('itemform', 'index.php?modname=item&amp;op=upitem', 'std_form', 'post', 'multipart/form-data')
                . Form::openElementSpace()

                . Form::getHidden('idItem', 'idItem', $object_item->getId())
                . Form::getHidden('back_url', 'back_url', htmlentities(urlencode($object_item->back_url)))
                . Form::getTextfield($lang->def('_TITLE'), 'title', 'title', 100, $title)

                . Form::getTextarea($lang->def('_DESCRIPTION'), 'description', 'description', $description)
                . Form::closeElementSpace()
                . Form::openButtonSpace()
                . Form::getButton('additem', 'additem', $lang->def('_SAVE'))
                . Form::closeButtonSpace()
                . Form::closeForm()
                . '</div>', 'content');
                */

        $GLOBALS['page']->add(Tangerine365\appCore\Template\TwigManager::getInstance()->render('editfile.html.twig', ['back_url' => $object_item->back_url, 'files' => $files, 'op' => 'upitem', 'id_comm' => $object_item->id], _lms_ . '/views/lo'), 'content');
    }

    function upitem()
    {
        //checkPerm('view', false, 'storage');

        require_once _base_ . '/lib/lib.upload.php';
        $response = [];
        $response['status'] = true;
        $back_url = Tangerine365\lib\Get::pReq('back_url', DOTY_MIXED, '');
        $idLesson = sanitizeInt(Tangerine365\lib\Get::pReq('id_comm', DOTY_INT, null));
        $title = Tangerine365\lib\Get::pReq('title', DOTY_STRING, Lang::t('_NOTITLE', 'item', 'lms'));
        $description = Tangerine365\lib\Get::pReq('description', DOTY_STRING, '');
        $idCourse = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');

        try {
            $filesInfo = json_decode($_REQUEST['info'], true);
        } catch (JsonException $e) {
            $response['status'] = false;
            $response['errors'][] = Lang::t('_INPUT_IS_NOT_VALID', 'item');
            echo json_encode($response);
            exit();
        }

        //save file
        if (is_countable($filesInfo) && count($filesInfo)) {
            $path = '/appLms/' . Tangerine365\lib\Get::sett('pathlesson');

            foreach ($filesInfo as $index => $fileItem) {
                $file = $_FILES['file' . $index] ?? [];
                if (!empty($file['name']) && ($rejection = Validator::strictUploadRejection($file['tmp_name'], $file['name'])) !== null) {
                    $response['status'] = false;
                    $response['errors']['files']['file' . $index] = "Error: The file type is not allowed. Please upload a valid file. ($rejection)";
                    echo json_encode($response);
                    exit();
                }
            }

            // the old file is deleted below, only once the new one is stored ------------

            list($old_file) = sql_fetch_row(sql_query("
            SELECT path
            FROM %lms_materials_lesson
            WHERE idLesson = '" . (int) $idLesson . "'"));

            $size = Tangerine365\lib\Get::file_size(_files_ . $path . $old_file);

            if (isset($idCourse) && defined('LMS')) {
                // control course quota ---------------------------------------------------

                $quota = $GLOBALS['course_descriptor']->getQuotaLimit();
                $used = $GLOBALS['course_descriptor']->getUsedSpace() - $size;

                $totalSize = 0;
                foreach ($filesInfo as $index => $fileItem) {
                    $file = $_FILES['file' . $index];

                    $totalSize += Tangerine365\lib\Get::dir_size($file['tmp_name']);
                }
                if (Util::exceed_quota('', $quota, $used, $totalSize)) {
                    $response['errors']['quota'] = Lang::t('_QUOTA_EXCEDED', 'item');
                    echo json_encode($response);
                    exit();
                }
            }

            // save new file ------------------------------------------------------------
            foreach ($filesInfo as $index => $fileItem) {
                $fileIndex = 'file' . $index;
                $error = false;
                // plain text like the form's own title and description fields
                $fileItem['title'] = Tangerine365\lib\Get::filter((string) ($fileItem['title'] ?? ''), DOTY_STRING);
                $fileItem['description'] = Tangerine365\lib\Get::filter((string) ($fileItem['description'] ?? ''), DOTY_STRING);
                if (empty(trim($fileItem['title']))) {
                    $response['status'] = false;
                    $response['errors']['files'][$fileIndex] = Lang::t('_ITEM_DOES_NOT_HAVE_TITLE', 'item');
                    $error = true;
                }

                $file = $_FILES[$fileIndex];

                if (empty($file['name'])) {
                    $response['status'] = false;
                    $response['errors']['files'][$fileIndex] = Lang::t('_FILE_IS_UNSPECIFIED', 'item');
                    $error = true;
                }

                if (!$error) {
                    $path = '/' . _folder_lms_ . '/' . Tangerine365\lib\Get::sett('pathlesson');
                    $savefile = ($idCourse ?? '0') . '_' . random_int(0, 100) . '_' . time() . '_' . sanitize_filename($file['name']);
                    $savefile = str_replace("'", "\'", $savefile); //Patch file con apostrofo
                    $strategy = UploadStrategyFactory::getStrategy();
                    $uploaded = false;
                    if ($strategy instanceof LocalUploadStrategy && file_exists(_files_ . $path . $savefile)) {
                        $response['status'] = false;
                        $response['errors']['files'][$fileIndex] = Lang::t('_FILE_ERROR_UPLOAD', 'item');
                    }else{
                        $uploadResult = $strategy->upload($file['tmp_name'], $path . $savefile);
                        if(!$uploadResult['success']){
                            $response['status'] = false;
                            $response['errors']['files'][$fileIndex] = itemUploadError($uploadResult);
                        } else {
                            $uploaded = true;
                        }
                    }

                    if ($uploaded) {
                        $idUser = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
                        $title = sanitizeData($fileItem['title']);
                        $desc = sanitizeData($fileItem['description']);

                        $update_query = "UPDATE %lms_materials_lesson  SET author = '" . $idUser . "', title = '" . $title . "', description = '" . $desc . "', path = '$savefile'
                    WHERE idLesson = '" . $idLesson . "'";

                        if (!sql_query($update_query)) {
                            sl_unlink($path . $savefile);
                            $response['errors']['files'][$fileIndex] = Lang::t('_FILE_OPERATION_FAILURE', 'item');
                        } else {
                            if (isset($idCourse) && defined('LMS')) {
                                $GLOBALS['course_descriptor']->addFileToUsedSpace(_files_ . $path . $savefile);
                            }
                            if ($old_file != '') {
                                sl_unlink($path . $old_file);
                                if (isset($idCourse) && defined('LMS')) {
                                    $GLOBALS['course_descriptor']->subFileToUsedSpace(false, $size);
                                }
                                $old_file = ''; // several files in one request share this one row
                            }
                        }
                    }

                    \Tangerine365\lib\Audit\AuditLog::recordLearningObject('File Learning Object Update', empty($response['errors']['files'][$fileIndex]) ? 'File replaced' : 'File replacement failed', 'learning_object.updated', 'item', $idLesson, $fileItem['title'], [
                        'result' => empty($response['errors']['files'][$fileIndex]) ? 'success' : 'failed',
                        'context' => ['File Name' => $file['name'], 'File Size' => ($file['size'] ?? 0) . ' bytes'],
                    ]);
                }
            }
        } else {
            $update_query = "UPDATE %lms_materials_lesson  SET author = '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "', title = '" . $title . "', description = '" . $description . "'
            WHERE idLesson = '" . (int) $idLesson . "'";

            if (!sql_query($update_query)) {
                $response['errors'][] = Lang::t('_FILE_OPERATION_FAILURE', 'item');
            } else {
                \Tangerine365\lib\Audit\AuditLog::recordLearningObject('File Learning Object Update', 'File title/description updated', 'learning_object.updated', 'item', (int) $idLesson, $title);
            }
            $back_url = Tangerine365\lib\Get::site_url() . _folder_lms_ . '/' . $back_url;
        }

        if(isset($idCourse) && defined("LMS")) {

            require_once($GLOBALS['where_lms'].'/class.module/track.object.php');
            Track_Object::updateObjectTitle($_POST['id_comm'], 'item', $_POST['title']);
        }

        $response['back_url'] = str_replace('&amp;', '&', $back_url . '&id_los=' . (int) $idLesson . '&mod_result=1');
        echo json_encode($response);
        exit();
    }

    function downloaditem(){
        require_once _base_ . '/lib/lib.download.php';
        $idLesson = Tangerine365\lib\Get::req('id_item', DOTY_INT, null);

        if($idLesson){
            list($file, $title) = sql_fetch_row(sql_query('SELECT path, title'
            . ' FROM %lms_materials_lesson'
            . " WHERE idLesson = '" . $idLesson . "'"));

            //recognize mime type
            $expFileName = explode('.', $file);
            $totPart = count($expFileName) - 1;
            if(fsMethod()){
                $fspath = \Tangerine365\lib\Get::cfg("fsfilepath").'/appLms/' . Tangerine365\lib\Get::sett('pathlesson').$file;
                downloadFiles($fspath, $file);
            }else{
                sendFile('/appLms/' . Tangerine365\lib\Get::sett('pathlesson'), $file, $expFileName[$totPart]);
            }
        }
    }
    //= XXX: switch===================================================================
    switch ($GLOBALS['op']) {
        case 'insitem':
            insitem();
            break;
        case 'upitem':
            upitem();
            break;
        case 'downloaditem':
            downloaditem();
            break;
    }
}
