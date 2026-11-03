<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2023 (Forma), https://www.formalms.org
 */

namespace Plugin\KnowledgeRepository;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/**
 * Handles knowledge repository attachments on top of the standard Tangerine365
 * upload/download stack:
 *
 * - validation through Validator::isExecutableOrWebAppFile() and sl_upload()
 *   (which enforces the platform extension whitelist AND verifies the real
 *   MIME type with finfo, never trusting the client-provided name alone);
 * - storage through UploadStrategyFactory so both local filesystem and the
 *   remote FS service are supported;
 * - download through lib.download.php (sendFile / downloadFiles) so internal
 *   paths are never exposed to end users.
 */
class KnowledgeAttachmentManager
{
    /** Extensions explicitly allowed for knowledge attachments. */
    const ALLOWED_EXTENSIONS = [
        'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx',
        'zip', 'jpg', 'jpeg', 'png', 'gif', 'txt', 'csv',
    ];

    const ALLOWED_MIME_TYPES = [
        'pdf' => ['application/pdf'],
        'doc' => ['application/msword', 'application/CDFV2', 'application/octet-stream'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'xls' => ['application/vnd.ms-excel', 'application/CDFV2', 'application/octet-stream'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
        'ppt' => ['application/vnd.ms-powerpoint', 'application/CDFV2', 'application/octet-stream'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
        'zip' => ['application/zip', 'application/x-zip', 'application/x-zip-compressed'],
        'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'], 'gif' => ['image/gif'],
        'txt' => ['text/plain'], 'csv' => ['text/plain', 'text/csv', 'application/csv'],
    ];

    const BASE_STORAGE_PATH = '/appLms/knowledgerepo';
    const MAX_FILE_SIZE = 52428800; // 50 MB
    const MAX_VIDEO_SIZE = 524288000; // 500 MB application cap
    const VIDEO_EXTENSIONS = ['mp4', 'webm', 'mov'];
    const VIDEO_MIME_TYPES = [
        'mp4' => ['video/mp4', 'application/mp4'],
        'webm' => ['video/webm'],
        'mov' => ['video/quicktime'],
    ];

    /** @var KnowledgeService */
    private $service;

    public function __construct(?KnowledgeService $service = null)
    {
        $this->service = $service ?? KnowledgeService::getInstance();
    }

    /**
     * Store an uploaded file ($_FILES entry) and register it in the database.
     *
     * @param array $file one entry of $_FILES
     * @param int   $itemId parent knowledge item id
     * @param int   $contentId optional content block id (0 = item level)
     *
     * @return array{ok: bool, errors: string[], attachment: ?array}
     */
    public function upload(array $file, int $itemId, int $contentId = 0, string $profile = 'file'): array
    {
        $isVideo = $profile === 'video';
        // only knowledge the uploader may change (never another tenant's, nor global knowledge for a tenant)
        if ($itemId <= 0 || $this->service->getWritableItem($itemId) === null) {
            return ['ok' => false, 'errors' => ['Knowledge item not found'], 'attachment' => null];
        }
        if ($contentId > 0) {
            $content = $this->service->getWritableContent($contentId);
            if ($content === null || (int)$content['knowledge_item_id'] !== $itemId) {
                return ['ok' => false, 'errors' => ['Content block not found.'], 'attachment' => null];
            }
        }

        $uploadError = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($uploadError !== UPLOAD_ERR_OK) {
            if ($isVideo && in_array($uploadError, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
                return ['ok' => false, 'errors' => ['The selected video exceeds the maximum file size.'], 'attachment' => null];
            }
            if ($isVideo) {
                return ['ok' => false, 'errors' => ['The video could not be uploaded.'], 'attachment' => null];
            }
            return ['ok' => false, 'errors' => [$this->uploadErrorMessage($uploadError)], 'attachment' => null];
        }
        if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            return ['ok' => false, 'errors' => [$isVideo ? 'The video could not be uploaded.' : 'The uploaded file could not be verified.'], 'attachment' => null];
        }
        $maxSize = $isVideo ? $this->getEffectiveVideoMaxSize() : self::MAX_FILE_SIZE;
        if ((int)($file['size'] ?? 0) > $maxSize) {
            return ['ok' => false, 'errors' => [$isVideo
                ? 'The selected video exceeds the maximum file size.'
                : 'The selected file exceeds the maximum allowed size of 50 MB.'], 'attachment' => null];
        }

        $originalName = basename((string)$file['name']);
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        $allowedExtensions = $isVideo ? self::VIDEO_EXTENSIONS : self::ALLOWED_EXTENSIONS;
        if (!in_array($extension, $allowedExtensions, true)) {
            \Tangerine365\lib\Tangerine365::addError(\Lang::t('_UPLOAD_INVALID_MIMETYPE', 'standard'));

            return ['ok' => false, 'errors' => [$isVideo ? 'This video format is not supported.' : 'This file type is not allowed.'], 'attachment' => null];
        }

        // blocks executables / web-app files regardless of extension
        if (\Validator::isExecutableOrWebAppFile($file['tmp_name'])) {
            return ['ok' => false, 'errors' => ['Executable or web application files are not allowed.'], 'attachment' => null];
        }

        $mimeType = $this->detectMimeType($file['tmp_name']);
        $allowedMimeTypes = $isVideo ? self::VIDEO_MIME_TYPES : self::ALLOWED_MIME_TYPES;
        if ($mimeType === '' || !in_array($mimeType, $allowedMimeTypes[$extension] ?? [], true)) {
            return [
                'ok' => false,
                'errors' => [$isVideo ? 'This video format is not supported.' : 'The detected file type (' . ($mimeType ?: 'unknown') . ') is not valid for a .' . $extension . ' file.'],
                'attachment' => null,
            ];
        }

        $directory = self::BASE_STORAGE_PATH . '/' . $itemId;
        $storedName = uniqid('kr_', true) . '_' . preg_replace('/[^A-Za-z0-9._\-]/', '_', $originalName);
        $storedName = mb_substr($storedName, 0, 200);

        require_once _base_ . '/lib/lib.upload.php';

        // The legacy local upload strategy calls move_uploaded_file() directly
        // and does not create parent directories itself.
        if (!fsMethod()) {
            $localDirectory = rtrim(_files_, '/\\') . $directory;
            if (!is_dir($localDirectory) && !@mkdir($localDirectory, 0775, true) && !is_dir($localDirectory)) {
                return ['ok' => false, 'errors' => ['The upload directory could not be created.'], 'attachment' => null];
            }
            self::protectStorage();
            if (!is_writable($localDirectory)) {
                return ['ok' => false, 'errors' => ['The upload directory is not writable.'], 'attachment' => null];
            }
        }

        // UploadStrategyFactory is a legacy global class loaded by bootstrap.
        // Calling it through this class's namespace makes Composer autoload the
        // same non-namespaced file again and causes a duplicate declaration.
        $result = \UploadStrategyFactory::getStrategy()
            ->upload($file['tmp_name'], $directory . '/' . $storedName, $extension);

        if (!is_array($result) || empty($result['success'])) {
            $strategyMessage = is_array($result) ? (string)($result['message'] ?? '') : '';
            $message = $isVideo ? 'The video could not be uploaded.' : ($strategyMessage === 'ERR_UPLOAD_FAILED' || $strategyMessage === ''
                ? 'The server could not store the uploaded file.'
                : $strategyMessage);

            return ['ok' => false, 'errors' => [$message], 'attachment' => null];
        }

        $attachmentId = $this->service->addAttachment([
            'knowledge_item_id' => $itemId,
            'content_id' => $contentId,
            'original_filename' => $originalName,
            'stored_filename' => $storedName,
            'mime_type' => substr($mimeType, 0, 127),
            'file_size' => (int)($file['size'] ?? 0),
            'storage_path' => $directory,
        ]);
        if ($attachmentId <= 0) {
            $this->deleteStoredFile($directory, $storedName);

            return ['ok' => false, 'errors' => [$isVideo ? 'The video could not be uploaded.' : 'The file was stored but could not be registered.'], 'attachment' => null];
        }

        return [
            'ok' => true,
            'errors' => [],
            'attachment' => $this->service->getAttachment($attachmentId),
        ];
    }

    /**
     * Files are only ever served through the controllers, which check the item (and so its tenant) first: deny
     * direct web access to the storage folder, the way other protected folders under files/ do.
     */
    public static function protectStorage(): void
    {
        $base = rtrim(_files_, '/\\') . self::BASE_STORAGE_PATH;
        if (is_dir($base) && !is_file($base . '/.htaccess')) {
            @file_put_contents($base . '/.htaccess', "deny from all\n");
        }
    }

    public function getEffectiveVideoMaxSize(): int
    {
        $limits = [self::MAX_VIDEO_SIZE];
        foreach (['upload_max_filesize', 'post_max_size'] as $setting) {
            $bytes = $this->iniBytes((string)ini_get($setting));
            if ($bytes > 0) {
                $limits[] = $bytes;
            }
        }

        return min($limits);
    }

    private function iniBytes(string $value): int
    {
        $value = trim($value);
        if ($value === '') {
            return 0;
        }
        $number = (float)$value;
        switch (strtolower(substr($value, -1))) {
            case 'g': return (int)($number * 1073741824);
            case 'm': return (int)($number * 1048576);
            case 'k': return (int)($number * 1024);
            default: return (int)$number;
        }
    }

    private function uploadErrorMessage(int $error): string
    {
        switch ($error) {
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                return 'The selected file exceeds the server upload limit.';
            case UPLOAD_ERR_PARTIAL:
                return 'The file was only partially uploaded.';
            case UPLOAD_ERR_NO_FILE:
                return 'No file was uploaded.';
            case UPLOAD_ERR_NO_TMP_DIR:
                return 'The temporary upload directory is unavailable.';
            case UPLOAD_ERR_CANT_WRITE:
                return 'The server could not write the uploaded file.';
            case UPLOAD_ERR_EXTENSION:
                return 'A server extension stopped the file upload.';
            default:
                return 'The file upload failed.';
        }
    }

    private function detectMimeType(string $path): string
    {
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $mimeType = (string)finfo_file($finfo, $path);
                finfo_close($finfo);

                return $mimeType;
            }
        }

        return function_exists('mime_content_type') ? (string)mime_content_type($path) : '';
    }

    private function deleteStoredFile(string $directory, string $storedName): void
    {
        try {
            if (fsMethod()) {
                api_delete($directory . '/' . $storedName);

                return;
            }
            $realBase = realpath(_files_ . self::BASE_STORAGE_PATH);
            $realPath = realpath(rtrim(_files_, '/\\') . $directory . '/' . $storedName);
            if ($realPath !== false && $realBase !== false && strpos($realPath, $realBase) === 0 && is_file($realPath)) {
                \Tangerine365\lib\Helpers\SafeFile::delete($realPath);
            }
        } catch (\Throwable $e) {
            // Cleanup is best-effort; the original attachment remains intact.
        }
    }

    /**
     * Delete a stored file (best effort) and its database row.
     *
     * @return bool false when the attachment does not exist
     */
    public function delete(int $attachmentId): bool
    {
        $attachment = $this->service->deleteAttachment($attachmentId);
        if ($attachment === null) {
            return false;
        }

        require_once _base_ . '/lib/lib.upload.php';

        try {
            if (fsMethod()) {
                api_delete($attachment['storage_path'] . '/' . $attachment['stored_filename']);
            } else {
                $fullPath = _files_ . $attachment['storage_path'] . '/' . $attachment['stored_filename'];
                $realBase = realpath(_files_ . self::BASE_STORAGE_PATH);
                $realPath = realpath($fullPath);
                if ($realPath !== false && $realBase !== false && strpos($realPath, $realBase) === 0 && is_file($realPath)) {
                    \Tangerine365\lib\Helpers\SafeFile::delete($realPath);
                }
            }
        } catch (\Throwable $e) {
            // best effort: the DB row is already gone
        }

        return true;
    }

    /**
     * Remove every stored file of an item (called before deleteItem()).
     */
    public function deleteAllForItem(int $itemId): void
    {
        foreach ($this->service->getAttachmentsForItem($itemId) as $attachment) {
            $this->delete((int)$attachment['id']);
        }
    }

    /**
     * Stream an attachment to the user without exposing storage internals.
     * The caller is responsible for authentication and item visibility.
     */
    public function streamDownload(array $attachment): void
    {
        require_once _base_ . '/lib/lib.download.php';
        require_once _base_ . '/lib/lib.upload.php';

        $extension = strtolower(pathinfo($attachment['stored_filename'], PATHINFO_EXTENSION));
        $directory = $attachment['storage_path'] !== ''
            ? $attachment['storage_path']
            : self::BASE_STORAGE_PATH . '/' . (int)$attachment['knowledge_item_id'];

        if (fsMethod()) {
            $remotePath = rtrim((string)\Tangerine365\lib\Get::cfg('fsfilepath'), '/') . $directory . '/' . $attachment['stored_filename'];
            downloadFiles($remotePath, $attachment['stored_filename']);

            return;
        }

        sendFile(
            $directory . '/',
            $attachment['stored_filename'],
            $extension,
            $attachment['original_filename']
        );
    }

    /** Stream a locally stored video with byte-range support for HTML5 players. */
    public function streamVideo(array $attachment): void
    {
        require_once _base_ . '/lib/lib.upload.php';
        if (fsMethod()) {
            $remotePath = rtrim((string)\Tangerine365\lib\Get::cfg('fsfilepath'), '/')
                . $attachment['storage_path'] . '/' . rawurlencode($attachment['stored_filename']);
            session_write_close();
            header('Content-Type: ' . ($attachment['mime_type'] ?: 'application/octet-stream'));
            header('Content-Disposition: inline; filename="' . basename($attachment['original_filename']) . '"');
            header('Accept-Ranges: bytes');
            $curl = curl_init($remotePath);
            curl_setopt($curl, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($curl, CURLOPT_RETURNTRANSFER, false);
            if (!empty($_SERVER['HTTP_RANGE'])) {
                curl_setopt($curl, CURLOPT_HTTPHEADER, ['Range: ' . $_SERVER['HTTP_RANGE']]);
            }
            curl_setopt($curl, CURLOPT_WRITEFUNCTION, static function ($handle, string $chunk): int {
                echo $chunk;
                flush();
                return strlen($chunk);
            });
            curl_exec($curl);
            curl_close($curl);
            exit;
        }

        $path = rtrim(_files_, '/\\') . $attachment['storage_path'] . '/' . $attachment['stored_filename'];
        $realBase = realpath(_files_ . self::BASE_STORAGE_PATH);
        $realPath = realpath($path);
        if ($realPath === false || $realBase === false || strpos($realPath, $realBase) !== 0 || !is_file($realPath)) {
            http_response_code(404);
            exit;
        }

        $size = filesize($realPath);
        $start = 0;
        $end = $size - 1;
        if (!empty($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'], $match)) {
            $start = $match[1] === '' ? 0 : (int)$match[1];
            $end = $match[2] === '' ? $end : min((int)$match[2], $end);
            if ($start > $end || $start >= $size) {
                header('Content-Range: bytes */' . $size);
                http_response_code(416);
                exit;
            }
            http_response_code(206);
            header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
        }

        session_write_close();
        header('Content-Type: ' . ($attachment['mime_type'] ?: 'application/octet-stream'));
        header('Content-Disposition: inline; filename="' . basename($attachment['original_filename']) . '"');
        header('Accept-Ranges: bytes');
        header('Content-Length: ' . ($end - $start + 1));
        $handle = fopen($realPath, 'rb');
        fseek($handle, $start);
        $remaining = $end - $start + 1;
        while ($remaining > 0 && !feof($handle)) {
            $chunk = fread($handle, min(1048576, $remaining));
            if ($chunk === false) { break; }
            echo $chunk;
            $remaining -= strlen($chunk);
            flush();
        }
        fclose($handle);
        exit;
    }
}
