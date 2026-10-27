<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Admin\PollPresenter;
use Plugin\Gamification\Repositories\PollRepository;
use Plugin\Gamification\Services\PollCatalogService;

/**
 * Phase 5B measurement (run with GMF_PERF=1): poll results over 10,000
 * responses per poll, aggregated by the database (GROUP BY on the
 * poll_id-led indexes), never by loading responses into PHP. Prints the
 * timings; fails only on an unreasonable regression.
 */
abstract class PollPerformanceTestCase extends CatalogIntegrationTestCase
{
    private const RESPONSES = 10000;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('GMF_PERF') !== '1') {
            $this->markTestSkipped('Performance measurement: run with GMF_PERF=1.');
        }
    }

    private function bulk(int $tenant, string $table, array $columns, array $rows): void
    {
        foreach (array_chunk($rows, 500) as $chunk) {
            self::$raw->exec('INSERT INTO learning_gamification_' . $table . ' (tenant_id, ' . implode(', ', $columns) . ') VALUES '
                . implode(', ', array_map(static fn($r) => '(' . $tenant . ', ' . implode(', ', $r) . ')', $chunk)));
        }
    }

    public function testResultsOverTenThousandResponsesAreAggregatedInTheDatabase(): void
    {
        $t = self::freshTenant();
        $catalog = new PollCatalogService(self::db($t), static fn() => new \DateTimeImmutable('2026-03-10 12:00:00', new \DateTimeZone('UTC')), new \DateTimeZone('UTC'));
        $base = ['description' => '', 'max_selections' => '', 'low_label' => '', 'high_label' => '', 'start_date' => '2026-03-01', 'end_date' => '2026-03-31', 'xp' => '0', 'anonymous' => '0', 'show_results' => '1'];
        $choice = $catalog->create(['question' => 'Which?', 'type' => 'multiple_choice', 'options' => json_encode(['A', 'B', 'C', 'D', 'E', 'F'])] + $base, self::ADMIN);
        $rating = $catalog->create(['question' => 'How good?', 'type' => 'rating_scale', 'options' => '[]'] + $base, self::ADMIN);
        $repo = new PollRepository(self::db($t));
        $options = array_column($repo->options($choice), 'id');

        $start = microtime(true);
        $at = "'2026-03-10 10:00:00'";
        $this->bulk($t, 'poll_responses', ['poll_id', 'user_id', 'rating', 'submitted_at'], array_map(static fn($i) => [$choice, 100000 + $i, 'NULL', $at], range(1, self::RESPONSES)));
        $this->bulk($t, 'poll_responses', ['poll_id', 'user_id', 'rating', 'submitted_at'], array_map(static fn($i) => [$rating, 100000 + $i, 1 + $i % 5, $at], range(1, self::RESPONSES)));
        $ids = array_map('intval', array_column(self::db($t)->select('SELECT id FROM {poll_responses} WHERE {tenant} AND poll_id = :p ORDER BY id', ['p' => $choice]), 'id'));
        $choices = [];
        foreach ($ids as $n => $responseId) {
            $choices[] = [$responseId, $choice, $options[$n % 6]];
            if ($n % 3 === 0) {
                $choices[] = [$responseId, $choice, $options[($n + 1) % 6]];
            }
        }
        $this->bulk($t, 'poll_response_options', ['response_id', 'poll_id', 'option_id'], $choices);
        $loaded = microtime(true) - $start;

        $time = static function (callable $work): array {
            $work(); // warm
            $s = microtime(true);
            $result = $work();
            return [$result, round((microtime(true) - $s) * 1000, 1)];
        };
        [$counts, $choiceMs] = $time(fn() => $repo->optionCounts($choice));
        [$ratings, $ratingMs] = $time(fn() => $repo->ratingCounts($rating));
        [$participants, $countMs] = $time(fn() => $repo->responseCount($choice));
        [$rows, $pageMs] = $time(fn() => (new PollPresenter($catalog, self::db($t)))->rows());

        $this->assertSame(self::RESPONSES, $participants);
        $this->assertSame(count($choices), array_sum($counts));
        $this->assertSame(self::RESPONSES, array_sum($ratings));
        $this->assertSame(2000, $ratings[3]);
        $byId = array_column($rows, null, 'id');
        $this->assertSame(3.0, $byId[$rating]['average']);
        $this->assertSame(self::RESPONSES, $byId[$choice]['votes']);
        fwrite(STDERR, sprintf("\n[%s] poll results over %d responses/poll (loaded %d response + %d choice rows in %.1f s): option counts %.1f ms, rating distribution %.1f ms, respondents %.1f ms, admin Polls rows (2 polls, results included) %.1f ms\n",
            static::label(), self::RESPONSES, 2 * self::RESPONSES, count($choices), $loaded, $choiceMs, $ratingMs, $countMs, $pageMs));
        $this->assertLessThan(1000, $choiceMs + $ratingMs + $countMs, 'aggregates stay well under a second');
    }
}
