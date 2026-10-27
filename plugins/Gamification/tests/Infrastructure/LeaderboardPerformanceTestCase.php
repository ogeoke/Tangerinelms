<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Services\AchievementCatalogService;
use Plugin\Gamification\Services\AchievementEvaluator;
use Plugin\Gamification\Services\LeaderboardService;
use Plugin\Gamification\Services\SettingsService;
use Plugin\Gamification\Services\TerminologyService;

/**
 * M7 measurement (run with GMF_PERF=1): one tenant with 10,000 ranked
 * learners and 100,000 ledger rows (10 per learner over three months).
 * Every board - all time, this month, this week - is ranked, counted and
 * paged in the database; the checks compare the ranks with a PHP
 * recomputation of the generated data. Also times one achievement
 * evaluation in that tenant. Prints the timings; fails only on an
 * unreasonable regression.
 */
abstract class LeaderboardPerformanceTestCase extends M7IntegrationTestCase
{
    private const LEARNERS = 10000;
    private const ROWS_PER_LEARNER = 10;
    private const FIRST = 300000;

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

    /** Competition ranks of a metric list keyed by user id: [user => rank] and the board order. */
    private static function expected(array $metric): array
    {
        $metric = array_filter($metric, static fn($xp) => $xp > 0);
        $order = array_keys($metric);
        usort($order, static fn($a, $b) => [$metric[$b], $a] <=> [$metric[$a], $b]);
        $rank = [];
        foreach ($order as $i => $user) {
            $rank[$user] = $i > 0 && $metric[$user] === $metric[$order[$i - 1]] ? $rank[$order[$i - 1]] : $i + 1;
        }
        return [$rank, $order, $metric];
    }

    public function testTenThousandLearnersAndHundredThousandLedgerRowsAreRankedInTheDatabase(): void
    {
        $t = 7099; // a fixture tenant no other test of this class uses
        $start = microtime(true);
        $users = [];
        $all = $month = $week = [];
        $ledger = [];
        $dates = ['2026-01-10 09:00:00', '2026-02-11 09:00:00', '2026-03-02 09:00:00', '2026-03-10 09:00:00', '2026-03-12 09:00:00'];
        for ($i = 0; $i < self::LEARNERS; $i++) {
            $u = self::FIRST + $i;
            $users[] = [$u, $t, "'L" . ($i % 97) . "'", "'Learner$i'", 1];
            $balance = 0;
            for ($k = 0; $k < self::ROWS_PER_LEARNER; $k++) {
                $amount = (($i * 7 + $k * 13) % 50 + 1) * 10;   // 10..500, many ties
                $at = $dates[($i + $k) % count($dates)];
                $balance += $amount;
                $ledger[] = [$t, $u, "'award'", $amount, $amount, $balance, "'rule'", "'$at'"];
                $all[$u] = ($all[$u] ?? 0) + $amount;
                if ($at >= '2026-03-01') {
                    $month[$u] = ($month[$u] ?? 0) + $amount;
                }
                if ($at >= '2026-03-09') {
                    $week[$u] = ($week[$u] ?? 0) + $amount;
                }
            }
        }
        self::bulk('core_user', ['idst', 'tenant_id', 'firstname', 'lastname', 'valid'], $users);
        self::bulk('learning_gamification_xp_ledger', ['tenant_id', 'user_id', 'entry_type', 'amount', 'applied_amount', 'balance_after', 'source_type', 'created_at'], $ledger);
        self::bulk('learning_gamification_user_state', ['tenant_id', 'user_id', 'xp_total', 'xp_earned_total'], array_map(static fn($u, $xp) => [$t, $u, $xp, $xp], array_keys($all), $all));
        $loaded = microtime(true) - $start;

        $s = new LeaderboardService(self::db($t), new SettingsService(self::db($t)), new TerminologyService('XP', 'XP'), new \DateTimeImmutable('2026-03-15 12:00:00'));
        $time = static function (callable $work): array {
            $work(); // warm
            $s = microtime(true);
            $result = $work();
            return [$result, round((microtime(true) - $s) * 1000, 1)];
        };
        $viewer = self::FIRST + 4321;
        $ms = [];
        foreach (['all' => $all, 'month' => $month, 'week' => $week] as $period => $metric) {
            [$rank, $order] = self::expected($metric);
            [$first, $ms[$period . ' page 1']] = $time(fn() => $s->standings($viewer, ['period' => $period]));
            [$deep, $ms[$period . ' page 500']] = $time(fn() => $s->standings($viewer, ['period' => $period, 'page' => 500]));
            $this->assertSame(count($order), $first['total']);
            foreach ([[$first, 0], [$deep, 4990]] as [$page, $offset]) {
                foreach ($page['rows'] as $j => $row) {
                    $user = $order[$offset + $j];
                    $this->assertSame([$rank[$user], $metric[$user], 'L' . (($user - self::FIRST) % 97) . ' Learner' . ($user - self::FIRST)], [$row['rank'], $row['xp'], $row['name']], "$period row " . ($offset + $j));
                }
            }
            $this->assertSame($rank[$viewer] ?? null, $first['pinned']['rank'] ?? ($first['rows'][array_search(true, array_column($first['rows'], 'is_you'), true)]['rank'] ?? null), "$period: the viewer's global rank");
        }
        [$found, $ms['search']] = $time(fn() => $s->standings($viewer, ['period' => 'all', 'q' => 'Learner4321']));
        $this->assertSame((self::expected($all)[0])[$viewer], $found['rows'][0]['rank']);
        $repo = new \Plugin\Gamification\Repositories\LeaderboardRepository(self::db($t));
        [$mine, $ms['current-user rank (own row + COUNT)']] = $time(fn() => $repo->rankOf(null, $repo->page(null, null, 1, 0, $viewer)[0]['xp']));
        $this->assertSame(self::expected($all)[0][$viewer], $mine);
        [$hub, $ms['Hub (rank + mini top 5 + total)']] = $time(fn() => $s->hub($viewer));
        $this->assertSame([self::expected($all)[0][$viewer], self::LEARNERS, 5], [$hub['rank'], $hub['rankedTotal'], count($hub['leaders']) + ($hub['you']['pinned'] ? 1 : 0)]);
        [, $ms['admin page 250']] = $time(fn() => $s->adminStandings(['page' => 250], 10));
        [, $ms['overview top 5']] = $time(fn() => $s->topLearners(5));

        // One achievement evaluation in the big tenant (ten open achievements).
        $catalog = new AchievementCatalogService(self::db($t));
        foreach (['xp_earned' => 100000, 'poll_answered' => 5, 'badge_earned' => 3, 'perfect_quiz' => 2, 'quiz_passed' => 4] as $type => $target) {
            foreach ([1, 2] as $n) {
                $catalog->create(['name' => "$type $n", 'description' => 'Goal.', 'icon' => 'trophy', 'type' => $type, 'target' => (string)($target * $n), 'xp_reward' => '0', 'badge' => '', 'active' => '1', 'assessment_scope' => 'gamification'], self::ADMIN);
            }
        }
        [, $ms['achievement evaluation']] = $time(fn() => (new AchievementEvaluator(self::db($t)))->evaluate($viewer, new \DateTimeImmutable('2026-03-15 12:00:00')));

        fwrite(STDERR, sprintf("\n[%s] leaderboard with %d learners / %d ledger rows (loaded in %.1f s): %s\n", static::label(), self::LEARNERS, count($ledger), $loaded,
            implode(', ', array_map(static fn($k, $v) => $k . ' ' . $v . ' ms', array_keys($ms), $ms))));
        $this->assertLessThan(3000, max($ms), 'every board read stays well under the budget');
    }
}
