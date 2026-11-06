<?php

namespace Plugin\ManagerTools\Support;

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

    public static function enabled(): bool
    {
        return self::get('managertools_enabled', 'on') === 'on';
    }

    /** a verified score at least this percent of the level a role needs is "one level short" (not a gap) */
    public static function closePercent(): int
    {
        $value = self::get('managertools_close_percent', '75');

        return preg_match('/^\d{1,3}$/', $value) && (int)$value >= 1 && (int)$value <= 99 ? (int)$value : 75;
    }

    /** the number of days of learning time the employee page adds up */
    public static function hoursDays(): int
    {
        $value = self::get('managertools_hours_days', '90');

        return preg_match('/^\d{1,3}$/', $value) && (int)$value >= 7 && (int)$value <= 365 ? (int)$value : 90;
    }
}
