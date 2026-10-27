<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Integration\NotificationFeed;
use Plugin\Gamification\Settings\SettingsSchema;

/** Which LMS learner pages get the reward-notification feed (NotificationFeed). */
final class NotificationFeedTest extends TestCase
{
    private static function settings(array $change = []): array
    {
        return $change + SettingsSchema::defaults();
    }

    public function testEveryOtherLearnerPageGetsTheFeedWhenCelebrationsAreDelivered(): void
    {
        foreach (['', 'lms/elearning/show', 'lms/mycertificate/show', 'elearning/show', '/lms/catalog/show'] as $route) {
            $this->assertTrue(NotificationFeed::wanted($route, true, true, true, self::settings()), $route);
        }
    }

    public function testGamificationPagesKeepTheirOwnContainer(): void
    {
        foreach (['lms/gamification/hub', '/lms/gamification/badges', 'lms/gamification/notifications'] as $route) {
            $this->assertFalse(NotificationFeed::wanted($route, true, true, true, self::settings()), $route);
        }
    }

    public function testNoFeedForGuestsUnauthorisedUsersOrBeforeTheSchemaIsReady(): void
    {
        $this->assertFalse(NotificationFeed::wanted('lms/elearning/show', false, true, true, self::settings()), 'guest');
        $this->assertFalse(NotificationFeed::wanted('lms/elearning/show', true, false, true, self::settings()), 'no view permission');
        $this->assertFalse(NotificationFeed::wanted('lms/elearning/show', true, true, false, self::settings()), 'schema not ready');
        $this->assertFalse(NotificationFeed::wanted('lms/elearning/show', true, true, true, null), 'settings not readable');
    }

    public function testTheTenantsSwitchesTurnTheFeedOff(): void
    {
        foreach (['enabled', 'module_notifications', 'show_popups'] as $switch) {
            $this->assertFalse(NotificationFeed::wanted('lms/elearning/show', true, true, true, self::settings([$switch => false])), $switch);
        }
        $this->assertTrue(NotificationFeed::wanted('lms/elearning/show', true, true, true, self::settings(['notify_xp' => false])), 'per-kind switches decide per row, not per page');
    }
}
