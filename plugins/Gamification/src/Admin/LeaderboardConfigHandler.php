<?php

namespace Plugin\Gamification\Admin;

use Plugin\Gamification\Infrastructure\GuardException;
use Plugin\Gamification\Infrastructure\RequestGuard;
use Plugin\Gamification\Services\SettingsService;
use Plugin\Gamification\Services\SettingsValidationException;

/**
 * The admin Leaderboards page's "Save Configuration" (M7): the same tenant
 * settings as Settings -> Leaderboard (module switch, show department,
 * anonymize, default period, default scope), saved through SettingsService
 * (validated, tenant-scoped, audited). POST + manage permission + CSRF.
 */
final class LeaderboardConfigHandler
{
    /** form field => setting key */
    public const FIELDS = [
        'enabled' => 'module_leaderboards', 'show_department' => 'leaderboard_show_department', 'anonymize' => 'leaderboard_anonymize',
        'period' => 'leaderboard_default_period', 'scope' => 'leaderboard_default_scope',
    ];

    private RequestGuard $guard;
    private SettingsService $settings;

    public function __construct(RequestGuard $guard, SettingsService $settings)
    {
        $this->guard = $guard;
        $this->settings = $settings;
    }

    /** @return array{0: int, 1: array} HTTP status and JSON payload */
    public function handle(): array
    {
        try {
            $input = $this->guard->adminWrite();
            $input->enum('op', ['config']);
            $values = [
                'module_leaderboards' => $input->bool('enabled'),
                'leaderboard_show_department' => $input->bool('show_department'),
                'leaderboard_anonymize' => $input->bool('anonymize'),
                'leaderboard_default_period' => $input->enum('period', ['all-time', 'month', 'week']),
                'leaderboard_default_scope' => $input->enum('scope', ['global', 'department', 'course']),
            ];
            try {
                $saved = $this->settings->save($values, $this->guard->actorId());
            } catch (SettingsValidationException $e) {
                $fields = [];
                foreach ($e->errors() as $key => $message) {
                    $fields[(string)(array_search($key, self::FIELDS, true) ?: $key)] = $message;
                }
                throw new GuardException('Please check the highlighted fields.', GuardException::INVALID, $fields);
            }
            return [200, ['ok' => true, 'message' => 'Leaderboard configuration saved', 'config' => self::config($saved)]];
        } catch (GuardException $e) {
            return [$e->status(), $e->toArray()];
        }
    }

    /** The page's configuration panel from the stored settings. */
    public static function config(array $s): array
    {
        return [
            'enabled' => (bool)$s['module_leaderboards'], 'show_department' => (bool)$s['leaderboard_show_department'], 'anonymize' => (bool)$s['leaderboard_anonymize'],
            'period' => (string)$s['leaderboard_default_period'], 'scope' => (string)$s['leaderboard_default_scope'],
            'periods' => ['all-time' => 'All Time', 'month' => 'This Month', 'week' => 'This Week'],
            'scopes' => ['global' => 'Global', 'department' => 'Department', 'course' => 'Course'],
        ];
    }
}
