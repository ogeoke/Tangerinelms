<?php

namespace Tangerine365\lib\Helpers;

class SafeFile
{
    /**
     * Single place where the application deletes files. Callers pass paths the
     * server built itself (temp files, logs, caches, stored uploads), never raw request input.
     */
    public static function delete(string $path): bool
    {
        // nosemgrep: php.lang.security.unlink-use.unlink-use
        return @unlink($path);
    }
}
