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
    require_once _lms_ . '/class.module/learning.video.php';

    /** Create ($id = 0) or edit form. On edit the file is optional: left empty, the current video stays. */
    function videoForm(string $back_url, int $id, array $values = [], string $error = '')
    {
        checkPerm('view', false, 'storage');
        require_once _base_ . '/lib/lib.form.php';
        $e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8', false);

        $row = $id ? Learning_Video::row($id) : null;
        $values += [
            'title' => $row['title'] ?? '',
            'description' => $row['description'] ?? '',
            'url' => ($row['source_type'] ?? '') === 'url' ? $row['path'] : '',
            'completion_mode' => $row['completion_mode'] ?? 'end',
            'completion_percent' => $row['completion_percent'] ?? 90,
        ];
        $current = '';
        if ($row) {
            $current = '<p class="form_line_l">Current video: <strong>'
                . $e($row['source_type'] === 'file' ? implode('_', array_slice(explode('_', $row['path']), 3)) : $row['path'])
                . '</strong>. Upload a file or paste a link only to replace it.</p>';
        }

        $GLOBALS['page']->add(getTitleArea(Lang::t('_LONAME_video', 'storage'), 'video')
            . '<div class="std_block">'
            . getBackUi($e($back_url) . ($id ? '&amp;mod_result=0' : '&amp;create_result=0'), Lang::t('_BACK'))
            . ($error !== '' ? getErrorUi($e($error)) : '')
            . Form::openForm('videoform', 'index.php?modname=video&amp;op=' . ($id ? 'upvideo' : 'insvideo'), false, false, 'multipart/form-data')
            . Form::openElementSpace()
            . Form::getHidden('back_url', 'back_url', $e($back_url))
            . Form::getHidden('idVideo', 'idVideo', $id)
            . Form::getTextfield(Lang::t('_TITLE'), 'title', 'title', 255, $e($values['title']), '', '', '', 'required')
            . $current
            . Form::getFilefield('Upload a video file (MP4, WebM, OGV, M4V)', 'videofile', 'videofile', '', '', '', '', '', null)
            . Form::getTextfield('Or paste a video link (YouTube, Vimeo or a direct .mp4 / .webm link)', 'url', 'url', 1024, $e($values['url']), '', '', '', 'placeholder="https://"')
            . Form::getTextarea(Lang::t('_DESCRIPTION'), 'description', 'description', $values['description'])
            . Form::getRadioSet('Completed when the learner', 'completion_mode', 'completion_mode', [
                'watches it to the end' => 'end',
                'watches a percentage of it' => 'percent',
                'opens it' => 'open',
            ], $values['completion_mode'])
            . '<div class="form_line_l" id="completion_percent_line"><p><label class="floating" for="completion_percent">Percentage to watch</label></p>'
            . '<input type="number" class="form-control" id="completion_percent" name="completion_percent" min="1" max="100" step="1" style="max-width:8rem;display:inline-block" value="' . (int) $values['completion_percent'] . '"> %</div>'
            . Form::closeElementSpace()
            . Form::openButtonSpace()
            . Form::getButton('savevideo', 'savevideo', Lang::t($id ? '_SAVE' : '_INSERT'))
            . Form::closeButtonSpace()
            . Form::closeForm()
            . '</div>'
            . '<script>document.getElementById("videofile").setAttribute("accept", ".mp4,.webm,.ogv,.m4v");'
            . '(function () { var f = document.getElementById("videoform"), line = document.getElementById("completion_percent_line");'
            . 'function sync() { var c = f.querySelector("input[name=completion_mode]:checked"); line.style.display = c && c.value === "percent" ? "" : "none"; }'
            . 'f.addEventListener("change", sync); sync(); })();</script>', 'content');
    }

    /**
     * Stores the posted file or link. Returns [source_type, path, error]; source_type is null when nothing was posted.
     */
    function videoSaveSource(int $replacedSize = 0): array
    {
        $url = trim((string) ($_POST['url'] ?? ''));
        $file = $_FILES['videofile'] ?? null;

        if ($file && !empty($file['name'])) {
            require_once _base_ . '/lib/lib.upload.php';
            if ((int) $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
                return [null, '', 'The video could not be uploaded. It may be larger than the server allows.'];
            }
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
            if (!in_array($ext, Learning_Video::EXTENSIONS, true) || strpos($mime, 'video/') !== 0) {
                return [null, '', 'Only MP4, WebM, OGV and M4V video files can be uploaded.'];
            }
            if (($rejection = Validator::strictUploadRejection($file['tmp_name'], $file['name'])) !== null) {
                return [null, '', 'The file type is not allowed. (' . $rejection . ')'];
            }
            $idCourse = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
            if ($idCourse && defined('LMS')) {
                $used = $GLOBALS['course_descriptor']->getUsedSpace() - $replacedSize;
                if (Util::exceed_quota('', $GLOBALS['course_descriptor']->getQuotaLimit(), $used, (int) $file['size'])) {
                    return [null, '', Lang::t('_QUOTA_EXCEDED', 'item')];
                }
            }

            $savefile = ((int) $idCourse) . '_' . random_int(0, 100) . '_' . time() . '_' . sanitize_filename($file['name']);
            $result = UploadStrategyFactory::getStrategy()->upload($file['tmp_name'], Learning_Video::filesPath() . $savefile);
            if (empty($result['success'])) {
                \Tangerine365\lib\Tangerine365::removeErrors();

                return [null, '', Lang::t('_ERROR_UPLOAD', 'standard')];
            }
            if ($idCourse && defined('LMS')) {
                $GLOBALS['course_descriptor']->addFileToUsedSpace(_files_ . Learning_Video::filesPath() . $savefile);
            }

            return ['file', $savefile, ''];
        }

        if ($url !== '') {
            if (Learning_Video::embed('url', $url) === null) {
                return [null, '', 'The link is not a YouTube, Vimeo or direct video (.mp4, .webm, .ogv, .m4v) link.'];
            }

            return ['url', $url, ''];
        }

        return [null, '', ''];
    }

    function videoRemoveFile(array $row)
    {
        if ($row['source_type'] !== 'file' || $row['path'] === '') {
            return;
        }
        require_once _base_ . '/lib/lib.upload.php';
        $size = Tangerine365\lib\Get::file_size(_files_ . Learning_Video::filesPath() . $row['path']);
        sl_open_fileoperations();
        sl_unlink(Learning_Video::filesPath() . $row['path']);
        sl_close_fileoperations();
        $idCourse = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
        if ($idCourse && defined('LMS')) {
            $GLOBALS['course_descriptor']->subFileToUsedSpace(false, $size);
        }
    }

    function videoSave()
    {
        checkPerm('view', false, 'storage');
        useFilteredRequest(['description']); // rich text, cleaned by HTMLPurifier at boot
        $back_url = (string) ($_POST['back_url'] ?? '');
        $id = (int) ($_POST['idVideo'] ?? 0);
        $title = trim(Tangerine365\lib\Get::filter((string) ($_POST['title'] ?? ''), DOTY_STRING));
        $description = trim((string) ($_REQUEST['description'] ?? ''));
        $mode = in_array($_POST['completion_mode'] ?? '', Learning_Video::COMPLETION_MODES, true) ? $_POST['completion_mode'] : 'end';
        $percent = max(1, min(100, (int) ($_POST['completion_percent'] ?? 90)));
        $values = ['title' => $title, 'description' => $description, 'url' => (string) ($_POST['url'] ?? ''),
            'completion_mode' => $mode, 'completion_percent' => $percent];

        $row = $id ? Learning_Video::row($id) : null;
        if ($id && !$row) {
            Util::jump_to($back_url . '&mod_result=0');
        }
        if ($title === '') {
            return videoForm($back_url, $id, $values, 'Please enter a title.');
        }

        $replacedSize = $row && $row['source_type'] === 'file' ? (int) Tangerine365\lib\Get::file_size(_files_ . Learning_Video::filesPath() . $row['path']) : 0;
        [$sourceType, $path, $error] = videoSaveSource($replacedSize);
        if ($error !== '') {
            return videoForm($back_url, $id, $values, $error);
        }
        if (!$id && $sourceType === null) {
            return videoForm($back_url, $id, $values, 'Upload a video file or paste a video link.');
        }

        $idUser = (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        if (!$id) {
            $ok = sql_query('INSERT INTO %lms_video (author, title, description, source_type, path, completion_mode, completion_percent) VALUES ('
                . $idUser . ", '" . sanitizeData($title) . "', '" . sanitizeData($description) . "', '" . $sourceType . "', '" . sanitizeData($path) . "', '"
                . $mode . "', " . $percent . ')');
            if ($ok) {
                list($id) = sql_fetch_row(sql_query('SELECT LAST_INSERT_ID()'));
            }
        } else {
            $ok = sql_query("UPDATE %lms_video SET title = '" . sanitizeData($title) . "', description = '" . sanitizeData($description) . "'"
                . ", completion_mode = '" . $mode . "', completion_percent = " . $percent
                . ($sourceType !== null ? ", source_type = '" . $sourceType . "', path = '" . sanitizeData($path) . "'" : '')
                . ' WHERE idVideo = ' . $id);
            if ($ok && $sourceType !== null) {
                videoRemoveFile($row);
            }
        }

        if (!$ok) {
            if ($sourceType === 'file') {
                videoRemoveFile(['source_type' => 'file', 'path' => $path]);
            }

            return videoForm($back_url, $row ? $id : 0, $values, Lang::t('_OPERATION_FAILURE', 'standard'));
        }

        \Tangerine365\lib\Audit\AuditLog::recordLearningObject(
            $row ? 'Video Learning Object Update' : 'Video Learning Object Creation',
            $row ? 'Video updated' : 'Video created',
            $row ? 'learning_object.updated' : 'learning_object.created',
            'video', (int) $id, $title
        );

        if ($row) {
            require_once _lms_ . '/class.module/track.object.php';
            Track_Object::updateObjectTitle($id, 'video', $title);
            Util::jump_to($back_url . '&id_lo=' . (int) $id . '&mod_result=1');
        }
        Util::jump_to($back_url . '&id_lo=' . (int) $id . '&create_result=1');
    }

    switch ($GLOBALS['op']) {
        case 'insvideo':
        case 'upvideo':
            videoSave();
            break;
    }
}
