<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Events\Actor;
use Plugin\Gamification\Infrastructure\RequestGuard;
use Plugin\Gamification\Settings\SettingsSaveHandler;
use Plugin\Gamification\Tests\Support\FakeRequestContext;
use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Integration\OutboxProcessor;
use Plugin\Gamification\Repositories\OutboxRepository;
use Plugin\Gamification\Repositories\StreakSummaryStateRepository;
use Plugin\Gamification\Reports\ReportCatalog;
use Plugin\Gamification\Services\AchievementCatalogService;
use Plugin\Gamification\Services\AchievementEvaluator;
use Plugin\Gamification\Services\EventSubscribers;
use Plugin\Gamification\Services\LeaderboardService;
use Plugin\Gamification\Services\LearnerDirectoryService;
use Plugin\Gamification\Services\RuleEngine;
use Plugin\Gamification\Services\SettingsService;
use Plugin\Gamification\Services\StreakService;
use Plugin\Gamification\Services\StreakSummaryStatus;
use Plugin\Gamification\Services\TerminologyService;
use Plugin\Gamification\Streaks\StreakCategory;
use Plugin\Gamification\Support\GamificationReports;

/**
 * Streak Tracking S7 (release verification) on a real server:
 *
 *   - the end-to-end lifecycle: genuine learner activity of every approved
 *     kind (course progress, a course test, a gamification quiz, a sign-in)
 *     through the event outbox -> RuleEngine -> StreakTracker ->
 *     AchievementEvaluator, then the learner Hub, the leaderboard, the admin
 *     directory / profile and the reports agreeing; Polls, administrators'
 *     and the system's events never counting; duplicate and delayed
 *     deliveries;
 *   - calendar days in the LMS timezone (not rolling 24 hours);
 *   - chained unlocks: an achievement completed by a streak unlock's badge or
 *     XP is unlocked in the same reconciliation run, once;
 *   - a learner failing during a reconciliation does not block the others
 *     and is retried; a worker that crashed mid-batch resumes without
 *     duplicate effects.
 */
abstract class StreakReleaseIntegrationTestCase extends M7IntegrationTestCase
{
    private const TODAY = '2026-10-15';
    private static int $seq = 1;

    protected function setUp(): void
    {
        parent::setUp();
        SettingsService::flushCache();
        (new \ReflectionProperty(TerminologyService::class, 'current'))->setValue(null, new TerminologyService('XP', 'XP'));
    }

    protected function tearDown(): void
    {
        TerminologyService::reset();
        parent::tearDown();
    }

    private static function now(string $day = self::TODAY): \DateTimeImmutable
    {
        return new \DateTimeImmutable($day . ' 12:00:00', new \DateTimeZone(date_default_timezone_get()));
    }

    private function settings(?int $tenant, array $values): void
    {
        (new SettingsService(self::db($tenant)))->save($values, self::ADMIN);
        SettingsService::flushCache();
    }

    private function achievement(?int $tenant, array $in): int
    {
        return (new AchievementCatalogService(self::db($tenant)))->create($in + [
            'name' => 'Goal ' . self::$seq++, 'description' => 'Goal.', 'icon' => 'flame', 'xp_reward' => '0', 'badge' => '', 'active' => '1',
        ], self::ADMIN);
    }

    /** One event of an approved kind (+ a Poll), through the trusted pipeline. Returns the processor stats, or null when not queued (a duplicate). */
    private function deliver(?int $tenant, string $name, int $user, string $atUtc, ?Actor $actor = null, string $occurrence = ''): ?array
    {
        $fields = [
            'lo.completed' => ['lo_id' => 9, 'course_id' => 5], 'user.login' => [], 'test.completed' => ['test_id' => 3, 'course_id' => 5, 'score' => 80.0, 'attempt' => 1],
            'quiz.completed' => ['quiz_id' => 4, 'score' => 90.0, 'attempt' => 1, 'perfect' => false, 'passed' => true], 'poll.completed' => ['poll_id' => 6, 'poll_type' => 'single_choice'],
        ][$name];
        $occurrence = $occurrence !== '' ? $occurrence : ['user.login' => 'login:', 'test.completed' => 'track:', 'quiz.completed' => 'attempt:', 'poll.completed' => 'response:'][$name] ?? 'occ:';
        $occurrence .= str_ends_with($occurrence, ':') ? self::$seq++ : '';
        $event = NormalizedEvent::create($name, $user, new \DateTimeImmutable($atUtc, new \DateTimeZone('UTC')), $fields, $occurrence)->withActor($actor ?? Actor::user($user));
        $id = (new OutboxRepository(self::db($tenant)))->enqueue($event, 'test.event', new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        return $id === null ? null : self::processor()->processIds([$id]);
    }

    private static function processor(): OutboxProcessor
    {
        return new OutboxProcessor(self::db(null)->withScope(TenantScope::forTenant(null)), static fn(Db $s): RuleEngine => new RuleEngine($s, null, new \DateTimeZone('UTC')), static function (): void {
        }, null, [], null, [EventSubscribers::class, 'for']);
    }

    /** @return array<string, int> day => categories */
    private function days(?int $tenant, int $user): array
    {
        $out = [];
        foreach (self::db($tenant)->select('SELECT activity_date AS d, categories AS c FROM {streak_log} WHERE {tenant} AND user_id = :u ORDER BY activity_date', ['u' => $user]) as $r) {
            $out[substr((string)$r['d'], 0, 10)] = (int)$r['c'];
        }
        return $out;
    }

    /** [unlock rows, XP ledger rows, achievement notifications] of the learner for the achievement. */
    private function effects(?int $tenant, int $achievement, int $user): array
    {
        $db = self::db($tenant);
        return [
            (int)$db->scalar('SELECT COUNT(*) AS n FROM {user_achievements} WHERE {tenant} AND achievement_id = :a AND user_id = :u AND unlocked_at IS NOT NULL', ['a' => $achievement, 'u' => $user]),
            (int)$db->scalar('SELECT COUNT(*) AS n FROM {xp_ledger} WHERE {tenant} AND user_id = :u AND source_ref = :r', ['u' => $user, 'r' => 'achievement:' . $achievement]),
            (int)$db->scalar('SELECT COUNT(*) AS n FROM {notifications} WHERE {tenant} AND user_id = :u AND kind = :k AND payload_json LIKE :p', ['u' => $user, 'k' => 'achievement', 'p' => '%"achievement_id":' . $achievement . ',%']),
        ];
    }

    private function reportRow(?int $tenant, string $report, int $user, string $today = self::TODAY): array
    {
        $catalog = new ReportCatalog(self::db($tenant), new TerminologyService('XP', 'XP'), self::now($today));
        $p = GamificationReports::normalize(['report' => $report, 'range' => 'custom', 'from' => '2000-01-01', 'to' => '2099-12-31', 'sort' => 'streak', 'dir' => 'desc'], $catalog, $today);
        foreach (GamificationReports::run($p, $catalog, true)['rows'] as $row) {
            if ((int)($row['learner_id'] ?? $row['user_id'] ?? 0) === $user) {
                return $row;
            }
        }
        $this->fail("learner $user not in the $report report");
    }

    // ------------------------------------------------------------------ the lifecycle

    /**
     * Course progress, a course test, a gamification quiz and a sign-in on
     * four consecutive days (mode "any"): the days, the summary, every view
     * and every report agree; the 4-day achievement (XP + badge) and the
     * achievement its badge completes are unlocked once; Polls, an
     * administrator's and the system's events, duplicates and a delayed event
     * never corrupt it.
     */
    public function testTheEndToEndLifecycleAgreesEverywhere(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $admin = self::learner($t, 9);
        self::learnerName($u, 'Lifecycle', 'Learner');
        $this->settings($t, ['streak_qualifying_activity' => 'any']);
        $this->assertSame('current', (new StreakSummaryStatus(self::db($t)))->advance(1000)['state']);
        $badge = $this->newBadge($t, 'Four days');
        $four = $this->achievement($t, ['type' => 'learning_streak', 'target' => '4', 'xp_reward' => '40', 'badge' => (string)$badge]);
        $holder = $this->achievement($t, ['type' => 'badge_earned', 'target' => '1', 'badge_scope' => 'specific', 'scope_badge' => (string)$badge, 'xp_reward' => '5']);
        (new StreakSummaryStatus(self::db($t)))->reconcile(1000, 0, self::now());

        $this->deliver($t, 'poll.completed', $u, '2026-10-11 09:00:00');                        // never a streak day
        $this->deliver($t, 'lo.completed', $u, '2026-10-12 09:00:00', Actor::user($admin));      // an administrator's: not the learner's
        $this->deliver($t, 'lo.completed', $u, '2026-10-12 09:30:00', Actor::system());          // the system's (import, CLI)
        $this->deliver($t, 'lo.completed', $u, '2026-10-12 10:00:00');                           // course progress
        $this->deliver($t, 'test.completed', $u, '2026-10-13 10:00:00');                         // a course test
        $this->deliver($t, 'quiz.completed', $u, '2026-10-14 10:00:00');                         // a gamification quiz
        $this->assertSame([0, 0, 0], $this->effects($t, $four, $u), 'three days: not yet');
        $this->deliver($t, 'user.login', $u, '2026-10-15 08:00:00', null, 'login:day4');         // a sign-in: the 4th day
        $this->assertSame(['2026-10-12' => StreakCategory::PROGRESS, '2026-10-13' => StreakCategory::ASSESSMENT, '2026-10-14' => StreakCategory::ASSESSMENT, '2026-10-15' => StreakCategory::LOGIN], $this->days($t, $u),
            'one row per day, the category of what qualified; no Poll, administrator or system day');
        $this->assertSame([1, 1, 1], $this->effects($t, $four, $u), 'unlocked once: XP and notification once');
        $this->assertSame([1, 1, 1], $this->effects($t, $holder, $u), 'the achievement its badge completes: unlocked in the same run');

        // Duplicates and retries: the same sign-in again, more activity the same day, a re-run of the processor.
        $this->assertNull($this->deliver($t, 'user.login', $u, '2026-10-15 08:00:00', null, 'login:day4'), 'the same occurrence is not queued again');
        $this->deliver($t, 'lo.completed', $u, '2026-10-15 11:00:00');
        $this->assertSame(['2026-10-15' => StreakCategory::LOGIN | StreakCategory::PROGRESS], array_slice($this->days($t, $u), -1, 1, true), 'categories merge on one day');
        $this->assertSame(0, self::processor()->run(10)['processed'], 'nothing left to process');
        $this->assertSame([1, 1, 1], $this->effects($t, $four, $u));

        // Every view and report agrees: current 4 (today), longest 4.
        $mask = StreakCategory::maskFor('any');
        $hub = (new StreakService(self::db($t)))->learnerView($u, self::TODAY, $mask);
        $this->assertSame([4, 4, false], [$hub['current'], $hub['longest'], $hub['at_risk']], 'learner Hub');
        $board = new LeaderboardService(self::db($t), new SettingsService(self::db($t)), new TerminologyService('XP', 'XP'), self::now());
        $standings = $board->standings($u, ['period' => 'all']);
        $mine = array_values(array_filter(array_merge($standings['rows'], $standings['pinned'] ? [$standings['pinned']] : []), static fn(array $r): bool => !empty($r['is_you'])));
        $this->assertSame(4, $mine[0]['streak'] ?? null, 'learner leaderboard');
        $profile = (new LearnerDirectoryService(self::db($t), new TerminologyService('XP', 'XP'), $this->badgeCatalog($t), null, self::now()))->profile($u)['streak'];
        $this->assertSame([4, 4, self::TODAY], [$profile['current'], $profile['longest'], $profile['last_day']], 'admin profile');
        $this->assertSame([4, 4], [$this->reportRow($t, 'learner_summary', $u)['streak'], $this->reportRow($t, 'learner_summary', $u)['longest_streak']], 'Learner Summary report');
        $this->assertSame(4, $this->reportRow($t, 'engagement', $u)['streak'], 'Engagement report');

        // A delayed delivery of a day before the run (Oct 11; the Poll that day never counted) joins it: 5.
        $this->deliver($t, 'quiz.completed', $u, '2026-10-11 18:00:00');
        $this->assertSame(5, (new StreakService(self::db($t)))->learnerView($u, self::TODAY, $mask)['longest']);
        $this->assertSame(5, $this->reportRow($t, 'learner_summary', $u)['longest_streak'], 'the cached summary followed the delayed day');
        // Days later the current streak has expired - shown as 0 - and the longest and the unlock remain.
        $later = (new StreakService(self::db($t)))->learnerView($u, '2026-10-20', $mask);
        $this->assertSame([0, 5], [$later['current'], $later['longest']]);
        $this->assertSame(0, $this->reportRow($t, 'learner_summary', $u, '2026-10-20')['streak'], 'expired: 0 in reports too');
        $this->assertSame([1, 1, 1], $this->effects($t, $four, $u));
    }

    /** Calendar days in the LMS timezone: 90 minutes across local midnight are two days; 23h59 within one local day is one. */
    public function testCalendarDaysInTheLmsTimezoneNotRolling24Hours(): void
    {
        $previous = date_default_timezone_get();
        date_default_timezone_set('America/New_York');
        try {
            $t = self::freshTenant();
            $u = self::learner($t, 1);
            $this->deliver($t, 'lo.completed', $u, '2026-10-14 03:30:00'); // Oct 13, 23:30 in New York
            $this->deliver($t, 'lo.completed', $u, '2026-10-14 05:00:00'); // Oct 14, 01:00 - 90 minutes later, the next day
            $this->deliver($t, 'lo.completed', $u, '2026-10-15 04:00:00'); // Oct 15, 00:00
            $this->deliver($t, 'lo.completed', $u, '2026-10-16 03:59:00'); // Oct 15, 23:59 - the same local day
            $this->assertSame(['2026-10-13', '2026-10-14', '2026-10-15'], array_keys($this->days($t, $u)));
            $view = (new StreakService(self::db($t)))->learnerView($u, '2026-10-15', StreakCategory::maskFor('course_progress'));
            $this->assertSame([3, 3], [$view['current'], $view['longest']]);
            $this->assertSame(3, (new StreakService(self::db($t)))->learnerView($u, '2026-10-16', StreakCategory::maskFor('course_progress'))['current'], 'yesterday: the grace day');
        } finally {
            date_default_timezone_set($previous);
        }
    }

    // ------------------------------------------------------------------ chained achievements

    /**
     * A streak unlock found by the reconciliation grants a badge and XP; the
     * achievements those complete (badge earned, XP earned) are unlocked in
     * the same run - once; the run stays bounded and a rerun changes nothing.
     */
    public function testReconciliationUnlocksChainedAchievementsOnce(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $badge = $this->newBadge($t, 'Streaker');
        $streak = $this->achievement($t, ['type' => 'learning_streak', 'target' => '3', 'xp_reward' => '30', 'badge' => (string)$badge]);
        $holder = $this->achievement($t, ['type' => 'badge_earned', 'target' => '1', 'badge_scope' => 'specific', 'scope_badge' => (string)$badge, 'xp_reward' => '20']);
        $xp = $this->achievement($t, ['type' => 'xp_earned', 'target' => '50', 'xp_reward' => '0']);   // 30 + 20: reached only by the chain
        $poll = $this->achievement($t, ['type' => 'poll_answered', 'target' => '1']);                    // not reward-driven: not the reconciliation's
        $this->pollResponse($t, $u);
        $streaks = new StreakService(self::db($t));
        foreach (['2026-10-05', '2026-10-06', '2026-10-07'] as $day) {
            $streaks->recordDay($u, $day, 'lo.completed', $streaks->mask());
        }
        $r = (new StreakSummaryStatus(self::db($t)))->reconcile(1000, 0, self::now());
        $this->assertSame([1, 3], [$r['learners'], $r['unlocked']], 'one learner, three unlocks: streak -> badge -> XP');
        foreach ([$streak, $holder] as $a) {
            $this->assertSame([1, 1, 1], $this->effects($t, $a, $u));
        }
        $this->assertSame([1, 0, 1], $this->effects($t, $xp, $u), 'unlocked (no XP of its own)');
        $this->assertSame([0, 0, 0], $this->effects($t, $poll, $u), 'other types wait for the learner\'s next event');
        $this->assertSame(1, $this->rows('user_badges', 'user_id = :u AND badge_id = :b', ['u' => $u, 'b' => $badge]));
        (new StreakSummaryStatus(self::db($t)))->requestReconcile();
        $again = (new StreakSummaryStatus(self::db($t)))->reconcile(1000, 0, self::now());
        $this->assertSame([0, 0], [$again['learners'], $again['unlocked']], 'idempotent');
        $this->assertSame(50, (int)self::db($t)->scalar('SELECT xp_earned_total FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $u]));
    }

    // ------------------------------------------------------------------ worker reliability

    /** One learner failing does not block the others; it is retried on the next pass; a crash mid-batch resumes without duplicates. */
    public function testAFailingLearnerIsRetriedAndACrashedRunResumesSafely(): void
    {
        $t = self::freshTenant();
        $three = $this->achievement($t, ['type' => 'learning_streak', 'target' => '3', 'xp_reward' => '3']);
        [$u, $v, $w] = [self::learner($t, 1), self::learner($t, 2), self::learner($t, 3)];
        $streaks = new StreakService(self::db($t));
        foreach ([$u, $v, $w] as $learner) {
            foreach (['2026-10-05', '2026-10-06', '2026-10-07'] as $day) {
                $streaks->recordDay($learner, $day, 'lo.completed', $streaks->mask());
            }
        }
        // A crash after the first learner was evaluated but before the cursor was saved: it is looked at again, harmlessly.
        $this->assertSame([$three], (new AchievementEvaluator(self::db($t), null, self::now()))->evaluate($u, self::now(), StreakSummaryStatus::RECONCILE_TYPES));
        $real = new AchievementEvaluator(self::db($t), null, self::now());
        $failing = static function (int $id, \DateTimeImmutable $at) use ($v, $real): array {
            if ($id === $v) {
                throw new \RuntimeException('injected failure');
            }
            return $real->evaluate($id, $at, StreakSummaryStatus::RECONCILE_TYPES);
        };
        $first = (new StreakSummaryStatus(self::db($t), null, null, \Closure::fromCallable($failing)))->reconcile(1000, 0, self::now());
        $this->assertSame(['reconciling', 1, 1], [$first['state'], $first['failed'], $first['unlocked']], 'w unlocked; v failed; u already done (not a candidate)');
        $marker = StreakSummaryStateRepository::decode((new StreakSummaryStateRepository(self::db($t)))->raw());
        $this->assertSame([0, 1], [$marker['reconcile']['cursor'], $marker['reconcile']['retried']], 'a new pass is scheduled for the next run');
        $state = (new StreakSummaryStatus(self::db($t)))->state();
        $this->assertTrue($state['reconciling'] && $state['reconcile_failed'] > 0, 'the admin indicator shows it is still being checked, with retries');
        $this->assertSame([0, 0, 0], $this->effects($t, $three, $v));
        $second = (new StreakSummaryStatus(self::db($t)))->reconcile(1000, 0, self::now());
        $this->assertSame(['done', 1, 1], [$second['state'], $second['learners'], $second['unlocked']], 'only the failed learner is looked at again');
        foreach ([$u, $v, $w] as $learner) {
            $this->assertSame([1, 1, 1], $this->effects($t, $three, $learner), "learner $learner: exactly once");
        }
        $this->assertFalse((new StreakSummaryStatus(self::db($t)))->state()['reconciling']);
    }

    // ------------------------------------------------------------------ adversarial

    /**
     * Refused settings requests (no manage permission, a forged or missing
     * CSRF token, signed out, GET) change neither the qualifying mode, the
     * module switch nor the summaries marker; a posted internal marker or
     * tenant id is refused; only the authorised save takes effect.
     */
    public function testRefusedOrForgedSettingsRequestsNeverTouchStreakState(): void
    {
        $t = self::freshTenant();
        (new SettingsService(self::db($t)))->all();
        $marker = static fn(): ?string => (new StreakSummaryStateRepository(self::db($t)))->raw();
        $before = $marker();
        $body = [
            'enable_gamification' => 'on', 'xp_singular' => 'XP', 'xp_plural' => 'XP', 'xp_symbol' => '', 'show_on_dashboard' => 'on', 'show_popups' => 'on',
            'modules' => array_fill_keys(['leaderboards', 'challenges', 'achievements', 'polls', 'quizzes', 'notifications'], 'on'), // streaks: off
            'notifications' => ['position' => 'top-right', 'celebration' => 'standard', 'xp' => 'on', 'badge' => 'on', 'achievement' => 'on', 'level_up' => 'on', 'expiry_hours' => '48'],
            'leaderboard' => ['default_period' => 'all-time', 'default_scope' => 'global', 'show_department' => 'on'],
            'streak' => ['qualifying_activity' => 'login'], 'privacy' => ['leaderboard_visibility' => 'everyone'], 'authentic_request' => 'tok-123',
        ];
        $save = static function (callable $mutate) use ($t, $body): int {
            $ctx = new FakeRequestContext();
            $ctx->body = $body;
            $mutate($ctx);
            SettingsService::flushCache();
            return (new SettingsSaveHandler(new RequestGuard($ctx), new SettingsService(self::db($t))))->handle()[0];
        };
        $refusals = [
            'no manage' => [403, static function (FakeRequestContext $c) { $c->permissions = ['view']; }],
            'forged csrf' => [419, static function (FakeRequestContext $c) { $c->submittedToken = 'forged'; }],
            'missing csrf' => [419, static function (FakeRequestContext $c) { $c->submittedToken = null; }],
            'signed out' => [401, static function (FakeRequestContext $c) { $c->authenticated = false; }],
            'GET' => [405, static function (FakeRequestContext $c) { $c->method = 'GET'; }],
            'posted marker' => [422, static function (FakeRequestContext $c) { $c->body[StreakSummaryStateRepository::KEY] = '{"mode":"login","state":"current"}'; }],
            'posted tenant' => [422, static function (FakeRequestContext $c) { $c->body['tenant_id'] = '7099'; }],
        ];
        foreach ($refusals as $name => [$status, $mutate]) {
            $this->assertSame($status, $save($mutate), $name);
            SettingsService::flushCache();
            $settings = new SettingsService(self::db($t));
            $this->assertSame(['course_progress', true, $before], [$settings->get('streak_qualifying_activity'), (bool)$settings->get('module_streaks'), $marker()], "$name: nothing changed");
        }
        $this->assertSame(200, $save(static function (FakeRequestContext $c) {}), 'the authorised save');
        SettingsService::flushCache();
        $this->assertSame(['login', false], [(new SettingsService(self::db($t)))->get('streak_qualifying_activity'), (bool)(new SettingsService(self::db($t)))->get('module_streaks')]);
        $this->assertSame(['login', 'rebuilding'], [StreakSummaryStateRepository::decode($marker())['mode'], StreakSummaryStateRepository::decode($marker())['state']], 'only the authorised change requested a rebuild');
    }

    /** A brand-new tenant (no settings read yet) starts current; a tenant from before S5 (settings, no marker) does not. */
    public function testABrandNewTenantStartsCurrentAndAPreS5TenantDoesNot(): void
    {
        $fresh = self::freshTenant();
        $this->assertSame(0, $this->rows('settings', 'tenant_id = :t', ['t' => $fresh]), 'nothing read for it yet');
        $this->assertTrue((new StreakSummaryStatus(self::db($fresh)))->isCurrent(), 'no cached summaries to distrust');
        $this->assertSame('none', (new StreakSummaryStatus(self::db($fresh)))->reconcile(100, 0, self::now())['state'] === 'waiting' ? 'waiting' : 'none');
        $old = self::freshTenant();
        (new SettingsService(self::db($old)))->all();
        self::db($old)->execute('DELETE FROM {settings} WHERE {tenant} AND setting_key = :k', ['k' => StreakSummaryStateRepository::KEY]);
        SettingsService::flushCache();
        $this->assertFalse((new StreakSummaryStatus(self::db($old)))->isCurrent(), 'settings but no marker: rebuilt first');
        $this->assertNull((new StreakSummaryStateRepository(self::db($old)))->raw(), 'reading the state never invents a marker for it');
    }
}
