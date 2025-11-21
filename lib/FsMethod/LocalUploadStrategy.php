<?php
require_once _base_ . '/lib/lib.upload.php';
require_once __DIR__ . '/UploadStrategy.php';
class LocalUploadStrategy implements UploadStrategy {

    public function upload($srcFile, $dstFile, $file_ext = '', array $options = [])
    {
        $root = $options['root'] ?? false;

        if (!sl_upload($srcFile, $dstFile, $file_ext, $root)) {
            return [
                'success' => false,
                'message' => 'ERR_UPLOAD_FAILED'
            ];
        }

        sl_close_fileoperations();
        $fileUrl = $GLOBALS['where_files_relative'] . $dstFile;
        return [
            'success' => true,
            'message' => 'File uploaded successfully.',
            'data' => [
                'file' => ['url' => $fileUrl]
            ]
        ];
    }
}


