<?php

interface UploadStrategy {
    public function upload($srcFile, $dstFile, $file_ext = '', array $options = []);
}



