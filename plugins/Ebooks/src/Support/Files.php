<?php

namespace Plugin\Ebooks\Support;

/**
 * Where the files of the books are kept and how they are given out. A book is kept under a random name, in a folder of its company inside the files
 * folder of the LMS, with a server rule that refuses direct requests; the plugin gives a file out only after it has checked who asks (the controllers).
 */
final class Files
{
    /** @var string|null for tests: the folder to use instead of the files folder of the LMS */
    public static $base = null;

    /** @var callable|null for tests: fn(string $from, string $to): bool, instead of move_uploaded_file */
    public static $mover = null;

    public static function dir(): string
    {
        $root = self::$base ?? ((defined('_files_lms_') ? _files_lms_ : sys_get_temp_dir()) . '/ebooks');

        return rtrim($root, '/\\') . '/' . TenantScope::id();
    }

    /** a key is the random name a file is kept under: letters and digits, one dot and an extension */
    public static function validKey(string $key): bool
    {
        return (bool)preg_match('/^[a-f0-9]{32}\.[a-z0-9]{2,5}$/', $key);
    }

    public static function newKey(string $extension): string
    {
        return bin2hex(random_bytes(16)) . '.' . strtolower(preg_replace('/[^a-z0-9]/i', '', $extension));
    }

    public static function path(string $key): string
    {
        return self::dir() . '/' . $key;
    }

    public static function ensureDir(): void
    {
        $dir = self::dir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        foreach (['/.htaccess' => "Require all denied\n<IfModule !mod_authz_core.c>\nOrder deny,allow\nDeny from all\n</IfModule>\n", '/index.html' => ''] as $name => $content) {
            if (!is_file($dir . $name)) {
                @file_put_contents($dir . $name, $content);
            }
        }
    }

    /** moves an uploaded file (or a test file) into the books folder under $key; true when it is there */
    public static function store(string $from, string $key): bool
    {
        self::ensureDir();
        $to = self::path($key);
        $moved = self::$mover !== null ? (bool)(self::$mover)($from, $to) : @move_uploaded_file($from, $to);

        return $moved && is_file($to);
    }

    public static function put(string $key, string $content): bool
    {
        self::ensureDir();

        return @file_put_contents(self::path($key), $content) !== false;
    }

    public static function delete(?string $key): void
    {
        if ($key !== null && self::validKey($key) && is_file(self::path($key))) {
            @unlink(self::path($key));
        }
    }

    /**
     * Sends a file to the browser, with support for a range of bytes (the PDF reader asks for pieces). $download true makes the browser save it.
     * Ends the request.
     */
    public static function send(string $path, string $mime, string $name, bool $download): void
    {
        if (!is_file($path)) {
            http_response_code(404);
            exit(Text::t('Not found.'));
        }
        $size = filesize($path);
        $start = 0;
        $end = $size - 1;
        $status = 200;
        if (isset($_SERVER['HTTP_RANGE']) && preg_match('/^bytes=(\d*)-(\d*)$/', trim((string)$_SERVER['HTTP_RANGE']), $m) && ($m[1] !== '' || $m[2] !== '')) {
            if ($m[1] === '') {
                $start = max(0, $size - (int)$m[2]);
            } else {
                $start = (int)$m[1];
                $end = $m[2] !== '' ? min((int)$m[2], $size - 1) : $end;
            }
            if ($start > $end || $start >= $size) {
                http_response_code(416);
                header('Content-Range: bytes */' . $size);
                exit;
            }
            $status = 206;
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        http_response_code($status);
        header('Content-Type: ' . $mime);
        header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="' . rawurlencode($name) . '"; filename*=UTF-8\'\'' . rawurlencode($name));
        header('Accept-Ranges: bytes');
        header('Content-Length: ' . ($end - $start + 1));
        if ($status === 206) {
            header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
        }
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=0, no-store');
        $in = fopen($path, 'rb');
        fseek($in, $start);
        $left = $end - $start + 1;
        while ($left > 0 && !feof($in)) {
            $chunk = fread($in, min(8192, $left));
            if ($chunk === false || $chunk === '') {
                break;
            }
            echo $chunk;
            $left -= strlen($chunk);
        }
        fclose($in);
        exit;
    }
}
