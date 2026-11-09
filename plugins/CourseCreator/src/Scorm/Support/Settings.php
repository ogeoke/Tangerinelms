<?php

namespace Plugin\CourseCreator\Scorm\Support;

final class Settings
{
    public static function get(string $name, $default = null)
    {
        $value = \Tangerine365\lib\Get::sett('coursecreator_scorm_' . $name, $default);

        return $value === null || $value === '' ? $default : $value;
    }

    public static function enabled(): bool
    {
        return self::get('enabled', 'on') === 'on';
    }

    public static function int(string $name, int $default, int $min, int $max): int
    {
        return max($min, min($max, (int)self::get($name, $default)));
    }

    /** "1.2" or "2004" */
    public static function scormVersion(): string
    {
        return self::get('version', '1.2') === '2004' ? '2004' : '1.2';
    }

    /** auto, pages or embed */
    public static function pdfMode(): string
    {
        $mode = strtolower(trim((string)self::get('pdf_mode', 'auto')));

        return in_array($mode, ['auto', 'pages', 'embed'], true) ? $mode : 'auto';
    }

    /** The program to run, as one word or one path: never a command line. */
    public static function program(string $name, string $default): string
    {
        $path = trim((string)self::get($name, $default));

        return $path !== '' && !preg_match('/[\s;|&<>$`"\'*?\x00-\x1f]/', $path) ? $path : $default;
    }

    /** the biggest upload one request can carry, in bytes: the setting, and never more than the server lets through */
    public static function maxUploadBytes(): int
    {
        $limit = self::int('max_upload_mb', 500, 1, 20000) * 1048576;
        $server = min(self::iniBytes(ini_get('upload_max_filesize')), self::iniBytes(ini_get('post_max_size')));

        return $server > 0 ? min($limit, $server) : $limit;
    }

    public static function iniBytes($value): int
    {
        $value = trim((string)$value);
        if ($value === '') {
            return 0;
        }
        $number = (float)$value;
        switch (strtolower(substr($value, -1))) {
            case 'g':
                $number *= 1024;
                // no break
            case 'm':
                $number *= 1024;
                // no break
            case 'k':
                $number *= 1024;
        }

        return (int)$number;
    }
}
