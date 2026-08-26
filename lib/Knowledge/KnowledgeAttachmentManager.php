<?php

/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2023 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace FormaLms\lib\Knowledge;

defined('IN_FORMA') or exit('Direct access is forbidden.');

/**
 * Handles knowledge repository attachments on top of the standard Forma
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

    const BASE_STORAGE_PATH = '/appLms/knowledgerepo';
    const MAX_FILE_SIZE = 52428800; // 50 MB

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
    public function upload(array $file, int $itemId, int $contentId = 0): array
    {
        if ($itemId <= 0 || $this->service->getItem($itemId) === null) {
            return ['ok' => false, 'errors' => ['Knowledge item not found'], 'attachment' => null];
        }

        if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            return ['ok' => false, 'errors' => ['Upload failed or file type not allowed'], 'attachment' => null];
        }
        if (!empty($file['error'])) {
            return ['ok' => false, 'errors' => ['Upload failed or file type not allowed'], 'attachment' => null];
        }
        if ((int)($file['size'] ?? 0) > self::MAX_FILE_SIZE) {
            return ['ok' => false, 'errors' => ['The selected file exceeds the maximum allowed size of 50 MB.'], 'attachment' => null];
        }

        $originalName = basename((string)$file['name']);
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if (!in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            \FormaLms\lib\Forma::addError(\Lang::t('_UPLOAD_INVALID_MIMETYPE', 'standard'));

            return ['ok' => false, 'errors' => ['Upload failed or file type not allowed'], 'attachment' => null];
        }

        // blocks executables / web-app files regardless of extension
        if (\Validator::isExecutableOrWebAppFile($file['tmp_name'])) {
            return ['ok' => false, 'errors' => ['Upload failed or file type not allowed'], 'attachment' => null];
        }

        $directory = self::BASE_STORAGE_PATH . '/' . $itemId;
        $storedName = uniqid('kr_', true) . '_' . preg_replace('/[^A-Za-z0-9._\-]/', '_', $originalName);
        $storedName = mb_substr($storedName, 0, 200);

        require_once _base_ . '/lib/lib.upload.php';

        $result = \FormaLms\lib\FsMethod\UploadStrategyFactory::getStrategy()
            ->upload($file['tmp_name'], $directory . '/' . $storedName, $extension);

        if (isset($result['success']) && $result['success'] === false) {
            return ['ok' => false, 'errors' => ['Upload failed or file type not allowed'], 'attachment' => null];
        }

        $mimeType = '';
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mimeType = (string)finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);
        } elseif (function_exists('mime_content_type')) {
            $mimeType = (string)mime_content_type($file['tmp_name']);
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
            return ['ok' => false, 'errors' => ['The file was stored but could not be registered.'], 'attachment' => null];
        }

        return [
            'ok' => true,
            'errors' => [],
            'attachment' => $this->service->getAttachment($attachmentId),
        ];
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
                    @unlink($realPath);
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
            $remotePath = rtrim((string)\FormaLms\lib\Get::cfg('fsfilepath'), '/') . $directory . '/' . $attachment['stored_filename'];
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
}
