<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Repositories\NotificationRepository;
use Plugin\Gamification\Rewards\IdempotencyKey;
use Plugin\Gamification\Rewards\RewardRequest;
use Plugin\Gamification\Services\NotificationService;
use Plugin\Gamification\Services\RewardEngine;
use Plugin\Gamification\Services\SettingsService;
use Plugin\Gamification\Services\TerminologyService;

/**
 * Notifications (plan §14): queued celebrations are delivered to their own
 * learner, in their own tenant, at most once (also across concurrent
 * requests), as the tenant's settings allow; old backlog expires unseen.
 */
abstract class NotificationIntegrationTestCase extends CatalogIntegrationTestCase
{
    private function service(?int $tenant): NotificationService
    {
        return new NotificationService(self::db($tenant), null, new TerminologyService('Point', 'Points'));
    }

    private function enqueue(?int $tenant, int $user, string $kind, array $payload): int
    {
        return (new NotificationRepository(self::db($tenant)))->enqueue($user, $kind, $payload, null);
    }

    private function settings(?int $tenant, array $values): void
    {
        (new SettingsService(self::db($tenant)))->save($values, self::ADMIN);
    }

    /** [shown, dismissed] flags of a row. */
    private function state(int $id): array
    {
        $r = self::db(null)->selectAcrossTenants('SELECT shown_at, dismissed_at FROM {notifications} WHERE id = :id', ['id' => $id])[0];
        return [$r['shown_at'] !== null, $r['dismissed_at'] !== null];
    }

    private static function types(array $toasts): array
    {
        return array_column($toasts, 'type');
    }

    public function testRewardsBecomeToastsOnceForTheirOwnLearner(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        (new RewardEngine(self::db($t)))->award(RewardRequest::automaticAward($u, 250, IdempotencyKey::forEvent('course.completed', $u, 'rule', 'n:1', 1)));
        $this->enqueue($t, $u, 'badge', ['badge_id' => 1, 'name' => 'First <b>Steps</b>', 'icon' => 'footprints', 'xp' => 50]);
        $this->enqueue($t, $u, 'achievement', ['achievement_id' => 1, 'name' => 'Explorer', 'icon' => 'bad icon"><script>', 'xp' => 0]);
        $this->enqueue($t, $u, 'level_up', ['level_number' => 4, 'name' => 'Expert']);
        $this->assertSame([], $this->service($t)->deliver(self::learner($t, 2)), 'another learner gets nothing');
        $toasts = $this->service($t)->deliver($u);
        $xp = array_values(array_filter($toasts, static fn($x) => $x['type'] === 'xp'));
        $this->assertCount(1, $xp);
        $this->assertSame(['+250 Points', 'You earned 250 Points.'], [$xp[0]['title'], $xp[0]['message']], 'tenant terminology');
        $byType = array_column($toasts, null, 'type');
        $this->assertSame(['Badge Unlocked', 'First <b>Steps</b> (+50 Points)', 'footprints'], [$byType['badge']['title'], $byType['badge']['message'], $byType['badge']['icon']], 'text is escaped by the toast renderer, not here');
        $this->assertSame(['Achievement Unlocked', 'Explorer', ''], [$byType['achievement']['title'], $byType['achievement']['message'], $byType['achievement']['icon']], 'an invalid icon name is dropped');
        $this->assertSame(['Level Up!', 'You reached Level 4 — Expert.'], [$byType['level']['title'], $byType['level']['message']]);
        $this->assertSame([], $this->service($t)->deliver($u), 'each row is delivered once');
        $this->assertSame(0, $this->rows('notifications', 'tenant_id = :t AND shown_at IS NULL', ['t' => $t]));
        $this->assertSame(0, $this->rows('notifications', 'tenant_id = :t AND dismissed_at IS NOT NULL', ['t' => $t]), 'displayed rows are not marked dismissed');
    }

    public function testTenantIsolationAcrossAandBandEnterprise(): void
    {
        $user = 1005; // a learner id with rows in A, B and Enterprise (corrupt or not, never mixed)
        $ids = [];
        foreach ([self::A, self::B, null] as $tenant) {
            $ids[$tenant ?? 0] = $this->enqueue($tenant, $user, 'badge', ['name' => 'Badge ' . ($tenant ?? 'E')]);
        }
        $this->assertSame([$ids[self::A]], array_column($this->service(self::A)->deliver($user), 'id'));
        $this->assertSame([false, false], $this->state($ids[self::B]), 'A never claims B\'s row');
        $this->assertSame([false, false], $this->state($ids[0]), 'nor Enterprise\'s');
        $this->assertSame(['Badge E'], array_column($this->service(null)->deliver($user), 'message'));
        $this->assertSame([$ids[self::B]], array_column($this->service(self::B)->deliver($user), 'id'));
        $this->assertSame(0, $this->rows('notifications', 'tenant_id = 0'), 'Enterprise is NULL, never 0');
    }

    public function testSettingsDecideWhatIsShown(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        // Module off: nothing is claimed; the rows wait.
        $this->settings($t, ['module_notifications' => false]);
        $waiting = $this->enqueue($t, $u, 'xp', ['amount' => 5]);
        $this->assertSame([], $this->service($t)->deliver($u));
        $this->assertSame([false, false], $this->state($waiting));
        // Back on, with XP toasts off and Achievements off: those rows are claimed as not displayed.
        $this->settings($t, ['module_notifications' => true, 'notify_xp' => false, 'module_achievements' => false]);
        $achievement = $this->enqueue($t, $u, 'achievement', ['name' => 'A']);
        $badge = $this->enqueue($t, $u, 'badge', ['name' => 'B']);
        $unknown = $this->enqueue($t, $u, 'unknown_kind', []);
        $this->assertSame(['badge'], self::types($this->service($t)->deliver($u)));
        $this->assertSame([true, true], $this->state($waiting), 'XP off: suppressed');
        $this->assertSame([true, true], $this->state($achievement), 'Achievements off: suppressed');
        $this->assertSame([true, true], $this->state($unknown));
        $this->assertSame([true, false], $this->state($badge));
        // Each per-kind switch.
        foreach (['notify_badge' => 'badge', 'notify_level_up' => 'level_up', 'notify_achievement' => 'achievement'] as $key => $kind) {
            $this->settings($t, ['notify_xp' => true, 'module_achievements' => true, 'notify_badge' => true, 'notify_level_up' => true, 'notify_achievement' => true, $key => false]);
            $off = $this->enqueue($t, $u, $kind, ['name' => 'x', 'level_number' => 2]);
            $this->enqueue($t, $u, 'xp', ['amount' => 1]);
            $this->assertSame(['xp'], self::types($this->service($t)->deliver($u)), $key);
            $this->assertSame([true, true], $this->state($off), $key);
        }
        // Celebration level "none": nothing is displayed.
        $this->settings($t, ['notify_achievement' => true, 'celebration_level' => 'none']);
        $none = $this->enqueue($t, $u, 'badge', ['name' => 'B']);
        $this->assertSame([], $this->service($t)->deliver($u));
        $this->assertSame([true, true], $this->state($none));
        // Gamification switched off for the tenant: nothing is claimed.
        $this->settings($t, ['celebration_level' => 'standard', 'enabled' => false]);
        $off = $this->enqueue($t, $u, 'badge', ['name' => 'B']);
        $this->assertSame([], $this->service($t)->deliver($u));
        $this->assertSame([false, false], $this->state($off));
    }

    public function testBacklogExpiresAndBatchesAreBounded(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $old = $this->enqueue($t, $u, 'badge', ['name' => 'Old']);
        $recent = $this->enqueue($t, $u, 'badge', ['name' => 'Recent']);
        // Created 49 and 47 hours ago on the database clock.
        $now = new \DateTimeImmutable('now');
        $clock = new \Plugin\Gamification\Repositories\DatabaseClock(self::db($t));
        foreach ([$old => 49, $recent => 47] as $id => $hours) {
            self::db($t)->update('notifications', ['created_at' => \Plugin\Gamification\Infrastructure\SqlValue::dateTime($clock->toDatabase($now->modify("-$hours hours")))], 'id = :id', ['id' => $id]);
        }
        $this->assertSame([$recent], array_column($this->service($t)->deliver($u, $now), 'id'));
        $this->assertSame([true, true], $this->state($old), 'expired unseen');
        for ($i = 0; $i < 20; $i++) {
            $this->enqueue($t, $u, 'xp', ['amount' => $i + 1]);
        }
        $sizes = [];
        while ($batch = $this->service($t)->deliver($u)) {
            $sizes[] = count($batch);
        }
        $this->assertSame([NotificationService::BATCH, NotificationService::BATCH, 20 - 2 * NotificationService::BATCH], $sizes);
    }

    public function testARowIsClaimedOnceEvenWhenTwoRequestsReadIt(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $id = $this->enqueue($t, $u, 'badge', ['name' => 'B']);
        $repo = new NotificationRepository(self::db($t));
        // Both requests read the row as pending, then both try to claim it (at different times).
        $this->assertSame([$id], array_map('intval', array_column($repo->pending($u, 8), 'id')));
        $this->assertSame([$id], array_map('intval', array_column($repo->pending($u, 8), 'id')));
        $this->assertTrue($repo->claim($u, $id, new \DateTimeImmutable('2026-10-19 10:00:00'), false));
        $this->assertFalse($repo->claim($u, $id, new \DateTimeImmutable('2026-10-19 10:00:05'), false), 'the second claim loses');
        $this->assertFalse((new NotificationRepository(self::db($t)))->claim(self::learner($t, 2), $this->enqueue($t, $u, 'xp', ['amount' => 1]), new \DateTimeImmutable('2026-10-19 10:00:09'), false), 'never another learner\'s row');
    }

    public function testExpiryIsTheTenantsSettingAndShowPopupsGatesDelivery(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $this->settings($t, ['notification_expiry_hours' => 2]);
        $now = new \DateTimeImmutable('now');
        $clock = new \Plugin\Gamification\Repositories\DatabaseClock(self::db($t));
        $ids = [];
        foreach ([3, 1] as $hours) {
            $ids[$hours] = $this->enqueue($t, $u, 'badge', ['name' => $hours . 'h']);
            self::db($t)->update('notifications', ['created_at' => \Plugin\Gamification\Infrastructure\SqlValue::dateTime($clock->toDatabase($now->modify("-$hours hours")))], 'id = :id', ['id' => $ids[$hours]]);
        }
        // Another tenant's setting never applies here: B keeps the 48-hour default for its own 3-hour-old row.
        $other = $this->enqueue(self::B, 2009, 'badge', ['name' => 'B 3h']);
        self::db(self::B)->update('notifications', ['created_at' => \Plugin\Gamification\Infrastructure\SqlValue::dateTime($clock->toDatabase($now->modify('-3 hours')))], 'id = :id', ['id' => $other]);
        // "Show achievement popups" off: nothing is claimed, nothing expires.
        $this->settings($t, ['show_popups' => false]);
        $this->assertSame([], $this->service($t)->deliver($u, $now));
        $this->assertSame([[false, false], [false, false]], [$this->state($ids[3]), $this->state($ids[1])]);
        $this->settings($t, ['show_popups' => true]);
        $this->assertSame(['1h'], array_column($this->service($t)->deliver($u, $now), 'message'), '2-hour expiry: the 3-hour-old row is dropped');
        $this->assertSame([true, true], $this->state($ids[3]));
        $this->assertSame(['B 3h'], array_column($this->service(self::B)->deliver(2009, $now), 'message'), 'B: default 48 hours');
        // The setting is validated: 1 .. 720 hours.
        foreach ([0, 721] as $bad) {
            try {
                $this->settings($t, ['notification_expiry_hours' => $bad]);
                $this->fail('accepted ' . $bad);
            } catch (\Plugin\Gamification\Services\SettingsValidationException $e) {
                $this->assertArrayHasKey('notification_expiry_hours', $e->errors());
            }
        }
        $this->assertSame(48, \Plugin\Gamification\Settings\SettingsSchema::defaults()['notification_expiry_hours']);
    }

    public function testALockConflictDeliversNothingAndLosesNothing(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        [$old, $new] = $this->oldAndNew($t, $u);
        if (self::$connection->kind === 'mssql') {
            // SQL Server waits for a lock without limit by default (a SET LOCK_TIMEOUT in a prepared statement does not persist):
            // another session holds the rows for 2 s while a delivery runs; it waits, then delivers once and loses nothing.
            $results = $this->runConcurrently($t, [['type' => 'notify_hold', 'user' => $u, 'hold_ms' => 2000], ['type' => 'notify_deliver', 'user' => $u, 'delay_ms' => 500]]);
            $this->assertTrue($results[0]['ok'] && $results[1]['ok'], json_encode($results));
            $this->assertSame([$new], $results[1]['ids']);
        } else {
            // Another session holds the learner's rows locked (as a concurrent claim would); this one waits at most 1 second.
            $holder = new \Plugin\Gamification\Tests\Support\Tangerine365DriverDatabase(\Plugin\Gamification\Tests\Support\TestConnection::attach(self::$connection->kind, self::$connection->name));
            $holder->connection()->driver->start_transaction(); // the driver's own transaction, as Db uses
            $this->assertNull($holder->exec('UPDATE ' . \Plugin\Gamification\Infrastructure\Db::table('notifications') . ' SET kind = kind WHERE user_id = ' . $u));
            $this->assertNull(self::$raw->exec('SET SESSION innodb_lock_wait_timeout = 1'));
            try {
                $this->assertSame([], $this->service($t)->deliver($u), 'no error, no toast');
            } finally {
                $holder->connection()->driver->rollback();
                $holder->connection()->drop();
                self::$raw->exec('SET SESSION innodb_lock_wait_timeout = 50');
            }
            $this->assertSame([[false, false], [false, false]], [$this->state($old), $this->state($new)], 'nothing claimed or lost');
            // Once the lock is gone: the old row expires unseen, the new one is delivered once.
            $this->assertSame([$new], array_column($this->service($t)->deliver($u), 'id'));
        }
        $this->assertSame([true, true], $this->state($old), 'the old row expired unseen');
        $this->assertSame([true, false], $this->state($new));
        $this->assertSame([], $this->service($t)->deliver($u));
    }

    /** A 49-hour-old and a new undelivered badge row of the learner. */
    private function oldAndNew(int $t, int $u): array
    {
        $old = $this->enqueue($t, $u, 'badge', ['name' => 'Old']);
        $new = $this->enqueue($t, $u, 'badge', ['name' => 'New']);
        $clock = new \Plugin\Gamification\Repositories\DatabaseClock(self::db($t));
        self::db($t)->update('notifications', ['created_at' => \Plugin\Gamification\Infrastructure\SqlValue::dateTime($clock->toDatabase(new \DateTimeImmutable('-49 hours')))], 'id = :id', ['id' => $old]);
        return [$old, $new];
    }

    public function testConcurrentDeliveriesShowEachRowOnce(): void
    {
        $t = self::A;
        $u = 1009;
        $ids = [];
        for ($i = 0; $i < 6; $i++) {
            $ids[] = $this->enqueue($t, $u, 'badge', ['name' => 'B' . $i]);
        }
        $results = $this->runConcurrently($t, array_fill(0, 4, ['type' => 'notify_deliver', 'user' => $u]));
        $delivered = [];
        foreach ($results as $r) {
            $this->assertTrue($r['ok'], json_encode($r));
            $delivered = array_merge($delivered, $r['ids']);
        }
        sort($delivered);
        $this->assertSame($ids, $delivered, 'every row delivered exactly once across 4 concurrent requests');
    }
}
