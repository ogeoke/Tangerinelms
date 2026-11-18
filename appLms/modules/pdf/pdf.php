<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

if (!\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous()) {
    require_once _lms_ . '/class.module/learning.pdf.php';

    /** Create ($id = 0) or edit form. On edit the file is optional: left empty, the current PDF stays. */
    function pdfForm(string $back_url, int $id, array $values = [], string $error = '')
    {
        checkPerm('view', false, 'storage');
        require_once _base_ . '/lib/lib.form.php';
        $e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8', false);

        $row = $id ? Learning_Pdf::row($id) : null;
        $values += [
            'title' => $row['title'] ?? '',
            'description' => $row['description'] ?? '',
            'completion_mode' => $row['completion_mode'] ?? 'all',
            'completion_percent' => $row['completion_percent'] ?? 90,
            'allow_download' => (int) ($row['allow_download'] ?? 0),
        ];
        $current = $row ? '<p class="form_line_l">Current PDF: <strong>' . $e(Learning_Pdf::displayName($row['path']))
            . '</strong>. Upload a file only to replace it; learners\' page progress on this PDF then starts again.</p>' : '';

        $GLOBALS['page']->add(getTitleArea(Lang::t('_LONAME_pdf', 'storage'), 'pdf')
            . '<div class="std_block">'
            . getBackUi($e($back_url) . ($id ? '&amp;mod_result=0' : '&amp;create_result=0'), Lang::t('_BACK'))
            . ($error !== '' ? getErrorUi($e($error)) : '')
            . Form::openForm('pdfform', 'index.php?modname=pdf&amp;op=' . ($id ? 'uppdf' : 'inspdf'), false, false, 'multipart/form-data')
            . Form::openElementSpace()
            . Form::getHidden('back_url', 'back_url', $e($back_url))
            . Form::getHidden('idPdf', 'idPdf', $id)
            . Form::getTextfield(Lang::t('_TITLE'), 'title', 'title', 255, $e($values['title']), '', '', '', 'required')
            . $current
            . Form::getFilefield('PDF file', 'pdffile', 'pdffile', '', '', '', '', '', null)
            . Form::getTextarea(Lang::t('_DESCRIPTION'), 'description', 'description', $values['description'])
            . Form::getRadioSet('Completed when the learner', 'completion_mode', 'completion_mode', [
                'views every page' => 'all',
                'views a percentage of the pages' => 'percent',
                'opens it' => 'open',
            ], $values['completion_mode'])
            . '<div class="form_line_l" id="completion_percent_line"><p><label class="floating" for="completion_percent">Percentage of pages to view</label></p>'
            . '<input type="number" class="form-control" id="completion_percent" name="completion_percent" min="1" max="100" step="1" style="max-width:8rem;display:inline-block" value="' . (int) $values['completion_percent'] . '"> %</div>'
            . Form::getCheckbox('Allow learners to download the PDF', 'allow_download', 'allow_download', 1, (bool) $values['allow_download'])
            . Form::closeElementSpace()
            . Form::openButtonSpace()
            . Form::getButton('savepdf', 'savepdf', Lang::t($id ? '_SAVE' : '_INSERT'))
            . Form::closeButtonSpace()
            . Form::closeForm()
            . '</div>'
            . '<script>document.getElementById("pdffile").setAttribute("accept", ".pdf");'
            . '(function () { var f = document.getElementById("pdfform"), line = document.getElementById("completion_percent_line");'
            . 'function sync() { var c = f.querySelector("input[name=completion_mode]:checked"); line.style.display = c && c.value === "percent" ? "" : "none"; }'
            . 'f.addEventListener("change", sync); sync(); })();</script>', 'content');
    }

    /** Stores the posted PDF. Returns [path, error]; path is null when no file was posted. */
    function pdfSaveFile(int $replacedSize = 0): array
    {
        $file = $_FILES['pdffile'] ?? null;
        if (!$file || empty($file['name'])) {
            return [null, ''];
        }
        require_once _base_ . '/lib/lib.upload.php';
        if ((int) $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            return [null, 'The PDF could not be uploaded. It may be larger than the server allows.'];
        }
        $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'pdf' || $mime !== 'application/pdf') {
            return [null, 'Only PDF files can be uploaded.'];
        }
        if (($rejection = Validator::strictUploadRejection($file['tmp_name'], $file['name'])) !== null) {
            return [null, 'The file type is not allowed. (' . $rejection . ')'];
        }
        $idCourse = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
        if ($idCourse && defined('LMS')) {
            $used = $GLOBALS['course_descriptor']->getUsedSpace() - $replacedSize;
            if (Util::exceed_quota('', $GLOBALS['course_descriptor']->getQuotaLimit(), $used, (int) $file['size'])) {
                return [null, Lang::t('_QUOTA_EXCEDED', 'item')];
            }
        }

        $savefile = ((int) $idCourse) . '_' . random_int(0, 100) . '_' . time() . '_' . sanitize_filename($file['name']);
        $result = UploadStrategyFactory::getStrategy()->upload($file['tmp_name'], Learning_Pdf::filesPath() . $savefile);
        if (empty($result['success'])) {
            \Tangerine365\lib\Tangerine365::removeErrors();

            return [null, Lang::t('_ERROR_UPLOAD', 'standard')];
        }
        if ($idCourse && defined('LMS')) {
            $GLOBALS['course_descriptor']->addFileToUsedSpace(_files_ . Learning_Pdf::filesPath() . $savefile);
        }

        return [$savefile, ''];
    }

    function pdfRemoveFile(string $path)
    {
        if ($path === '') {
            return;
        }
        require_once _base_ . '/lib/lib.upload.php';
        $size = Tangerine365\lib\Get::file_size(_files_ . Learning_Pdf::filesPath() . $path);
        sl_open_fileoperations();
        sl_unlink(Learning_Pdf::filesPath() . $path);
        sl_close_fileoperations();
        $idCourse = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
        if ($idCourse && defined('LMS')) {
            $GLOBALS['course_descriptor']->subFileToUsedSpace(false, $size);
        }
    }

    function pdfSave()
    {
        checkPerm('view', false, 'storage');
        useFilteredRequest(['description']); // rich text, cleaned by HTMLPurifier at boot
        $back_url = (string) ($_POST['back_url'] ?? '');
        $id = (int) ($_POST['idPdf'] ?? 0);
        $title = trim(Tangerine365\lib\Get::filter((string) ($_POST['title'] ?? ''), DOTY_STRING));
        $description = trim((string) ($_REQUEST['description'] ?? ''));
        $mode = in_array($_POST['completion_mode'] ?? '', Learning_Pdf::COMPLETION_MODES, true) ? $_POST['completion_mode'] : 'all';
        $percent = max(1, min(100, (int) ($_POST['completion_percent'] ?? 90)));
        $download = empty($_POST['allow_download']) ? 0 : 1;
        $values = ['title' => $title, 'description' => $description, 'completion_mode' => $mode, 'completion_percent' => $percent, 'allow_download' => $download];

        $row = $id ? Learning_Pdf::row($id) : null;
        if ($id && !$row) {
            Util::jump_to($back_url . '&mod_result=0');
        }
        if ($title === '') {
            return pdfForm($back_url, $id, $values, 'Please enter a title.');
        }

        $replacedSize = $row ? (int) Tangerine365\lib\Get::file_size(_files_ . Learning_Pdf::filesPath() . $row['path']) : 0;
        [$path, $error] = pdfSaveFile($replacedSize);
        if ($error !== '') {
            return pdfForm($back_url, $id, $values, $error);
        }
        if (!$id && $path === null) {
            return pdfForm($back_url, $id, $values, 'Choose a PDF file to upload.');
        }

        $set = "title = '" . sanitizeData($title) . "', description = '" . sanitizeData($description) . "', completion_mode = '" . $mode
            . "', completion_percent = " . $percent . ', allow_download = ' . $download;
        if (!$id) {
            $ok = sql_query('INSERT INTO %lms_pdf (author, title, description, path, completion_mode, completion_percent, allow_download) VALUES ('
                . (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . ", '" . sanitizeData($title) . "', '"
                . sanitizeData($description) . "', '" . sanitizeData($path) . "', '" . $mode . "', " . $percent . ', ' . $download . ')');
            if ($ok) {
                list($id) = sql_fetch_row(sql_query('SELECT LAST_INSERT_ID()'));
            }
        } else {
            $ok = sql_query('UPDATE %lms_pdf SET ' . $set . ($path !== null ? ", path = '" . sanitizeData($path) . "'" : '') . ' WHERE idPdf = ' . $id);
            if ($ok && $path !== null) {
                pdfRemoveFile($row['path']);
                sql_query('DELETE FROM %lms_pdf_track WHERE id_resource = ' . $id); // page numbers no longer match
            }
        }

        if (!$ok) {
            if ($path !== null) {
                pdfRemoveFile($path);
            }

            return pdfForm($back_url, $row ? $id : 0, $values, Lang::t('_OPERATION_FAILURE', 'standard'));
        }

        \Tangerine365\lib\Audit\AuditLog::recordLearningObject(
            $row ? 'PDF Learning Object Update' : 'PDF Learning Object Creation',
            $row ? 'PDF updated' : 'PDF created',
            $row ? 'learning_object.updated' : 'learning_object.created',
            'pdf', (int) $id, $title
        );

        if ($row) {
            require_once _lms_ . '/class.module/track.object.php';
            Track_Object::updateObjectTitle($id, 'pdf', $title);
            Util::jump_to($back_url . '&id_lo=' . (int) $id . '&mod_result=1');
        }
        Util::jump_to($back_url . '&id_lo=' . (int) $id . '&create_result=1');
    }

    /**
     * Viewer's progress (POST, signed like every POST): id_ref (the course object), pages ('0'/'1' per page, viewed
     * pages so far in this visit) and page (the page on screen). Adds the pages to the learner's saved ones and
     * completes the object once its rule is met. Answers JSON.
     */
    function pdfProgress()
    {
        header('Content-Type: application/json');
        $answer = static function (int $code, array $data) {
            http_response_code($code);
            echo json_encode($data);
            exit();
        };

        $idReference = (int) ($_POST['id_ref'] ?? 0);
        $pages = (string) ($_POST['pages'] ?? '');
        if ($idReference <= 0 || !preg_match('/^[01]{1,5000}$/D', $pages)) {
            $answer(400, ['error' => 'bad request']);
        }
        $org = sql_fetch_assoc(sql_query('SELECT idCourse, idResource, objectType FROM %lms_organization WHERE idOrg = ' . $idReference));
        if (!$org || $org['objectType'] !== 'pdf') {
            $answer(404, ['error' => 'not found']);
        }
        // the same rule as organization&op=mark_item_as_completed: the learner's own course, or a superadmin
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        $idUser = (int) $user->getIdSt();
        if ($user->getUserLevelId() != ADMIN_GROUP_GODADMIN
            && !sql_num_rows(sql_query('SELECT idUser FROM %lms_courseuser WHERE idUser = ' . $idUser . ' AND idCourse = ' . (int) $org['idCourse']))) {
            $answer(403, ['error' => 'forbidden']);
        }
        $row = Learning_Pdf::row((int) $org['idResource']);
        if (!$row) {
            $answer(404, ['error' => 'not found']);
        }

        $count = strlen($pages);
        $page = max(1, min($count, (int) ($_POST['page'] ?? 1)));
        $where = ' WHERE id_reference = ' . $idReference . ' AND id_user = ' . $idUser;
        $saved = sql_fetch_assoc(sql_query('SELECT pages, id_resource FROM %lms_pdf_track' . $where));
        if ($saved && (int) $saved['id_resource'] === (int) $row['idPdf']) {
            $pages = Learning_Pdf::mergePages((string) $saved['pages'], $pages);
        }
        $ok = $saved
            ? sql_query("UPDATE %lms_pdf_track SET id_resource = " . (int) $row['idPdf'] . ", pages = '" . $pages . "', page_count = " . $count
                . ', last_page = ' . $page . $where)
            : sql_query('INSERT INTO %lms_pdf_track (id_reference, id_user, id_resource, pages, page_count, last_page) VALUES ('
                . $idReference . ', ' . $idUser . ', ' . (int) $row['idPdf'] . ", '" . $pages . "', " . $count . ', ' . $page . ')');
        if (!$ok) {
            $answer(500, ['error' => 'not saved']);
        }

        $completed = Learning_Pdf::meetsRule($row, $pages);
        if ($completed) {
            Learning_Pdf::setStatus($idReference, $idUser, (int) $row['idPdf'], 'completed');
        }
        $answer(200, ['completed' => $completed, 'viewed' => substr_count($pages, '1'), 'count' => $count]);
    }

    switch ($GLOBALS['op']) {
        case 'inspdf':
        case 'uppdf':
            pdfSave();
            break;
        case 'progress':
            pdfProgress();
            break;
    }
}
