<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Services\LeaderboardService;
use Plugin\Gamification\Services\SettingsService;
use Plugin\Gamification\Services\StreakService;
use Plugin\Gamification\Services\TerminologyService;
use Plugin\Gamification\Streaks\StreakCategory;

/**
 * Streak Tracking S4 cost measurement - NOT part of the default suite (run
 * with GMF_PERF=1; GMF_PERF_LEARNERS / GMF_PERF_DAYS size it). A large
 * Cloud tenant beside an equally large neighbour (interleaved ids), every
 * learner with XP and GMF_PERF_DAYS consecutive qualifying days ending
 * today, plus one learner with three years of days. Measures, through a
 * counting proxy around Tangerine365's driver: a leaderboard page and a deep page
 * with the pinned viewer (streaks on vs off), the Hub's mini leaderboard,
 * and the Hub streak view (typical and three-year learner).
 */
abstract class StreakLearnerViewPerformanceTestCase extends M7IntegrationTestCase
{
    private const TENANT = 9101;
    private const NEIGHBOUR = 9102;
    private const FIRST = 300000;
    private const TODAY = '2026-10-15';

    private static $counter;
    private static int $learners = 0;
    private static int $days = 0;
    private static float $seedSeconds = 0;

    public static function setUpBeforeClass(): void
    {
        if (getenv('GMF_PERF') !== '1') {
            return;
        }
        parent::setUpBeforeClass();
        if (!self::$connection) {
            return;
        }
        self::$learners = max(100, (int)(getenv('GMF_PERF_LEARNERS') ?: 5000));
        self::$days = max(1, min(1095, (int)(getenv('GMF_PERF_DAYS') ?: 180)));
        $t = microtime(true);
        $rows = ['core_user' => [], 'learning_gamification_user_state' => [], 'learning_gamification_streak_log' => []];
        $cols = ['core_user' => 'idst, tenant_id, firstname, lastname', 'learning_gamification_user_state' => 'tenant_id, user_id, xp_total, xp_earned_total, current_streak, longest_streak, last_activity_date',
            'learning_gamification_streak_log' => 'tenant_id, user_id, activity_date, qualifying_event, categories, created_at'];
        $flush = static function (string $table, bool $force = false) use (&$rows, $cols): void {
            if ($rows[$table] !== [] && ($force || count($rows[$table]) >= 900)) {
                self::$raw->exec('INSERT INTO ' . $table . ' (' . $cols[$table] . ') VALUES ' . implode(', ', $rows[$table]));
                $rows[$table] = [];
            }
        };
        $today = new \DateTimeImmutable(self::TODAY);
        for ($i = 0; $i <= 2 * self::$learners; $i++) {
            $user = self::FIRST + $i;
            $tenant = $i % 2 === 0 ? self::TENANT : self::NEIGHBOUR;
            $rows['core_user'][] = "($user, $tenant, 'First$i', 'Last$i')";
            $flush('core_user');
            $rows['learning_gamification_user_state'][] = "($tenant, $user, " . (1000 + $i % 997) . ', ' . (1000 + $i % 997) . ', 0, 0, NULL)';
            $flush('learning_gamification_user_state');
            $n = $i === 0 ? 1095 : self::$days; // learner 0: three years
            for ($d = 0; $d < $n; $d++) {
                $rows['learning_gamification_streak_log'][] = "($tenant, $user, '" . $today->modify("-$d days")->format('Y-m-d') . "', 'lo.completed', 1, '2026-10-01 00:00:00')";
                $flush('learning_gamification_streak_log');
            }
        }
        foreach (array_keys($rows) as $table) {
            $flush($table, true);
        }
        if (self::$connection->kind === 'mssql') {
            self::$raw->exec('UPDATE STATISTICS learning_gamification_streak_log');
            self::$raw->exec('UPDATE STATISTICS learning_gamification_user_state');
        } else {
            self::$raw->exec('ANALYZE TABLE learning_gamification_streak_log, learning_gamification_user_state, core_user');
        }
        self::$seedSeconds = microtime(true) - $t;
        $real = self::$connection->driver;
        self::$counter = new class($real) {
            public int $queries = 0;
            public int $rows = 0;
            public int $writes = 0;
            private $real;

            public function __construct($real)
            {
                $this->real = $real;
            }

            public array $log = [];

            public function query($sql)
            {
                $this->queries++;
                if (preg_match('/^\s*(INSERT|UPDATE|DELETE|MERGE)\b/i', (string)$sql)) {
                    $this->writes++;
                }
                $t = hrtime(true);
                $r = $this->real->query($sql);
                $this->log[] = [(hrtime(true) - $t) / 1e6, substr((string)$sql, 0, 160)];
                return $r;
            }

            public function fetch_assoc($result)
            {
                $row = $this->real->fetch_assoc($result);
                if ($row !== false && $row !== null) {
                    $this->rows++;
                }
                return $row;
            }

            public function __call($name, $args)
            {
                return $this->real->$name(...$args);
            }
        };
    }

    protected function setUp(): void
    {
        if (getenv('GMF_PERF') !== '1') {
            $this->markTestSkipped('Performance measurement: run with GMF_PERF=1.');
        }
        parent::setUp();
        SettingsService::flushCache();
    }

    private function countedDb(): Db
    {
        return new Db(self::$counter, Db::driverOf(self::$connection->driver), TenantScope::forTenant(self::TENANT));
    }

    private function measure(string $label, callable $work): array
    {
        $work(); // warm: settings cache, plans
        [$q, $r, $w] = [self::$counter->queries, self::$counter->rows, self::$counter->writes];
        $times = [];
        for ($i = 0; $i < 5; $i++) {
            $t = hrtime(true);
            $result = $work();
            $times[] = (hrtime(true) - $t) / 1e6;
        }
        sort($times);
        $m = ['queries' => intdiv(self::$counter->queries - $q, 5), 'rows' => intdiv(self::$counter->rows - $r, 5), 'writes' => self::$counter->writes - $w, 'median_ms' => round($times[2], 1), 'result' => $result];
        fwrite(STDERR, sprintf("\n[S4 perf %s] %-44s statements=%d rows_read=%d writes=%d | median %.1f ms", self::$connection->kind, $label, $m['queries'], $m['rows'], $m['writes'], $m['median_ms']));
        return $m;
    }

    public function testLearnerStreakReadCost(): void
    {
        fwrite(STDERR, sprintf("\n[S4 perf %s] seeded 2 tenants x %d learners x %d days (+1 learner x 1095 days) in %.1f s",
            self::$connection->kind, self::$learners, self::$days, self::$seedSeconds));
        $db = $this->countedDb();
        $settings = new SettingsService($db);
        $settings->save(['streak_qualifying_activity' => 'course_progress', 'module_streaks' => true], self::ADMIN);
        $board = new LeaderboardService($db, $settings, new TerminologyService('XP', 'XP'), new \DateTimeImmutable(self::TODAY . ' 12:00:00'));
        $viewer = self::FIRST + 2 * (self::$learners - 1); // deep in the board: pinned

        $top = $this->measure('leaderboard page 1 (streaks on)', static fn() => $board->standings($viewer, []));
        $deep = $this->measure('leaderboard deep page + pinned (streaks on)', static fn() => $board->standings($viewer, ['page' => 200]));
        $hub = $this->measure('hub mini leaderboard + you (streaks on)', static fn() => $board->hub($viewer));
        $this->assertSame(array_fill(0, 10, self::$days), array_map(static fn($r) => $r['streak'] === 1095 ? self::$days : $r['streak'], $top['result']['rows']));
        $this->assertSame(self::$days, $deep['result']['pinned']['streak'] ?? null);
        $this->assertSame(0, $top['writes'] + $deep['writes'] + $hub['writes'], 'reads only');

        $settings->save(['module_streaks' => false], self::ADMIN);
        SettingsService::flushCache();
        $offBoard = new LeaderboardService($db, new SettingsService($db), new TerminologyService('XP', 'XP'), new \DateTimeImmutable(self::TODAY . ' 12:00:00'));
        $topOff = $this->measure('leaderboard page 1 (streaks off)', static fn() => $offBoard->standings($viewer, []));
        $deepOff = $this->measure('leaderboard deep page + pinned (streaks off)', static fn() => $offBoard->standings($viewer, ['page' => 200]));
        // One query for the page (and pinned row); then one per learner whose run is longer than a month, per wider window.
        $perLongRun = self::$days < 32 ? 0 : (self::$days < 256 ? 1 : 2);
        $this->assertSame(1 + 11 * $perLongRun, $top['queries'] - $topOff['queries'], 'streak queries: one for the page and the pinned viewer, plus the long runs');
        $this->assertSame(1 + 11 * $perLongRun, $deep['queries'] - $deepOff['queries'], 'the page and the pinned row together');
        $settings->save(['module_streaks' => true], self::ADMIN);

        $streaks = new StreakService($db);
        $mask = StreakCategory::maskFor('course_progress');
        $typical = $this->measure('hub streak view (' . self::$days . ' days)', static fn() => $streaks->learnerView(self::FIRST + 2, self::TODAY, $mask));
        $long = $this->measure('hub streak view (1095 days)', static fn() => $streaks->learnerView(self::FIRST, self::TODAY, $mask));
        $this->assertSame([1, self::$days], [$typical['queries'], $typical['result']['current']], 'one query');
        $this->assertSame([1, 1095, 0], [$long['queries'], $long['result']['current'], $long['writes']]);
        if (getenv('GMF_PERF_PLAN') === '1') {
            $ids = range(self::FIRST + 2, self::FIRST + 20, 2);
            $this->measure('currentStreaks: 10 learners', static fn() => $streaks->currentStreaks($ids, self::TODAY, $mask));
            self::$counter->log = [];
            $board->standings($viewer, []);
            foreach (self::$counter->log as [$ms, $q]) {
                fwrite(STDERR, sprintf("\n[S4 stmt] %7.1f ms (execute only) %s", $ms, $q));
            }
            fwrite(STDERR, "\n[S4 sql] " . $db->compile('SELECT user_id AS u, activity_date AS d FROM {streak_log} WHERE {tenant} AND user_id IN (:ids) AND (categories & :m) <> 0 AND activity_date <= :today AND activity_date >= :from ORDER BY user_id, activity_date DESC',
                ['ids' => \Plugin\Gamification\Infrastructure\SqlValue::intList($ids), 'm' => \Plugin\Gamification\Infrastructure\SqlValue::int(1), 'today' => \Plugin\Gamification\Infrastructure\SqlValue::date(self::TODAY), 'from' => \Plugin\Gamification\Infrastructure\SqlValue::date('2026-02-02')]));
            $ids = implode(', ', range(self::FIRST, self::FIRST + 18, 2));
            $sql = 'SELECT user_id AS u, activity_date AS d FROM learning_gamification_streak_log WHERE tenant_id = ' . self::TENANT . ' AND user_id IN (' . $ids . ") AND (categories & 1) <> 0 AND activity_date <= '2026-10-15' AND activity_date >= '2026-02-02' ORDER BY user_id, activity_date DESC";
            if (self::$connection->kind === 'mssql') {
                self::$raw->exec('SET SHOWPLAN_TEXT ON');
                foreach (self::$raw->rows($sql) as $r) {
                    fwrite(STDERR, "\n[S4 plan] " . trim((string)reset($r)));
                }
                self::$raw->exec('SET SHOWPLAN_TEXT OFF');
            } else {
                fwrite(STDERR, "\n[S4 plan] " . json_encode(self::$raw->rows('EXPLAIN ' . $sql)));
            }
        }
        fwrite(STDERR, "\n");
    }
}
