<?php
require_once _base_ . '/lib/lib.upload.php';
require_once __DIR__ . '/UploadStrategy.php';
class ApiUploadStrategy implements UploadStrategy {

    public function upload($srcFile, $dstFile, $file_ext = '', array $options = [])
    {
        $isScorm = $options['isScorm'] ?? false;

        return api_sl_upload($srcFile, $dstFile, $file_ext, $isScorm);
    }
}



