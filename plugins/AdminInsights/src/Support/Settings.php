<?php

namespace Plugin\AdminInsights\Support;

final class Settings
{
    public static function get(string $name, $default = null)
    {
        return \Tangerine365\lib\Get::sett('admininsights_' . $name, $default);
    }

    public static function enabled(): bool
    {
        return self::get('enabled', 'on') === 'on';
    }

    public static function int(string $name, int $default, int $min, int $max): int
    {
        return max($min, min($max, (int)self::get($name, $default)));
    }
}
