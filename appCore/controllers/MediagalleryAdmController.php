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
use Tangerine365\appCore\Template\Services\ClientService;

class MediagalleryAdmController extends AdmController
{
    public function init()
    {
        if (!$this->canAccessPersonalMedia()) {
            accessDenied();
        }
    }

    public function show($type = null, $msg = null, $fromTinymce = false)
    {
        require_once \Tangerine365\lib\Tangerine365::inc(_lib_ . '/formatable/include.php');

        if (!$type) {
            $type = $this->requestType();
        }
        if (!$fromTinymce) {
            $fromTinymce = Tangerine365\lib\Get::req('fromTinymce', DOTY_BOOL, false);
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

        if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous()) {
            accessDenied();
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

    /**
     * The media kind from the request, limited to the values TinyMCE's file picker sends (filetype).
     * Anything else becomes '' (the old "no type" value), so it can never reach a query as SQL.
     */
    private function requestType()
    {
        $type = Tangerine365\lib\Get::req('type', DOTY_STRING, '');

        return in_array($type, ['image', 'media', 'file'], true) ? $type : '';
    }

    /**
     * Why an uploaded file must be refused, or null. Uses the name the user sent, since the stored name is rebuilt:
     * blocked extensions anywhere in it (shell.php.jpg), executable or script content whatever the name says,
     * content that does not match the extension, and more than one extension at all (photo.v2.jpg).
     */
    private static function uploadRejection($tmpFile, $fileName, $type)
    {
        if ($type === 'image') {
            return Validator::imageUploadRejection($tmpFile, $fileName);
        }
        $rejection = Validator::strictUploadRejection($tmpFile, $fileName);
        if ($rejection === null && $type === 'media') {
            $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
            if (!Validator::validateFileExtension($ext, ['mp4', 'm4v', 'mov', 'avi', 'mkv', 'webm'])) {
                return 'Only video files can be uploaded here';
            }
        }

        return $rejection;
    }

    /** Why a pasted media URL must be refused, or null: only http(s), and the same file name rules as an upload. */
    private static function mediaUrlRejection($url, $fileName)
    {
        if (!preg_match('#^https?://#i', $url)) {
            return 'Only http:// or https:// links can be added';
        }
        if (isYouTube($url)) {
            return null;
        }
        if (Validator::isDangerousPackagedFile($fileName)) {
            return 'The file name contains a blocked extension';
        }

        return substr_count($fileName, '.') > 1 ? 'The file name must have only one extension' : null;
    }

    /** A pasted URL for the audit log: scheme, host and path (a rejected javascript: link must stay visible), no query. */
    private static function urlForLog($url)
    {
        $parts = parse_url($url) ?: [];
        $scheme = isset($parts['scheme']) ? $parts['scheme'] . ':' : '';
        $host = isset($parts['host']) ? '//' . $parts['host'] : '';

        return mb_substr($scheme . $host . ($parts['path'] ?? ''), 0, 300) ?: mb_substr($url, 0, 300);
    }

    private function canAccessPersonalMedia()
    {
        $level_id = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId();
        if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous()) {
            return false;
        }

        if ((Tangerine365\lib\Get::sett('htmledit_image_godadmin') && $level_id == ADMIN_GROUP_GODADMIN) ||
            ((Tangerine365\lib\Get::sett('htmledit_image_admin')) && ($level_id == ADMIN_GROUP_ADMIN)) ||
            ((Tangerine365\lib\Get::sett('htmledit_image_user')) && ($level_id == ADMIN_GROUP_USER))
        ) {
            return true;
        } else {
            return false;
        }
    }

    public function uploadTask()
    {
        if (!$this->canAccessPersonalMedia()) {
            accessDenied();
        }
        $type = $this->requestType();
        $error = self::storeUpload($type, 'media gallery')['error'];
        $msg = $error ? ['class' => 'danger', 'text' => $error] : ['class' => 'success', 'text' => 'Media loaded successfully'];

        return $this->show($type, $msg, Tangerine365\lib\Get::req('fromTinymce', DOTY_BOOL, false));
    }

    /**
     * Validates and stores $_FILES['file'] (or a POSTed media_url) as the current user's media of $type, with its
     * audit event; also used by the Media Library's upload. One file per request.
     *
     * @return array{error: ?string, id: ?int}
     */
    public static function storeUpload(string $type, string $source): array
    {
        include_once _base_ . '/lib/lib.upload.php';
        include_once _base_ . '/lib/lib.multimedia.php';

        $user_id = (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        $error = null;
        $size = 0;
        $media_url = '';

        if ((isset($_FILES['file']['name'])) && (!empty($_FILES['file']['name']))) {
            $fname = basename(str_replace('\\', '/', (string) $_FILES['file']['name']));
            $tmp_filename = $_FILES['file']['tmp_name'];
            $size = $_FILES['file']['size'];
            $tmp_fname = $_FILES['file']['tmp_name'];
            $real_fname = $user_id . '_' . mt_rand(0, 100) . '_' . time() . '_' . $fname;

            $valid_ext = explode(',', Tangerine365\lib\Get::sett('file_upload_whitelist', ''));
            $parts = explode('.', $fname);
            $ext = strtolower(end($parts));

            if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
                $errorCode = $_FILES['file']['error'] ?? -1;
                $reason = Validator::getUploadErrorMessage($errorCode);
                $error = ucwords(Lang::t('_UPLOAD_FAILED', 'standard')) . ($reason ? " ($reason)" : '');
            }
            elseif (($rejection = self::uploadRejection($tmp_fname, $fname, $type)) !== null) {
                $error = Lang::t('_INVALID_EXTENSION', 'standard') . " ($rejection)";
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

                    $strategy = UploadStrategyFactory::getStrategy();
                    $options = UploadStrategyFactory::getDefaultOptions($strategy);
                    $f1 = $strategy->upload($tmp_fname, '/common/users/' . $real_fname, '', $options);
                    if (!$f1['success']) {
                        // upload error
                        $error = Lang::t('_ERROR_UPLOAD', 'standard');
                    }

                }
            }

        } else {
            $media_url = (string) ($_POST['media_url'] ?? '');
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
            if (($rejection = self::mediaUrlRejection($media_url, $fname)) !== null) {
                $error = Lang::t('_INVALID_EXTENSION', 'standard') . " ($rejection)";
            } elseif (!Validator::validateFileFromUrl($media_url, $allowedExtensions)) {
                $error = Lang::t('_INVALID_EXTENSION', 'standard');
            }
        }

        $auditContext = [
            'Source' => ucwords($source),
            'Media Type' => $type,
            'File Name' => $fname,
            'File Size' => !empty($size) ? $size . ' bytes' : null,
            'Media URL' => !empty($media_url) ? self::urlForLog($media_url) : null,
        ];
        if ($error) {
            \Tangerine365\lib\Audit\AuditLog::record('Media Upload', [
                'summary' => 'Media upload failed',
                'result' => \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
                'event_type' => 'media.uploaded',
                'category' => 'media',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('media', null, $fname, ['label' => 'Media']),
                'context' => $auditContext + ['Reason' => $error],
            ]);

            return ['error' => $error, 'id' => null];
        }

        $qtxt = 'INSERT INTO ' . $GLOBALS['prefix_fw'] . '_user_file ';
        $qtxt .= ' ( user_idst, type, fname, real_fname, media_url, size, uldate ) VALUES ';
        // fname and media_url come from the user (the uploaded file's name, the pasted URL): escape every value
        $qtxt .= " ($user_id, '" . $type . "', '" . sanitizeData($fname) . "', '" . sanitizeData($real_fname) . "', '"
            . sanitizeData($media_url) . "', " . (int) $size . ', NOW())';
        sql_query($qtxt);
        $mediaId = (int) sql_insert_id();

        \Tangerine365\lib\Audit\AuditLog::record('Media Upload', [
            'summary' => 'Media uploaded to the ' . $source,
            'event_type' => 'media.uploaded',
            'category' => 'media',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('media', $mediaId, $fname, ['label' => 'Media']),
            'context' => $auditContext,
        ]);

        return ['error' => null, 'id' => $mediaId];
    }

    public function deleteTask()
    {
        $user_id = (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        $id = (int) Tangerine365\lib\Get::req('id', DOTY_INT, 0);

        define('_USER_FPATH_INTERNAL', '/common/users/');
        define('_USER_FPATH', $GLOBALS['where_files_relative'] . _USER_FPATH_INTERNAL);

        require_once _base_ . '/lib/lib.mimetype.php';
        require_once _base_ . '/lib/lib.multimedia.php';
        require_once _base_ . '/lib/lib.upload.php';

        if (!$this->canAccessPersonalMedia()) {
            accessDenied();
        }

        $results = null;

        $qtxt = 'SELECT * FROM ' . $GLOBALS['prefix_fw'] . "_user_file WHERE user_idst='" . $user_id . "' AND id = $id";
        $q = sql_query($qtxt);
        $row = ($q && sql_num_rows($q) > 0) ? sql_fetch_array($q) : null;

        if (!$row) {
            // another user's file or an id that does not exist: nothing is touched, but the attempt is kept
            \Tangerine365\lib\Audit\AuditLog::record('Media Deletion', [
                'summary' => 'Media deletion refused: the file does not exist or belongs to another user',
                'result' => \Tangerine365\lib\Audit\AuditLog::RESULT_DENIED,
                'event_type' => 'media.deleted',
                'category' => 'media',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('media', $id ?: null, null, ['label' => 'Media']),
                'context' => ['Source' => 'File Browser'],
            ]);
            exit(json_encode($results));
        }

        $isLink = !empty($row['media_url']);
        // the stored name is used as is: rawurlencode() turned spaces and quotes into %xx, so those files were never removed
        $fileRemoved = $isLink ? null : sl_unlink(_USER_FPATH_INTERNAL . $row['real_fname']);
        $deleted = (bool) sql_query('DELETE FROM ' . $GLOBALS['prefix_fw'] . "_user_file WHERE user_idst='" . $user_id . "' AND id = $id");
        $results = ['id' => $row['id']];

        \Tangerine365\lib\Audit\AuditLog::record('Media Deletion', [
            'summary' => !$deleted ? 'Media could not be removed from the media gallery'
                : ($fileRemoved === false ? 'Media removed from the media gallery; its stored file could not be deleted' : 'Media removed from the media gallery'),
            'result' => !$deleted ? \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED
                : ($fileRemoved === false ? \Tangerine365\lib\Audit\AuditLog::RESULT_PARTIAL : \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS),
            'event_type' => 'media.deleted',
            'category' => 'media',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('media', $row['id'], $row['fname'], ['label' => 'Media']),
            'context' => [
                'Source' => 'File Browser',
                'Media Type' => $row['type'] ?? null,
                'File Size' => !empty($row['size']) ? $row['size'] . ' bytes' : null,
                'Stored File' => $isLink ? 'External link (nothing stored)' : ($fileRemoved ? 'Deleted' : 'Could not be deleted'),
            ],
        ]);

        exit(json_encode($results));
    }

    public function listTask()
    {
        $type = $this->requestType();

        define('_USER_FPATH_INTERNAL', '/files/common/users/');
        //define('_USER_FPATH', $GLOBALS['where_files_relative'] . _USER_FPATH_INTERNAL);

        require_once _base_ . '/lib/lib.mimetype.php';
        require_once _base_ . '/lib/lib.multimedia.php';

        if (!$this->canAccessPersonalMedia()) {
            accessDenied();
        }

        $user_id = (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        $queryString = "SELECT * FROM %adm_user_file WHERE user_idst='" . $user_id . "' AND type = '" . $type . "' ORDER BY ID DESC";
        $queryResults = sql_query($queryString);

        $path = (strlen(dirname($_SERVER['PHP_SELF'])) != 1 ? dirname($_SERVER['PHP_SELF']) : '') . '/';
        $path .= $GLOBALS['where_files_relative'];
        // the totals are always present: an empty list used to omit them, and the table then read "filtered from NaN total entries"
        $results = [
            'data' => [],
            'recordsTotal' => 0,
            'recordsFiltered' => 0,
        ];

        if (($queryResults) && (sql_num_rows($queryResults) > 0)) {
            $baseUrl = ClientService::getInstance()->getBaseUrl();
            $site_url = $baseUrl . $path . '/common/users/';
            foreach ($queryResults as $queryResult) {
                // a URL entry has no stored file; without the reset it reused the previous row's file URL
                $fileUrl = $queryResult['media_url'];
                if (empty($queryResult['media_url'])) {
                    $encodedFile = rawurlencode($queryResult['real_fname']);
                    $file = _USER_FPATH_INTERNAL . $encodedFile;

                    if (fsMethod()) {
                        $basePath = \Tangerine365\lib\Get::cfg("fsfilepath") . "/common/users/";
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
                    'bytes' => (int) $queryResult['size'],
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
