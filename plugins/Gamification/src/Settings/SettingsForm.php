<?php

namespace Plugin\Gamification\Settings;

/**
 * Maps the approved Settings page form (field names such as "xp_singular",
 * "modules[polls]", "notifications[position]") to setting keys and back.
 *
 * fromRequest() accepts only the page's own fields (plus Forma's CSRF
 * field): anything else - including tenant_id - is a validation error, not
 * silently ignored. Checkboxes follow HTML semantics: absent = off.
 */
final class SettingsForm
{
    /** form field => setting key */
    public const FIELDS = [
        'enable_gamification' => 'enabled',
        'xp_singular' => 'xp_singular',
        'xp_plural' => 'xp_plural',
        'xp_symbol' => 'xp_symbol',
        'show_on_dashboard' => 'show_on_dashboard',
        'show_popups' => 'show_popups',
        'modules[leaderboards]' => 'module_leaderboards',
        'modules[challenges]' => 'module_challenges',
        'modules[achievements]' => 'module_achievements',
        'modules[streaks]' => 'module_streaks',
        'modules[polls]' => 'module_polls',
        'modules[quizzes]' => 'module_quizzes',
        'modules[notifications]' => 'module_notifications',
        'notifications[position]' => 'notification_position',
        'notifications[celebration]' => 'celebration_level',
        'notifications[xp]' => 'notify_xp',
        'notifications[badge]' => 'notify_badge',
        'notifications[achievement]' => 'notify_achievement',
        'notifications[level_up]' => 'notify_level_up',
        'notifications[new_items]' => 'notify_new_items',
        'notifications[expiry_hours]' => 'notification_expiry_hours',
        'leaderboard[default_period]' => 'leaderboard_default_period',
        'leaderboard[default_scope]' => 'leaderboard_default_scope',
        'leaderboard[anonymize]' => 'leaderboard_anonymize',
        'leaderboard[show_department]' => 'leaderboard_show_department',
        'streak[qualifying_activity]' => 'streak_qualifying_activity',
        'privacy[leaderboard_visibility]' => 'leaderboard_visibility',
    ];

    /** Request fields that are not settings but may accompany the post. */
    private const TRANSPORT_FIELDS = ['authentic_request'];

    /**
     * Parses a posted body into typed setting values (every setting is
     * present: the page always submits the whole form).
     *
     * @return array{values: array<string, bool|string|int>, errors: array<string, string>}
     *         errors are keyed by form field name
     */
    public static function fromRequest(array $body): array
    {
        $flat = self::flatten($body);
        $errors = [];
        foreach (array_keys($flat) as $field) {
            if (!isset(self::FIELDS[$field]) && !in_array($field, self::TRANSPORT_FIELDS, true)) {
                $errors[$field] = 'This field is not part of the settings form.';
            }
        }
        $values = [];
        foreach (self::FIELDS as $field => $key) {
            $raw = $flat[$field] ?? null;
            if (SettingsSchema::type($key) === SettingsSchema::BOOL) {
                $raw = $raw ?? '';
            } elseif ($raw === null) {
                $errors[$field] = 'Is required.';
                continue;
            }
            if (!is_string($raw)) {
                $errors[$field] = 'Has an invalid value.';
                continue;
            }
            try {
                $values[$key] = SettingsSchema::validate($key, SettingsSchema::parse($key, $raw));
            } catch (\InvalidArgumentException $e) {
                $errors[$field] = $e->getMessage();
            }
        }
        return ['values' => $values, 'errors' => $errors];
    }

    /** Form field name for a setting key. */
    public static function fieldFor(string $key): string
    {
        $field = array_search($key, self::FIELDS, true);
        if ($field === false) {
            throw new \InvalidArgumentException('Setting "' . $key . '" is not on the form.');
        }
        return $field;
    }

    /**
     * The form's field state for a set of settings, keyed like the page's
     * inputs (checkbox => bool, other => string) - used for "Reset to
     * defaults" and after a save.
     *
     * @param array<string, bool|string|int> $settings
     */
    public static function state(array $settings): array
    {
        $state = [];
        foreach (self::FIELDS as $field => $key) {
            $value = $settings[$key];
            $state[$field] = is_bool($value) ? $value : (string)$value;
        }
        return $state;
    }

    /**
     * The nested array the approved settings.php view renders.
     *
     * @param array<string, bool|string|int> $s
     */
    public static function viewModel(array $s): array
    {
        return [
            'enable_gamification' => $s['enabled'],
            'terminology' => ['singular' => $s['xp_singular'], 'plural' => $s['xp_plural'], 'symbol' => $s['xp_symbol']],
            'terminology_presets' => SettingsSchema::TERMINOLOGY_PRESETS,
            'show_on_dashboard' => $s['show_on_dashboard'],
            'show_popups' => $s['show_popups'],
            'modules' => [
                'leaderboards' => $s['module_leaderboards'], 'challenges' => $s['module_challenges'], 'achievements' => $s['module_achievements'],
                'streaks' => $s['module_streaks'], 'polls' => $s['module_polls'], 'quizzes' => $s['module_quizzes'], 'notifications' => $s['module_notifications'],
            ],
            'notifications' => [
                'position' => $s['notification_position'], 'celebration' => $s['celebration_level'],
                'xp' => $s['notify_xp'], 'badge' => $s['notify_badge'], 'achievement' => $s['notify_achievement'], 'level_up' => $s['notify_level_up'], 'new_items' => $s['notify_new_items'],
                'expiry_hours' => $s['notification_expiry_hours'],
            ],
            'leaderboard' => [
                'default_period' => $s['leaderboard_default_period'], 'default_scope' => $s['leaderboard_default_scope'],
                'anonymize' => $s['leaderboard_anonymize'], 'show_department' => $s['leaderboard_show_department'],
            ],
            'streak' => ['qualifying_activity' => $s['streak_qualifying_activity']],
            'privacy' => ['leaderboard_visibility' => $s['leaderboard_visibility']],
        ];
    }

    /** "modules" => ["polls" => "on"] becomes "modules[polls]" => "on"; deeper nesting is kept as an array (and rejected). */
    private static function flatten(array $body): array
    {
        $flat = [];
        foreach ($body as $name => $value) {
            $name = (string)$name;
            if (is_array($value)) {
                foreach ($value as $sub => $subValue) {
                    $flat[$name . '[' . $sub . ']'] = $subValue;
                }
            } else {
                $flat[$name] = $value;
            }
        }
        return $flat;
    }
}
