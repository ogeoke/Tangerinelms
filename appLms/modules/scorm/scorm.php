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
 * @module scorm.php
 * Impor module for scorm content packages
 * @version $Id: scorm.php 1002 2007-03-24 11:55:51Z fabio $
 * @copyright 2004
 * @author Emanuele Sandri
 **/

const STRPOSTCONTENT = '_content';

require_once __DIR__ . '/importer_assets.php';

function additem($object_item)
{
    //checkPerm( 'view', FALSE, 'storage' );

    $lang = Tangerine365Language::createInstance('scorm', 'lms');
    require_once \Tangerine365\lib\Tangerine365::inc(_lib_ . '/lib.form.php');
    $form = new Form();

    // effective limit = the smaller of what PHP accepts for one upload and for the whole request
    $maxMb = min(iniSizeToMb(ini_get('upload_max_filesize')), iniSizeToMb(ini_get('post_max_size')));
    $maxLabel = $maxMb >= PHP_INT_MAX ? '' : ($maxMb >= 1024 && $maxMb % 1024 === 0 ? ($maxMb / 1024) . ' GB' : $maxMb . ' MB');

    $backUrl = Util::str_replace_once('&', '&amp;', $object_item->back_url) . '&amp;create_result=0';
    $svg = static function (string $paths, int $size = 20): string {
        return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $paths . '</svg>';
    };
    $ico = [
        'cloud' => $svg('<path d="M12 13v8"/><path d="m8 17 4-4 4 4"/><path d="M20 16.7A5 5 0 0 0 18 7h-1.3A8 8 0 1 0 4 15.3"/>', 40),
        'upload' => $svg('<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m17 8-5-5-5 5"/><path d="M12 3v12"/>'),
        'file' => $svg('<path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7z"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/>', 24),
        'x' => $svg('<path d="M18 6 6 18"/><path d="m6 6 12 12"/>', 18),
        'cog' => $svg('<path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"/><circle cx="12" cy="12" r="3"/>', 24),
        'check' => $svg('<circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/>'),
        'info' => $svg('<circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/>', 24),
        'warn' => $svg('<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/><path d="M12 9v4"/><path d="M12 17h.01"/>', 24),
        'alert' => $svg('<circle cx="12" cy="12" r="10"/><path d="M12 8v4"/><path d="M12 16h.01"/>', 22),
        'back' => $svg('<path d="m12 19-7-7 7-7"/><path d="M19 12H5"/>', 18),
    ];

    $GLOBALS['page']->add('<div class="std_block scorm-importer" data-max-mb="' . ($maxMb >= PHP_INT_MAX ? 0 : (int) $maxMb) . '">');
    $GLOBALS['page']->add('<style>' . SCORM_IMPORTER_CSS . '</style>');

    $GLOBALS['page']->add(
        '<div class="si-head"><div>'
        . '<h2 class="si-sub">SCORM 1.2 and 2004 importer</h2>'
        . '<p class="si-desc">Upload a SCORM package (.zip or .pif) to import the learning object into the course. The package will be validated before import.</p>'
        . '</div><div>' . (Events::trigger('lms.scorm.create.actions', ['idCourse' => (int) \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse'), 'actions' => ''])['actions'] ?? '') . '<a class="si-back" href="' . $backUrl . '">' . $ico['back'] . '<span>' . $lang->getLangText('_BACK_TOLIST') . '</span></a></div></div>'
    );

    $GLOBALS['page']->add(
        $form->openForm('scormform', 'index.php?modname=scorm&amp;op=insitem', 'si-grid', false, 'multipart/form-data')
    );
    $GLOBALS['page']->add($form->getHidden('back_url', 'back_url', htmlentities(urlencode($object_item->back_url))));

    $GLOBALS['page']->add('
    <section class="si-card si-main">
        <div class="si-title"><span class="si-ico si-ico-green">' . $ico['upload'] . '</span>
            <div><h3>Select SCORM package</h3><p>Choose a SCORM 1.2 or 2004 package file (.zip or .pif).</p></div></div>

        <div id="si-drop" class="si-drop" role="button" tabindex="0" aria-label="Select or drop a SCORM package">
            <span class="si-drop-ico">' . $ico['cloud'] . '</span>
            <strong>Drag and drop your SCORM package here</strong>
            <span class="si-muted">or click to browse</span>
            <button type="button" id="si-choose" class="si-btn si-btn-outline">' . $ico['file'] . ' Choose File</button>
            <span class="si-muted si-small">Supported formats: .zip, .pif' . ($maxLabel !== '' ? ' &nbsp;|&nbsp; Max size: ' . $maxLabel : '') . '</span>
            <input type="file" id="attach" name="attach" accept=".zip,.pif" hidden>
        </div>

        <div id="si-file" class="si-file" hidden>
            <span class="si-file-ico">' . $ico['file'] . '</span>
            <div class="si-file-meta"><div id="si-file-name" class="si-file-name"></div><div id="si-file-size" class="si-muted"></div></div>
            <button type="button" id="si-remove" class="si-icon-btn" aria-label="Remove selected file">' . $ico['x'] . '</button>
        </div>

        <div class="si-title si-title-2"><span class="si-ico si-ico-green">' . $ico['cog'] . '</span>
            <div><h3>Upload and validate</h3><p>The system will upload the file and validate the SCORM manifest.</p></div></div>

        <div id="si-progress" class="si-progress" hidden>
            <div class="si-bar-row">
                <div id="si-track" class="si-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><div id="si-fill" class="si-fill"></div></div>
                <span id="si-pct" class="si-pct">0%</span>
            </div>
            <div id="si-status" class="si-status" aria-live="polite"></div>
        </div>
        <div id="si-alert" class="si-alert" role="alert" hidden>
            <span class="si-alert-ico">' . $ico['alert'] . '</span>
            <div><strong id="si-alert-title"></strong><p id="si-alert-msg"></p><code id="si-alert-code" hidden></code></div>
        </div>

        <div class="si-actions">
            <button type="submit" id="scorm_add_submit" class="si-btn si-btn-primary" disabled>' . $ico['upload'] . ' <span>' . $lang->getLangText('_SCORMLOAD') . '</span></button>
            <button type="button" id="si-cancel" class="si-btn si-btn-outline" hidden>' . $ico['x'] . ' <span>Cancel upload</span></button>
        </div>
    </section>

    <aside class="si-side">
        <section class="si-card si-info">
            <div class="si-title"><span class="si-ico si-ico-blue">' . $ico['info'] . '</span><h3>About SCORM import</h3></div>
            <ul class="si-list">
                <li><span class="si-ok">' . $ico['check'] . '</span>Supported standards: SCORM 1.2 and SCORM 2004</li>
                <li><span class="si-ok">' . $ico['check'] . '</span>Package must be a valid .zip or .pif file</li>
                <li><span class="si-ok">' . $ico['check'] . '</span>The package will be validated automatically</li>
                <li><span class="si-ok">' . $ico['check'] . '</span>A valid imsmanifest.xml file is required</li>'
                . ($maxLabel !== '' ? '<li><span class="si-ok">' . $ico['check'] . '</span>Maximum file size: ' . $maxLabel . '</li>' : '') . '
            </ul>
        </section>
        <section class="si-card si-warn">
            <div class="si-title"><span class="si-ico si-ico-amber">' . $ico['warn'] . '</span><h3>Common issues</h3></div>
            <ul class="si-bullets">
                <li>Ensure the package contains a valid imsmanifest.xml file.</li>
                <li>Check that the file is not corrupted.</li>
                <li>Make sure the package is SCORM 1.2 or SCORM 2004 compliant.</li>
                <li>Verify that all required files are included in the package.</li>
            </ul>
        </section>
    </aside>
    ');
    $GLOBALS['page']->add($form->closeForm());
    $GLOBALS['page']->add('<script>' . SCORM_IMPORTER_JS . '</script></div>');
}

function scorm_ajax_response($isAjax, $success, $message, $redirect = '', $title = '', $code = null)
{
    if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success'  => (bool) $success,
            'title'    => $title,
            'message'  => $message,
            'code'     => $code,
            'redirect' => $redirect,
        ]);
        exit;
    }
}

/**
 * Undo a half-finished import: drop every row created for the package and, for the local storage method,
 * the extracted files. Items, organizations, resources and the package row are the only things insitem() writes.
 */
function scorm_rollback_import($idscorm_package, $extractedDir = null)
{
    $idscorm_package = (int) $idscorm_package;

    $rs = sql_query('SELECT idscorm_organization FROM %lms_scorm_organizations WHERE idscorm_package=' . $idscorm_package);
    while ($rs && ([$idOrg] = sql_fetch_row($rs)) && $idOrg !== null) {
        sql_query('DELETE FROM %lms_scorm_items WHERE idscorm_organization=' . (int) $idOrg);
    }
    sql_query('DELETE FROM %lms_scorm_organizations WHERE idscorm_package=' . $idscorm_package);
    sql_query('DELETE FROM %lms_scorm_resources WHERE idscorm_package=' . $idscorm_package);
    sql_query('DELETE FROM %lms_scorm_package WHERE idscorm_package=' . $idscorm_package);

    if ($extractedDir !== null) {
        recursiveRmdir($extractedDir);
    }
    logError('SCORM import rolled back for package ' . $idscorm_package);
}

/**
 * User-safe title/message for a CPManager error code. The raw error text may contain server paths,
 * so it is only ever logged, never shown.
 */
function scorm_safe_package_error($code)
{
    $title = 'SCORM package validation failed';
    switch ((int) $code) {
        case SPSCORM_E_FILENOTFOND:
            return [$title, 'The selected package does not contain a valid imsmanifest.xml file in the expected location. Please verify that you are uploading a properly exported SCORM 1.2 or SCORM 2004 package.'];
        case SPSCORM_E_INVALIDMANIFEST:
            return [$title, 'The imsmanifest.xml file in this package is not valid. Please verify that you are uploading a properly exported SCORM 1.2 or SCORM 2004 package.'];
        default:
            return [$title, 'The package could not be validated. Please verify that it is a properly exported SCORM 1.2 or SCORM 2004 package and try again.'];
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

    require_once \Tangerine365\lib\Tangerine365::inc(_lib_ . '/lib.upload.php');
    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/scorm/RendererDb.php');
    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/scorm/CPManager.php');

    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();

    $idCourse = $session->get('idCourse');
    $back_url = html_entity_decode(
        urldecode($_POST['back_url'] ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );

    // Check if it's an AJAX request
    $isAjax = (isset($_GET['ajax']) && $_GET['ajax'] == '1')
        || (isset($_SERVER['HTTP_X_REQUESTED_WITH'])
            && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');

    // PHP drops $_POST and $_FILES entirely when the body is larger than post_max_size
    if (empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        $msg = 'The uploaded file exceeds the maximum allowed size.';
        \Tangerine365\lib\Tangerine365::addError($msg);
        scorm_ajax_response($isAjax, false, $msg, '', 'File too large');
    }

    // Check if a file is uploaded
    if (($_FILES['attach']['name'] ?? '') == '') {
        $msg = Lang::t('_FILEUNSPECIFIED');
        \Tangerine365\lib\Tangerine365::addError($msg);
        scorm_ajax_response($isAjax, false, $msg);
        Util::jump_to('' . $back_url . '&create_result=0');
    }

    if (!empty($_FILES['attach']['error']) && $_FILES['attach']['error'] !== UPLOAD_ERR_OK) {
        $msg = ($_FILES['attach']['error'] === UPLOAD_ERR_INI_SIZE || $_FILES['attach']['error'] === UPLOAD_ERR_FORM_SIZE)
            ? 'Uploaded file exceeds the maximum allowed size.'
            : 'File upload failed. Please try again.';

        \Tangerine365\lib\Tangerine365::addError($msg);
        scorm_ajax_response($isAjax, false, $msg);
        Util::jump_to($back_url . '&create_result=0');
    }

    if (!in_array(strtolower(pathinfo($_FILES['attach']['name'], PATHINFO_EXTENSION)), ['zip', 'pif'], true)) {
        $msg = 'Only .zip and .pif SCORM packages can be uploaded.';
        \Tangerine365\lib\Tangerine365::addError($msg);
        scorm_ajax_response($isAjax, false, $msg, '', 'Unsupported file type');
        Util::jump_to('' . $back_url . '&create_result=0');
    }

    // Validate the SCORM package
    if (!Validator::validateScorm($_FILES['attach']['tmp_name'])) {
        $msg = 'Invalid file type specified';
        \Tangerine365\lib\Tangerine365::addError($msg);
        scorm_ajax_response($isAjax, false, $msg);
        Util::jump_to('' . $back_url . '&create_result=0');
    }

    // Check if it's an executable or web app file
    if (Validator::isExecutableOrWebAppFile($_FILES['attach']['tmp_name'])) {
        $msg = 'Suspicious file type detected';
        \Tangerine365\lib\Tangerine365::addError($msg);
        scorm_ajax_response($isAjax, false, $msg);
        Util::jump_to('' . $back_url . '&create_result=0');
    }

    // Reject the whole package if it carries scripts or unsafe paths
    if (($rejection = Validator::scormZipRejection($_FILES['attach']['tmp_name'])) !== null) {
        \Tangerine365\lib\Tangerine365::addError($rejection);
        scorm_ajax_response($isAjax, false, $rejection);
        Util::jump_to('' . $back_url . '&create_result=0');
    }

    // Define the path and file saving mechanism
    $path = str_replace('\\', '/', '/' . _folder_lms_ . '/' . Tangerine365\lib\Get::sett('pathscorm'));
    // the stored copy is always <sanitized base name>.zip, whatever extension the client sent
    $safeName = substr(sanitize_filename(str_replace('.', '_', pathinfo($_FILES['attach']['name'], PATHINFO_FILENAME))), 0, 100) . '.zip';
    $savefile = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . '_' . rand(0, 100) . '_' . time() . '_' . $safeName;

    $isScorm = true;
    $extractedDir = null;
    // quota is charged before extraction; give it back whenever the extracted files are thrown away
    $chargedQuota = 0;
    $releaseQuota = static function () use (&$chargedQuota) {
        if ($chargedQuota > 0) {
            $GLOBALS['course_descriptor']->subFileToUsedSpace(false, $chargedQuota);
            $chargedQuota = 0;
        }
    };

    // Upload the file
    if (fsMethod()) {
        $uploadResponse = api_sl_upload($_FILES['attach']['tmp_name'], $path . $savefile, '', $isScorm);
        logError($uploadResponse);
        if (!$uploadResponse['success'] || empty($uploadResponse['data']['file']['path'])) {
            $msg = 'Upload failed';
            \Tangerine365\lib\Tangerine365::addError($msg);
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
                \Tangerine365\lib\Tangerine365::addError($msg);
                scorm_ajax_response($isAjax, false, $msg);
                Util::jump_to('' . $back_url . '&create_result=0');
            }
        } else {
            sl_close_fileoperations();
            $msg = Lang::t('_ERROR_UPLOAD');
            \Tangerine365\lib\Tangerine365::addError($msg);
            scorm_ajax_response($isAjax, false, $msg);
            Util::jump_to('' . $back_url . '&create_result=0');
        }

        $filepath = $path . $savefile . STRPOSTCONTENT;
        $extractedDir = _files_ . $filepath;
        $zip = new PclZip(_files_ . $path . $savefile);

        // Check disk quota
        if ($idCourse && defined('LMS')) {
            $zip_content = $zip->listContent();
            $zip_extracted_size = 0;
            foreach ($zip_content as $file_info) {
                if (strpos($file_info['filename'], '../') !== false) {
                    $msg = Lang::t('_ERROR_UPLOAD');
                    \Tangerine365\lib\Tangerine365::addError($msg);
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
                \Tangerine365\lib\Tangerine365::addError($msg);
                scorm_ajax_response($isAjax, false, $msg);
                Util::jump_to('' . $back_url . '&create_result=0');
            }
            $GLOBALS['course_descriptor']->addFileToUsedSpace(false, $zip_extracted_size);
            $chargedQuota = (int) $zip_extracted_size;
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
            $releaseQuota();
            sl_unlink($path . $savefile);
            sl_close_fileoperations();
            \Tangerine365\lib\Tangerine365::addError($rejection);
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
            recursiveRmdir(_files_ . $filepath);
            $releaseQuota();
            sl_unlink($path . $savefile);
            sl_close_fileoperations();
            $msg = Lang::t('_ERROR_UPLOAD');
            \Tangerine365\lib\Tangerine365::addError($msg);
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
    if (!$cpm->Open($fileurl) || !$cpm->ParseManifest()) {
        logError('SCORM import failed: ' . $cpm->errText . ' [' . $cpm->errCode . ']');
        // nothing references the extracted files yet, so don't leave them behind
        if ($extractedDir !== null) {
            recursiveRmdir($extractedDir);
            $releaseQuota();
        }
        [$title, $msg] = scorm_safe_package_error($cpm->errCode);
        \Tangerine365\lib\Tangerine365::addError($msg);
        scorm_ajax_response($isAjax, false, $msg, '', $title, $cpm->errCode);
        Util::jump_to('' . $back_url . '&create_result=0');
    }

    // Create entry in the content package table
    $query = 'INSERT INTO %lms_scorm_package'
        . ' (idpackage,idProg,path,defaultOrg,idUser,scormVersion) VALUES'
        . " ('" . sanitizeData($cpm->identifier)
        . $insert_furl
        . "','" . sanitizeData($cpm->defaultOrg)
        . "','" . (int)\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt()
        . "','" . $cpm->scorm_version
        . "')";
    if (!($result = sql_query($query))) {
        $msg = Lang::t('_OPERATION_FAILURE', 'standard');
        \Tangerine365\lib\Tangerine365::addError($msg);
        scorm_ajax_response($isAjax, false, $msg);
        Util::jump_to('' . $back_url . '&create_result=0');
    }

    $idscorm_package = sql_insert_id();

    // from here on any exit that is not the success response (error response, redirect, fatal) undoes the import
    $importDone = false;
    register_shutdown_function(static function () use (&$importDone, $idscorm_package, $extractedDir, $releaseQuota) {
        if (!$importDone) {
            scorm_rollback_import($idscorm_package, $extractedDir);
            $releaseQuota();
        }
    });

    \Tangerine365\lib\Audit\AuditLog::recordLearningObject('Scorm Learning Object Creation', 'SCORM package uploaded', 'learning_object.created', 'scormorg', $idscorm_package, $_REQUEST['title'] ?? null);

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
            \Tangerine365\lib\Tangerine365::addError($msg);
            scorm_ajax_response($isAjax, false, $msg);
            Util::jump_to('' . $back_url . '&create_result=0');
        } elseif (sql_affected_rows() == 0) {
            $msg = Lang::t('_OPERATION_FAILURE', 'standard');
            \Tangerine365\lib\Tangerine365::addError($msg);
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
        logError('SCORM import failed: ' . $so->getErrorText() . ' [' . $so->getErrorCode() . ']');
        [$title, $msg] = scorm_safe_package_error($so->getErrorCode());
        \Tangerine365\lib\Tangerine365::addError($msg);
        scorm_ajax_response($isAjax, false, $msg, '', $title, $so->getErrorCode());
        Util::jump_to('' . $back_url . '&create_result=0');
    }

    $importDone = true;

    // Return success response with redirect
    $redirectUrl = $back_url . '&id_lo=' . $idscorm_package . '&create_result=2';
    scorm_ajax_response($isAjax, true, 'SCORM package uploaded successfully.', $redirectUrl);
    Util::jump_to($redirectUrl);
}

function updateitem(){
    require_once \Tangerine365\lib\Tangerine365::inc(_lib_ . '/lib.upload.php');
    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/scorm/RendererDb.php');
    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/scorm/CPManager.php');

    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();

    $idCourse = $session->get('idCourse');
    $back_url = html_entity_decode(
        urldecode($_POST['back_url']),
        ENT_QUOTES,
        'UTF-8'
    );
    $idscorm_package = sanitizeInt($_POST['idscorm_package']);

    // there is a file?
    if ($_FILES['attach']['name'] == '') {
        \Tangerine365\lib\Tangerine365::addError(Lang::t('_FILEUNSPECIFIED'));
        Util::jump_to('' . $back_url . '&create_result=0');
    }

    if(!Validator::validateScorm($_FILES['attach']['tmp_name'])){
        \Tangerine365\lib\Tangerine365::addError('Invalid File Type Secified');
        Util::jump_to('' . $back_url . '&create_result=0');
    }
    if(Validator::isExecutableOrWebAppFile($_FILES['attach']['tmp_name'])){
        \Tangerine365\lib\Tangerine365::addError('Suspicious File Type Detected');
        Util::jump_to('' . $back_url . '&create_result=0');
    }

    if (($rejection = Validator::scormZipRejection($_FILES['attach']['tmp_name'])) !== null) {
        \Tangerine365\lib\Tangerine365::addError($rejection);
        Util::jump_to('' . $back_url . '&create_result=0');
    }

    $path = str_replace('\\', '/', '/' . _folder_lms_ . '/' . Tangerine365\lib\Get::sett('pathscorm'));

    // the stored copy is always <sanitized base name>.zip, whatever extension the client sent
    $safeName = substr(sanitize_filename(str_replace('.', '_', pathinfo($_FILES['attach']['name'], PATHINFO_FILENAME))), 0, 100) . '.zip';
    $savefile = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . '_' . rand(0, 100) . '_' . time() . '_' . $safeName;
    if (!file_exists(_files_ . $path . $savefile)) {
        sl_open_fileoperations();
        if (!sl_upload($_FILES['attach']['tmp_name'], $path . $savefile)) {
            //if( !move_uploaded_file($_FILES['attach']['tmp_name'], _files_.$path.$savefile ) ) {
            sl_close_fileoperations();
            \Tangerine365\lib\Tangerine365::addError(Lang::t('_ERROR_UPLOAD'));
            Util::jump_to('' . $back_url . '&create_result=0');
        }
    }
    else {
        sl_close_fileoperations();
        \Tangerine365\lib\Tangerine365::addError(Lang::t('_ERROR_UPLOAD'));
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
                \Tangerine365\lib\Tangerine365::addError(Lang::t('_ERROR_UPLOAD'));

                Util::jump_to('' . $back_url . '&create_result=0');
            }
            $zip_extracted_size += $file_info['size'];
        }

        $quota = $GLOBALS['course_descriptor']->getQuotaLimit();
        $used = $GLOBALS['course_descriptor']->getUsedSpace();

        if (Util::exceed_quota(false, (int)$quota, (int)$used, (int)$zip_extracted_size)) {
            sl_unlink($path . $savefile);
            \Tangerine365\lib\Tangerine365::addError(Lang::t('_QUOTA_EXCEDED'));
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
        \Tangerine365\lib\Tangerine365::addError($rejection);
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
        \Tangerine365\lib\Tangerine365::addError(Lang::t('_ERROR_UPLOAD'));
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
        \Tangerine365\lib\Tangerine365::addError('Error1: ' . $cpm->errText . ' [' . $cpm->errCode . ']');
        Util::jump_to('' . $back_url . '&edit_result=0');
    }
    // and parse the manifest
    if (!$cpm->ParseManifest()) {
        recursiveRmdir(_files_ . $filepath);
        \Tangerine365\lib\Tangerine365::addError('Error2: ' . $cpm->errText . ' [' . $cpm->errCode . ']');
        Util::jump_to('' . $back_url . '&edit_result=0');
    }

    $oldCpm = new CPManager();
    if (!$oldCpm->Open(_files_ . $oldfilepath)) {
        recursiveRmdir(_files_ . $filepath);
        \Tangerine365\lib\Tangerine365::addError('Error3: ' . $oldCpm->errText . ' [' . $oldCpm->errCode . ']');
        Util::jump_to('' . $back_url . '&edit_result=0');
    }

     if (!$oldCpm->ParseManifest()) {
         recursiveRmdir(_files_ . $filepath);
         \Tangerine365\lib\Tangerine365::addError('Error4: ' . $oldCpm->errText . ' [' . $cpm->errCode . ']');
         Util::jump_to('' . $back_url . '&edit_result=0');
     }

    //update entry in content package table
    $query = "UPDATE %lms_scorm_package SET path='" . str_replace("'", "\'", $savefile) . STRPOSTCONTENT . "', idpackage='" . sanitizeData($cpm->identifier) ."',defaultOrg='" . sanitizeData($cpm->defaultOrg) ."',idUser='".(int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt()."',scormVersion='" . $cpm->scorm_version . "' WHERE idscorm_package='$idscorm_package'";
     if (!($result = sql_query($query))) {
         \Tangerine365\lib\Tangerine365::addError(Lang::t('_OPERATION_FAILURE', 'standard'));
         Util::jump_to('' . $back_url . '&edit_result=0');
     }

    recursiveRmdir(_files_ . $oldfilepath);

//     if($cpm->identifier != $oldCpm->identifier){
//         recursiveRmdir(_files_ . $newFilepath);
//         \Tangerine365\lib\Tangerine365::addError('Error: Scorm package manifest ID mismatched');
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
            \Tangerine365\lib\Tangerine365::addError(Lang::t('_OPERATION_FAILURE', 'standard'));
            Util::jump_to($back_url . '&edit_result=0');
        }
    }

     sql_query("UPDATE %lms_scorm_organizations SET org_identifier='".$cpm->defaultOrg."', title='" . sanitizeData($scorm_title) . "' WHERE idscorm_package=$idscorm_package");

    \Tangerine365\lib\Audit\AuditLog::recordLearningObject('Scorm Learning Object Update', 'SCORM package re-uploaded', 'learning_object.updated', 'scormorg', $idscorm_package, $scorm_title, ['context' => ['File Name' => $_FILES['attach']['name'] ?? null]]);

    Util::jump_to('' . $back_url . '&id_lo=' . $idscorm_package . '&edit_result=0');

}

function moditem($object_item)
{
    checkPerm('view', false, 'storage');

    $lang = Tangerine365Language::createInstance('scorm', 'lms');

    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $idCourse = $session->get('idCourse');
    //area title
    $query = 'SELECT idOrg ' .
        ' FROM %lms_organization ' .
        ' WHERE idResource = ' . (int) $object_item->id . " AND objectType = 'scormorg' ";
    list($id_reference) = sql_fetch_row(sql_query($query));

    require_once \Tangerine365\lib\Tangerine365::inc(_lib_ . '/lib.table.php');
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
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $idCourse = $session->get('idCourse');

    while ($row = sql_fetch_row($res)) {
        $line = [];
        $line[] = $row[2];
        $line[] = ($row[1] != 0
            ? Tangerine365\lib\Get::abs_path('lms') . '/index.php?id_course=' . $idCourse . '&amp;act=playsco&amp;courseid=' . $idCourse . '&amp;id_item=' . $id_reference . '&amp;chapter=' . $row[0] . ''
            : '');
        $tb->addBody($line);
    }

    $GLOBALS['page']->add(getTitleArea($lang->getLangText('_SCORMIMGSECTION'), 'scorm')
        . '<div class="std_block">'
        . '<div class="scorm_button_wrapper">
        <div>
            <a class="forma-button" href="index.php?r=lms/lomanagerorganization/edit&id=' . (int)$id_reference . '&type=organization&edit_mode=scorm_edit" title="Update Scorm content"> Update Scorm Content</a>
           <a class="forma-button forma-button-v1" href="index.php?modname=scorm&op=export_scorm&id=' . (int)$object_item->id . '" title="Export Scorm content"> Export Scorm Content</a>'
        // a plugin that made this package may add its own button here (for example to reopen the lessons it made)
        . (Events::trigger('lms.scorm.edit.actions', ['idCourse' => (int) $idCourse, 'idReference' => (int) $id_reference, 'idOrganization' => (int) $object_item->id, 'actions' => ''])['actions'] ?? '')
        . '
        </div>'
        . getBackUi($object_item->back_url . '&amp;edit_result=0', $lang->getLangText('_BACK_TOLIST'))
        . '</div>'
        . $tb->getTable()
        . '</div>', 'content');
}

function modscorm($object_item)
{
    //checkPerm('view', false, 'storage');

    $lang = Tangerine365Language::createInstance('scorm', 'lms');
    require_once \Tangerine365\lib\Tangerine365::inc(_lib_ . '/lib.form.php');
    $form = new Form();

    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $idCourse = $session->get('idCourse');

    $qry = 'SELECT sp.* ' .
        ' FROM %lms_scorm_organizations so INNER JOIN %lms_scorm_package sp ON so.idscorm_package = sp.idscorm_package' .
        ' WHERE so.idscorm_organization = ' . (int) $object_item->id . '' .
        '';

    $res = sql_query($qry);
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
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

        $id = Tangerine365\lib\Get::req('id', DOTY_INT, false);
        $back_url = 'index.php?r=lms/lomanager/completeAction&amp;edit_result=0';
        $path = str_replace('\\', '/', '/' . _folder_lms_ . '/' . Tangerine365\lib\Get::sett('pathscorm'));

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
    require \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/scorm/scorm_frameset.php');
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
        $scopath = str_replace('\\', '/', _files_ . '/appLms/' . Tangerine365\lib\Get::sett('pathscorm'));
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $idCourse = $session->get('idCourse');
        /* remove all zip directory */
        if (file_exists($scopath . $path)) {
            /* if is the only occurrence of path in db delete files */
            $rs = sql_query('SELECT idscorm_package FROM %lms_scorm_package'
                . " WHERE path = '" . $path . "'");
            if (sql_num_rows($rs) == 1) {
                $size = Tangerine365\lib\Get::dir_size($scopath . $path);

                require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/scorm/scorm_utils.php'); // for del tree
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

    \Tangerine365\lib\Audit\AuditLog::recordLearningObject('Scorm Learning Object Deletion', 'SCORM package deleted', 'learning_object.deleted', 'scormorg', $idscorm_package);
}

function _scorm_copyitem($idscorm_package, $idscorm_organization)
{
    require_once \Tangerine365\lib\Tangerine365::inc(_lib_ . '/lib.upload.php');
    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/scorm/RendererDb.php');
    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/scorm/CPManager.php');

    if (($rs = sql_query('SELECT path FROM %lms_scorm_package '
            . "WHERE idscorm_package='"
            . (int) $idscorm_package . "'")) === false) {
        \Tangerine365\lib\Tangerine365::addError(Lang::t('_OPERATION_FAILURE', 'standard') . ': ' . sql_error());

        return false;
    }

    list($path) = sql_fetch_row($rs);
    $scopath = str_replace('\\', '/', _files_ . '/appLms/' . Tangerine365\lib\Get::sett('pathscorm'));

    /* copy package record */
    $rs_package = sql_query("SELECT idpackage,idProg,'" . $path . "',defaultOrg,idUser,scormVersion "
        . ' FROM %lms_scorm_package '
        . " WHERE idscorm_package='" . (int) $idscorm_package . "'");

    $arr_package = sql_fetch_row($rs_package);
    if (!is_array($arr_package)) {
        // the package record is missing: nothing to copy (PHP 8 throws on count(false))
        return false;
    }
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

    \Tangerine365\lib\Audit\AuditLog::recordLearningObject('Scorm Learning Object Cloning', 'SCORM package copied', 'learning_object.copied', 'scormorg', $new_idscorm_package, null, ['context' => ['Copied From Package ID' => $idscorm_package]]);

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
        \Tangerine365\lib\Tangerine365::addError('Error: ' . $cpm->errText . ' [' . $cpm->errCode . ']');

        return false;
    }

    // and parse the manifest
    if (!$cpm->ParseManifest()) {
        \Tangerine365\lib\Tangerine365::addError('Error: ' . $cpm->errText . ' [' . $cpm->errCode . ']');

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
        \Tangerine365\lib\Tangerine365::addError('Error: ' . $so->getErrorText() . ' [' . $so->getErrorCode() . ']');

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
                require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/scorm/scorm_page_tree.php');

            break;
        case 'head':
                require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/scorm/scorm_page_head.php');

            break;
        case 'body':
                require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/scorm/scorm_page_body.php');

            break;
        case 'scoload':
                require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/scorm/soaplms.php');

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
