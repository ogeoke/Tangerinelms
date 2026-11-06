<?php

namespace Plugin\TalentMarketplace\Support;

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

    private static function percent(string $name, int $default): int
    {
        $value = self::get($name, (string)$default);

        return preg_match('/^\d{1,3}$/', $value) && (int)$value <= 100 ? (int)$value : $default;
    }

    /** a confirmed match (percent) from which an employee is ready now for a key role */
    public static function readyNow(): int
    {
        return self::percent('talentmarketplace_ready_now', 80);
    }

    /** a confirmed match (percent) from which an employee is ready in about a year (below it: needs development) */
    public static function readySoon(): int
    {
        return min(self::percent('talentmarketplace_ready_soon', 40), self::readyNow());
    }

    public static function enabled(): bool
    {
        return self::get('talentmarketplace_enabled', 'off') === 'on';
    }

    public static function aiWording(): bool
    {
        return self::get('talentmarketplace_ai_wording', 'on') === 'on';
    }

    /** the level (0 to 1) a self-declared skill needs to meet a requirement */
    public static function selfThreshold(): float
    {
        return self::percent('talentmarketplace_self_threshold', 60) / 100;
    }

    /** the credit (0 to 1) of a self-declared skill that meets a requirement */
    public static function selfWeight(): float
    {
        return self::percent('talentmarketplace_weight_self', 50) / 100;
    }

    /** the credit (0 to 1) an unknown requirement gets in the "could reach" figure */
    public static function unknownWeight(): float
    {
        return self::percent('talentmarketplace_weight_unknown', 50) / 100;
    }

    public static function explainPerHour(): int
    {
        $value = self::get('talentmarketplace_explain_per_hour', '20');

        return preg_match('/^\d{1,3}$/', $value) && (int)$value > 0 ? (int)$value : 20;
    }

    public static function explainDays(): int
    {
        $value = self::get('talentmarketplace_explain_days', '60');

        return preg_match('/^\d{1,3}$/', $value) ? (int)$value : 60;
    }
}
