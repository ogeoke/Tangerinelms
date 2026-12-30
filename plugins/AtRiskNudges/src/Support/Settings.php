<?php

namespace Plugin\AtRiskNudges\Support;

use Plugin\KnowledgeAssistant\Core\Support\Settings as AiSettings;

/** The settings of At-risk Nudges. They are stored and edited with the other AI settings (knowledgeassistant_atrisk_*). */
final class Settings
{
    /** name => [type, length, default, sequence] */
    public const DEFINITIONS = [
        'enabled' => ['enum', 3, 'on', 200],
        'ai_wording' => ['enum', 3, 'on', 201],
        'high_days' => ['int', 3, '3', 202],
        'medium_days' => ['int', 3, '7', 203],
        'watch_days' => ['int', 3, '14', 204],
        'repeat_days' => ['int', 3, '7', 205],
        'overdue_limit_days' => ['int', 4, '90', 206],
    ];

    public static function get(string $name): string
    {
        return (string)AiSettings::get('atrisk_' . $name, self::DEFINITIONS[$name][2]);
    }

    public static function int(string $name): int
    {
        return max(0, (int)self::get($name));
    }

    public static function enabled(): bool
    {
        return self::get('enabled') !== 'off';
    }

    /** the master switch of the AI features, and this feature's own */
    public static function aiWording(): bool
    {
        return AiSettings::enabled() && self::get('ai_wording') !== 'off';
    }
}
