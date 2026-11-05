<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Services\StreakRebuildService;
use Plugin\Gamification\Streaks\StreakCategory;

/**
 * Streak Tracking S3 cost measurement - NOT part of the default suite (run
 * with GMF_PERF=1; GMF_PERF_LEARNERS / GMF_PERF_DAYS size it). A large
 * Cloud tenant beside an equally large neighbour whose learner ids
 * interleave with it (the worst case for a keyset over user ids), every
 * learner with GMF_PERF_DAYS qualifying days in mixed categories and a
 * stale cached summary. Counts SQL statements and writes through a
 * counting proxy around Tangerine365's driver, the elapsed time and PHP's peak
 * memory, for: a first tenant-wide rebuild (everything stale), a repeated
 * one (nothing to write), the larger batch size, and one learner.
 *
 * Results are printed (STDERR) and bounded loosely, to catch an
 * architectural regression (an N+1, a whole-tenant load), not milliseconds.
 */
abstract class StreakRebuildPerformanceTestCase extends CatalogIntegrationTestCase
{
    private const TENANT = 9001;
    private const NEIGHBOUR = 9002;
    private const FIRST = 200000;

    /** @var object counting proxy around the Tangerine365 driver */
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
        self::$learners = max(100, (int)(getenv('GMF_PERF_LEARNERS') ?: 10000));
        self::$days = max(1, min(365, (int)(getenv('GMF_PERF_DAYS') ?: 30)));
        $t = microtime(true);
        $users = $states = $days = [];
        $flush = static function (string $table, string $columns, array &$rows, bool $force = false): void {
            if ($rows !== [] && ($force || count($rows) >= 900)) {
                self::$raw->exec('INSERT INTO ' . $table . ' (' . $columns . ') VALUES ' . implode(', ', $rows));
                $rows = [];
            }
        };
        $base = new \DateTimeImmutable('2026-01-01');
        for ($i = 0; $i < 2 * self::$learners; $i++) {
            $user = self::FIRST + $i;
            $tenant = $i % 2 === 0 ? self::TENANT : self::NEIGHBOUR; // interleaved ids
            $users[] = "($user, $tenant)";
            $flush('core_user', 'idst, tenant_id', $users);
            $states[] = "($tenant, $user, 0, 0, 1, 1, NULL)";
            $flush('learning_gamification_user_state', 'tenant_id, user_id, xp_total, xp_earned_total, current_streak, longest_streak, last_activity_date', $states);
            // Runs of 5 qualifying days with a one-day gap, categories rotating through every kind.
            for ($d = 0, $n = 0; $n < self::$days; $d++) {
                if ($d % 6 === 5) {
                    continue;
                }
                $days[] = "($tenant, $user, '" . $base->modify("+$d days")->format('Y-m-d') . "', 'lo.completed', " . (1 + ($i + $d) % 7) . ", '2026-10-01 00:00:00')";
                $flush('learning_gamification_streak_log', 'tenant_id, user_id, activity_date, qualifying_event, categories, created_at', $days);
                $n++;
            }
        }
        $flush('core_user', 'idst, tenant_id', $users, true);
        $flush('learning_gamification_user_state', 'tenant_id, user_id, xp_total, xp_earned_total, current_streak, longest_streak, last_activity_date', $states, true);
        $flush('learning_gamification_streak_log', 'tenant_id, user_id, activity_date, qualifying_event, categories, created_at', $days, true);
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
            public int $writes = 0;
            public int $rows = 0;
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
                if (in_array($name, ['start_transaction', 'commit', 'rollback'], true)) {
                    $this->queries++;
                }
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
    }

    private function counted(?int $tenant): Db
    {
        return new Db(self::$counter, Db::driverOf(self::$connection->driver), TenantScope::forTenant($tenant));
    }

    /** @return array{queries: int, writes: int, rows_read: int, ms: float, peak_mb: float, result: mixed} */
    private function measure(callable $work): array
    {
        [$q, $w, $r] = [self::$counter->queries, self::$counter->writes, self::$counter->rows];
        memory_reset_peak_usage();
        $base = memory_get_usage();
        $t = hrtime(true);
        $result = $work();
        return ['queries' => self::$counter->queries - $q, 'writes' => self::$counter->writes - $w, 'rows_read' => self::$counter->rows - $r,
            'ms' => round((hrtime(true) - $t) / 1e6, 1), 'peak_mb' => round((memory_get_peak_usage() - $base) / 1048576, 2), 'result' => $result];
    }

    private static function report(string $label, array $m): void
    {
        $r = $m['result'];
        fwrite(STDERR, sprintf("\n[S3 perf %s] %-34s learners=%d updated=%d batches=%d | statements=%d writes=%d rows_read=%d | %.1f ms (%.0f learners/s) | peak +%.2f MB",
            self::$connection->kind, $label, $r['learners'] ?? 1, $r['updated'] ?? 0, $r['batches'] ?? 0, $m['queries'], $m['writes'], $m['rows_read'], $m['ms'],
            ($r['learners'] ?? 1) / max(0.001, $m['ms'] / 1000), $m['peak_mb']));
    }

    public function testTenantWideRebuildCost(): void
    {
        fwrite(STDERR, sprintf("\n[S3 perf %s] seeded 2 tenants x %d learners x %d days (%d day rows) in %.1f s",
            self::$connection->kind, self::$learners, self::$days, 2 * self::$learners * self::$days, self::$seedSeconds));
        $mask = StreakCategory::maskFor('course_progress');
        $service = new StreakRebuildService($this->counted(self::TENANT));

        $first = $this->measure(static fn() => $service->rebuildTenant($mask));
        self::report('first rebuild, batch 200', $first);
        $this->assertTrue($first['result']['complete']);
        $this->assertSame(self::$learners, $first['result']['learners'], 'every learner of the tenant, none of the neighbour');
        $this->assertSame(self::$learners, $first['result']['updated']);
        $this->assertSame([], $first['result']['failed']);
        $batches = $first['result']['batches'];
        $this->assertSame((int)ceil(self::$learners / StreakRebuildService::BATCH), $batches);
        $this->assertLessThanOrEqual($batches * 8 + 5, $first['queries'], 'a constant number of statements per batch (no N+1)');
        $this->assertSame($batches, $first['writes'], 'one UPDATE per batch, nothing else');
        $this->assertLessThan(64, $first['peak_mb'], 'memory bounded by the batch, not the tenant');

        $again = $this->measure(static fn() => $service->rebuildTenant($mask));
        self::report('repeated rebuild (all current)', $again);
        $this->assertSame(0, $again['writes'], 'a repeated rebuild writes nothing');
        $this->assertLessThanOrEqual($batches * 8 + 5, $again['queries']);

        $other = $this->measure(static fn() => $service->rebuildTenant(StreakCategory::maskFor('any'), 0, StreakRebuildService::MAX_BATCH));
        self::report('mode change to any, batch 1000', $other);
        $this->assertSame(self::$learners, $other['result']['learners']);
        $this->assertLessThanOrEqual((int)ceil(self::$learners / StreakRebuildService::MAX_BATCH) * 8 + 5, $other['queries']);
        $this->assertSame((int)ceil(self::$learners / StreakRebuildService::MAX_BATCH), $other['writes']);

        $repo = new \Plugin\Gamification\Repositories\StreakRepository($this->counted(self::TENANT));
        $orphans = $this->measure(static fn() => ['learners' => count($repo->withoutSummary(0, StreakRebuildService::BATCH))]);
        self::report('--scan-days pass (opt-in, once)', $orphans);
        $mid = (int)(self::$learners / 2);
        $batch = $this->measure(static fn() => $service->rebuildBatch($mask, $mid, StreakRebuildService::BATCH));
        self::report('one batch of 200 (mid-tenant)', $batch);
        $keyset = $this->measure(static fn() => ['learners' => count($repo->learnersAfter($mid, StreakRebuildService::BATCH))]);
        self::report('keyset page (mid-tenant)', $keyset);

        $one = $this->measure(static fn() => $service->rebuildLearner(self::FIRST + 2 * (int)(self::$learners / 2), $mask));
        self::report('one learner (--user)', $one);
        $this->assertLessThanOrEqual(12, $one['queries']);

        $neighbour = self::$raw->rows('SELECT COUNT(*) AS n FROM learning_gamification_user_state WHERE tenant_id = ' . self::NEIGHBOUR . ' AND current_streak = 1 AND longest_streak = 1');
        $this->assertSame(self::$learners, (int)$neighbour[0]['n'], 'the neighbour tenant was never written');

        if (self::$connection->kind !== 'mssql') {
            foreach ([
                'keyset (state rows)' => 'SELECT id, user_id AS u FROM learning_gamification_user_state WHERE tenant_id = ' . self::TENANT . ' AND id > ' . self::$learners . ' ORDER BY id LIMIT 200',
                'days without state row (once per run)' => 'SELECT DISTINCT l.user_id AS u FROM learning_gamification_streak_log l LEFT JOIN learning_gamification_user_state s ON s.user_id = l.user_id AND s.tenant_id = ' . self::TENANT . ' WHERE l.tenant_id = ' . self::TENANT . ' AND l.user_id > 0 AND s.id IS NULL ORDER BY l.user_id LIMIT 200',
                'batch days' => 'SELECT user_id AS u, activity_date AS d FROM learning_gamification_streak_log WHERE tenant_id = ' . self::TENANT . ' AND user_id IN (' . implode(',', range(self::FIRST, self::FIRST + 398, 2)) . ') AND (categories & 1) <> 0 ORDER BY user_id, activity_date',
            ] as $label => $sql) {
                $plan = array_map(static fn($r) => array_intersect_key($r, array_flip(['table', 'type', 'key', 'rows', 'Extra'])), self::$raw->rows('EXPLAIN ' . $sql));
                fwrite(STDERR, "\n[S3 perf plan] $label: " . json_encode($plan));
            }
        }
        fwrite(STDERR, "\n");
    }
}
