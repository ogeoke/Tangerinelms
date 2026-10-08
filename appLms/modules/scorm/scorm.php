<?php

/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2023 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_FORMA') or exit('Direct access is forbidden.');

/*
 * @module scorm.php
 * Impor module for scorm content packages
 * @version $Id: scorm.php 1002 2007-03-24 11:55:51Z fabio $
 * @copyright 2004
 * @author Emanuele Sandri
 **/

const STRPOSTCONTENT = '_content';

function additem($object_item)
{
    //checkPerm( 'view', FALSE, 'storage' );

    $lang = FormaLanguage::createInstance('scorm', 'lms');
    require_once \FormaLms\lib\Forma::inc(_lib_ . '/lib.form.php');
    $form = new Form();

    //area title
    $GLOBALS['page']->add(getTitleArea(
            $lang->getLangText('_SCORMIMGSECTION'),
            'scorm',
            $lang->getLangText('_SCORMSECTIONNAME'))
    );

    $GLOBALS['page']->add(
        '<div class="std_block">'
        . getBackUi(Util::str_replace_once('&', '&amp;', $object_item->back_url) . '&amp;create_result=0',
            $lang->getLangText('_BACK_TOLIST'))
    );

    $GLOBALS['page']->add(Form::getFormHeader($lang->def('_SCORM_ADD_FORM')));

    $GLOBALS['page']->add(
        $form->openForm('scormform',
            'index.php?modname=scorm&amp;op=insitem',
            false,
            false,
            'multipart/form-data')
    );
    $GLOBALS['page']->add($form->openElementSpace());

    $GLOBALS['page']->add($form->getHidden('back_url', 'back_url', htmlentities(urlencode($object_item->back_url))));
    $GLOBALS['page']->add($form->getFilefield($lang->getLangText('_CONTENTPACKAGE'), 'attach', 'attach'));

    // $GLOBALS['page']->add($form->getCheckbox($lang->getLangText('_SCORMIMPORTRESOURCES'),
    //     'lesson_resources',
    //     'lesson_resources',
    //     'import'));
    $GLOBALS['page']->add('
        <div id="scorm-upload-progress" class="progress mb-2 mt-5" style="display:none;">
            <div id="scorm-upload-progress-bar" class="progress-bar progress-bar-primary progress-bar-striped progress-bar-animated"
                 role="progressbar" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100"
                 style="width: 0%;">
                <span class="">0%</span>
            </div>
        </div>
        <div id="scorm-upload-status" class="alert lms-alert"></div>
    ');
    $GLOBALS['page']->add($form->closeElementSpace());
    $GLOBALS['page']->add($form->openButtonSpace());
    $GLOBALS['page']->add($form->getButton(
        'scorm_add_submit',
        'scorm_add_submit',
        $lang->getLangText('_SCORMLOAD'),
        'forma-button'
        ));
    $GLOBALS['page']->add($form->closeButtonSpace());
    $GLOBALS['page']->add($form->closeForm() . '</div>');
    $GLOBALS['page']->add('
        <script>
        document.addEventListener("DOMContentLoaded", function () {
            var form            = document.getElementById("scormform");
            var submitBtn       = document.getElementById("scorm_add_submit");
            var progressWrap    = document.getElementById("scorm-upload-progress");
            var progressBar     = document.getElementById("scorm-upload-progress-bar");
            var statusBox       = document.getElementById("scorm-upload-status");

            if (!form) { return; }

            form.addEventListener("submit", function (e) {
                e.preventDefault();

                var fileInput = form.querySelector("input[name=\'attach\']");
                if (!fileInput || !fileInput.files.length) {
                    statusBox.textContent = "Please choose a file to upload.";
                    statusBox.className = "alert alert-danger";
                    return;
                }

                submitBtn.disabled = true;
                submitBtn.style.opacity = 0.5;
                submitBtn.style.cursor = "wait";

                statusBox.textContent = "Uploading... Please wait.";
                statusBox.className = "alert alert-info";
                progressWrap.style.display = "block";
                progressBar.style.width = "0%";
                progressBar.textContent = "0%";

                var formData = new FormData(form);
                var xhr = new XMLHttpRequest();

                var action = form.getAttribute("action");
                var separator = (action.indexOf("?") === -1) ? "?" : "&";
                xhr.open("POST", action + separator + "ajax=1", true);

                xhr.upload.addEventListener("progress", function (evt) {
                    if (evt.lengthComputable) {
                        var percent = Math.round((evt.loaded / evt.total) * 100);
                        progressBar.style.width = percent + "%";
                        progressBar.textContent = percent + "%";
                        statusBox.textContent = "Uploading... " + percent + "%";

                    if (percent === 100) {
                        statusBox.textContent = "Extracting and processing SCORM package. Please wait...";
                        statusBox.className = "alert alert-info"; // Blue for info
                    }
                    }
                });

                xhr.onreadystatechange = function () {
                    if (xhr.readyState !== 4) return;

                    submitBtn.disabled = false;
                    submitBtn.style.opacity = 1;
                    submitBtn.style.cursor = "pointer";

                    if (xhr.status !== 200) {
                        statusBox.textContent = "Upload failed (HTTP " + xhr.status + ").";
                        statusBox.className = "alert alert-danger";
                        return;
                    }

                    var resp;
                    try {
                        resp = JSON.parse(xhr.responseText);
                    } catch (e) {
                        statusBox.textContent = "Unexpected server response.";
                        statusBox.className = "alert alert-danger";
                        return;
                    }

                    if (resp.success) {
                        statusBox.textContent = resp.message || "Upload completed successfully.";
                        statusBox.className = "alert alert-success";

                        if (resp.redirect) {
                            setTimeout(function () {
                                window.location.href = resp.redirect;
                            }, 1500);
                        }
                    } else {
                        statusBox.textContent = resp.message || "Upload failed.";
                        statusBox.className = "alert alert-danger";
                    }
                };

                xhr.send(formData);
            });
        });
        </script>
    ');

}
function scorm_ajax_response($isAjax, $success, $message, $redirect = '')
{
    if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success'  => (bool) $success,
            'message'  => $message,
            'redirect' => $redirect,
        ]);
        exit;
    }
}

function insitem()
{
    register_shutdown_function(function () {
        $e = error_get_last();
        if ($e) {
            logError('SCORM FATAL: ' . print_r($e, true));
        }
    });
    // check permissions (if needed)
    //checkPerm( 'view', FALSE, 'storage' );

    require_once \FormaLms\lib\Forma::inc(_lib_ . '/lib.upload.php');
    require_once \FormaLms\lib\Forma::inc(_lms_ . '/modules/scorm/RendererDb.php');
    require_once \FormaLms\lib\Forma::inc(_lms_ . '/modules/scorm/CPManager.php');

    $session = \FormaLms\lib\Session\SessionManager::getInstance()->getSession();

    $idCourse = $session->get('idCourse');
    $back_url = html_entity_decode(
        urldecode($_POST['back_url']),
        ENT_QUOTES,
        'UTF-8'
    );

    // Check if it's an AJAX request
    $isAjax = (isset($_GET['ajax']) && $_GET['ajax'] == '1')
        || (isset($_SERVER['HTTP_X_REQUESTED_WITH'])
            && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');

    // Check if a file is uploaded
    if ($_FILES['attach']['name'] == '') {
        $msg = Lang::t('_FILEUNSPECIFIED');
        \FormaLms\lib\Forma::addError($msg);
        scorm_ajax_response($isAjax, false, $msg);
        Util::jump_to('' . $back_url . '&create_result=0');
    }

    if (!empty($_FILES['attach']['error']) && $_FILES['attach']['error'] !== UPLOAD_ERR_OK) {
        $msg = ($_FILES['attach']['error'] === UPLOAD_ERR_INI_SIZE || $_FILES['attach']['error'] === UPLOAD_ERR_FORM_SIZE)
            ? 'Uploaded file exceeds the maximum allowed size.'
            : 'File upload failed. Please try again.';

        \FormaLms\lib\Forma::addError($msg);
        scorm_ajax_response($isAjax, false, $msg);
        Util::jump_to($back_url . '&create_result=0');
    }

    // Validate the SCORM package
    if (!Validator::validateScorm($_FILES['attach']['tmp_name'])) {
        $msg = 'Invalid file type specified';
        \FormaLms\lib\Forma::addError($msg);
        scorm_ajax_response($isAjax, false, $msg);
        Util::jump_to('' . $back_url . '&create_result=0');
    }

    // Check if it's an executable or web app file
    if (Validator::isExecutableOrWebAppFile($_FILES['attach']['tmp_name'])) {
        $msg = 'Suspicious file type detected';
        \FormaLms\lib\Forma::addError($msg);
        scorm_ajax_response($isAjax, false, $msg);
        Util::jump_to('' . $back_url . '&create_result=0');
    }

    // Reject the whole package if it carries scripts or unsafe paths
    if (($rejection = Validator::scormZipRejection($_FILES['attach']['tmp_name'])) !== null) {
        \FormaLms\lib\Forma::addError($rejection);
        scorm_ajax_response($isAjax, false, $rejection);
        Util::jump_to('' . $back_url . '&create_result=0');
    }

    // Define the path and file saving mechanism
    $path = str_replace('\\', '/', '/' . _folder_lms_ . '/' . FormaLms\lib\Get::sett('pathscorm'));
    // the stored copy is always <sanitized base name>.zip, whatever extension the client sent
    $safeName = substr(sanitize_filename(str_replace('.', '_', pathinfo($_FILES['attach']['name'], PATHINFO_FILENAME))), 0, 100) . '.zip';
    $savefile = \FormaLms\lib\FormaUser::getCurrentUser()->getIdSt() . '_' . rand(0, 100) . '_' . time() . '_' . $safeName;

    $isScorm = true;

    // Upload the file
    if (fsMethod()) {
        $uploadResponse = api_sl_upload($_FILES['attach']['tmp_name'], $path . $savefile, '', $isScorm);
        logError($uploadResponse);
        if (!$uploadResponse['success'] || empty($uploadResponse['data']['file']['path'])) {
            $msg = 'Upload failed';
            \FormaLms\lib\Forma::addError($msg);
            scorm_ajax_response($isAjax, false, $msg);
            Util::jump_to('' . $back_url . '&create_result=0');
        }
        $fileurl = $uploadResponse['data']['file']['url'];
        $insert_furl = "','0','" . str_replace("'", "\'", $fileurl);

    } else {
        // Local upload method
        if (!file_exists(_files_ . $path . $savefile)) {
            sl_open_fileoperations();
            if (!sl_upload($_FILES['attach']['tmp_name'], $path . $savefile)) {
                sl_close_fileoperations();
                $msg = Lang::t('_ERROR_UPLOAD');
                \FormaLms\lib\Forma::addError($msg);
                scorm_ajax_response($isAjax, false, $msg);
                Util::jump_to('' . $back_url . '&create_result=0');
            }
        } else {
            sl_close_fileoperations();
            $msg = Lang::t('_ERROR_UPLOAD');
            \FormaLms\lib\Forma::addError($msg);
            scorm_ajax_response($isAjax, false, $msg);
            Util::jump_to('' . $back_url . '&create_result=0');
        }

        $filepath = $path . $savefile . STRPOSTCONTENT;
        $zip = new PclZip(_files_ . $path . $savefile);

        // Check disk quota
        if ($idCourse && defined('LMS')) {
            $zip_content = $zip->listContent();
            $zip_extracted_size = 0;
            foreach ($zip_content as $file_info) {
                if (strpos($file_info['filename'], '../') !== false) {
                    $msg = Lang::t('_ERROR_UPLOAD');
                    \FormaLms\lib\Forma::addError($msg);
                    scorm_ajax_response($isAjax, false, $msg);
                    Util::jump_to('' . $back_url . '&create_result=0');
                }
                $zip_extracted_size += $file_info['size'];
            }

            $quota = $GLOBALS['course_descriptor']->getQuotaLimit();
            $used = $GLOBALS['course_descriptor']->getUsedSpace();

            if (Util::exceed_quota(false, (int)$quota, (int)$used, (int)$zip_extracted_size)) {
                sl_unlink($path . $savefile);
                $msg = Lang::t('_QUOTA_EXCEDED', 'course');
                \FormaLms\lib\Forma::addError($msg);
                scorm_ajax_response($isAjax, false, $msg);
                Util::jump_to('' . $back_url . '&create_result=0');
            }
            $GLOBALS['course_descriptor']->addFileToUsedSpace(false, $zip_extracted_size);
        }

        // Extract zip file
        $zip->extract(PCLZIP_OPT_PATH, _files_ . $filepath);
        $manifestPath = _files_ . $filepath . '/imsmanifest.xml';
        normalizeManifestFile($manifestPath);

        // Replace backslashes with slashes in filenames
        $finder = new Symfony\Component\Finder\Finder();
        $finder->files()->in(_files_ . $filepath);

        // Second check on what actually landed on disk; any script rejects the whole package
        if (($rejection = Validator::scormTreeRejection(_files_ . $filepath)) !== null) {
            recursiveRmdir(_files_ . $filepath);
            sl_unlink($path . $savefile);
            sl_close_fileoperations();
            \FormaLms\lib\Forma::addError($rejection);
            scorm_ajax_response($isAjax, false, $rejection);
            Util::jump_to('' . $back_url . '&create_result=0');
        }

        foreach ($finder->sortByName() as $file) {
            $newFile = str_replace('\\', '/', $file);

            if (!is_dir(dirname($newFile))) {
                if (!mkdir($concurrentDirectory = dirname($newFile), 0777, true) && !is_dir($concurrentDirectory)) {
                    throw new \RuntimeException(sprintf('Directory "%s" was not created', $concurrentDirectory));
                }
            }

            rename($file, $newFile);
        }

        if ($zip->errorCode() != PCLZIP_ERR_NO_ERROR && $zip->errorCode() != 1) {
            sl_unlink($path . $savefile);
            sl_close_fileoperations();
            $msg = Lang::t('_ERROR_UPLOAD');
            \FormaLms\lib\Forma::addError($msg);
            scorm_ajax_response($isAjax, false, $msg);
            Util::jump_to('' . $back_url . '&create_result=0');
        }

        // Remove the zip file after extraction
        sl_unlink($path . $savefile);
        sl_close_fileoperations();
        $fileurl = _files_ . $filepath;
        $insert_furl = "','0','" . str_replace("'", "\'", $savefile) . STRPOSTCONTENT;
    }

    // Try to open the content package
    $cpm = new CPManager();
    if (!$cpm->Open($fileurl)) {
        $msg = 'Error: ' . $cpm->errText . ' [' . $cpm->errCode . ']';
        \FormaLms\lib\Forma::addError($msg);
        scorm_ajax_response($isAjax, false, $msg);
        Util::jump_to('' . $back_url . '&create_result=0');
    }

    // Parse the manifest file
    if (!$cpm->ParseManifest()) {
        $msg = 'Error: ' . $cpm->errText . ' [' . $cpm->errCode . ']';
        \FormaLms\lib\Forma::addError($msg);
        scorm_ajax_response($isAjax, false, $msg);
        Util::jump_to('' . $back_url . '&create_result=0');
    }

    // Create entry in the content package table
    $query = 'INSERT INTO %lms_scorm_package'
        . ' (idpackage,idProg,path,defaultOrg,idUser,scormVersion) VALUES'
        . " ('" . sanitizeData($cpm->identifier)
        . $insert_furl
        . "','" . sanitizeData($cpm->defaultOrg)
        . "','" . (int)\FormaLms\lib\FormaUser::getCurrentUser()->getIdSt()
        . "','" . $cpm->scorm_version
        . "')";
    if (!($result = sql_query($query))) {
        $msg = Lang::t('_OPERATION_FAILURE', 'standard');
        \FormaLms\lib\Forma::addError($msg);
        scorm_ajax_response($isAjax, false, $msg);
        Util::jump_to('' . $back_url . '&create_result=0');
    }

    $idscorm_package = sql_insert_id();

    \FormaLms\lib\Audit\AuditLog::recordLearningObject('Scorm Learning Object Creation', 'SCORM package uploaded', 'learning_object.created', 'scormorg', $idscorm_package, $_REQUEST['title'] ?? null);

    // Create the resources entries
    for ($i = 0; $i < $cpm->GetResourceNumber(); ++$i) {
        $info = $cpm->GetResourceInfo($cpm->GetResourceIdentifier($i));
        $query = 'INSERT INTO %lms_scorm_resources (idsco,idscorm_package,scormtype,href)'
            . " VALUES ('" . sanitizeData($info['identifier']) . "','"
            . (int)$idscorm_package . "','"
            . $info['scormtype'] . "','"
            . sanitizeData($info['href']) . "')";

        $result = sql_query($query);

        if (!$result) {
            $msg = Lang::t('_OPERATION_FAILURE', 'standard');
            \FormaLms\lib\Forma::addError($msg);
            scorm_ajax_response($isAjax, false, $msg);
            Util::jump_to('' . $back_url . '&create_result=0');
        } elseif (sql_affected_rows() == 0) {
            $msg = Lang::t('_OPERATION_FAILURE', 'standard');
            \FormaLms\lib\Forma::addError($msg);
            scorm_ajax_response($isAjax, false, $msg);
            Util::jump_to('' . $back_url . '&create_result=0');
        }
    }

    // Save organizations
    $rdb = new RendererDb($GLOBALS['dbConn'], $GLOBALS['prefix_lms'], $idscorm_package);
    $orgElems = $cpm->orgElems;
    for ($iOrg = 0; $iOrg < $orgElems->getLength(); ++$iOrg) {
        $org = $orgElems->item($iOrg);
        $cpm->RenderOrganization($org->getAttribute('identifier'), $rdb);
    }

    if ($_POST['lesson_resources'] == 'import' || $cpm->defaultOrg == '-resource-') {
        $cpm->RenderOrganization('-resource-', $rdb);
    }

    $so = new Scorm_Organization($cpm->defaultOrg, $idscorm_package, $GLOBALS['dbConn']);
    if ($so->err_code > 0) {
        $msg = 'Error: ' . $so->getErrorText() . ' [' . $so->getErrorCode() . ']';
        \FormaLms\lib\Forma::addError($msg);
        scorm_ajax_response($isAjax, false, $msg);
        Util::jump_to('' . $back_url . '&create_result=0');
    }

    // Return success response with redirect
    $redirectUrl = $back_url . '&id_lo=' . $idscorm_package . '&create_result=2';
    scorm_ajax_response($isAjax, true, 'SCORM package uploaded successfully.', $redirectUrl);
    Util::jump_to($redirectUrl);
}

function updateitem(){
    require_once \FormaLms\lib\Forma::inc(_lib_ . '/lib.upload.php');
    require_once \FormaLms\lib\Forma::inc(_lms_ . '/modules/scorm/RendererDb.php');
    require_once \FormaLms\lib\Forma::inc(_lms_ . '/modules/scorm/CPManager.php');

    $session = \FormaLms\lib\Session\SessionManager::getInstance()->getSession();

    $idCourse = $session->get('idCourse');
    $back_url = html_entity_decode(
        urldecode($_POST['back_url']),
        ENT_QUOTES,
        'UTF-8'
    );
    $idscorm_package = sanitizeInt($_POST['idscorm_package']);

    // there is a file?
    if ($_FILES['attach']['name'] == '') {
        \FormaLms\lib\Forma::addError(Lang::t('_FILEUNSPECIFIED'));
        Util::jump_to('' . $back_url . '&create_result=0');
    }

    if(!Validator::validateScorm($_FILES['attach']['tmp_name'])){
        \FormaLms\lib\Forma::addError('Invalid File Type Secified');
        Util::jump_to('' . $back_url . '&create_result=0');
    }
    if(Validator::isExecutableOrWebAppFile($_FILES['attach']['tmp_name'])){
        \FormaLms\lib\Forma::addError('Suspicious File Type Detected');
        Util::jump_to('' . $back_url . '&create_result=0');
    }

    if (($rejection = Validator::scormZipRejection($_FILES['attach']['tmp_name'])) !== null) {
        \FormaLms\lib\Forma::addError($rejection);
        Util::jump_to('' . $back_url . '&create_result=0');
    }

    $path = str_replace('\\', '/', '/' . _folder_lms_ . '/' . FormaLms\lib\Get::sett('pathscorm'));

    // the stored copy is always <sanitized base name>.zip, whatever extension the client sent
    $safeName = substr(sanitize_filename(str_replace('.', '_', pathinfo($_FILES['attach']['name'], PATHINFO_FILENAME))), 0, 100) . '.zip';
    $savefile = \FormaLms\lib\FormaUser::getCurrentUser()->getIdSt() . '_' . rand(0, 100) . '_' . time() . '_' . $safeName;
    if (!file_exists(_files_ . $path . $savefile)) {
        sl_open_fileoperations();
        if (!sl_upload($_FILES['attach']['tmp_name'], $path . $savefile)) {
            //if( !move_uploaded_file($_FILES['attach']['tmp_name'], _files_.$path.$savefile ) ) {
            sl_close_fileoperations();
            \FormaLms\lib\Forma::addError(Lang::t('_ERROR_UPLOAD'));
            Util::jump_to('' . $back_url . '&create_result=0');
        }
    }
    else {
        sl_close_fileoperations();
        \FormaLms\lib\Forma::addError(Lang::t('_ERROR_UPLOAD'));
        Util::jump_to('' . $back_url . '&create_result=0');
    }

    $oldfilepath = $path . $_POST['old_path'];

    // compute filepath
    $filepath = $path . $savefile . STRPOSTCONTENT;
    // extract zip file
    $zip = new PclZip(_files_ . $path . $savefile);

    // check disk quota --------------------------------------------------
    if ($idCourse && defined('LMS')) {
        $zip_content = $zip->listContent();
        $zip_extracted_size = 0;
        foreach ($zip_content as $file_info) {
            if (strpos($file_info['filename'], '../') !== false) {
                \FormaLms\lib\Forma::addError(Lang::t('_ERROR_UPLOAD'));

                Util::jump_to('' . $back_url . '&create_result=0');
            }
            $zip_extracted_size += $file_info['size'];
        }

        $quota = $GLOBALS['course_descriptor']->getQuotaLimit();
        $used = $GLOBALS['course_descriptor']->getUsedSpace();

        if (Util::exceed_quota(false, (int)$quota, (int)$used, (int)$zip_extracted_size)) {
            sl_unlink($path . $savefile);
            \FormaLms\lib\Forma::addError(Lang::t('_QUOTA_EXCEDED'));
            Util::jump_to('' . $back_url . '&create_result=0');
        }
        $GLOBALS['course_descriptor']->addFileToUsedSpace(false, $zip_extracted_size);
    }
    // extract zip ------------------------------------------------------

    $zip->extract(PCLZIP_OPT_PATH, _files_ . $filepath);

    // If zip folders has \\ this code replace with slash
    //$files = glob(_files_ . $filepath . '/*');
    $finder = new Symfony\Component\Finder\Finder();
    $finder->files()->in(_files_ . $filepath);

    if (($rejection = Validator::scormTreeRejection(_files_ . $filepath)) !== null) {
        recursiveRmdir(_files_ . $filepath);
        sl_unlink($path . $savefile);
        sl_close_fileoperations();
        \FormaLms\lib\Forma::addError($rejection);
        Util::jump_to('' . $back_url . '&edit_result=0');
    }

    /** @var SplFileInfo $file */
    foreach ($finder->sortByName() as $file) {
        $newFile = str_replace('\\', '/', $file);

        if (!is_dir(dirname($newFile))) {
            if (!mkdir($concurrentDirectory = dirname($newFile), 0777, true) && !is_dir($concurrentDirectory)) {
                throw new \RuntimeException(sprintf('Directory "%s" was not created', $concurrentDirectory));
            }
        }

        rename($file, $newFile);
    }

    if ($zip->errorCode() != PCLZIP_ERR_NO_ERROR && $zip->errorCode() != 1) {
        sl_unlink($path . $savefile);
        \FormaLms\lib\Forma::addError(Lang::t('_ERROR_UPLOAD'));
        sl_close_fileoperations();

        Util::jump_to('' . $back_url . '&edit_result=0');
    }

    /* remove zip file */
    sl_unlink($path . $savefile);
    sl_close_fileoperations();

    $cpm = new CPManager();
    // try to open content package
    if (!$cpm->Open(_files_ . $filepath)) {
        recursiveRmdir(_files_ . $filepath);
        \FormaLms\lib\Forma::addError('Error1: ' . $cpm->errText . ' [' . $cpm->errCode . ']');
        Util::jump_to('' . $back_url . '&edit_result=0');
    }
    // and parse the manifest
    if (!$cpm->ParseManifest()) {
        recursiveRmdir(_files_ . $filepath);
        \FormaLms\lib\Forma::addError('Error2: ' . $cpm->errText . ' [' . $cpm->errCode . ']');
        Util::jump_to('' . $back_url . '&edit_result=0');
    }

    $oldCpm = new CPManager();
    if (!$oldCpm->Open(_files_ . $oldfilepath)) {
        recursiveRmdir(_files_ . $filepath);
        \FormaLms\lib\Forma::addError('Error3: ' . $oldCpm->errText . ' [' . $oldCpm->errCode . ']');
        Util::jump_to('' . $back_url . '&edit_result=0');
    }

     if (!$oldCpm->ParseManifest()) {
         recursiveRmdir(_files_ . $filepath);
         \FormaLms\lib\Forma::addError('Error4: ' . $oldCpm->errText . ' [' . $cpm->errCode . ']');
         Util::jump_to('' . $back_url . '&edit_result=0');
     }

    //update entry in content package table
    $query = "UPDATE %lms_scorm_package SET path='" . str_replace("'", "\'", $savefile) . STRPOSTCONTENT . "', idpackage='" . sanitizeData($cpm->identifier) ."',defaultOrg='" . sanitizeData($cpm->defaultOrg) ."',idUser='".(int) \FormaLms\lib\FormaUser::getCurrentUser()->getIdSt()."',scormVersion='" . $cpm->scorm_version . "' WHERE idscorm_package='$idscorm_package'";
     if (!($result = sql_query($query))) {
         \FormaLms\lib\Forma::addError(Lang::t('_OPERATION_FAILURE', 'standard'));
         Util::jump_to('' . $back_url . '&edit_result=0');
     }

    recursiveRmdir(_files_ . $oldfilepath);

//     if($cpm->identifier != $oldCpm->identifier){
//         recursiveRmdir(_files_ . $newFilepath);
//         \FormaLms\lib\Forma::addError('Error: Scorm package manifest ID mismatched');
//         Util::jump_to('' . $back_url . '&edit_result=0');
//     }

     $orgElems = $cpm->orgElems;
     $org = $orgElems->item(0);
     $organization = $cpm->GetOrganization($org->getAttribute('identifier'));
     $nodeTitle = $cpm->getFirstElementNode($organization, 'title');
     $title = $nodeTitle->getFirstChild();
     $scorm_title = $title->getContent();


     // Fetch existing records for the given SCORM package
    $existingRecords = [];
    $query = "SELECT idscorm_resource FROM %lms_scorm_resources WHERE idscorm_package = " . (int)$idscorm_package . " ORDER BY idscorm_resource ASC";
    $result = sql_query($query);

    while ($row = sql_fetch_assoc($result)) {
        $existingRecords[] = $row['idscorm_resource'];
    }

    $totalExisting = count($existingRecords);
    $totalNew = $cpm->GetResourceNumber();

    for ($i = 0; $i < $totalNew; ++$i) {
        $info = $cpm->GetResourceInfo($cpm->GetResourceIdentifier($i));
        $scormtype = sanitizeData($info['scormtype']);
        $idsco = sanitizeData($info['identifier']);
        $href = sanitizeData($info['href']);

        if ($i < $totalExisting) {
            $recordId = $existingRecords[$i];
            $query = "UPDATE %lms_scorm_resources SET idsco='$idsco', scormtype = '$scormtype', href = '$href'
                      WHERE idscorm_package=".(int)$idscorm_package." AND idscorm_resource = " . (int)$recordId;
        } else {
            $query = "INSERT INTO %lms_scorm_resources (idsco,idscorm_package, scormtype, href)
                      VALUES ('$idsco'," . (int)$idscorm_package . ", '$scormtype', '$href')";
        }

        $result = sql_query($query);

        if (!$result || sql_affected_rows() == 0) {
            \FormaLms\lib\Forma::addError(Lang::t('_OPERATION_FAILURE', 'standard'));
            Util::jump_to($back_url . '&edit_result=0');
        }
    }

     sql_query("UPDATE %lms_scorm_organizations SET org_identifier='".$cpm->defaultOrg."', title='" . sanitizeData($scorm_title) . "' WHERE idscorm_package=$idscorm_package");

    \FormaLms\lib\Audit\AuditLog::recordLearningObject('Scorm Learning Object Update', 'SCORM package re-uploaded', 'learning_object.updated', 'scormorg', $idscorm_package, $scorm_title, ['context' => ['File Name' => $_FILES['attach']['name'] ?? null]]);

    Util::jump_to('' . $back_url . '&id_lo=' . $idscorm_package . '&edit_result=0');

}

function moditem($object_item)
{
    checkPerm('view', false, 'storage');

    $lang = FormaLanguage::createInstance('scorm', 'lms');

    $session = \FormaLms\lib\Session\SessionManager::getInstance()->getSession();
    $idCourse = $session->get('idCourse');
    //area title
    $query = 'SELECT idOrg ' .
        ' FROM %lms_organization ' .
        ' WHERE idResource = ' . (int) $object_item->id . " AND objectType = 'scormorg' ";
    list($id_reference) = sql_fetch_row(sql_query($query));

    require_once \FormaLms\lib\Forma::inc(_lib_ . '/lib.table.php');
    $tb = new Table();
    $h_type = ['', ''];
    $h_content = [
        $lang->def('_NAME'),
        $lang->def('_LINK'),
    ];

    $tb->setColsStyle($h_type);
    $tb->addHead($h_content);

    $qry = 'SELECT item_identifier, idscorm_resource, title ' .
        ' FROM %lms_scorm_items ' .
        ' WHERE idscorm_organization = ' . (int) $object_item->id . '' .
        ' ORDER BY idscorm_item ';

    $res = sql_query($qry);
    $session = \FormaLms\lib\Session\SessionManager::getInstance()->getSession();
    $idCourse = $session->get('idCourse');

    while ($row = sql_fetch_row($res)) {
        $line = [];
        $line[] = $row[2];
        $line[] = ($row[1] != 0
            ? FormaLms\lib\Get::abs_path('lms') . '/index.php?id_course=' . $idCourse . '&amp;act=playsco&amp;courseid=' . $idCourse . '&amp;id_item=' . $id_reference . '&amp;chapter=' . $row[0] . ''
            : '');
        $tb->addBody($line);
    }

    $GLOBALS['page']->add(getTitleArea($lang->getLangText('_SCORMIMGSECTION'), 'scorm')
        . '<div class="std_block">'
        . '<div class="scorm_button_wrapper">
        <div>
            <a class="forma-button" href="index.php?r=lms/lomanagerorganization/edit&id=' . (int)$id_reference . '&type=organization&edit_mode=scorm_edit" title="Update Scorm content"> Update Scorm Content</a>
           <a class="forma-button forma-button-v1" href="index.php?modname=scorm&op=export_scorm&id=' . (int)$object_item->id . '" title="Export Scorm content"> Export Scorm Content</a>
        </div>'
        . getBackUi($object_item->back_url . '&amp;edit_result=0', $lang->getLangText('_BACK_TOLIST'))
        . '</div>'
        . $tb->getTable()
        . '</div>', 'content');
}

function modscorm($object_item)
{
    //checkPerm('view', false, 'storage');

    $lang = FormaLanguage::createInstance('scorm', 'lms');
    require_once \FormaLms\lib\Forma::inc(_lib_ . '/lib.form.php');
    $form = new Form();

    $session = \FormaLms\lib\Session\SessionManager::getInstance()->getSession();
    $idCourse = $session->get('idCourse');

    $qry = 'SELECT sp.* ' .
        ' FROM %lms_scorm_organizations so INNER JOIN %lms_scorm_package sp ON so.idscorm_package = sp.idscorm_package' .
        ' WHERE so.idscorm_organization = ' . (int) $object_item->id . '' .
        '';

    $res = sql_query($qry);
    $session = \FormaLms\lib\Session\SessionManager::getInstance()->getSession();
    $idCourse = $session->get('idCourse');

    $row = sql_fetch_assoc($res);

    $pageContent = getTitleArea($lang->getLangText('_SCORMIMGSECTION'), 'scorm') . '<div class="std_block">';
    $pageContent .= getBackUi(Util::str_replace_once('&', '&amp;', $object_item->back_url) . '&amp;edit_result=0',$lang->getLangText('_BACK_TOLIST'));
    $pageContent .=  $form->openForm('scormform','index.php?modname=scorm&amp;op=updateitem',false,false,'multipart/form-data');
    $pageContent .= $form->openElementSpace();
    $pageContent .= $form->getHidden('back_url', 'back_url', htmlentities(urlencode($object_item->back_url)));
    $pageContent .= $form->getHidden('idscorm_package', 'idscorm_package', $row['idscorm_package']);
    $pageContent .= $form->getHidden('old_path', 'old_path', $row['path']);
    $pageContent .= $form->getFilefield($lang->getLangText('_CONTENTPACKAGE'), 'attach', 'attach');
    $pageContent .= $form->closeElementSpace();
    $pageContent .= $form->openButtonSpace();
    $pageContent .= $form->getButton('scorm_edit_submit','scorm_edit_submit','Update SCORM package');
    $pageContent .= $form->closeButtonSpace();
    $pageContent .= $form->closeForm() . '</div>';

    $GLOBALS['page']->add($pageContent,'content');

}

function export_scorm()
{
    try {

        $id = FormaLms\lib\Get::req('id', DOTY_INT, false);
        $back_url = 'index.php?r=lms/lomanager/completeAction&amp;edit_result=0';
        $path = str_replace('\\', '/', '/' . _folder_lms_ . '/' . FormaLms\lib\Get::sett('pathscorm'));

        if (empty($id)) {
            throw new Exception('Missing SCORM organization ID');
        }

        $query = "SELECT sp.path, so.title FROM %lms_scorm_organizations so INNER JOIN %lms_scorm_package sp ON so.idscorm_package = sp.idscorm_package WHERE so.idscorm_organization = " . (int)$id;
        $res = sql_query($query);
        if (!$res) {
            throw new Exception('Database query failed');
        }

        $row = sql_fetch_assoc($res);
        if (!$row || empty($row['path'])) {
            throw new Exception('SCORM path not found');
        }

        $scorm_path  = preg_replace('/\s+/', ' ', trim($row['path']));
        $scorm_title = $row['title'];

        $folderToZip = _files_ . $path . $scorm_path;
        if (!is_dir($folderToZip)) {
            throw new Exception('SCORM folder does not exist: ' . $folderToZip);
        }

        $zipFilePath = _files_ . $path . sanitize_filename($scorm_title) . '.zip';

        if (file_exists($zipFilePath)) {
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="' . basename($zipFilePath) . '"');
            header('Content-Length: ' . filesize($zipFilePath));
            readfile($zipFilePath);
            unlink($zipFilePath);
            exit;
        }

        $archive = new PclZip($zipFilePath);
        $result = $archive->create([$folderToZip], PCLZIP_OPT_REMOVE_PATH, $folderToZip);

        if ($result == 0) {
            throw new Exception('Zip creation failed: ' . $archive->errorInfo(true));
        }

        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . basename($zipFilePath) . '"');
        header('Content-Length: ' . filesize($zipFilePath));
        readfile($zipFilePath);

        unlink($zipFilePath);
        exit;

    } catch (Throwable $e) {
        logError('[SCORM EXPORT ERROR] ' . $e->getMessage() . ' | ' . $e->getFile() . ':' . $e->getLine());
        Notification::error('[SCORM EXPORT ERROR] ' . $e->getMessage());
        Util::jump_to($back_url);
    }
}


function play($aidResource, $aidReference, $aback_url, $aautoplay, $aplayertemplate, $environment = 'course_lo')
{
    $GLOBALS['idReference'] = $aidReference;
    $GLOBALS['idResource'] = $aidResource;
    $GLOBALS['back_url'] = $aback_url;
    $GLOBALS['autoplay'] = $aautoplay;
    $GLOBALS['playertemplate'] = $aplayertemplate;
    $GLOBALS['environment'] = $environment;
    require \FormaLms\lib\Forma::inc(_lms_ . '/modules/scorm/scorm_frameset.php');
}

function _scorm_deleteitem($idscorm_package, $idscorm_organization, $erasetrackcontent = false)
{
    /* remove items: based on organizations */
    //$rs = sql_query("SELECT idscorm_organization FROM ".$prefix."_scorm_organizations WHERE idscorm_package=".$idscorm_package);
    //while(list($idscorm_organization) = sql_fetch_row($rs)) {
    if ($erasetrackcontent) { // selected tracking remove
        $rsItems = sql_query('SELECT idscorm_item FROM %lms_scorm_items WHERE idscorm_organization=' . $idscorm_organization);
        while (list($idscorm_item) = sql_fetch_row($rsItems)) {
            sql_query('DELETE FROM %lms_scorm_tracking WHERE idscorm_resource=' . $idscorm_item);
        }
    }
    sql_query('DELETE FROM %lms_scorm_items WHERE idscorm_organization=' . $idscorm_organization);

    //}

    /* remove organizations */
    sql_query('DELETE FROM %lms_scorm_organizations WHERE idscorm_organization=' . $idscorm_organization);

    // detect if there are other organization in package
    $rs = sql_query('SELECT idscorm_organization FROM %lms_scorm_organizations WHERE idscorm_package=' . $idscorm_package);

    if (sql_num_rows($rs) == 0) {
        $rs = sql_query('SELECT path FROM ' . $GLOBALS['prefix_lms'] . "_scorm_package WHERE idscorm_package='" . (int) $idscorm_package . "'")
        or exit(sql_error());

        list($path) = sql_fetch_row($rs);
        $scopath = str_replace('\\', '/', _files_ . '/appLms/' . FormaLms\lib\Get::sett('pathscorm'));
        $session = \FormaLms\lib\Session\SessionManager::getInstance()->getSession();
        $idCourse = $session->get('idCourse');
        /* remove all zip directory */
        if (file_exists($scopath . $path)) {
            /* if is the only occurrence of path in db delete files */
            $rs = sql_query('SELECT idscorm_package FROM %lms_scorm_package'
                . " WHERE path = '" . $path . "'");
            if (sql_num_rows($rs) == 1) {
                $size = FormaLms\lib\Get::dir_size($scopath . $path);

                require_once \FormaLms\lib\Forma::inc(_lms_ . '/modules/scorm/scorm_utils.php'); // for del tree
                delDirTree($scopath . $path);

                if (isset($idCourse) && defined('LMS')) {
                    $GLOBALS['course_descriptor']->subFileToUsedSpace(false, $size);
                }
            }
        }

        /* remove resources */
        sql_query('DELETE FROM %lms_scorm_resources WHERE idscorm_package=' . $idscorm_package);

        /* remove packages */
        sql_query('DELETE FROM %lms_scorm_package WHERE idscorm_package=' . $idscorm_package);
    }

    \FormaLms\lib\Audit\AuditLog::recordLearningObject('Scorm Learning Object Deletion', 'SCORM package deleted', 'learning_object.deleted', 'scormorg', $idscorm_package);
}

function _scorm_copyitem($idscorm_package, $idscorm_organization)
{
    require_once \FormaLms\lib\Forma::inc(_lib_ . '/lib.upload.php');
    require_once \FormaLms\lib\Forma::inc(_lms_ . '/modules/scorm/RendererDb.php');
    require_once \FormaLms\lib\Forma::inc(_lms_ . '/modules/scorm/CPManager.php');

    if (($rs = sql_query('SELECT path FROM %lms_scorm_package '
            . "WHERE idscorm_package='"
            . (int) $idscorm_package . "'")) === false) {
        \FormaLms\lib\Forma::addError(Lang::t('_OPERATION_FAILURE', 'standard') . ': ' . sql_error());

        return false;
    }

    list($path) = sql_fetch_row($rs);
    $scopath = str_replace('\\', '/', _files_ . '/appLms/' . FormaLms\lib\Get::sett('pathscorm'));

    /* copy package record */
    $rs_package = sql_query("SELECT idpackage,idProg,'" . $path . "',defaultOrg,idUser,scormVersion "
        . ' FROM %lms_scorm_package '
        . " WHERE idscorm_package='" . (int) $idscorm_package . "'");

    $arr_package = sql_fetch_row($rs_package);
    for ($i = 0; $i < count($arr_package); ++$i) {
        $arr_package[$i] = sanitizeData($arr_package[$i]);
    }
    sql_query('INSERT INTO %lms_scorm_package '
        . ' (idpackage,idProg,path,defaultOrg,idUser,scormVersion) VALUES '
        . "('" . implode("','", $arr_package) . "')");

    /*	sql_query("INSERT INTO ".$GLOBALS['prefix_lms']."_scorm_package "
                    ." (idpackage,idProg,path,defaultOrg,idUser) "
                    ." SELECT idpackage,idProg,'".$path."',defaultOrg,idUser "
                    ."   FROM ".$GLOBALS['prefix_lms']."_scorm_package "
                    ."  WHERE idscorm_package='".(int)$idscorm_package."'");*/

    $new_idscorm_package = sql_insert_id();

    \FormaLms\lib\Audit\AuditLog::recordLearningObject('Scorm Learning Object Cloning', 'SCORM package copied', 'learning_object.copied', 'scormorg', $new_idscorm_package, null, ['context' => ['Copied From Package ID' => $idscorm_package]]);

    /* copy resources */
    $rs_resources = sql_query(" SELECT idsco,'" . $new_idscorm_package . "',scormtype,href "
        . '  FROM %lms_scorm_resources '
        . " WHERE idscorm_package='" . (int) $idscorm_package . "'");

    while ($arr_resource = sql_fetch_row($rs_resources)) {
        for ($i = 0; $i < count($arr_resource); ++$i) {
            $arr_resource[$i] = sanitizeData($arr_resource[$i]);
        }
        sql_query('INSERT INTO %lms_scorm_resources '
            . ' (idsco,idscorm_package,scormtype,href) VALUES '
            . "('" . implode("','", $arr_resource) . "')");
    }
    /*sql_query("INSERT INTO ".$GLOBALS['prefix_lms']."_scorm_resources "
                ." (idsco,idscorm_package,scormtype,href) "
                ." SELECT idsco,'".$new_idscorm_package."',scormtype,href "
                ."   FROM ".$GLOBALS['prefix_lms']."_scorm_resources "
                ."  WHERE idscorm_package='".(int)$idscorm_package."'");*/

    $cpm = new CPManager();
    // try to open content package
    if (!$cpm->Open($scopath . $path)) {
        \FormaLms\lib\Forma::addError('Error: ' . $cpm->errText . ' [' . $cpm->errCode . ']');

        return false;
    }

    // and parse the manifest
    if (!$cpm->ParseManifest()) {
        \FormaLms\lib\Forma::addError('Error: ' . $cpm->errText . ' [' . $cpm->errCode . ']');

        return false;
    }

    $rdb = new RendererDb($GLOBALS['dbConn'], $GLOBALS['prefix_lms'], $new_idscorm_package);
    /*$orgElems = $cpm->orgElems;
    // save all organizations
    foreach( $orgElems as $org )
        $cpm->RenderOrganization( $org->get_attribute('identifier'), $rdb );*/

    list($org_identifier) = sql_fetch_row(sql_query(
        'SELECT org_identifier FROM %lms_scorm_organizations '
        . " WHERE idscorm_organization='" . (int) $idscorm_organization . "'"));

    $cpm->RenderOrganization($org_identifier, $rdb);

    // save flat organization with resources
    //$cpm->RenderOrganization( '-resource-', $rdb );

    $so = new Scorm_Organization($org_identifier, $new_idscorm_package, $GLOBALS['dbConn']);
    if ($so->err_code > 0) {
        \FormaLms\lib\Forma::addError('Error: ' . $so->getErrorText() . ' [' . $so->getErrorCode() . ']');

        return false;
    } else {
        return $so->idscorm_organization;
    }
}

if (isset($GLOBALS['op'])) {
    switch ($GLOBALS['op']) {
        case 'additem' :
                additem();

            break;
        case 'insitem' :
                insitem();

            break;
        case 'deleteitem':
                deleteitem();

            break;
        case 'dodelete':
                dodelete();

            break;
        case 'category' :
                category();

            break;
        case 'categorysave':
                categorysave();

            break;
        case 'play':
                play();

            break;
        case 'tree':
                require_once \FormaLms\lib\Forma::inc(_lms_ . '/modules/scorm/scorm_page_tree.php');

            break;
        case 'head':
                require_once \FormaLms\lib\Forma::inc(_lms_ . '/modules/scorm/scorm_page_head.php');

            break;
        case 'body':
                require_once \FormaLms\lib\Forma::inc(_lms_ . '/modules/scorm/scorm_page_body.php');

            break;
        case 'scoload':
                require_once \FormaLms\lib\Forma::inc(_lms_ . '/modules/scorm/soaplms.php');

            break;
        case 'updateitem':
            updateitem();
            break;
        case 'export_scorm':
            export_scorm();
            break;
        default:
            break;
    }
}
