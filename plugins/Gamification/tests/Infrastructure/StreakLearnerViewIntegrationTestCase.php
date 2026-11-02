<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Install\CanonicalSchema;
use Plugin\Gamification\Repositories\StreakRepository;
use Plugin\Gamification\Services\LeaderboardService;
use Plugin\Gamification\Services\RewardEngine;
use Plugin\Gamification\Services\SettingsService;
use Plugin\Gamification\Services\StreakService;
use Plugin\Gamification\Services\TerminologyService;
use Plugin\Gamification\Streaks\StreakCategory;
use Plugin\Gamification\Streaks\StreakPresenter;

/**
 * Streak Tracking S4: the learner-facing streak read model - the Hub tile
 * and Seven-Day Streak card (StreakService::learnerView + StreakPresenter)
 * and the learner Leaderboard's streaks (LeaderboardService), all derived
 * from the authoritative day records under the current mode.
 */
abstract class StreakLearnerViewIntegrationTestCase extends M7IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        SettingsService::flushCache();
    }

    private const TODAY = '2026-10-15';

    /** Enterprise learners of this class (core_user 40-99, tenant_id NULL), handed out in order. */
    private static int $enterpriseLearner = 40;

    private static function enterpriseLearner(): int
    {
        if (self::$enterpriseLearner > 99) {
            throw new \LogicException('Out of Enterprise fixture learners.');
        }
        return self::$enterpriseLearner++;
    }

    /** Day records as recording leaves them (state row first), in one category. */
    private function seed(?int $tenant, int $user, array $days, string $event = 'lo.completed'): void
    {
        try {
            (new RewardEngine(self::db($tenant)))->prepare($user);
        } catch (\Plugin\Gamification\Rewards\RewardException $e) {
            // not a member: a stray row
        }
        $repo = new StreakRepository(self::db($tenant));
        foreach ($days as $day) {
            $repo->record($user, $day, $event);
        }
    }

    /** $n consecutive days ending $offset days before TODAY. */
    private static function span(int $n, int $offset = 0, string $today = self::TODAY): array
    {
        $end = new \DateTimeImmutable($today);
        return array_map(static fn(int $i): string => $end->modify('-' . ($offset + $i) . ' days')->format('Y-m-d'), range($n - 1, 0, -1));
    }

    private function mode(?int $tenant, string $mode): int
    {
        (new SettingsService(self::db($tenant)))->save(['streak_qualifying_activity' => $mode], self::ADMIN);
        return StreakCategory::maskFor($mode);
    }

    private function view(?int $tenant, int $user, string $today = self::TODAY, ?int $mask = null): array
    {
        $s = new StreakService(self::db($tenant));
        return $s->learnerView($user, $today, $mask ?? $s->mask());
    }

    private static function states(array $view): string
    {
        return implode(' ', array_map(static fn(array $d): string => $d['state'], $view['week']));
    }

    private function board(?int $tenant, string $now = self::TODAY . ' 12:00:00', ?Db $db = null): LeaderboardService
    {
        $db ??= self::db($tenant);
        return new LeaderboardService($db, new SettingsService($db), new TerminologyService('XP', 'XP'), new \DateTimeImmutable($now, new \DateTimeZone(date_default_timezone_get())));
    }

    // ------------------------------------------------------------------ Hub tile and Seven-Day card

    public function testANewLearnerHasNoStreakYetAndAWeekWithNothingInvented(): void
    {
        $t = self::freshTenant();
        $this->mode($t, 'course_progress');
        $v = $this->view($t, self::learner($t, 1));
        $this->assertSame([false, 0, 0, false, null], [$v['tracked'], $v['current'], $v['longest'], $v['at_risk'], $v['last_day']]);
        $this->assertSame('missed missed missed missed missed missed pending', self::states($v), 'today is pending, never "missed" while it lasts');
        $this->assertSame(array_merge(self::span(7)), array_column($v['week'], 'date'), 'the last seven LMS days, today last');
        $this->assertSame([false, false, false, false, false, false, true], array_column($v['week'], 'today'));
        $hub = StreakPresenter::hub($v, 'course_progress');
        $this->assertSame(['0 days', StreakPresenter::START['course_progress']], [$hub['value'], $hub['note']]);
        $this->assertSame(0, $this->rows('user_state', 'user_id = ' . self::learner($t, 1)), 'reading creates nothing');
    }

    public function testCurrentStreakIncludingToday(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $this->mode($t, 'course_progress');
        $this->seed($t, $u, self::span(4));
        $v = $this->view($t, $u);
        $this->assertSame([true, 4, 4, false, self::TODAY], [$v['tracked'], $v['current'], $v['longest'], $v['at_risk'], $v['last_day']]);
        $this->assertSame('missed missed missed done done done done', self::states($v));
        $this->assertSame(['4 days', 'Longest: 4 days'], [StreakPresenter::hub($v, 'course_progress')['value'], StreakPresenter::hub($v, 'course_progress')['note']]);
    }

    public function testYesterdayGraceDayIsActiveAndAtRisk(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $this->mode($t, 'course_progress');
        $this->seed($t, $u, self::span(3, 1));
        $v = $this->view($t, $u);
        $this->assertSame([3, true], [$v['current'], $v['at_risk']], 'still active on the grace day, and at risk');
        $this->assertSame('missed missed missed done done done pending', self::states($v));
        $hub = StreakPresenter::hub($v, 'course_progress');
        $this->assertSame(['3 days', StreakPresenter::AT_RISK], [$hub['value'], $hub['note']]);
    }

    /** A run that ended two days ago is expired: 0 on the tile, never shown as active - even if the cached summary says otherwise. */
    public function testAnExpiredStreakIsNeverShownAsActive(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $mask = $this->mode($t, 'course_progress');
        $this->seed($t, $u, self::span(5, 2));
        (new StreakService(self::db($t)))->recalculate($u, $mask);
        $cached = self::db($t)->selectOne('SELECT current_streak AS r FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $u]);
        $this->assertSame(5, (int)$cached['r'], 'the cache still holds the run ending on its last day');
        $v = $this->view($t, $u);
        $this->assertSame([true, 0, 5, false], [$v['tracked'], $v['current'], $v['longest'], $v['at_risk']]);
        $this->assertSame('done done done done done missed pending', self::states($v));
        $hub = StreakPresenter::hub($v, 'course_progress');
        $this->assertSame(['0 days', 'Longest: 5 days'], [$hub['value'], $hub['note']]);
        $this->assertSame(0, $this->board($t)->hub($u)['you']['streak'] ?? 0);
    }

    public function testLongestHistoricalStreakComesFromOlderRuns(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $this->mode($t, 'course_progress');
        $this->seed($t, $u, array_merge(['2026-01-01', '2026-01-02', '2026-01-03', '2026-01-04', '2026-01-05', '2026-01-06', '2026-01-07', '2026-01-08'], self::span(2)));
        $v = $this->view($t, $u);
        $this->assertSame([2, 8], [$v['current'], $v['longest']]);
    }

    /** The seven days cross month and year ends exactly; a day eight days ago and a day after "today" are not in the week. */
    public function testSevenDayCalendarBoundaries(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $this->mode($t, 'course_progress');
        $this->seed($t, $u, ['2026-12-25', '2026-12-26', '2026-12-31', '2027-01-01', '2027-01-02']);
        $v = $this->view($t, $u, '2027-01-01');
        $this->assertSame(['2026-12-26', '2026-12-27', '2026-12-28', '2026-12-29', '2026-12-30', '2026-12-31', '2027-01-01'], array_column($v['week'], 'date'));
        $this->assertSame('done missed missed missed missed done done', self::states($v), '25 Dec (eight days ago) and 2 Jan (tomorrow) are outside');
        $this->assertSame([2, '2027-01-01'], [$v['current'], $v['last_day']], 'tomorrow has not happened yet: it neither breaks nor extends the streak');
        $this->assertSame(['Sat', 'Saturday'], [StreakPresenter::hub($v, 'any')['days'][0]['label'], StreakPresenter::hub($v, 'any')['days'][0]['name']]);
        // Leap day and a DST change (Lagos has none; the dates are calendar dates, not instants).
        $this->seed($t, self::learner($t, 2), ['2028-02-28', '2028-02-29', '2028-03-01']);
        $leap = $this->view($t, self::learner($t, 2), '2028-03-01');
        $this->assertSame([3, '2028-02-29'], [$leap['current'], $leap['week'][5]['date']]);
    }

    /** Each qualifying mode selects which recorded days count - on the tile, in the week and on the leaderboard. */
    public function testDifferentQualifyingModes(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        [$d6, $d5, $d4, $d3, $d2, $d1, $d0] = self::span(7);
        $this->seed($t, $u, [$d4, $d3], 'lo.completed');
        $this->seed($t, $u, [$d2, $d1, $d0], 'quiz.completed');
        $this->seed($t, $u, [$d6, $d5, $d4, $d3, $d2, $d1, $d0], 'user.login');
        (new RewardEngine(self::db($t)))->prepare($u);
        $this->award($t, $u, 10);
        $expected = [
            'course_progress' => [0, 2, 'missed missed done done missed missed pending'],
            'quiz_attempt' => [3, 3, 'missed missed missed missed done done done'],
            'login' => [7, 7, 'done done done done done done done'],
            'any' => [7, 7, 'done done done done done done done'],
        ];
        foreach ($expected as $mode => [$current, $longest, $week]) {
            $this->mode($t, $mode);
            $v = $this->view($t, $u);
            $this->assertSame([$current, $longest, $week], [$v['current'], $v['longest'], self::states($v)], $mode);
            $this->assertSame($current, $this->board($t)->hub($u)['you']['streak'], "$mode: leaderboard");
        }
    }

    /**
     * Stale-summary protection: after a mode change, before any rebuild, the
     * cached summary is stale - the learner UI shows the days under the new
     * mode, not the cache. A corrupt cache is never shown either.
     */
    public function testTheLearnerUiNeverShowsAStaleCachedSummary(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $mask = $this->mode($t, 'login');
        $this->seed($t, $u, self::span(6), 'user.login');
        (new StreakService(self::db($t)))->recalculate($u, $mask);
        $this->award($t, $u, 10);
        $this->assertSame(6, $this->board($t)->hub($u)['you']['streak']);
        $this->mode($t, 'course_progress'); // no rebuild: the cache still says 6
        $this->assertSame(6, (int)self::db($t)->scalar('SELECT current_streak FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $u]));
        $this->assertSame([false, 0], [$this->view($t, $u)['tracked'], $this->view($t, $u)['current']], 'the Hub follows the new mode');
        $this->assertSame(0, $this->board($t)->hub($u)['you']['streak'], 'so does the leaderboard');
        self::db($t)->execute('UPDATE {user_state} SET current_streak = 99, longest_streak = 99 WHERE {tenant} AND user_id = :u', ['u' => $u]);
        $this->mode($t, 'login');
        $this->assertSame([6, 6], [$this->view($t, $u)['current'], $this->view($t, $u)['longest']], 'a corrupt cache is not shown');
    }

    // ------------------------------------------------------------------ Leaderboard

    /** Streaks are display only: the XP order, competition ranks, ties, pinning and paging are exactly those without streaks. */
    public function testLeaderboardStreaksNeverChangeTheXpRanking(): void
    {
        $t = self::freshTenant();
        $xp = [1 => 50, 2 => 30, 3 => 30, 4 => 20, 5 => 10, 6 => 5];
        foreach ($xp as $i => $amount) {
            $this->award($t, self::learner($t, $i), $amount);
        }
        $this->mode($t, 'course_progress');
        $this->seed($t, self::learner($t, 6), self::span(30)); // the longest streak, the lowest XP
        $this->seed($t, self::learner($t, 3), self::span(2, 1));
        $settings = new SettingsService(self::db($t));
        $settings->save(['module_streaks' => false], self::ADMIN);
        $off = $this->board($t)->standings(self::learner($t, 6), []);
        $settings->save(['module_streaks' => true], self::ADMIN);
        $on = $this->board($t)->standings(self::learner($t, 6), []);
        $strip = static fn(array $rows): array => array_map(static fn(array $r): array => array_diff_key($r, ['streak' => 1, 'streak_label' => 1]), $rows);
        $this->assertSame($strip($off['rows']), $strip($on['rows']), 'same rows, order, ranks and XP');
        $this->assertSame([1, 2, 2, 4, 5, 6], array_column($on['rows'], 'rank'), 'competition ranking unchanged');
        $this->assertSame([0, 0, 2, 0, 0, 30], array_column($on['rows'], 'streak'));
        $this->assertSame([null, null, null, null, null, null], array_column($off['rows'], 'streak'));
        $this->assertSame(['30 days', true], [$on['rows'][5]['streak_label'], $on['rows'][5]['is_you']]);
        $this->assertSame([true, false], [$on['showStreaks'], $off['showStreaks']]);
        $this->assertNull($on['pinned'], 'the viewer is on the page: not pinned again');
    }

    /** A large board: one streak query per page (no N+1), the pinned viewer has their streak, ties stay in user-id order. */
    public function testLargeLeaderboardOneStreakQueryPerPageAndPinning(): void
    {
        $this->mode(null, 'course_progress');
        $learners = [];
        for ($i = 0; $i < 45; $i++) {
            $u = self::enterpriseLearner();
            $learners[] = $u;
            $this->award(null, $u, 100 - intdiv($i, 3)); // ties of three
            $this->seed(null, $u, self::span(1 + $i % 5));
        }
        $viewer = end($learners);
        [$counted, $proxy] = $this->countingDb(null);
        $board = $this->board(null, self::TODAY . ' 12:00:00', $counted);
        $board->standings($viewer, ['page' => 2]); // settings cached
        $proxy->queries = 0;
        $page = $board->standings($viewer, ['page' => 2]);
        $withStreaks = $proxy->queries;
        (new SettingsService(self::db(null)))->save(['module_streaks' => false], self::ADMIN);
        $offBoard = $this->board(null, self::TODAY . ' 12:00:00', $counted);
        $offBoard->standings($viewer, ['page' => 2]);
        $proxy->queries = 0;
        $off = $offBoard->standings($viewer, ['page' => 2]);
        $without = $proxy->queries;
        (new SettingsService(self::db(null)))->save(['module_streaks' => true], self::ADMIN);
        $this->assertSame(1, $withStreaks - $without, 'streaks add exactly one query for the page and the pinned row together');
        $this->assertCount(10, $page['rows']);
        $this->assertNotNull($page['pinned'], 'the viewer is pinned below page 2');
        $this->assertSame(1 + 44 % 5, $page['pinned']['streak']);
        $this->assertSame(array_column($off['rows'], 'name'), array_column($page['rows'], 'name'), 'stable tie order');
        foreach ($page['rows'] as $k => $r) {
            $this->assertSame(1 + (10 + $k) % 5, $r['streak'], "row $k");
        }
    }

    /**
     * The leaderboard's bounded read (32, 256, 2,048 days, then unbounded)
     * gives exactly the full calculator's effective current streak - at
     * every window edge, for runs ending today or yesterday, broken runs,
     * long histories with a short current run, and days after "today".
     */
    public function testLeaderboardCurrentRunsMatchTheFullCalculatorAcrossReadWindows(): void
    {
        $t = self::freshTenant();
        $this->mode($t, 'course_progress');
        $cases = [
            1 => self::span(31), 2 => self::span(32), 3 => self::span(33, 1),           // the first window's edge, grace day
            4 => self::span(256), 5 => self::span(257),                                  // the second window's edge
            6 => array_merge(self::span(500, 40), self::span(3)),                        // long history, short current run
            7 => array_merge(self::span(30, 3), ['2026-10-16', '2026-10-20']),           // broken two days ago; future days
            8 => self::span(2100),                                                       // beyond 2,048: unbounded read
            9 => array_merge(self::span(5), ['2026-10-17']),                             // current run with a day after "today"
        ];
        $ids = [];
        foreach ($cases as $i => $days) {
            $ids[] = self::learner($t, $i);
            $this->seed($t, self::learner($t, $i), $days);
        }
        $streaks = new StreakService(self::db($t));
        $expected = [];
        foreach ($ids as $u) {
            $expected[$u] = $this->view($t, $u)['current'];
        }
        $this->assertSame([31, 32, 33, 256, 257, 3, 0, 2100, 5], array_values($expected), 'the full calculator');
        $this->assertSame($expected, $streaks->currentStreaks($ids, self::TODAY, StreakCategory::PROGRESS), 'the bounded read agrees');
        [$counted, $proxy] = $this->countingDb($t);
        $proxy->queries = 0;
        (new StreakService($counted))->currentStreaks([self::learner($t, 1), self::learner($t, 6), self::learner($t, 7), self::learner($t, 9)], self::TODAY, StreakCategory::PROGRESS);
        $this->assertSame(1, $proxy->queries, 'runs within a month: one query for the page, whatever the history length');
        $proxy->queries = 0;
        (new StreakService($counted))->currentStreaks([self::learner($t, 8)], self::TODAY, StreakCategory::PROGRESS);
        $this->assertSame(4, $proxy->queries, 'a run longer than 2,048 days: 32, 256, 2,048, then unbounded');
        $this->assertSame([], (new StreakService(self::db($t)))->currentStreaks([], self::TODAY, StreakCategory::PROGRESS));
        $this->assertSame([self::learner($t, 1) => 0], $streaks->currentStreaks([self::learner($t, 1)], self::TODAY, 0), 'no mask: nothing counts');
    }

    // ------------------------------------------------------------------ module, tenants, side effects

    /** Module off: no streak for learners on the leaderboard; activity is still recorded and the history kept; nothing is awarded. */
    public function testModuleDisabled(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $mask = $this->mode($t, 'course_progress');
        $this->award($t, $u, 10);
        (new SettingsService(self::db($t)))->save(['module_streaks' => false], self::ADMIN);
        $streaks = new StreakService(self::db($t));
        foreach (self::span(3) as $day) {
            $this->assertTrue($streaks->recordDay($u, $day, 'lo.completed', $mask), 'recorded while the module is off');
        }
        $hub = $this->board($t)->hub($u);
        $this->assertNull($hub['you']['streak']);
        $this->assertNull($hub['you']['streak_label']);
        $this->assertFalse($this->board($t)->standings($u, [])['showStreaks']);
        $this->assertSame(3, $this->rows('streak_log', "tenant_id = $t AND user_id = $u"), 'history kept');
        (new SettingsService(self::db($t)))->save(['module_streaks' => true], self::ADMIN);
        $this->assertSame([3, 3], [$this->view($t, $u)['current'], $this->board($t)->hub($u)['you']['streak']], 'switched back on: the full history counts');
    }

    /** Another tenant's (or Enterprise's) day records never reach this tenant's Hub or leaderboard, in every direction. */
    public function testTenantIsolation(): void
    {
        foreach ([[self::freshTenant(), self::freshTenant(), 'A->B'], [null, self::freshTenant(), 'Enterprise->Cloud'], [self::freshTenant(), null, 'Cloud->Enterprise']] as [$scope, $other, $label]) {
            $this->mode($scope, 'any');
            $this->mode($other, 'any');
            $member = $scope === null ? self::enterpriseLearner() : self::learner($scope, 2);
            $this->award($scope, $member, 10);
            // The member's id with days stored under the other tenant (stray rows), and the other tenant's own learner.
            $this->seed($other, $member, self::span(9));
            $this->assertSame([false, 0], [$this->view($scope, $member)['tracked'], $this->view($scope, $member)['current']], "$label: Hub");
            $this->assertSame([$member => 0], (new StreakService(self::db($scope)))->currentStreaks([$member], self::TODAY, StreakCategory::ALL), "$label: leaderboard read");
            $this->assertSame(0, $this->board($scope)->hub($member)['you']['streak'], "$label: leaderboard");
        }
    }

    /** Reading the Hub view and the leaderboard writes nothing anywhere - no summary, XP, badge, achievement or notification. */
    public function testReadingAwardsAndWritesNothing(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $this->mode($t, 'course_progress');
        $this->award($t, $u, 10);
        $this->seed($t, $u, self::span(7));
        // A legacy released day (categories 0) and a corrupt cache: never shown, never repaired by a read.
        self::db($t)->insert('streak_log', ['user_id' => \Plugin\Gamification\Infrastructure\SqlValue::int($u), 'activity_date' => \Plugin\Gamification\Infrastructure\SqlValue::date('2026-10-01'), 'categories' => \Plugin\Gamification\Infrastructure\SqlValue::int(0), 'created_at' => \Plugin\Gamification\Infrastructure\SqlValue::dateTime(new \DateTimeImmutable())]);
        $before = $this->everything();
        $v = $this->view($t, $u);
        $this->board($t)->standings($u, []);
        $this->board($t)->hub($u);
        $this->assertSame([7, 7], [$v['current'], $v['longest']], 'the categories-0 day is not activity');
        $this->assertSame($before, $this->everything());
    }

    /** Every Gamification table's content. */
    private function everything(): array
    {
        $out = [];
        foreach (CanonicalSchema::TABLES as $table => $spec) {
            $rows = self::db(null)->selectAcrossTenants('SELECT ' . implode(', ', array_keys($spec['columns'])) . ' FROM {' . $table . '} ORDER BY id');
            $out[$table] = hash('sha256', json_encode($rows));
        }
        return $out;
    }

    /** @return array{0: Db, 1: object} a Db on a driver proxy that counts statements (->queries) */
    private function countingDb(?int $tenant): array
    {
        $real = self::$connection->driver;
        $proxy = new class($real) {
            public int $queries = 0;
            private $real;

            public function __construct($real)
            {
                $this->real = $real;
            }

            public function query($sql)
            {
                $this->queries++;
                return $this->real->query($sql);
            }

            public function __call($name, $args)
            {
                return $this->real->$name(...$args);
            }
        };
        return [new Db($proxy, Db::driverOf($real), TenantScope::forTenant($tenant)), $proxy];
    }
}
