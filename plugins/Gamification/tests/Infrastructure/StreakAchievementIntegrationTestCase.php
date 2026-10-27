<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Catalog\CatalogException;
use Plugin\Gamification\Events\Actor;
use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Integration\OutboxProcessor;
use Plugin\Gamification\Repositories\AchievementSourceRepository;
use Plugin\Gamification\Repositories\OutboxRepository;
use Plugin\Gamification\Repositories\StreakSummaryStateRepository;
use Plugin\Gamification\Services\AchievementCatalogService;
use Plugin\Gamification\Services\AchievementEvaluator;
use Plugin\Gamification\Services\AchievementService;
use Plugin\Gamification\Services\EventSubscribers;
use Plugin\Gamification\Services\RuleEngine;
use Plugin\Gamification\Services\SettingsService;
use Plugin\Gamification\Services\StreakRebuildService;
use Plugin\Gamification\Services\StreakService;
use Plugin\Gamification\Services\StreakSummaryStatus;

/**
 * Streak Tracking S6: learning-streak achievements on a real server, through
 * the established achievement engine (AchievementEvaluator ->
 * AchievementService: one unlock per learner and achievement, XP / badge /
 * notification exactly once):
 *
 *   - the source: the LONGEST qualifying run from the day records under the
 *     mode stored now - not the current streak, not the cached summary;
 *   - live evaluation from delivered events (threshold today, several events
 *     a day, late / out-of-order / duplicate / retried deliveries,
 *     concurrent workers);
 *   - permanence: an expired streak, a mode change or the module switched
 *     off never takes an unlock back; an admin-revoked unlock is never
 *     re-earned;
 *   - the reconciliation after a rebuild (StreakSummaryStatus::reconcile):
 *     only from current summaries, bounded, resumable, idempotent, stopped
 *     by a newer mode change, never after a failed or interrupted rebuild;
 *   - module off / on, achievements created later, tenant isolation.
 */
abstract class StreakAchievementIntegrationTestCase extends M7IntegrationTestCase
{
    private static int $enterpriseLearner = 40;
    private static int $occurrence = 1;

    protected function setUp(): void
    {
        parent::setUp();
        SettingsService::flushCache();
    }

    private static function enterpriseLearner(): int
    {
        if (self::$enterpriseLearner > 99) {
            throw new \LogicException('Out of Enterprise fixture learners.');
        }
        return self::$enterpriseLearner++;
    }

    private static function now(string $local = '2026-10-15 12:00:00'): \DateTimeImmutable
    {
        return new \DateTimeImmutable($local, new \DateTimeZone(date_default_timezone_get()));
    }

    /** A learning-streak achievement of $days (+ XP / badge). */
    private function streakAchievement(?int $tenant, int $days, array $extra = []): int
    {
        return (new AchievementCatalogService(self::db($tenant)))->create($extra + [
            'name' => $days . '-day streak ' . self::$occurrence++, 'description' => 'Keep learning.', 'icon' => 'flame', 'type' => 'learning_streak', 'target' => (string)$days,
            'xp_reward' => '0', 'badge' => '', 'active' => '1',
        ], self::ADMIN);
    }

    private function settings(?int $tenant, array $values): void
    {
        (new SettingsService(self::db($tenant)))->save($values, self::ADMIN);
        SettingsService::flushCache();
    }

    /** Recorded days (as live recording does, without delivering events: no achievement evaluation). */
    private function days(?int $tenant, int $user, array $days, string $event = 'lo.completed'): void
    {
        $streaks = new StreakService(self::db($tenant));
        foreach ($days as $day) {
            $streaks->recordDay($user, $day, $event, $streaks->mask());
        }
    }

    /** One event through the trusted pipeline (outbox -> RuleEngine -> StreakTracker -> ... -> AchievementEvaluator). */
    private function deliver(?int $tenant, string $name, int $user, string $atUtc, ?Actor $actor = null, string $occurrence = ''): ?array
    {
        $fields = ['lo.completed' => ['lo_id' => 9, 'course_id' => 5], 'user.login' => [], 'poll.completed' => ['poll_id' => 6, 'poll_type' => 'single_choice']][$name];
        $occurrence = $occurrence !== '' ? $occurrence : ($name === 'user.login' ? 'login:' : ($name === 'poll.completed' ? 'response:' : 'occ:')) . self::$occurrence++;
        $event = NormalizedEvent::create($name, $user, new \DateTimeImmutable($atUtc, new \DateTimeZone('UTC')), $fields, $occurrence)->withActor($actor ?? Actor::user($user));
        $id = (new OutboxRepository(self::db($tenant)))->enqueue($event, 'test.event', new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        return $id === null ? null : self::processor()->processIds([$id]);
    }

    private static function processor(): OutboxProcessor
    {
        return new OutboxProcessor(self::db(null)->withScope(TenantScope::forTenant(null)), static fn(Db $s): RuleEngine => new RuleEngine($s, null, new \DateTimeZone('UTC')), static function (): void {
        }, null, [], null, [EventSubscribers::class, 'for']);
    }

    private function row(?int $tenant, int $achievement, int $user): ?array
    {
        return self::db($tenant)->selectOne('SELECT current_progress, unlocked_at, ledger_id, revoked_at FROM {user_achievements} WHERE {tenant} AND achievement_id = :a AND user_id = :u', ['a' => $achievement, 'u' => $user]);
    }

    private function unlocked(?int $tenant, int $achievement, int $user): bool
    {
        return ($this->row($tenant, $achievement, $user)['unlocked_at'] ?? null) !== null;
    }

    /** [unlock rows, XP ledger rows, achievement notifications, badge grants] of the learner for the achievement. */
    private function effects(?int $tenant, int $achievement, int $user, ?int $badge = null): array
    {
        $db = self::db($tenant);
        return [
            (int)$db->scalar('SELECT COUNT(*) AS n FROM {user_achievements} WHERE {tenant} AND achievement_id = :a AND user_id = :u AND unlocked_at IS NOT NULL', ['a' => $achievement, 'u' => $user]),
            (int)$db->scalar('SELECT COUNT(*) AS n FROM {xp_ledger} WHERE {tenant} AND user_id = :u AND source_ref = :r', ['u' => $user, 'r' => 'achievement:' . $achievement]),
            (int)$db->scalar('SELECT COUNT(*) AS n FROM {notifications} WHERE {tenant} AND user_id = :u AND kind = :k AND payload_json LIKE :p', ['u' => $user, 'k' => 'achievement', 'p' => '%"achievement_id":' . $achievement . ',%']),
            $badge === null ? 0 : (int)$db->scalar('SELECT COUNT(*) AS n FROM {user_badges} WHERE {tenant} AND user_id = :u AND badge_id = :b', ['u' => $user, 'b' => $badge]),
        ];
    }

    private function summaries(?int $tenant): StreakSummaryStatus
    {
        return new StreakSummaryStatus(self::db($tenant));
    }

    /** The rebuild after a mode change, to completion (no reconciliation). */
    private function rebuilt(?int $tenant): void
    {
        $this->assertSame('current', $this->summaries($tenant)->advance(100000)['state']);
    }

    private function marker(?int $tenant): ?array
    {
        return StreakSummaryStateRepository::decode((new StreakSummaryStateRepository(self::db($tenant)))->raw());
    }

    // ------------------------------------------------------------------ configuration and source

    /** Thresholds are positive whole numbers (the catalog's existing validation); 3, 7, 14 and 30 days are accepted. */
    public function testThresholdsArePositiveWholeNumbers(): void
    {
        $t = self::freshTenant();
        foreach ([3, 7, 14, 30] as $days) {
            $id = $this->streakAchievement($t, $days);
            $this->assertSame($days, (new AchievementCatalogService(self::db($t)))->find($id)['target']);
        }
        foreach (['0', '-3', '2.5', 'abc', '', '1000001'] as $bad) {
            $e = $this->refused(fn() => $this->streakAchievement($t, 1, ['target' => $bad]));
            $this->assertArrayHasKey('target', $e->fields(), "target '$bad'");
        }
    }

    /**
     * The source is the LONGEST run under the current mode from the day
     * records: not the current streak, not the cache; Polls never count;
     * days after today are ignored; nothing while the module is off.
     */
    public function testTheSourceIsTheLongestQualifyingRunFromTheDayRecords(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $this->days($t, $u, ['2026-09-01', '2026-09-02', '2026-09-03', '2026-09-04', '2026-09-05']); // an old, expired 5-day run
        $this->days($t, $u, ['2026-10-14', '2026-10-15']);                                        // the current run: 2
        $this->days($t, $u, ['2026-10-01', '2026-10-02', '2026-10-03', '2026-10-04', '2026-10-05', '2026-10-06'], 'user.login'); // 6 sign-ins
        $source = static fn(?\DateTimeImmutable $now = null): ?int => (new AchievementSourceRepository(self::db($t), $now))->count($u, ['type' => 'learning_streak', 'scope_ref' => null, 'config' => []]);
        $this->assertSame(5, $source(self::now()), 'course progress: the longest run, not the current 2');
        self::db($t)->execute('UPDATE {user_state} SET longest_streak = 99, current_streak = 99 WHERE {tenant} AND user_id = :u', ['u' => $u]);
        $this->assertSame(5, $source(self::now()), 'a corrupted cache is never the source');
        $this->settings($t, ['streak_qualifying_activity' => 'login']);
        $this->assertSame(6, $source(self::now()), 'the mode stored now - immediately, before any rebuild');
        $this->settings($t, ['streak_qualifying_activity' => 'any']);
        $this->assertSame(6, $source(self::now()));
        $this->settings($t, ['streak_qualifying_activity' => 'course_progress']);
        foreach (['2026-10-16', '2026-10-17', '2026-10-18', '2026-10-19'] as $future) {
            self::sql('INSERT INTO learning_gamification_streak_log (tenant_id, user_id, activity_date, qualifying_event, categories, created_at) VALUES ('
                . $t . ', ' . $u . ", '$future', 'lo.completed', 1, '2026-10-01 00:00:00')");
        }
        $this->assertSame(5, $source(self::now('2026-10-15 12:00:00')), 'days after today do not count (counted, the run would be 6)');
        $this->assertSame(5, $source(self::now('2026-10-17 12:00:00')), 'up to today only: the current run is 4, below the old 5');
        $this->assertSame(6, $source(self::now('2026-10-19 12:00:00')), 'once those days have come: 6');
        // A Poll never records a day (StreakTracker): many answered polls change nothing.
        foreach (['2026-10-07', '2026-10-08', '2026-10-09', '2026-10-10', '2026-10-11', '2026-10-12', '2026-10-13'] as $day) {
            $this->deliver($t, 'poll.completed', $u, $day . ' 09:00:00');
        }
        $this->assertSame(5, $source(self::now()), 'Polls never count');
        // A long-running worker cached the settings, then another process saved a new mode: the stored one decides.
        (new SettingsService(self::db($t)))->all();
        self::db($t)->execute('UPDATE {settings} SET setting_value = :v WHERE {tenant} AND setting_key = :k', ['v' => 'login', 'k' => 'streak_qualifying_activity']);
        $this->assertSame(6, $source(self::now()), 'never the request-cached mode');
        self::db($t)->execute('UPDATE {settings} SET setting_value = :v WHERE {tenant} AND setting_key = :k', ['v' => 'course_progress', 'k' => 'streak_qualifying_activity']);
        SettingsService::flushCache();
        $this->settings($t, ['module_streaks' => false]);
        $this->assertNull($source(self::now()), 'module off: not evaluated');
        (new SettingsService(self::db($t)))->all();
        self::db($t)->execute('UPDATE {settings} SET setting_value = :v WHERE {tenant} AND setting_key = :k', ['v' => '1', 'k' => 'module_streaks']);
        $this->assertSame(5, $source(self::now()), 'the module switch as stored now, not as cached');
    }

    // ------------------------------------------------------------------ live evaluation

    /**
     * A delivered event that completes the threshold unlocks it once, at the
     * event's time, with its XP, badge and notification; more events the
     * same day, duplicates and retries change nothing.
     */
    public function testALiveEventReachingTheThresholdUnlocksOnceWithItsRewards(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $badge = $this->newBadge($t, 'On fire');
        $three = $this->streakAchievement($t, 3, ['xp_reward' => '30', 'badge' => (string)$badge]);
        $seven = $this->streakAchievement($t, 7, ['xp_reward' => '70']);
        $this->deliver($t, 'lo.completed', $u, '2026-10-12 09:00:00');
        $this->deliver($t, 'lo.completed', $u, '2026-10-13 09:00:00');
        $this->assertSame([2, null], [(int)$this->row($t, $three, $u)['current_progress'], $this->row($t, $three, $u)['unlocked_at']], 'progress 2 of 3');
        $this->deliver($t, 'lo.completed', $u, '2026-10-14 08:15:00', null, 'occ:day3');
        $local = (new \DateTimeImmutable('2026-10-14 08:15:00', new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
        $this->assertSame($local, substr((string)$this->row($t, $three, $u)['unlocked_at'], 0, 19), 'unlocked at the event time');
        $this->assertSame([1, 1, 1, 1], $this->effects($t, $three, $u, $badge), 'one unlock, one XP entry, one notification, one badge');
        $this->assertSame(3, (int)$this->row($t, $seven, $u)['current_progress']);
        // More qualifying events the same day, the same event again (outbox dedupe), a re-run of the evaluator.
        $this->deliver($t, 'lo.completed', $u, '2026-10-14 10:00:00');
        $this->deliver($t, 'user.login', $u, '2026-10-14 11:00:00');
        $this->assertNull($this->deliver($t, 'lo.completed', $u, '2026-10-14 08:15:00', null, 'occ:day3'), 'a redelivered identity is not queued again');
        for ($i = 0; $i < 3; $i++) {
            $this->assertSame([], (new AchievementEvaluator(self::db($t)))->evaluate($u, new \DateTimeImmutable('2026-10-14 12:00:00', new \DateTimeZone('UTC'))));
        }
        $this->assertSame([1, 1, 1, 1], $this->effects($t, $three, $u, $badge), 'still exactly once');
        $this->assertSame(30 + 0, (int)self::db($t)->scalar('SELECT xp_total FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $u]) - $this->ruleXp($t, $u), 'the achievement XP once; no daily streak XP');
        $this->assertSame(3, (int)$this->row($t, $seven, $u)['current_progress'], 'several events a day are one day');
    }

    /** XP paid by rules for the learner (the achievement XP is checked apart). */
    private function ruleXp(?int $tenant, int $user): int
    {
        return (int)self::db($tenant)->scalar('SELECT COALESCE(SUM(applied_amount), 0) AS n FROM {xp_ledger} WHERE {tenant} AND user_id = :u AND (source_ref IS NULL OR source_ref NOT LIKE :p)', ['u' => $user, 'p' => 'achievement:%']);
    }

    /** A late, out-of-order delivery that joins two runs unlocks; the earned time is that event's time. */
    public function testLateAndOutOfOrderEventsJoinHistoricalRuns(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $five = $this->streakAchievement($t, 5);
        foreach (['2026-10-01', '2026-10-02', '2026-10-04', '2026-10-05'] as $day) {
            $this->deliver($t, 'lo.completed', $u, $day . ' 09:00:00');
        }
        $this->assertFalse($this->unlocked($t, $five, $u), '2 + 2 with a gap');
        $this->assertSame(2, (int)$this->row($t, $five, $u)['current_progress']);
        $this->deliver($t, 'lo.completed', $u, '2026-10-03 18:00:00'); // delivered last, happened in between
        $this->assertTrue($this->unlocked($t, $five, $u), 'the late day joins the runs: 5');
        $local = (new \DateTimeImmutable('2026-10-03 18:00:00', new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
        $this->assertSame($local, substr((string)$this->row($t, $five, $u)['unlocked_at'], 0, 19));
        $this->assertSame([1, 0, 1, 0], $this->effects($t, $five, $u));
    }

    /** An administrator's or the system's event, and Polls, never make a learner qualify. */
    public function testAdministratorSystemAndPollEventsCannotFabricateAStreak(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $admin = self::learner($t, 9);
        $three = $this->streakAchievement($t, 3);
        foreach (['2026-10-10', '2026-10-11', '2026-10-12'] as $i => $day) {
            $this->deliver($t, 'lo.completed', $u, $day . ' 09:00:00', [Actor::user($admin), Actor::system(), Actor::unknown()][$i]);
            $this->deliver($t, 'poll.completed', $u, $day . ' 10:00:00');
        }
        $this->assertSame(0, $this->rows('streak_log', "tenant_id = $t AND user_id = $u"), 'no day recorded');
        $this->assertFalse($this->unlocked($t, $three, $u));
        $this->assertSame([0, 0, 0, 0], $this->effects($t, $three, $u));
    }

    /**
     * Permanent: the current streak expiring, a mode change that shortens
     * the longest run and the module switched off keep the unlock; an
     * admin-revoked unlock is history and is never re-earned.
     */
    public function testUnlocksArePermanentAndRevokedOnesAreNeverReEarned(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $v = self::learner($t, 2);
        $three = $this->streakAchievement($t, 3, ['xp_reward' => '15']);
        foreach ([$u, $v] as $learner) {
            foreach (['2026-09-20', '2026-09-21', '2026-09-22'] as $day) {
                $this->deliver($t, 'lo.completed', $learner, $day . ' 09:00:00');
            }
        }
        $this->assertTrue($this->unlocked($t, $three, $u));
        // Weeks later: the current streak is long expired; any event re-evaluates.
        $this->deliver($t, 'user.login', $u, '2026-10-14 08:00:00');
        $this->assertTrue($this->unlocked($t, $three, $u), 'an expired current streak takes nothing back');
        // Under "login only" the learner has a 1-day longest run: still unlocked (unlocks are history).
        $this->settings($t, ['streak_qualifying_activity' => 'login']);
        $this->rebuilt($t);
        $this->summaries($t)->reconcile(1000, 0, self::now());
        $this->deliver($t, 'user.login', $u, '2026-10-15 08:00:00');
        $this->assertTrue($this->unlocked($t, $three, $u), 'a mode change never revokes');
        $this->settings($t, ['module_streaks' => false]);
        $this->deliver($t, 'user.login', $u, '2026-10-16 08:00:00');
        $this->assertTrue($this->unlocked($t, $three, $u), 'module off never revokes');
        $this->assertSame([1, 1, 1, 0], $this->effects($t, $three, $u));
        // An admin revokes v's unlock: no evaluation, reconciliation or new run earns it again.
        $this->settings($t, ['module_streaks' => true, 'streak_qualifying_activity' => 'course_progress']);
        $this->rebuilt($t);
        (new AchievementService(self::db($t)))->revokeManual($v, $three, self::ADMIN, 'Shared account');
        foreach (['2026-10-10', '2026-10-11', '2026-10-12', '2026-10-13'] as $day) {
            $this->deliver($t, 'lo.completed', $v, $day . ' 09:00:00');
        }
        $this->summaries($t)->requestReconcile();
        $this->summaries($t)->reconcile(1000, 0, self::now());
        $row = $this->row($t, $three, $v);
        $this->assertNotNull($row['revoked_at'], 'still revoked');
        $this->assertSame([1, 1, 1, 0], $this->effects($t, $three, $v), 'the original unlock and its XP only (rewards are kept on revoke)');
    }

    // ------------------------------------------------------------------ reconciliation

    /**
     * A mode change: learners who qualify under the new mode without any new
     * event are unlocked by the reconciliation - only once the rebuild has
     * completed; a live event in between is decided under the new mode from
     * the day records (never from the stale cache).
     */
    public function testAModeChangeIsReconciledOnlyAfterTheRebuildCompletes(): void
    {
        $t = self::freshTenant();
        $silent = self::learner($t, 1);
        $active = self::learner($t, 2);
        $four = $this->streakAchievement($t, 4, ['xp_reward' => '40']);
        $this->summaries($t)->reconcile(1000, 0, self::now()); // the creation's reconciliation: nobody qualifies yet
        foreach ([$silent, $active] as $learner) {
            $this->days($t, $learner, ['2026-10-05', '2026-10-06', '2026-10-07', '2026-10-08'], 'user.login');
        }
        $this->summaries($t)->requestReconcile();
        $this->summaries($t)->reconcile(1000, 0, self::now());
        $this->assertFalse($this->unlocked($t, $four, $silent), 'course progress: sign-ins do not count');

        $this->settings($t, ['streak_qualifying_activity' => 'login']);
        $this->assertSame('waiting', $this->summaries($t)->reconcile(1000, 0, self::now())['state'], 'summaries rebuilding: never reconciled from them');
        $this->assertFalse($this->unlocked($t, $four, $silent));
        $this->deliver($t, 'user.login', $active, '2026-10-09 08:00:00'); // live, during the pending rebuild
        $this->assertTrue($this->unlocked($t, $four, $active), 'a live event is decided from the day records under the new mode');

        $this->rebuilt($t);
        $this->assertTrue($this->marker($t)['reconcile'] !== null && empty($this->marker($t)['reconciled']), 'the completed rebuild requested a reconciliation');
        $result = $this->summaries($t)->reconcile(1000, 0, self::now());
        $this->assertSame(['done', 1], [$result['state'], $result['unlocked']]);
        $this->assertTrue($this->unlocked($t, $four, $silent), 'reconciled without any new event');
        $this->assertSame(substr(self::now()->format('Y-m-d H:i:s'), 0, 19), substr((string)$this->row($t, $four, $silent)['unlocked_at'], 0, 19), 'earned at the reconciliation time');
        foreach ([$silent, $active] as $learner) {
            $this->assertSame([1, 1, 1, 0], $this->effects($t, $four, $learner));
        }
        $this->assertSame(['none', 0], [$this->summaries($t)->reconcile(1000, 0, self::now())['state'], $this->summaries($t)->reconcile(1000, 0, self::now())['learners']], 'idempotent: nothing more to do');
    }

    /** Bounded and resumable (a keyset cursor), idempotent, and it refreshes out-of-date progress. */
    public function testReconciliationIsBoundedResumableAndIdempotent(): void
    {
        $t = self::freshTenant();
        $three = $this->streakAchievement($t, 3, ['xp_reward' => '5']);
        $nine = $this->streakAchievement($t, 9);
        $learners = array_map(static fn(int $i): int => self::learner($t, $i), range(1, 9));
        foreach ($learners as $i => $u) {
            $this->days($t, $u, array_map(static fn(int $d): string => sprintf('2026-10-%02d', $d), range(1, $i + 1))); // runs 1..9
        }
        $runs = [];
        $total = 0;
        do {
            $r = $this->summaries($t)->reconcile(3, 0, self::now());
            $runs[] = $r;
            $total += $r['learners'];
            if ($r['state'] === 'reconciling') {
                $this->assertSame(3, $r['learners'], 'bounded');
                $this->assertGreaterThan(0, $this->marker($t)['reconcile']['cursor'], 'resumes from its cursor');
            }
        } while ($r['state'] === 'reconciling' && count($runs) < 20);
        $this->assertSame('done', end($runs)['state']);
        $this->assertSame(7, $total, 'each learner whose run reaches a target, once (below every target and no progress row yet: not a candidate)');
        foreach ($learners as $i => $u) {
            $this->assertSame($i + 1 >= 3, $this->unlocked($t, $three, $u), 'learner with ' . ($i + 1) . ' days');
            $this->assertSame([$i + 1 >= 3 ? 1 : 0, $i + 1 >= 3 ? 1 : 0, $i + 1 >= 3 ? 1 : 0, 0], $this->effects($t, $three, $u));
        }
        $this->assertTrue($this->unlocked($t, $nine, $learners[8]));
        $this->assertSame(8, (int)$this->row($t, $nine, $learners[7])['current_progress'], 'progress recorded on the way');
        $this->assertSame(['none', 0], [($again = $this->summaries($t)->reconcile(1000, 0, self::now()))['state'], $again['learners']]);
        $this->summaries($t)->requestReconcile();
        $rerun = $this->summaries($t)->reconcile(1000, 0, self::now());
        $this->assertSame(['done', 0, 0], [$rerun['state'], $rerun['learners'], $rerun['unlocked']], 'a rerun finds nobody: no double effects');
    }

    /** A failed, interrupted or superseded rebuild never leads to a reconciliation from its partial results. */
    public function testFailedAndInterruptedRebuildsAreNeverReconciled(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $v = self::learner($t, 2);
        $three = $this->streakAchievement($t, 3);
        $this->summaries($t)->reconcile(1000, 0, self::now());
        foreach ([$u, $v] as $learner) {
            $this->days($t, $learner, ['2026-10-05', '2026-10-06', '2026-10-07'], 'user.login');
        }
        $this->settings($t, ['streak_qualifying_activity' => 'login']);
        $fault = static function (string $stage, ?int $user) use ($v): void {
            if ($user === $v) {
                throw new \RuntimeException('injected failure');
            }
        };
        $faulty = new StreakSummaryStatus(self::db($t), null, new StreakRebuildService(self::db($t), $fault));
        $this->assertSame('rebuilding', $faulty->advance(1000)['state'], 'a failed learner: not current');
        $this->assertSame('waiting', $this->summaries($t)->reconcile(1000, 0, self::now())['state']);
        $this->assertFalse($this->unlocked($t, $three, $u), 'nothing from incomplete results');
        // Interrupted: one learner of a bounded run, then a newer mode change supersedes it.
        $this->settings($t, ['streak_qualifying_activity' => 'any']);
        $this->summaries($t)->advance(1);
        $this->assertSame('waiting', $this->summaries($t)->reconcile(1000, 0, self::now())['state'], 'interrupted: still rebuilding');
        $this->rebuilt($t);
        $this->assertSame(2, $this->summaries($t)->reconcile(1000, 0, self::now())['unlocked'], 'completed: both reconciled');
    }

    /** A qualifying-mode change during a reconciliation stops it; the next one starts over under the new mode. */
    public function testAModeChangeDuringReconciliationSupersedesIt(): void
    {
        $t = self::freshTenant();
        $two = $this->streakAchievement($t, 2);
        $learners = array_map(static fn(int $i): int => self::learner($t, $i), range(1, 6));
        foreach ($learners as $u) {
            $this->days($t, $u, ['2026-10-05', '2026-10-06']);           // course progress: 2
        }
        $this->summaries($t)->reconcile(2, 0, self::now());                 // 2 of 6 learners
        $this->assertSame(2, array_sum(array_map(fn($u) => (int)$this->unlocked($t, $two, $u), $learners)));
        $this->settings($t, ['streak_qualifying_activity' => 'login']);  // sign-ins only: nobody qualifies
        $this->assertSame('waiting', $this->summaries($t)->reconcile(1000, 0, self::now())['state']);
        $this->assertSame('rebuilding', $this->marker($t)['state']);
        $this->assertArrayNotHasKey('reconcile', $this->marker($t), 'the mode change replaced the marker: the running reconciliation is gone');
        $this->rebuilt($t);
        $this->summaries($t)->reconcile(1000, 0, self::now());
        $this->assertSame(2, array_sum(array_map(fn($u) => (int)$this->unlocked($t, $two, $u), $learners)), 'under login nobody else qualifies; the 2 unlocks stay (permanent)');
    }

    /** Missing and corrupted markers mean "wait"; a corrupted cache only picks candidates - the day records decide. */
    public function testStaleMissingAndCorruptMarkersAndCachesAreNeverTrusted(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $five = $this->streakAchievement($t, 5);
        $this->days($t, $u, ['2026-10-05', '2026-10-06']);
        $raw = (new StreakSummaryStateRepository(self::db($t)))->raw();
        self::db($t)->execute('DELETE FROM {settings} WHERE {tenant} AND setting_key = :k', ['k' => StreakSummaryStateRepository::KEY]);
        $this->assertSame('waiting', $this->summaries($t)->reconcile(1000, 0, self::now())['state'], 'no marker (pre-S5): wait');
        self::db($t)->insert('settings', ['setting_key' => SqlValue::string(StreakSummaryStateRepository::KEY, 64), 'setting_value' => SqlValue::string('{"mode":', 1000)]);
        $this->assertSame('waiting', $this->summaries($t)->reconcile(1000, 0, self::now())['state'], 'corrupt marker: wait');
        self::db($t)->execute('UPDATE {settings} SET setting_value = :v WHERE {tenant} AND setting_key = :k', ['v' => StreakSummaryStateRepository::encode(StreakSummaryStatus::marker('login', 'current')), 'k' => StreakSummaryStateRepository::KEY]);
        $this->assertSame('waiting', $this->summaries($t)->reconcile(1000, 0, self::now())['state'], 'a current marker of another mode: wait');
        self::db($t)->execute('UPDATE {settings} SET setting_value = :v WHERE {tenant} AND setting_key = :k', ['v' => $raw, 'k' => StreakSummaryStateRepository::KEY]);
        self::db($t)->execute('UPDATE {user_state} SET longest_streak = 50 WHERE {tenant} AND user_id = :u', ['u' => $u]);
        $this->summaries($t)->requestReconcile();
        $r = $this->summaries($t)->reconcile(1000, 0, self::now());
        $this->assertSame([1, 0], [$r['learners'], $r['unlocked']], 'the corrupted cache made it a candidate; the day records (2 days) said no');
        $this->assertFalse($this->unlocked($t, $five, $u));
        $this->assertSame(2, (int)$this->row($t, $five, $u)['current_progress']);
    }

    // ------------------------------------------------------------------ module, catalog changes

    /** Module off: days recorded, nothing unlocked or progressed; switched back on: reconciled exactly once. */
    public function testModuleDisabledThenReEnabled(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $earned = self::learner($t, 2);
        $three = $this->streakAchievement($t, 3, ['xp_reward' => '9']);
        foreach (['2026-10-01', '2026-10-02', '2026-10-03'] as $day) {
            $this->deliver($t, 'lo.completed', $earned, $day . ' 09:00:00');
        }
        $this->settings($t, ['module_streaks' => false]);
        foreach (['2026-10-10', '2026-10-11', '2026-10-12'] as $day) {
            $this->deliver($t, 'lo.completed', $u, $day . ' 09:00:00');
        }
        $this->assertSame(3, $this->rows('streak_log', "tenant_id = $t AND user_id = $u"), 'activity still recorded');
        $this->assertNull($this->row($t, $three, $u), 'no unlock, no progress while off');
        $this->assertSame('module_off', $this->summaries($t)->reconcile(1000, 0, self::now())['state']);
        $this->assertTrue($this->unlocked($t, $three, $earned), 'earned before: kept');
        $this->settings($t, ['module_streaks' => true]);
        $this->assertArrayHasKey('reconcile', $this->marker($t), 're-enabling requested a reconciliation');
        $this->assertSame(1, $this->summaries($t)->reconcile(1000, 0, self::now())['unlocked']);
        $this->assertSame([1, 1, 1, 0], $this->effects($t, $three, $u));
        $this->assertSame([1, 1, 1, 0], $this->effects($t, $three, $earned), 'no duplicate for the learner who had it');
        $this->settings($t, ['module_streaks' => false]);
        $this->settings($t, ['module_streaks' => true]);
        $this->summaries($t)->reconcile(1000, 0, self::now());
        $this->assertSame([1, 1, 1, 0], $this->effects($t, $three, $u), 'toggling again changes nothing');
    }

    /** An achievement created (or enabled) after learners already have the run is reconciled; a disabled one never unlocks. */
    public function testAchievementsCreatedOrEnabledLaterAreReconciled(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $this->days($t, $u, ['2026-10-01', '2026-10-02', '2026-10-03', '2026-10-04', '2026-10-05', '2026-10-06', '2026-10-07']);
        $this->summaries($t)->reconcile(1000, 0, self::now());
        $seven = $this->streakAchievement($t, 7, ['xp_reward' => '7']);
        $disabled = $this->streakAchievement($t, 2, ['active' => '0']);
        $this->assertArrayHasKey('reconcile', $this->marker($t), 'created: a reconciliation is requested (no evaluation in the request)');
        $this->assertFalse($this->unlocked($t, $seven, $u));
        $this->summaries($t)->reconcile(1000, 0, self::now());
        $this->assertSame([1, 1, 1, 0], $this->effects($t, $seven, $u));
        $this->assertNull($this->row($t, $disabled, $u), 'a disabled achievement never unlocks');
        (new AchievementCatalogService(self::db($t)))->setActive($disabled, true, self::ADMIN);
        $this->summaries($t)->reconcile(1000, 0, self::now());
        $this->assertTrue($this->unlocked($t, $disabled, $u), 'enabled: reconciled');
    }

    // ------------------------------------------------------------------ concurrency, isolation

    /** Concurrent deliveries of the threshold day, retries and reconciliations unlock once, pay once, notify once. */
    public function testConcurrentLiveEventsAndReconciliationsUnlockOnce(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $badge = $this->newBadge($t, 'Racer');
        $three = $this->streakAchievement($t, 3, ['xp_reward' => '33', 'badge' => (string)$badge]);
        $this->summaries($t)->reconcile(1000, 0, self::now());
        $this->days($t, $u, ['2026-10-12', '2026-10-13']);
        $ops = [];
        foreach (range(1, 4) as $i) {
            $ops[] = ['type' => 'streak_event', 'event' => 'lo.completed', 'user' => $u, 'at' => '2026-10-14 09:00:0' . $i, 'fields' => ['lo_id' => 9, 'course_id' => 5], 'occurrence' => 'race:' . $i, 'actor_kind' => 'user', 'actor_id' => $u];
        }
        $ops[] = ['type' => 'streak_event', 'event' => 'user.login', 'user' => $u, 'at' => '2026-10-14 09:00:05', 'fields' => [], 'occurrence' => 'login:race', 'actor_kind' => 'user', 'actor_id' => $u];
        // The reconcilers race too (a request first, so they have work).
        $this->summaries($t)->requestReconcile();
        $this->days($t, $u, ['2026-10-14']); // recorded already, as if one of the events was delivered: the reconcilers see the run
        foreach (range(1, 3) as $i) {
            $ops[] = ['type' => 'streak_reconcile', 'max' => 100, 'now' => '2026-10-14 10:00:00'];
        }
        $results = $this->runConcurrently($t, $ops);
        $this->assertSame([], array_values(array_filter(array_map(fn($r) => $r['ok'] ? null : $r['error'], $results))), 'no worker failed');
        $this->assertSame([1, 1, 1, 1], $this->effects($t, $three, $u, $badge), 'one unlock, one XP entry, one notification, one badge');
        $this->assertSame(33, (int)self::db($t)->scalar('SELECT xp_total FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $u]) - $this->ruleXp($t, $u));
    }

    /** Cloud A -> B, Cloud -> Enterprise, Enterprise -> Cloud: no cross-tenant source, candidate, unlock or worker scope. */
    public function testTenantIsolationInEveryDirection(): void
    {
        foreach ([[self::freshTenant(), self::freshTenant(), 'A->B'], [self::freshTenant(), null, 'Cloud->Enterprise'], [null, self::freshTenant(), 'Enterprise->Cloud']] as [$scope, $other, $label]) {
            $mine = $scope === null ? self::enterpriseLearner() : self::learner($scope, 1);
            $theirs = $other === null ? self::enterpriseLearner() : self::learner($other, 1);
            $myAch = $this->streakAchievement($scope, 2, ['xp_reward' => '2']);
            $theirAch = $this->streakAchievement($other, 2, ['xp_reward' => '2']);
            $this->days($other, $theirs, ['2026-10-05', '2026-10-06']);
            // Scope's view: the other tenant's learner and days do not exist.
            $this->assertSame([], (new AchievementEvaluator(self::db($scope)))->evaluate($theirs, self::now()), "$label: no evaluation of another tenant's learner");
            $this->assertSame(0, (new AchievementSourceRepository(self::db($scope), self::now()))->count($theirs, ['type' => 'learning_streak', 'scope_ref' => null, 'config' => []]), "$label: no other tenant's days");
            $this->summaries($scope)->reconcile(1000, 0, self::now());
            $this->assertSame(0, $this->rows('user_achievements', 'user_id = :u', ['u' => $theirs]), "$label: the scope's reconciliation never reaches the other tenant's learner");
            $this->assertNull($this->row($other, $theirAch, $theirs));
            $this->assertNull($this->row($scope, $myAch, $theirs));
            // The worker: every tenant in its own scope.
            StreakSummaryStatus::advanceAll(self::db(null), 100000, 60);
            $this->assertTrue($this->unlocked($other, $theirAch, $theirs), "$label: the other tenant reconciled in its own scope");
            $this->assertNull(self::db($scope)->selectOne('SELECT id FROM {user_achievements} WHERE {tenant} AND user_id = :u', ['u' => $theirs]), "$label: nothing written in the wrong tenant");
            $this->assertNull($this->row($scope, $myAch, $mine), "$label: the scope's own learner has no days");
        }
        $this->assertSame(0, $this->rows('user_achievements', 'tenant_id = 0'), 'Enterprise is NULL, never 0');
    }

    /** Recorded progress follows the mode: after a change and its rebuild, the reconciliation rewrites out-of-date progress. */
    public function testRecordedProgressFollowsAModeChange(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $five = $this->streakAchievement($t, 5);
        foreach (['2026-10-05', '2026-10-06', '2026-10-07'] as $day) {
            $this->deliver($t, 'lo.completed', $u, $day . ' 09:00:00');
        }
        $this->assertSame(3, (int)$this->row($t, $five, $u)['current_progress']);
        $this->settings($t, ['streak_qualifying_activity' => 'login']); // no sign-ins recorded
        $this->rebuilt($t);
        $r = $this->summaries($t)->reconcile(1000, 0, self::now());
        $this->assertSame([1, 0], [$r['learners'], $r['unlocked']], 'a candidate for its out-of-date progress, not an unlock');
        $this->assertSame(0, (int)$this->row($t, $five, $u)['current_progress'], 'progress now reflects "login only"');
        $this->assertSame(0, $this->summaries($t)->reconcile(1000, 0, self::now())['learners'], 'and is not looked at again');
    }

    /** A delivery that fails after the unlock (a later subscriber) is retried without a second unlock, XP or notification. */
    public function testARetriedDeliveryAfterTheUnlockPaysNothingMore(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $two = $this->streakAchievement($t, 2, ['xp_reward' => '20']);
        $this->days($t, $u, ['2026-10-12']);
        $event = NormalizedEvent::create('lo.completed', $u, new \DateTimeImmutable('2026-10-13 09:00:00', new \DateTimeZone('UTC')), ['lo_id' => 9, 'course_id' => 5], 'occ:retry')->withActor(Actor::user($u));
        $fails = 1;
        $flaky = new class ($fails) implements \Plugin\Gamification\Events\EventSubscriber {
            public function __construct(private int $fails)
            {
            }

            public function onEvent(NormalizedEvent $event): array
            {
                if ($this->fails-- > 0) {
                    throw new \RuntimeException('transient failure after the unlock');
                }
                return [];
            }
        };
        $processor = static fn(\DateTimeImmutable $at): OutboxProcessor => new OutboxProcessor(self::db(null)->withScope(TenantScope::forTenant(null)), static fn(Db $db): RuleEngine => new RuleEngine($db, null, new \DateTimeZone('UTC')), static function (): void {
        }, static fn() => $at, [], null, static fn(Db $scoped): array => array_merge(EventSubscribers::for($scoped), [$flaky]));
        $queued = new \DateTimeImmutable('2026-10-13 09:01:00', new \DateTimeZone('UTC'));
        $id = (new OutboxRepository(self::db($t)))->enqueue($event, 'test.event', $queued);
        $this->assertSame(1, $processor($queued)->processIds([$id])['retried']);
        $this->assertTrue($this->unlocked($t, $two, $u));
        $this->assertSame(1, $processor(new \DateTimeImmutable('2026-10-13 10:00:00', new \DateTimeZone('UTC')))->run(10)['processed']);
        $this->assertSame([1, 1, 1, 0], $this->effects($t, $two, $u), 'the retry: no second unlock, XP or notification');
        $this->assertSame(2, $this->rows('streak_log', "tenant_id = $t AND user_id = $u"), 'one day per day');
    }

    /** The reconciliation evaluates learning-streak achievements only: another type a candidate meets waits for that learner's next event. */
    public function testReconciliationLooksAtStreakAchievementsOnly(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $three = $this->streakAchievement($t, 3);
        $poll = (new AchievementCatalogService(self::db($t)))->create(['name' => 'One poll', 'description' => 'Answer a poll.', 'icon' => 'vote', 'type' => 'poll_answered', 'target' => '1', 'xp_reward' => '0', 'badge' => '', 'active' => '1'], self::ADMIN);
        $this->pollResponse($t, $u);
        $this->days($t, $u, ['2026-10-05', '2026-10-06', '2026-10-07']);
        $this->summaries($t)->reconcile(1000, 0, self::now());
        $this->assertTrue($this->unlocked($t, $three, $u));
        $this->assertNull($this->row($t, $poll, $u), 'the poll achievement is not the reconciliation\'s');
        $this->deliver($t, 'user.login', $u, '2026-10-08 08:00:00');
        $this->assertTrue($this->unlocked($t, $poll, $u), 'the learner\'s next event evaluates every type, as before');
    }
}
