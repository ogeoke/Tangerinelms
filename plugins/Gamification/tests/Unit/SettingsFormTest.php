<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Settings\SettingsForm;
use Plugin\Gamification\Settings\SettingsSchema;

final class SettingsFormTest extends TestCase
{
    /** A body as the page's form posts it: checked boxes as "on", unchecked absent. */
    private function body(array $overrides = []): array
    {
        $body = [
            'enable_gamification' => 'on', 'xp_singular' => 'Point', 'xp_plural' => 'Points', 'xp_symbol' => 'pt',
            'show_on_dashboard' => 'on',
            'modules' => ['leaderboards' => 'on', 'challenges' => 'on', 'achievements' => 'on', 'polls' => 'on', 'quizzes' => 'on', 'notifications' => 'on'],
            'notifications' => ['position' => 'bottom-left', 'celebration' => 'subtle', 'xp' => 'on', 'badge' => 'on', 'level_up' => 'on', 'expiry_hours' => '72'],
            'leaderboard' => ['default_period' => 'week'],
            'streak' => ['qualifying_activity' => 'login'],
            'privacy' => ['leaderboard_visibility' => 'admins'],
            'authentic_request' => 'token',
        ];
        return array_replace_recursive($body, $overrides);
    }

    public function testTheWholeFormMapsToTypedSettings(): void
    {
        $parsed = SettingsForm::fromRequest($this->body());
        $this->assertSame([], $parsed['errors']);
        $v = $parsed['values'];
        $this->assertCount(27, $v);
        $this->assertSame(72, $v['notification_expiry_hours'], 'a number field is typed');
        $this->assertTrue($v['enabled']);
        $this->assertSame('Points', $v['xp_plural']);
        $this->assertFalse($v['show_popups'], 'unchecked box = off');
        $this->assertFalse($v['badge_sharing'], 'badge sharing stays off unless ticked');
        $this->assertFalse($v['open_badges'], 'Open Badges stay off unless ticked');
        $this->assertFalse($v['module_streaks']);
        $this->assertFalse($v['notify_achievement']);
        $this->assertFalse($v['leaderboard_anonymize']);
        $this->assertSame('bottom-left', $v['notification_position']);
        $this->assertSame('admins', $v['leaderboard_visibility']);
    }

    public function testUnknownFieldsAndTenantIdAreRejected(): void
    {
        $parsed = SettingsForm::fromRequest($this->body(['tenant_id' => '202', 'modules' => ['teams' => 'on'], 'is_admin' => '1']));
        $this->assertArrayHasKey('tenant_id', $parsed['errors']);
        $this->assertArrayHasKey('modules[teams]', $parsed['errors']);
        $this->assertArrayHasKey('is_admin', $parsed['errors']);
    }

    public function testInvalidAndMissingValuesAreReportedPerField(): void
    {
        $body = $this->body(['xp_plural' => str_repeat('x', 41), 'notifications' => ['position' => 'center'], 'enable_gamification' => 'maybe']);
        unset($body['streak']);
        $errors = SettingsForm::fromRequest($body)['errors'];
        $this->assertArrayHasKey('xp_plural', $errors);
        $this->assertArrayHasKey('notifications[position]', $errors);
        $this->assertArrayHasKey('enable_gamification', $errors);
        $this->assertArrayHasKey('streak[qualifying_activity]', $errors);
        foreach (['0', '721', '1.5', 'x', ''] as $bad) {
            $this->assertArrayHasKey('notifications[expiry_hours]', SettingsForm::fromRequest($this->body(['notifications' => ['expiry_hours' => $bad]]))['errors'], 'expiry ' . $bad);
        }
        $nested = SettingsForm::fromRequest($this->body(['xp_singular' => ['a' => 'b']]))['errors'];
        $this->assertArrayHasKey('xp_singular[a]', $nested, 'arrays where text is expected are rejected');
    }

    public function testStateAndViewModelMirrorThePage(): void
    {
        $defaults = SettingsSchema::defaults();
        $state = SettingsForm::state($defaults);
        $this->assertSame(true, $state['enable_gamification']);
        $this->assertSame('XP', $state['xp_plural']);
        $this->assertSame('all-time', $state['leaderboard[default_period]']);
        $this->assertCount(27, $state);
        $this->assertSame('48', $state['notifications[expiry_hours]']);
        $view = SettingsForm::viewModel($defaults);
        $this->assertSame(['singular' => 'XP', 'plural' => 'XP', 'symbol' => ''], $view['terminology']);
        $this->assertSame('top-right', $view['notifications']['position']);
        $this->assertTrue($view['modules']['polls']);
        $this->assertSame(SettingsSchema::TERMINOLOGY_PRESETS, $view['terminology_presets']);
    }
}
