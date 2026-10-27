<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Admin\QuizPresenter;
use Plugin\Gamification\Repositories\QuizRepository;
use Plugin\Gamification\Services\QuizAttemptService;
use Plugin\Gamification\Services\QuizCatalogService;
use Plugin\Gamification\Services\TerminologyService;

/**
 * Phase 5C measurement (run with GMF_PERF=1): a quiz with 10,000 scored
 * attempts (5,000 learners, 1 to 3 attempts each, 3 answers per attempt).
 * Admin results, the score / pass aggregation and the Overview are database
 * aggregates on the quiz-led indexes; a learner's lookup reads only their
 * own attempts; a submission against the large table stays fast. Nothing
 * loads the attempts into PHP. Prints the timings; fails only on an
 * unreasonable regression.
 */
abstract class QuizPerformanceTestCase extends CatalogIntegrationTestCase
{
    private const ATTEMPTS = 10000;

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

    public function testTenThousandAttemptsAreAggregatedInTheDatabase(): void
    {
        $t = self::freshTenant();
        $clock = static fn() => new \DateTimeImmutable('2026-03-10 12:00:00', new \DateTimeZone('UTC'));
        $catalog = new QuizCatalogService(self::db($t), $clock, new \DateTimeZone('UTC'));
        $questions = json_encode([
            ['prompt' => 'One?', 'options' => ['A', 'B'], 'correct' => 0], ['prompt' => 'Two?', 'options' => ['A', 'B'], 'correct' => 1], ['prompt' => 'Three?', 'options' => ['A', 'B', 'C'], 'correct' => 2],
        ]);
        $base = ['description' => '', 'questions' => $questions, 'pass_score' => '60', 'attempts_allowed' => '3', 'time_unit' => 'unlimited', 'time_limit' => '', 'xp_reward' => '0', 'perfect_bonus' => '0', 'start_date' => '2026-03-01', 'end_date' => '2026-03-31', 'badge' => '', 'leaderboard' => '1'];
        $quiz = $catalog->create(['title' => 'Big quiz'] + $base, self::ADMIN);
        $other = $catalog->create(['title' => 'Other quiz'] + $base, self::ADMIN);
        $repo = new QuizRepository(self::db($t));
        $key = $repo->questions($quiz, true);

        $start = microtime(true);
        $rows = [];
        $users = [];
        for ($i = 0, $user = 200000; count($rows) < self::ATTEMPTS; $user++) {
            for ($n = 1; $n <= 1 + $user % 3 && count($rows) < self::ATTEMPTS; $n++, $i++) {
                $right = ($user + $n) % 4; // 0..3 right answers
                $pct = intdiv($right * 100, 3);
                $rows[] = [$quiz, $user, $n, "'completed'", "'2026-03-0" . (1 + $i % 9) . " 10:00:00'", "'2026-03-0" . (1 + $i % 9) . " 10:05:00'", 3, $right, $right, 3, $pct, $pct >= 60 ? 1 : 0, $right === 3 ? 1 : 0];
                $users[$user] = true;
            }
        }
        $this->bulk($t, 'quiz_attempts', ['quiz_id', 'user_id', 'attempt_number', 'status', 'started_at', 'submitted_at', 'question_count', 'correct_count', 'score', 'max_score', 'score_pct', 'passed', 'is_perfect'], $rows);
        $ids = array_map('intval', array_column(self::db($t)->select('SELECT id FROM {quiz_attempts} WHERE {tenant} AND quiz_id = :q ORDER BY id', ['q' => $quiz]), 'id'));
        $answers = [];
        foreach ($ids as $attempt) {
            foreach ($key as $q) {
                $answers[] = [$attempt, $q['id'], $q['options'][0]['id'], $q['options'][0]['is_correct'] ? 1 : 0];
            }
        }
        $this->bulk($t, 'quiz_answers', ['attempt_id', 'question_id', 'option_id', 'is_correct'], $answers);
        $loaded = microtime(true) - $start;

        $time = static function (callable $work): array {
            $work(); // warm
            $s = microtime(true);
            $result = $work();
            return [$result, round((microtime(true) - $s) * 1000, 1)];
        };
        $learner = 200001;
        [$stats, $statsMs] = $time(fn() => $repo->stats([$quiz, $other]));
        [$totals, $totalsMs] = $time(fn() => $repo->totals());
        [$mine, $lookupMs] = $time(fn() => $repo->attemptsOf($learner, [$quiz, $other]));
        [$adminRows, $pageMs] = $time(fn() => (new QuizPresenter($catalog, self::db($t)))->rows());
        $view = new QuizAttemptService(self::db($t), new TerminologyService('XP', 'XP'), $clock, new \DateTimeZone('UTC'), static function (): void {
        });
        [$board, $boardMs] = $time(fn() => $view->board($learner));
        $newcomer = self::learner($t);
        $s = microtime(true);
        $run = $view->start($other, $newcomer);
        $submitted = $view->submit($other, $newcomer, $run['run'], array_combine(array_column($repo->questions($other, false), 'id'), array_map(static fn($q) => $q['options'][0]['id'], $repo->questions($other, false))));
        $submitMs = round((microtime(true) - $s) * 1000, 1);
        [$overview, $overviewMs] = $time(fn() => $repo->attemptsBetween(new \DateTimeImmutable('2026-03-01 00:00:00'), new \DateTimeImmutable('2026-03-31 00:00:00')));

        $expectedAverage = array_sum(array_column($rows, 10)) / count($rows);
        $this->assertSame([count($users), self::ATTEMPTS], [$stats[$quiz]['participants'], $stats[$quiz]['attempts']]);
        $this->assertEqualsWithDelta($expectedAverage, $stats[$quiz]['average'], 0.01);
        $this->assertSame(count($users), $totals['participants']);
        $this->assertSame(1 + $learner % 3, count($mine[$quiz]), 'only this learner\'s attempts');
        $this->assertSame('recorded', $submitted['status']);
        $this->assertSame(self::ATTEMPTS + 1, $overview, 'the bulk attempts and the measured submission');
        $this->assertSame(count($users), array_column($adminRows, null, 'id')[$quiz]['participants']);
        $this->assertCount(2, $board['quizzes']);
        fwrite(STDERR, sprintf("\n[%s] quiz with %d attempts / %d learners / %d answers (loaded in %.1f s): admin results (participants + average) %.1f ms, score / pass totals %.1f ms, learner attempt lookup %.1f ms, learner board %.1f ms, admin Quizzes rows %.1f ms, a submission (start + scored submit, locked) %.1f ms, Overview attempts %.1f ms\n",
            static::label(), self::ATTEMPTS, count($users), count($answers), $loaded, $statsMs, $totalsMs, $lookupMs, $boardMs, $pageMs, $submitMs, $overviewMs));
        $this->assertLessThan(1000, $statsMs + $totalsMs + $lookupMs + $overviewMs, 'aggregates stay well under a second');
    }
}
