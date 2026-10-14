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
use FormaLms\appCore\Template\Services\ClientService;

class MediagalleryAdmController extends AdmController
{
    public function init()
    {
        if (!$this->canAccessPersonalMedia()) {
            exit("You can't access!");
        }
    }

    public function show($type = null, $msg = null, $fromTinymce = false)
    {
        require_once \FormaLms\lib\Forma::inc(_lib_ . '/formatable/include.php');

        if (!$type) {
            $type = FormaLms\lib\Get::req('type', DOTY_STRING, null);
        }
        if (!$fromTinymce) {
            $fromTinymce = FormaLms\lib\Get::req('fromTinymce', DOTY_BOOL, false);
        }
        $authentic_request = Util::getSignature();

        switch ($type) {
            case 'image':
                $accepted_mime = 'image/x-png,image/gif,image/jpeg';
                break;
            case 'media':
                $accepted_mime = 'video/mp4,video/x-m4v,video/*';
                break;
            default:
                $accepted_mime = '*';
        }

        if (\FormaLms\lib\FormaUser::getCurrentUser()->isAnonymous()) {
            exit("You can't access!");
        }

        $p_size = iniSizeToMb(ini_get('post_max_size'));
        $u_size = iniSizeToMb(ini_get('upload_max_filesize'));

        $comparison = [$p_size, $u_size];
        if (!is_null($max_size)) {
            $comparison[] = (int) $max_size;
        }
        $max_kb = min($comparison);

        $this->render('show', [
            'type' => $type,
            'authentic_request' => $authentic_request,
            'accepted_mime' => $accepted_mime,
            'max_upload_size' => $max_kb,
            'msg' => $msg,
            'fromTinymce' => $fromTinymce
        ]);
    }

    private function canAccessPersonalMedia()
    {
        $level_id = \FormaLms\lib\FormaUser::getCurrentUser()->getUserLevelId();
        if (\FormaLms\lib\FormaUser::getCurrentUser()->isAnonymous()) {
            return false;
        }

        if ((FormaLms\lib\Get::sett('htmledit_image_godadmin') && $level_id == ADMIN_GROUP_GODADMIN) ||
            ((FormaLms\lib\Get::sett('htmledit_image_admin')) && ($level_id == ADMIN_GROUP_ADMIN)) ||
            ((FormaLms\lib\Get::sett('htmledit_image_user')) && ($level_id == ADMIN_GROUP_USER))
        ) {
            return true;
        } else {
            return false;
        }
    }

    public function uploadTask()
    {
        if (!$this->canAccessPersonalMedia()) {
            exit("You can't access!");
        }

        include_once _base_ . '/lib/lib.upload.php';
        include_once _base_ . '/lib/lib.multimedia.php';

        $user_id = \FormaLms\lib\FormaUser::getCurrentUser()->getIdSt();
        $type = FormaLms\lib\Get::req('type', DOTY_STRING, null);
        $msg = $error = null;

        $fromTinymce = FormaLms\lib\Get::req('fromTinymce', DOTY_BOOL, false);

        if ((isset($_FILES['file']['name'])) && (!empty($_FILES['file']['name']))) {
            $fname = $_FILES['file']['name'];
            $tmp_filename = $_FILES['file']['tmp_name'];
            $size = $_FILES['file']['size'];
            $tmp_fname = $_FILES['file']['tmp_name'];
            $real_fname = $user_id . '_' . mt_rand(0, 100) . '_' . time() . '_' . $fname;

            $valid_ext = explode(',', FormaLms\lib\Get::sett('file_upload_whitelist', ''));
            $parts = explode('.', $fname);
            $ext = strtolower(end($parts));

            if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
                $errorCode = $_FILES['file']['error'] ?? -1;
                $reason = Validator::getUploadErrorMessage($errorCode);
                $error = ucwords(Lang::t('_UPLOAD_FAILED', 'standard')) . ($reason ? " ($reason)" : '');
            }
            elseif(!(Validator::validateImage($tmp_filename) || Validator::validateVideo($tmp_filename)) ||
            Validator::isExecutableOrWebAppFile($tmp_filename)){
                $error = Lang::t('_INVALID_EXTENSION', 'standard');
            }
            else{
                if (!in_array($ext, $valid_ext)) {
                    $error = Lang::t('_INVALID_EXTENSION', 'standard');
                } else {
                    sl_open_fileoperations();

                    define('_USER_FPATH_INTERNAL', '/common/users/');
                    define('_USER_FPATH', $GLOBALS['where_files_relative'] . _USER_FPATH_INTERNAL);
                    $strategy = UploadStrategyFactory::getStrategy();
                    $options = UploadStrategyFactory::getDefaultOptions($strategy);
                    $f1 = $strategy->upload($tmp_fname, _USER_FPATH_INTERNAL . $real_fname, '', $options);
                    if (!$f1['success']) {
                        // upload error
                        $error = Lang::t('_ERROR_UPLOAD', 'standard');
                    }

                }
            }

        } else {
            $media_url = $_POST['media_url'];
            $fname = '';
            $real_fname = '';

            if (!empty($media_url)) {
                if (isYouTube($media_url)) {
                    $fname = str_replace('http://www.', '', strtolower($media_url));
                } else {
                    $fname = basename($media_url);
                    $fname = (strpos($fname, '?') !== false ? preg_replace("/(\?.*)/", '', $fname) : $fname);
                }
            }
            $allowedExtensions = ['jpeg', 'jpg', 'png','mp4', 'avi', 'mov', 'mkv',];
            if (!Validator::validateFileFromUrl($media_url, $allowedExtensions)) {
                $error = Lang::t('_INVALID_EXTENSION', 'standard');
            }
        }

        $auditContext = [
            'Media Type' => $type,
            'File Name' => $fname,
            'File Size' => !empty($size) ? $size . ' bytes' : null,
            'Media URL' => !empty($media_url) ? (parse_url($media_url, PHP_URL_HOST) . parse_url($media_url, PHP_URL_PATH)) : null,
        ];
        if ($error) {
            $msg = ['class' => 'danger', 'text' => $error];
            \FormaLms\lib\Audit\AuditLog::record('Media Upload', [
                'summary' => 'Media upload failed',
                'result' => \FormaLms\lib\Audit\AuditLog::RESULT_FAILED,
                'event_type' => 'media.uploaded',
                'category' => 'media',
                'resource' => \FormaLms\lib\Audit\AuditLog::resource('media', null, $fname, ['label' => 'Media']),
                'context' => $auditContext + ['Reason' => $error],
            ]);
        } else {
            $qtxt = 'INSERT INTO ' . $GLOBALS['prefix_fw'] . '_user_file ';
            $qtxt .= ' ( user_idst, type, fname, real_fname, media_url, size, uldate ) VALUES ';
            $qtxt .= " ($user_id, '$type', '$fname', '" . sanitizeData($real_fname) . "', '$media_url', '$size', NOW())";
            sql_query($qtxt);
            $mediaId = sql_insert_id();

            $msg = ['class' => 'success', 'text' => 'Media loaded successfully'];
            \FormaLms\lib\Audit\AuditLog::record('Media Upload', [
                'summary' => 'Media uploaded to the media gallery',
                'event_type' => 'media.uploaded',
                'category' => 'media',
                'resource' => \FormaLms\lib\Audit\AuditLog::resource('media', $mediaId, $fname, ['label' => 'Media']),
                'context' => $auditContext,
            ]);
        }

        return $this->show($type, $msg, $fromTinymce);
    }

    public function deleteTask()
    {
        $user_id = (int) \FormaLms\lib\FormaUser::getCurrentUser()->getIdSt();
        $id = FormaLms\lib\Get::req('id', DOTY_ALPHANUM, null);

        define('_USER_FPATH_INTERNAL', '/common/users/');
        define('_USER_FPATH', $GLOBALS['where_files_relative'] . _USER_FPATH_INTERNAL);

        require_once _base_ . '/lib/lib.mimetype.php';
        require_once _base_ . '/lib/lib.multimedia.php';

        if (!$this->canAccessPersonalMedia()) {
            exit("You can't access!");
        }

        $results = null;

        $qtxt = 'SELECT * FROM ' . $GLOBALS['prefix_fw'] . "_user_file WHERE user_idst='" . $user_id . "' AND id = $id";
        $q = sql_query($qtxt);

        if (($q) && (sql_num_rows($q) > 0)) {
            if ($row = sql_fetch_array($q)) {
                $file = empty($row['media_url']) ? _USER_FPATH . rawurlencode($row['real_fname']) : $row['media_url'];

                $results = [
                    'id' => $row['id'],
                    'file' => $file,
                ];

                // Delete file
                @unlink($file);
                $qtxt = 'DELETE FROM ' . $GLOBALS['prefix_fw'] . "_user_file WHERE user_idst='" . $user_id . "' AND id = $id";
                $q = sql_query($qtxt);

                \FormaLms\lib\Audit\AuditLog::record('Media Deletion', [
                    'summary' => 'Media removed from the media gallery',
                    'result' => $q ? \FormaLms\lib\Audit\AuditLog::RESULT_SUCCESS : \FormaLms\lib\Audit\AuditLog::RESULT_FAILED,
                    'event_type' => 'media.deleted',
                    'category' => 'media',
                    'resource' => \FormaLms\lib\Audit\AuditLog::resource('media', $row['id'], $row['fname'], ['label' => 'Media']),
                    'context' => ['Media Type' => $row['type'] ?? null],
                ]);
            }
        }

        exit(json_encode($results));
    }

    public function listTask()
    {
        $type = FormaLms\lib\Get::req('type', DOTY_STRING, null);

        define('_USER_FPATH_INTERNAL', '/files/common/users/');
        //define('_USER_FPATH', $GLOBALS['where_files_relative'] . _USER_FPATH_INTERNAL);

        require_once _base_ . '/lib/lib.mimetype.php';
        require_once _base_ . '/lib/lib.multimedia.php';

        if (!$this->canAccessPersonalMedia()) {
            exit("You can't access!");
        }

        $user_id = (int) \FormaLms\lib\FormaUser::getCurrentUser()->getIdSt();
        $queryString = "SELECT * FROM %adm_user_file WHERE user_idst='" . $user_id . "' AND type = '" . $type . "' ORDER BY ID DESC";
        $queryResults = sql_query($queryString);

        $path = (strlen(dirname($_SERVER['PHP_SELF'])) != 1 ? dirname($_SERVER['PHP_SELF']) : '') . '/';
        $path .= $GLOBALS['where_files_relative'];
        $results = [
            'data' => [],
        ];

        if (($queryResults) && (sql_num_rows($queryResults) > 0)) {
            $baseUrl = ClientService::getInstance()->getBaseUrl();
            $site_url = $baseUrl . $path . '/common/users/';
            foreach ($queryResults as $queryResult) {
                if (empty($queryResult['media_url'])) {
                    $encodedFile = rawurlencode($queryResult['real_fname']);
                    $file = _USER_FPATH_INTERNAL . $encodedFile;

                    if (fsMethod()) {
                        $basePath = \FormaLms\lib\Get::cfg("fsfilepath") . "/common/users/";
                    } else {
                        $basePath = $baseUrl . _USER_FPATH_INTERNAL;
                    }

                    $fileUrl = $basePath . $encodedFile;
                }


                if (!empty($queryResult['media_url'])) {
                    // $type = getMediaType($row["media_url"]);
                    $site_url = $queryResult['media_url'];
                } else {
                    // $type = getMediaType($row["fname"]);
                }

                $results['data'][] = [
                    'id' => $queryResult['id'],
                    'user_idst' => $queryResult['user_idst'],
                    'type' => $type,
                    'fname' => $queryResult['fname'],
                    'real_fname' => $queryResult['real_fname'],
                    'size' => str_replace('.', ',', round($queryResult['size'] / 1024, 2)) . ' Kb',
                    'uldate' => $queryResult['uldate'],
                    'file' => 'xxx',
                    'url' => $fileUrl,
                ];
            }
            $results['recordsFiltered'] = sql_num_rows($queryResults);
            $results['recordsTotal'] = sql_num_rows($queryResults);
        }


        exit(json_encode($results));
    }

}
