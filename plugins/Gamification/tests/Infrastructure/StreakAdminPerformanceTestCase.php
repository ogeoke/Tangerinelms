<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Reports\ReportCatalog;
use Plugin\Gamification\Services\SettingsService;
use Plugin\Gamification\Services\StreakSummaryStatus;
use Plugin\Gamification\Services\TerminologyService;
use Plugin\Gamification\Support\GamificationReportExporter;
use Plugin\Gamification\Support\GamificationReports;

/**
 * Streak Tracking S5 cost measurement - NOT part of the default suite (run
 * with GMF_PERF=1; GMF_PERF_LEARNERS / GMF_PERF_DAYS size it). A large Cloud
 * tenant beside an equally large neighbour (interleaved ids): every learner
 * with XP, a cached streak summary (current, expired or none) and
 * GMF_PERF_DAYS day records. Measures, through a counting proxy around
 * Tangerine365's driver: the three reports sorted by current streak (first and a
 * deep page), their CSV exports, and the background rebuild after a
 * qualifying-activity change (StreakSummaryStatus::advance).
 */
abstract class StreakAdminPerformanceTestCase extends M7IntegrationTestCase
{
    private const TENANT = 9301;
    private const NEIGHBOUR = 9302;
    private const FIRST = 400000;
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
        self::$learners = max(100, (int)(getenv('GMF_PERF_LEARNERS') ?: 20000));
        self::$days = max(1, min(365, (int)(getenv('GMF_PERF_DAYS') ?: 10)));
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
        for ($i = 0; $i < 2 * self::$learners; $i++) {
            $user = self::FIRST + $i;
            $tenant = $i % 2 === 0 ? self::TENANT : self::NEIGHBOUR;
            $rows['core_user'][] = "($user, $tenant, 'First" . ($i % 977) . "', 'Last$i')";
            $flush('core_user');
            // A third current (ending today / yesterday), a third expired, a third without a streak.
            $kind = $i % 3;
            $end = $kind === 0 ? $today->modify('-' . ($i % 2) . ' days') : $today->modify('-5 days');
            $run = $kind === 2 ? 0 : self::$days;
            $last = $run === 0 ? 'NULL' : "'" . $end->format('Y-m-d') . "'";
            $rows['learning_gamification_user_state'][] = "($tenant, $user, " . (100 + $i % 997) . ', ' . (100 + $i % 997) . ", $run, $run, $last)";
            $flush('learning_gamification_user_state');
            for ($d = 0; $d < $run; $d++) {
                $rows['learning_gamification_streak_log'][] = "($tenant, $user, '" . $end->modify("-$d days")->format('Y-m-d') . "', 'lo.completed', " . (1 + ($d % 2) * 4) . ", '2026-10-01 00:00:00')";
                $flush('learning_gamification_streak_log');
            }
        }
        foreach (array_keys($rows) as $table) {
            $flush($table, true);
        }
        self::$raw->exec(self::$connection->kind === 'mssql' ? 'UPDATE STATISTICS learning_gamification_user_state' : 'ANALYZE TABLE learning_gamification_user_state, learning_gamification_streak_log, core_user');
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

            public function query($sql)
            {
                $this->queries++;
                if (preg_match('/^\s*(INSERT|UPDATE|DELETE|MERGE)\b/i', (string)$sql)) {
                    $this->writes++;
                }
                return $this->real->query($sql);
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
        (new \ReflectionProperty(TerminologyService::class, 'current'))->setValue(null, new TerminologyService('XP', 'XP'));
    }

    private function counted(): Db
    {
        return new Db(self::$counter, Db::driverOf(self::$connection->driver), TenantScope::forTenant(self::TENANT));
    }

    private function measure(string $label, callable $work, int $repeat = 3, bool $warm = true): array
    {
        if ($warm) {
            $work();
        }
        [$q, $r, $w] = [self::$counter->queries, self::$counter->rows, self::$counter->writes];
        memory_reset_peak_usage();
        $base = memory_get_usage();
        $times = [];
        for ($i = 0; $i < $repeat; $i++) {
            $t = hrtime(true);
            $result = $work();
            $times[] = (hrtime(true) - $t) / 1e6;
        }
        sort($times);
        $m = ['queries' => intdiv(self::$counter->queries - $q, $repeat), 'rows' => intdiv(self::$counter->rows - $r, $repeat), 'writes' => self::$counter->writes - $w,
            'ms' => round($times[intdiv($repeat, 2)], 1), 'peak_mb' => round((memory_get_peak_usage() - $base) / 1048576, 2), 'result' => $result];
        fwrite(STDERR, sprintf("\n[S5 perf %s] %-46s statements=%d rows_read=%d writes=%d | median %.1f ms | peak +%.2f MB", self::$connection->kind, $label, $m['queries'], $m['rows'], $m['writes'], $m['ms'], $m['peak_mb']));
        return $m;
    }

    public function testStreakSortingAndRebuildCost(): void
    {
        fwrite(STDERR, sprintf("\n[S5 perf %s] seeded 2 tenants x %d learners (%d days each for two thirds) in %.1f s", self::$connection->kind, self::$learners, self::$days, self::$seedSeconds));
        $db = $this->counted();
        $catalog = static fn(): ReportCatalog => new ReportCatalog($db, new TerminologyService('XP', 'XP'), new \DateTimeImmutable(self::TODAY . ' 12:00:00'));
        $this->assertTrue((new StreakSummaryStatus($db))->isCurrent(), 'a fresh tenant: current');
        $range = ['range' => 'custom', 'from' => '2026-10-01', 'to' => '2026-10-15'];
        $deep = (int)ceil(self::$learners / GamificationReports::PAGE_SIZE) - 1;
        foreach (['learner_summary', 'leaderboard', 'engagement'] as $report) {
            $in = ['report' => $report, 'sort' => 'streak', 'dir' => 'desc'] + $range;
            $p = GamificationReports::normalize($in, $catalog(), self::TODAY);
            $this->assertSame('streak', $p['sort']);
            $first = $this->measure("$report: by streak, page 1", static fn() => GamificationReports::run($p, $catalog()));
            $this->assertSame([self::$days], array_values(array_unique(array_column($first['result']['rows'], 'streak'))), 'the longest current streaks first');
            $last = $this->measure("$report: by streak, page $deep", static fn() => GamificationReports::run(['page' => $deep] + $p, $catalog()));
            $this->assertSame([0], array_values(array_unique(array_column($last['result']['rows'], 'streak'))), 'expired and none sort as 0, last');
            $this->measure("$report: default order, page 1", static fn() => GamificationReports::run(GamificationReports::normalize(['report' => $report] + $range, $catalog(), self::TODAY), $catalog()));
            $csv = $this->measure("$report: CSV export by streak", static function () use ($p, $catalog): int {
                $out = fopen('php://memory', 'w+');
                GamificationReportExporter::csv(GamificationReports::run($p, $catalog(), true), $out);
                $n = substr_count((string)stream_get_contents($out, -1, 0), "\n") - 1;
                fclose($out);
                return $n;
            }, 1);
            $this->assertGreaterThanOrEqual(self::$learners, $csv['result']);
            $this->assertSame(0, $first['writes'] + $last['writes'] + $csv['writes'], 'reads only');
            $this->assertLessThan(64, $csv['peak_mb'], 'an export streams in chunks');
        }

        // A qualifying-activity change: the save marks the summaries updating; the worker rebuilds them in bounded runs.
        $save = $this->measure('settings save (mode change)', static function () use ($db): int {
            static $modes = ['any', 'course_progress'];
            (new SettingsService($db))->save(['streak_qualifying_activity' => $modes[0]], 1);
            $modes = array_reverse($modes);
            SettingsService::flushCache();
            return 0;
        }, 1, false);
        $this->assertLessThanOrEqual(30, $save['queries'], 'a constant cost in the request');
        $status = new StreakSummaryStatus($db);
        $this->assertFalse($status->isCurrent());
        $runs = 0;
        $rebuild = $this->measure('background rebuild (worker runs of 5,000)', static function () use ($status, &$runs): string {
            do {
                $result = $status->advance(5000, 20);
                $runs++;
            } while ($result['state'] !== 'current' && $runs < 1000);
            return $result['state'];
        }, 1, false);
        fwrite(STDERR, sprintf("\n[S5 perf %s] rebuild of %d learners: %d worker runs, %.0f learners/s", self::$connection->kind, self::$learners, $runs, self::$learners / max(0.001, $rebuild['ms'] / 1000)));
        $this->assertSame('current', $rebuild['result']);
        $neighbour = self::$raw->rows('SELECT COUNT(*) AS n FROM learning_gamification_user_state WHERE tenant_id = ' . self::NEIGHBOUR . ' AND updated_at IS NOT NULL');
        $this->assertSame(0, (int)$neighbour[0]['n'], 'the neighbour tenant was never written');
        fwrite(STDERR, "\n");
    }
}
