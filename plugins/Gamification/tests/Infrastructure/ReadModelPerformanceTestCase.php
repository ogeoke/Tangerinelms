<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Services\ActivityService;
use Plugin\Gamification\Services\LearnerDirectoryService;
use Plugin\Gamification\Services\LevelCatalogService;
use Plugin\Gamification\Services\TerminologyService;
use Plugin\Gamification\Services\TransactionService;
use Plugin\Gamification\Services\XpChartService;

/**
 * M8a measurement (run with GMF_PERF=1): one tenant with 10,000 learners,
 * 100,000 ledger rows (10 per learner over three months), 10,000 badge
 * grants and 2,000 level-ups. Times every read surface separately - the
 * Learners directory (first / deep page, search, level filter, summary,
 * profile), Transactions (first / deep page, search, date range, inspect,
 * full CSV export), the learner Activity page, the Hub, the Overview recent
 * activity and the XP chart - and checks a few results against the
 * generated data. Prints the timings; fails only on an unreasonable
 * regression.
 */
abstract class ReadModelPerformanceTestCase extends M7IntegrationTestCase
{
    private const LEARNERS = 10000;
    private const ROWS_PER_LEARNER = 10;
    private const FIRST = 400000;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('GMF_PERF') !== '1') {
            $this->markTestSkipped('Performance measurement: run with GMF_PERF=1.');
        }
    }

    private static function bulk(string $table, array $columns, array $rows): void
    {
        foreach (array_chunk($rows, 500) as $chunk) {
            self::$raw->exec('INSERT INTO ' . $table . ' (' . implode(', ', $columns) . ') VALUES ' . implode(', ', array_map(static fn($r) => '(' . implode(', ', $r) . ')', $chunk)));
        }
    }

    public function testReadModelsAtTenThousandLearnersAndHundredThousandLedgerRows(): void
    {
        date_default_timezone_set('UTC');
        $t = 7098; // a fixture tenant no other test of this class uses
        $db = self::db($t);
        (new LevelCatalogService($db))->ensureDefaults();
        $levels = array_column($db->select('SELECT id, level_number FROM {levels} WHERE {tenant} ORDER BY min_xp'), 'id', 'level_number');
        $start = microtime(true);
        $users = $ledger = $state = $notes = $grants = [];
        $dates = ['2026-01-10 09:00:00', '2026-02-11 09:00:00', '2026-03-02 09:00:00', '2026-03-10 09:00:00', '2026-03-12 09:00:00'];
        $badge = $this->newBadge($t, 'Perf Badge');
        for ($i = 0; $i < self::LEARNERS; $i++) {
            $u = self::FIRST + $i;
            $users[] = [$u, $t, "'L" . ($i % 97) . "'", "'Learner$i'", "'/perf$i'", "'perf$i@example.test'", $i % 50 === 0 ? 0 : 1];
            $balance = 0;
            for ($k = 0; $k < self::ROWS_PER_LEARNER; $k++) {
                $amount = (($i * 7 + $k * 13) % 50 + 1) * 10;
                $balance += $amount;
                $ledger[] = [$t, $u, "'award'", $amount, $amount, $balance, "'rule'", "'Rule: Perf $k'", "'course.completed'", "'" . $dates[($i + $k) % count($dates)] . "'"];
            }
            $level = $balance >= 3500 ? 4 : ($balance >= 1500 ? 3 : ($balance >= 500 ? 2 : 1));
            $state[] = [$t, $u, $balance, $balance, $levels[$level]];
            $grants[] = [$t, $u, $badge, "'2026-03-0" . (1 + $i % 9) . " 10:00:00'", "'manual'", 1];
            if ($i % 5 === 0) {
                $notes[] = [$t, $u, "'level_up'", "'{\"level_number\":" . $level . ",\"name\":\"L$level\"}'", "'2026-03-10 09:00:00'"];
            }
        }
        self::bulk('core_user', ['idst', 'tenant_id', 'firstname', 'lastname', 'userid', 'email', 'valid'], $users);
        self::bulk('learning_gamification_xp_ledger', ['tenant_id', 'user_id', 'entry_type', 'amount', 'applied_amount', 'balance_after', 'source_type', 'description', 'event_name', 'created_at'], $ledger);
        self::bulk('learning_gamification_user_state', ['tenant_id', 'user_id', 'xp_total', 'xp_earned_total', 'level_id'], $state);
        self::bulk('learning_gamification_user_badges', ['tenant_id', 'user_id', 'badge_id', 'awarded_at', 'source_type', 'grant_seq'], $grants);
        self::bulk('learning_gamification_notifications', ['tenant_id', 'user_id', 'kind', 'payload_json', 'created_at'], $notes);
        $loaded = microtime(true) - $start;

        $time = static function (callable $work): array {
            $work(); // warm
            $s = microtime(true);
            $result = $work();
            return [$result, round((microtime(true) - $s) * 1000, 1)];
        };
        $terms = new TerminologyService('XP', 'XP');
        $viewer = self::FIRST + 4321;
        $ms = [];

        // Learners
        $dir = new LearnerDirectoryService($db, $terms, $this->badgeCatalog($t));
        [$first, $ms['learners page 1']] = $time(fn() => $dir->directory($dir->normalize([])));
        [$deep, $ms['learners page 1000']] = $time(fn() => $dir->directory($dir->normalize(['page' => 1000])));
        [$found, $ms['learners search']] = $time(fn() => $dir->directory($dir->normalize(['q' => 'Learner4321'])));
        [$byLevel, $ms['learners level filter']] = $time(fn() => $dir->directory($dir->normalize(['level' => $levels[3]])));
        [, $ms['learners summary']] = $time(fn() => $dir->summary());
        [$profile, $ms['learner profile']] = $time(fn() => $dir->profile($viewer));
        $this->assertSame([self::LEARNERS + 9, 10, 1000], [$first['total'], count($deep['rows']), $deep['page']], 'plus the tenant\'s 9 fixture learners (zero XP)');
        $this->assertSame([$viewer], array_column($found['rows'], 'id'));
        $this->assertGreaterThan(0, $byLevel['total']);
        $this->assertSame([11, 11], [$profile['transactions_total'], count($profile['transactions'])], '10 ledger rows + 1 badge grant');

        // Transactions
        $tx = new TransactionService($db, $terms);
        [$tp, $ms['transactions page 1']] = $time(fn() => $tx->page(TransactionService::normalize([])));
        [$tdeep, $ms['transactions page 13751']] = $time(fn() => $tx->page(TransactionService::normalize(['page' => 13751])));
        [$tsearch, $ms['transactions search learner']] = $time(fn() => $tx->page(TransactionService::normalize(['q' => 'Learner4321'])));
        [$trange, $ms['transactions date range']] = $time(fn() => $tx->page(TransactionService::normalize(['from' => '2026-03-10', 'to' => '2026-03-10'])));
        [$thigh, $ms['transactions highest']] = $time(fn() => $tx->page(TransactionService::normalize(['sort' => 'highest'])));
        [, $ms['transactions inspect']] = $time(fn() => $tx->inspect($tp['rows'][0]['key']));
        [$counted, $ms['transactions count']] = $time(fn() => (new \Plugin\Gamification\Repositories\TransactionRepository($db))->count([]));
        $this->assertSame(110000, $counted);
        $this->assertSame([110000, 13750, 11], [$tp['total'], $tdeep['page'], $tsearch['total']], 'the page beyond the last clamps to the last');
        $this->assertSame(20000, $trange['total'], 'Mar 10: two ledger rows per learner');
        $this->assertSame(500, $thigh['rows'][0]['amount']);
        // The export's membership snapshot: its size and the memory taken while it is built (streamed: no row arrays kept).
        $before = memory_get_usage();
        $snap = (new \Plugin\Gamification\Repositories\TransactionRepository($db))->snapshot([], 'newest');
        $mem = ['snapshot entries' => \Plugin\Gamification\Repositories\TransactionRepository::snapshotSize($snap), 'snapshot bytes' => strlen($snap), 'snapshot memory delta KB' => round((memory_get_usage() - $before) / 1024)];
        $this->assertSame(110000, $mem['snapshot entries']);
        unset($snap);
        [$exported, $ms['transactions CSV export (110,000 rows)']] = $time(function () use ($tx): int {
            $out = fopen('php://temp', 'w+');
            $n = $tx->export(TransactionService::normalize([]), $out);
            fclose($out);
            return $n;
        });
        $this->assertSame(110000, $exported);

        // Activity, Hub, Overview
        $act = new ActivityService($db, $terms);
        [$page, $ms['learner activity page']] = $time(fn() => $act->page($viewer, []));
        [, $ms['learner activity filtered (xp)']] = $time(fn() => $act->page($viewer, ['filter' => 'xp']));
        [$hub, $ms['hub recent activity']] = $time(fn() => $act->forLearner($viewer, 5));
        [$recent, $ms['overview recent activity']] = $time(fn() => $act->recent(5));
        [, $ms['overview XP chart (4 periods, 28 buckets)']] = $time(fn() => (new XpChartService($db, $terms, new \DateTimeImmutable('2026-03-15 12:00:00')))->periods());
        $this->assertSame(11, $page['total'], '10 rule rewards + 1 badge (no level-up for this learner)');
        $this->assertCount(5, $hub);
        $this->assertCount(5, $recent);

        fwrite(STDERR, sprintf("\n[%s] read models with %d learners / %d ledger rows (loaded in %.1f s): %s\n", static::label(), self::LEARNERS, count($ledger), $loaded,
            implode(', ', array_map(static fn($k, $v) => $k . ' ' . $v . ' ms', array_keys($ms), $ms)) . '; ' . json_encode($mem)));
        $this->assertLessThan(3000, max(array_diff_key($ms, ['transactions CSV export (110,000 rows)' => 0])), 'every page read stays well under the budget');
        $this->assertLessThan(60000, $ms['transactions CSV export (110,000 rows)']);
    }
}
