<?php

namespace Plugin\Gamification\Settings;

/**
 * The one authoritative definition of every Gamification setting: storage
 * key, type, default and validation. Everything else (repository seeding,
 * the Settings form, legacy migration, the terminology service and the
 * db/*.sql Enterprise seed) derives from or must agree with this list;
 * SettingsSchemaTest checks the SQL seed against it.
 *
 * Values are stored as strings in learning_gamification_settings:
 * booleans as "on" / "off" (the convention of the Enable_Gamification core
 * setting and of the M1 seed), enums and text as-is.
 */
final class SettingsSchema
{
    public const BOOL = 'bool';
    public const ENUM = 'enum';
    public const TEXT = 'text';
    public const INT = 'int';

    /** Internal marker: the one-time copy from core_setting has run for this tenant. */
    public const LEGACY_MIGRATED = '_legacy_migrated';

    /**
     * key => [type, default, constraints]
     *   bool: default bool
     *   enum: default string, 'options' => [...]
     *   text: default string, 'min' / 'max' length (characters and UTF-16 units)
     *   int:  default int, 'min' / 'max'
     */
    private const DEFINITIONS = [
        // General & terminology
        'enabled' => [self::BOOL, true],
        'xp_singular' => [self::TEXT, 'XP', ['min' => 1, 'max' => 40]],
        'xp_plural' => [self::TEXT, 'XP', ['min' => 1, 'max' => 40]],
        'xp_symbol' => [self::TEXT, '', ['min' => 0, 'max' => 10]],
        // Learner experience
        'show_on_dashboard' => [self::BOOL, true],
        'show_popups' => [self::BOOL, true],
        // Learners may share earned badges on a public page (share-badge.php) and social media. Off: the page shows a
        // learner's name, so a tenant turns it on explicitly.
        'badge_sharing' => [self::BOOL, false],
        // Learners may download an earned badge as an Open Badges 3.0 credential (signed, verifiable, portable to other
        // platforms and wallets). Off: a credential carries the learner's (hashed) e-mail and leaves the platform.
        'open_badges' => [self::BOOL, false],
        // Modules
        'module_leaderboards' => [self::BOOL, true],
        'module_challenges' => [self::BOOL, true],
        'module_achievements' => [self::BOOL, true],
        'module_streaks' => [self::BOOL, true],
        'module_polls' => [self::BOOL, true],
        'module_quizzes' => [self::BOOL, true],
        'module_notifications' => [self::BOOL, true],
        // Notifications
        'notification_position' => [self::ENUM, 'top-right', ['options' => ['top-right', 'top-left', 'bottom-right', 'bottom-left']]],
        'celebration_level' => [self::ENUM, 'standard', ['options' => ['none', 'subtle', 'standard']]],
        'notify_xp' => [self::BOOL, true],
        'notify_badge' => [self::BOOL, true],
        'notify_achievement' => [self::BOOL, true],
        'notify_level_up' => [self::BOOL, true],
        // A popup, once per learner and item, when a new challenge, poll, quiz or achievement opens (AvailabilityAnnouncer).
        'notify_new_items' => [self::BOOL, true],
        // Undelivered celebrations older than this are dropped unseen (NotificationService), 1 hour .. 30 days.
        'notification_expiry_hours' => [self::INT, 48, ['min' => 1, 'max' => 720]],
        // Leaderboard, streak, privacy
        'leaderboard_default_period' => [self::ENUM, 'all-time', ['options' => ['all-time', 'month', 'week']]],
        'leaderboard_default_scope' => [self::ENUM, 'global', ['options' => ['global', 'department', 'course']]],
        'leaderboard_anonymize' => [self::BOOL, false],
        'leaderboard_show_department' => [self::BOOL, true],
        'streak_qualifying_activity' => [self::ENUM, 'course_progress', ['options' => ['login', 'course_progress', 'quiz_attempt', 'any']]],
        'leaderboard_visibility' => [self::ENUM, 'everyone', ['options' => ['everyone', 'admins', 'own_row']]],
    ];

    /**
     * The six settings the plugin registered in core_setting before M3
     * (Plugin::install() via addSetting), mapped to their keys here. Their
     * defaults were identical to the defaults above.
     */
    public const LEGACY_CORE_KEYS = [
        'Enable_Gamification' => 'enabled',
        'gamification_xp_singular' => 'xp_singular',
        'gamification_xp_plural' => 'xp_plural',
        'gamification_xp_symbol' => 'xp_symbol',
        'gamification_notification_position' => 'notification_position',
        'gamification_celebration_level' => 'celebration_level',
    ];

    /** Terminology presets offered on the Settings page (UI shortcuts, not settings). */
    public const TERMINOLOGY_PRESETS = [
        ['label' => 'XP', 'singular' => 'XP', 'plural' => 'XP', 'symbol' => ''],
        ['label' => 'Points', 'singular' => 'Point', 'plural' => 'Points', 'symbol' => 'pt'],
        ['label' => 'Coins', 'singular' => 'Coin', 'plural' => 'Coins', 'symbol' => ''],
        ['label' => 'Credits', 'singular' => 'Credit', 'plural' => 'Credits', 'symbol' => ''],
        ['label' => 'Stars', 'singular' => 'Star', 'plural' => 'Stars', 'symbol' => ''],
    ];

    /** @return string[] every public setting key */
    public static function keys(): array
    {
        return array_keys(self::DEFINITIONS);
    }

    public static function has(string $key): bool
    {
        return isset(self::DEFINITIONS[$key]);
    }

    /** Internal bookkeeping keys stored alongside the settings (never shown or posted). */
    public static function isInternal(string $key): bool
    {
        return $key === self::LEGACY_MIGRATED || $key === \Plugin\Gamification\Install\SchemaInstaller::MARKER
            || $key === \Plugin\Gamification\Repositories\StreakSummaryStateRepository::KEY
            || $key === \Plugin\Gamification\Repositories\DefaultsMarkerRepository::KEY;
    }

    public static function type(string $key): string
    {
        return self::definition($key)[0];
    }

    public static function options(string $key): array
    {
        return self::definition($key)[2]['options'] ?? [];
    }

    public static function maxLength(string $key): ?int
    {
        return self::definition($key)[2]['max'] ?? null;
    }

    /** @return array<string, bool|string|int> typed defaults for every key */
    public static function defaults(): array
    {
        return array_map(static fn(array $d) => $d[1], self::DEFINITIONS);
    }

    /** @return array<string, string> defaults in their stored (string) form */
    public static function storedDefaults(): array
    {
        $out = [];
        foreach (self::DEFINITIONS as $key => $d) {
            $out[$key] = self::toStored($key, $d[1]);
        }
        return $out;
    }

    /**
     * Validates a typed value for $key and returns it normalised (text is
     * trimmed). Throws \InvalidArgumentException with a user-facing message.
     *
     * @param mixed $value
     * @return bool|string|int
     */
    public static function validate(string $key, $value)
    {
        [$type, , $rules] = self::definition($key) + [2 => []];
        switch ($type) {
            case self::BOOL:
                if (!is_bool($value)) {
                    throw new \InvalidArgumentException('Must be on or off.');
                }
                return $value;
            case self::ENUM:
                if (!is_string($value) || !in_array($value, $rules['options'], true)) {
                    throw new \InvalidArgumentException('Is not a valid choice.');
                }
                return $value;
            case self::INT:
                if (!is_int($value) || (isset($rules['min']) && $value < $rules['min']) || (isset($rules['max']) && $value > $rules['max'])) {
                    throw new \InvalidArgumentException('Must be a whole number between ' . ($rules['min'] ?? '…') . ' and ' . ($rules['max'] ?? '…') . '.');
                }
                return $value;
            case self::TEXT:
                if (!is_string($value)) {
                    throw new \InvalidArgumentException('Must be text.');
                }
                $value = trim($value);
                if (!mb_check_encoding($value, 'UTF-8') || preg_match('/[\x00-\x1F\x7F]/u', $value)) {
                    throw new \InvalidArgumentException('Contains characters that are not allowed.');
                }
                $length = max(mb_strlen($value, 'UTF-8'), intdiv(strlen(mb_convert_encoding($value, 'UTF-16LE', 'UTF-8')), 2));
                if ($length < ($rules['min'] ?? 0)) {
                    throw new \InvalidArgumentException('Is required.');
                }
                if ($length > $rules['max']) {
                    throw new \InvalidArgumentException('Must be at most ' . $rules['max'] . ' characters.');
                }
                return $value;
        }
        throw new \LogicException('Unknown setting type.');
    }

    /** Typed value → stored string (the value must already be valid). */
    public static function toStored(string $key, $value): string
    {
        switch (self::type($key)) {
            case self::BOOL:
                return $value ? 'on' : 'off';
            case self::INT:
                return (string)(int)$value;
            default:
                return (string)$value;
        }
    }

    /**
     * Stored string → typed value. A stored value that no longer validates
     * (hand-edited row, older format) falls back to the default rather than
     * reaching the UI.
     *
     * @return bool|string|int
     */
    public static function fromStored(string $key, ?string $stored)
    {
        if ($stored === null) {
            return self::DEFINITIONS[$key][1];
        }
        try {
            return self::validate($key, self::parse($key, $stored));
        } catch (\InvalidArgumentException $e) {
            return self::DEFINITIONS[$key][1];
        }
    }

    /**
     * Parses a raw string (stored value, legacy core_setting value or form
     * input) into the key's type; unparseable input throws.
     *
     * @return bool|string|int
     */
    public static function parse(string $key, string $raw)
    {
        switch (self::type($key)) {
            case self::BOOL:
                $normalised = strtolower(trim($raw));
                if (in_array($normalised, ['on', '1', 'true', 'yes'], true)) {
                    return true;
                }
                if (in_array($normalised, ['off', '0', 'false', 'no', ''], true)) {
                    return false;
                }
                throw new \InvalidArgumentException('Must be on or off.');
            case self::INT:
                if (!preg_match('/^-?(0|[1-9][0-9]{0,9})$/', trim($raw))) {
                    throw new \InvalidArgumentException('Must be a whole number.');
                }
                return (int)trim($raw);
            default:
                return $raw;
        }
    }

    private static function definition(string $key): array
    {
        if (!isset(self::DEFINITIONS[$key])) {
            throw new \InvalidArgumentException('Unknown Gamification setting "' . $key . '".');
        }
        return self::DEFINITIONS[$key];
    }
}
