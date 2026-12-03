<?php

namespace Plugin\Ebooks\Support;

/** The plugin's settings, read with their defaults. A value outside its range falls back to the default. */
final class Settings
{
    /** @var array|null for tests: name => value, used instead of the LMS settings */
    public static $override = null;

    private static function get(string $name, string $default): string
    {
        if (self::$override !== null) {
            return (string)(self::$override[$name] ?? $default);
        }

        return (string)\Tangerine365\lib\Get::sett($name, $default);
    }

    /** the library is on as soon as the plugin is activated; a site can switch it off */
    public static function enabled(): bool
    {
        return self::get('ebooks_enabled', 'on') === 'on';
    }

    /** the biggest file an administrator may upload, in megabytes (1 to 500) */
    public static function maxMb(): int
    {
        $value = self::get('ebooks_max_mb', '100');

        return preg_match('/^\d{1,3}$/', $value) && (int)$value >= 1 && (int)$value <= 500 ? (int)$value : 100;
    }

    /** the space the books of a company may use altogether, in megabytes; 0 means no limit */
    public static function storageMb(): int
    {
        $value = self::get('ebooks_storage_mb', '0');

        return preg_match('/^\d{1,6}$/', $value) ? (int)$value : 0;
    }

    /** whether a learner's name is written faintly over the pages of a book that has the watermark on (a deterrent, not a protection) */
    public static function watermarkAllowed(): bool
    {
        return false;   // the reader's name over the pages was removed: an administrator no longer has the option
    }
}
