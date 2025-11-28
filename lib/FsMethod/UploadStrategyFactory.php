<?php
require_once __DIR__ . '/LocalUploadStrategy.php';
require_once __DIR__ . '/ApiUploadStrategy.php';
class UploadStrategyFactory {

    public static function getStrategy()
    {
        return fsMethod()
            ? new ApiUploadStrategy()
            : new LocalUploadStrategy();
    }
    public static function getDefaultOptions(UploadStrategy $strategy): array {
        if ($strategy instanceof LocalUploadStrategy) return ['root' => false];
        if ($strategy instanceof ApiUploadStrategy)   return ['isScorm' => false];
        return [];
    }
}

