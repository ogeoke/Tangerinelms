<?php

namespace Plugin\Gamification\Settings;

use Plugin\Gamification\Infrastructure\GuardException;
use Plugin\Gamification\Infrastructure\RequestGuard;
use Plugin\Gamification\Services\SettingsService;
use Plugin\Gamification\Services\SettingsValidationException;
use Plugin\Gamification\Services\TerminologyService;

/**
 * The Settings page's save action, independent of HTTP output:
 *
 *   RequestGuard (POST + signed in + manage + CSRF)
 *     → SettingsForm (only the page's fields; tenant_id etc. rejected)
 *     → SettingsService (validated, tenant-scoped, audited)
 *
 * The tenant comes from the SettingsService's Db scope (trusted runtime),
 * never from the request.
 */
final class SettingsSaveHandler
{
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
            $parsed = SettingsForm::fromRequest($input->raw());
            if ($parsed['errors']) {
                throw new GuardException('Please check the highlighted fields.', GuardException::INVALID, $parsed['errors']);
            }
            try {
                $before = $this->settings->get('streak_qualifying_activity');
                $saved = $this->settings->save($parsed['values'], $this->guard->actorId());
            } catch (SettingsValidationException $e) {
                $fields = [];
                foreach ($e->errors() as $key => $message) {
                    $fields[SettingsSchema::has($key) ? SettingsForm::fieldFor($key) : $key] = $message;
                }
                throw new GuardException('Please check the highlighted fields.', GuardException::INVALID, $fields);
            }
            $terminology = TerminologyService::fromSettings($this->settings);
            $message = 'Your settings have been saved.';
            if ($saved['streak_qualifying_activity'] !== $before) {
                // Streak Tracking S5: the cached streak summaries are rebuilt in the background (event worker).
                $message .= ' Streak values in reports are updating for the new qualifying activity; this finishes in the background.';
            }
            return [200, ['ok' => true, 'message' => $message, 'state' => SettingsForm::state($saved), 'terminology' => $terminology->toArray()]];
        } catch (GuardException $e) {
            return [$e->status(), $e->toArray()];
        }
    }
}
