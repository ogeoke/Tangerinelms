<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Services\AchievementCatalogService;
use Plugin\Gamification\Services\AchievementEvaluator;
use Plugin\Gamification\Services\SettingsService;
use Plugin\Gamification\Services\StreakSummaryStatus;

/**
 * Streak Tracking S6 cost measurement - NOT part of the default suite (run
 * with GMF_PERF=1; GMF_PERF_LEARNERS sizes it). A large Cloud tenant beside
 * an equally large neighbour (interleaved ids): every learner with a cached
 * summary and day records - a third with a 10-day run, a third with a 4-day
 * run, a third with none - and three active learning-streak achievements
 * (3, 7 and 14 days). Measures, through a counting proxy around Tangerine365's
 * driver: the reconciliation after a rebuild (worker runs bounded like the
 * event worker's: 5,000 learners / 20 s), an idle worker run once
 * reconciled, and the live evaluation of
 * one event for a learner with a year of history.
 */
abstract class StreakAchievementPerformanceTestCase extends M7IntegrationTestCase
{
    private const TENANT = 9401;
    private const NEIGHBOUR = 9402;
    private const FIRST = 500000;

    private static $counter;
    private static int $learners = 0;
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
        $end = new \DateTimeImmutable('2026-10-10');
        for ($i = 0; $i < 2 * self::$learners; $i++) {
            $user = self::FIRST + $i;
            $tenant = $i % 2 === 0 ? self::TENANT : self::NEIGHBOUR;
            $rows['core_user'][] = "($user, $tenant, 'First" . ($i % 977) . "', 'Last$i')";
            $flush('core_user');
            $run = [10, 4, 0][intdiv($i, 2) % 3];
            $last = $run === 0 ? 'NULL' : "'" . $end->format('Y-m-d') . "'";
            $rows['learning_gamification_user_state'][] = "($tenant, $user, 100, 100, $run, $run, $last)";
            $flush('learning_gamification_user_state');
            for ($d = 0; $d < $run; $d++) {
                $rows['learning_gamification_streak_log'][] = "($tenant, $user, '" . $end->modify("-$d days")->format('Y-m-d') . "', 'lo.completed', 1, '2026-10-01 00:00:00')";
                $flush('learning_gamification_streak_log');
            }
        }
        // One learner of the tenant with a year of daily history (the live-evaluation case).
        $long = self::FIRST + 2 * self::$learners;
        $rows['core_user'][] = "($long, " . self::TENANT . ", 'Long', 'History')";
        $rows['learning_gamification_user_state'][] = '(' . self::TENANT . ", $long, 100, 100, 365, 365, '" . $end->format('Y-m-d') . "')";
        for ($d = 0; $d < 365; $d++) {
            $rows['learning_gamification_streak_log'][] = '(' . self::TENANT . ", $long, '" . $end->modify("-$d days")->format('Y-m-d') . "', 'lo.completed', 1, '2026-10-01 00:00:00')";
            $flush('learning_gamification_streak_log');
        }
        foreach (array_keys($rows) as $table) {
            $flush($table, true);
        }
        self::$raw->exec(self::$connection->kind === 'mssql' ? 'UPDATE STATISTICS learning_gamification_user_state' : 'ANALYZE TABLE learning_gamification_user_state, learning_gamification_streak_log, core_user');
        self::$seedSeconds = microtime(true) - $t;
        $real = self::$connection->driver;
        self::$counter = new class($real) {
            public int $queries = 0;
            public int $writes = 0;
            /** @var array<string, array{0: int, 1: float}>|null shape => [count, ms] (GMF_PROFILE=1) */
            public ?array $profile = null;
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
                if ($this->profile === null) {
                    return $this->real->query($sql);
                }
                $t = hrtime(true);
                $r = $this->real->query($sql);
                $this->note(substr((string)preg_replace(['/\s+/', "/'[^']*'/", '/\b\d+\b/'], [' ', '?', 'N'], trim((string)$sql)), 0, 110), $t);
                return $r;
            }

            private function note(string $shape, int $t): void
            {
                $this->profile[$shape][0] = ($this->profile[$shape][0] ?? 0) + 1;
                $this->profile[$shape][1] = ($this->profile[$shape][1] ?? 0) + (hrtime(true) - $t) / 1e6;
            }

            public function __call($name, $args)
            {
                if ($this->profile === null || !in_array($name, ['start_transaction', 'commit', 'rollback', 'begin_transaction'], true)) {
                    return $this->real->$name(...$args);
                }
                $t = hrtime(true);
                $r = $this->real->$name(...$args);
                $this->note('[driver] ' . $name, $t);
                return $r;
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

    private function counted(int $tenant): Db
    {
        return new Db(self::$counter, Db::driverOf(self::$connection->driver), TenantScope::forTenant($tenant));
    }

    private function measure(string $label, callable $work): array
    {
        [$q, $w] = [self::$counter->queries, self::$counter->writes];
        memory_reset_peak_usage();
        $base = memory_get_usage();
        $t = hrtime(true);
        $result = $work();
        $ms = (hrtime(true) - $t) / 1e6;
        $m = ['queries' => self::$counter->queries - $q, 'writes' => self::$counter->writes - $w, 'ms' => round($ms, 1), 'peak_mb' => round((memory_get_peak_usage() - $base) / 1048576, 2), 'result' => $result];
        fwrite(STDERR, sprintf("\n[S6 perf %s] %-52s statements=%d writes=%d | %.1f ms | peak +%.2f MB", self::$connection->kind, $label, $m['queries'], $m['writes'], $m['ms'], $m['peak_mb']));
        return $m;
    }

    public function testReconciliationAndLiveEvaluationCost(): void
    {
        fwrite(STDERR, sprintf("\n[S6 perf %s] seeded 2 tenants x %d learners (runs 10 / 4 / none) in %.1f s", self::$connection->kind, self::$learners, self::$seedSeconds));
        $db = $this->counted(self::TENANT);
        (new SettingsService($db))->all(); // the tenant's settings (and its summaries marker, current: S5) exist
        $catalog = new AchievementCatalogService($db);
        $ids = [];
        foreach ([3, 7, 14] as $days) {
            $ids[$days] = $catalog->create(['name' => "$days-day streak", 'description' => 'Keep going.', 'icon' => 'flame', 'type' => 'learning_streak', 'target' => (string)$days, 'xp_reward' => '10', 'badge' => '', 'active' => '1'], 1);
        }
        $status = new StreakSummaryStatus($db);
        $now = new \DateTimeImmutable('2026-10-15 12:00:00');
        $runs = 0;
        $learners = 0;
        $unlocked = 0;
        if (getenv('GMF_PROFILE') === '1') {
            self::$counter->profile = [];
        }
        $total = $this->measure('reconciliation, worker runs (5,000 learners / 20 s)', function () use ($status, $now, &$runs, &$learners, &$unlocked): string {
            do {
                $r = $status->reconcile(5000, 20.0, $now);
                $runs++;
                $learners += $r['learners'];
                $unlocked += $r['unlocked'];
            } while ($r['state'] === 'reconciling' && $runs < 1000);
            return $r['state'];
        });
        if (self::$counter->profile !== null) {
            $profile = self::$counter->profile;
            self::$counter->profile = null;
            uasort($profile, static fn($a, $b) => $b[1] <=> $a[1]);
            $sum = array_sum(array_column($profile, 1));
            fwrite(STDERR, sprintf("\n[S6 profile %s] %d statement shapes, %.0f ms in the database of %.0f ms total", self::$connection->kind, count($profile), $sum, $total['ms']));
            foreach (array_slice($profile, 0, 25, true) as $shape => [$n, $ms]) {
                fwrite(STDERR, sprintf("\n  %7d x %8.0f ms (%5.2f ms each, %4.1f%%)  %s", $n, $ms, $ms / $n, 100 * $ms / max(1, $sum), $shape));
            }
        }
        $this->assertSame('done', $total['result']);
        $expected = intdiv(self::$learners + 2, 3) + intdiv(self::$learners + 1, 3) + 1; // the 10-day and 4-day thirds, + the year-long learner
        fwrite(STDERR, sprintf("\n[S6 perf %s] reconciled %d learners in %d worker runs: %d unlocks, %.1f statements / learner, %.0f learners/s", self::$connection->kind, $learners, $runs, $unlocked, $total['queries'] / max(1, $learners), $learners / max(0.001, $total['ms'] / 1000)));
        $this->assertSame($expected, $learners, 'every learner whose run reaches a target, once');
        $this->assertSame(intdiv(self::$learners + 2, 3) * 2 + intdiv(self::$learners + 1, 3) + 3, $unlocked, '10-day: 3 + 7; 4-day: 3; year: 3 + 7 + 14');
        $this->assertLessThan(64, $total['peak_mb'], 'bounded batches: memory does not grow with the tenant');

        $idle = $this->measure('idle worker run (reconciled; nothing to do)', function () use ($status, $now): array {
            $status->requestReconcile();
            return $status->reconcile(5000, 0, $now);
        });
        $this->assertSame([0, 0], [$idle['result']['learners'], $idle['result']['unlocked']], 'idempotent: no candidate left');
        $this->assertLessThanOrEqual(12, $idle['queries'], 'a constant cost, whatever the tenant size');

        $neighbour = self::$raw->rows('SELECT COUNT(*) AS n FROM learning_gamification_user_achievements WHERE tenant_id = ' . self::NEIGHBOUR);
        $this->assertSame(0, (int)$neighbour[0]['n'], 'the neighbour tenant was never written');

        // Live: one event of the year-long learner (the evaluator reads that learner's 365 days once per pass).
        $long = self::FIRST + 2 * self::$learners;
        $evaluator = new AchievementEvaluator($db, null, $now);
        $live = $this->measure('live evaluation, learner with 365 days (all unlocked)', static fn(): array => $evaluator->evaluate($long, $now));
        $this->assertSame([], $live['result']);
        $short = self::FIRST + 2; // a 4-day learner: 3 unlocked, 7 and 14 open
        $live2 = $this->measure('live evaluation, open achievements (progress)', static fn(): array => $evaluator->evaluate($short, $now));
        $this->assertSame([], $live2['result']);
        $this->assertLessThanOrEqual(12, $live2['queries'], 'one day-record read per pass, not one per achievement');

        // Lock contention (S7): a reconciliation of a new 2-day achievement runs in another process while this one
        // evaluates learners live that the background run is unlocking too. Live latency and the outcome are measured.
        $two = $catalog->create(['name' => '2-day streak', 'description' => 'Two days.', 'icon' => 'flame', 'type' => 'learning_streak', 'target' => '2', 'xp_reward' => '5', 'badge' => '', 'active' => '1'], 1);
        $cmd = [PHP_BINARY, dirname(__DIR__) . '/Support/grant-worker.php', self::$connection->kind, self::$connection->name, (string)self::TENANT, sprintf('%.3f', microtime(true)), json_encode(['type' => 'streak_reconcile', 'max' => 100000, 'seconds' => 15, 'now' => '2026-10-15 12:00:00'])];
        $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        usleep(1500000);
        $latencies = [];
        $plain = new AchievementEvaluator(self::db(self::TENANT), null, $now);
        $liveUnlocks = 0;
        for ($k = 6 * intdiv(2 * self::$learners - 1, 6); count($latencies) < 30 && $k > 0; $k -= 6) {
            $t = hrtime(true);
            $liveUnlocks += count($plain->evaluate(self::FIRST + $k, $now)); // a 10-day learner near the end of the background run's order
            $latencies[] = (hrtime(true) - $t) / 1e6;
        }
        $background = json_decode(trim((string)stream_get_contents($pipes[1])), true);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($proc);
        sort($latencies);
        fwrite(STDERR, sprintf("\n[S6 perf %s] live evaluations during a background reconciliation: median %.1f ms, p90 %.1f ms, max %.1f ms (%d evaluations, %d live unlocks); background: %s",
            self::$connection->kind, $latencies[intdiv(count($latencies), 2)], $latencies[(int)floor(count($latencies) * 0.9)], end($latencies), count($latencies), $liveUnlocks, json_encode($background['result'] ?? $err)));
        $this->assertGreaterThan(0, $liveUnlocks, 'the live evaluations did unlock (they competed with the background run)');
        $this->assertTrue($background['ok'] ?? false, (string)$err);
        $this->assertSame(0, (int)self::$raw->rows('SELECT COUNT(*) AS n FROM (SELECT user_id FROM learning_gamification_user_achievements WHERE achievement_id = ' . $two . ' AND unlocked_at IS NOT NULL GROUP BY user_id HAVING COUNT(*) > 1) d')[0]['n'], 'never two unlocks of one learner');
        $this->assertSame(0, (int)self::$raw->rows("SELECT COUNT(*) AS n FROM (SELECT user_id FROM learning_gamification_xp_ledger WHERE source_ref = 'achievement:" . $two . "' GROUP BY user_id HAVING COUNT(*) > 1) d")[0]['n'], 'never two XP entries');
        fwrite(STDERR, "\n");
    }
}
