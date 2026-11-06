<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Admin\QuizActionHandler;
use Plugin\Gamification\Admin\QuizPresenter;
use Plugin\Gamification\Catalog\CatalogException;
use Plugin\Gamification\Events\EventRegistry;
use Plugin\Gamification\Events\EventSubscriber;
use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\RequestGuard;
use Plugin\Gamification\Integration\OutboxProcessor;
use Plugin\Gamification\Quizzes\QuizRun;
use Plugin\Gamification\Repositories\OutboxRepository;
use Plugin\Gamification\Repositories\QuizRepository;
use Plugin\Gamification\Services\BadgeArtworkStorage;
use Plugin\Gamification\Services\BadgeCatalogService;
use Plugin\Gamification\Services\ChallengeCatalogService;
use Plugin\Gamification\Services\ChallengeEngine;
use Plugin\Gamification\Services\ChallengeRewardService;
use Plugin\Gamification\Services\OverviewMetrics;
use Plugin\Gamification\Services\QuizAttemptService;
use Plugin\Gamification\Services\QuizCatalogService;
use Plugin\Gamification\Services\QuizRewardService;
use Plugin\Gamification\Services\RuleCatalogService;
use Plugin\Gamification\Services\RuleEngine;
use Plugin\Gamification\Services\TerminologyService;
use Plugin\Gamification\Tests\Support\FakeRequestContext;

/**
 * Phase 5C end to end on a real server: Quiz Builder persistence (admin
 * handler and service), the learner runner (QuizAttemptService: start and
 * server-scored submission) and the attempt's quiz.completed / quiz.passed
 * through the real event outbox -> OutboxProcessor -> RuleEngine (rules on
 * quiz events) + QuizRewardService (the quiz's own reward) + ChallengeEngine
 * (quiz and Score challenges) -> RewardEngine / BadgeService.
 *
 * The standard quiz has three single-choice questions (1 point each) and a
 * 60% pass score: 1 right = 33% (fail), 2 right = 66% (pass), 3 right =
 * 100% (perfect). Times: "LMS timezone" UTC unless a test says otherwise;
 * quiz windows in March 2026 with the clocks pinned inside them.
 */
abstract class QuizIntegrationTestCase extends CatalogIntegrationTestCase
{
    private const NOW = '2026-03-10 12:00:00';
    private static int $seq = 100;

    private static function utc(string $at): \DateTimeImmutable
    {
        return new \DateTimeImmutable($at, new \DateTimeZone('UTC'));
    }

    private static function clock(string $at = self::NOW): callable
    {
        return static fn(): \DateTimeImmutable => self::utc($at);
    }

    private function catalog(?int $t, string $now = self::NOW): QuizCatalogService
    {
        return new QuizCatalogService(self::db($t), self::clock($now), new \DateTimeZone('UTC'));
    }

    /** The production subscribers in an explicit LMS timezone. */
    private static function subscribers(string $zone = 'UTC', ?callable $reward = null): callable
    {
        return static fn(Db $s): array => [new ChallengeEngine($s, new \DateTimeZone($zone)), new ChallengeRewardService($s), $reward ? $reward($s) : new QuizRewardService($s)];
    }

    private function processor(?callable $subscribers = null, ?callable $clock = null, array &$log = []): OutboxProcessor
    {
        return new OutboxProcessor(self::db(null), static fn(Db $db): RuleEngine => new RuleEngine($db, null, new \DateTimeZone('UTC')), static function (string $m) use (&$log): void {
            $log[] = $m;
        }, $clock, [], null, $subscribers ?? self::subscribers());
    }

    /** What the request does after the submission commits: process its events inline. */
    private function inline(?callable $subscribers = null, array &$log = []): callable
    {
        return function (Db $db, array $ids) use ($subscribers, &$log): void {
            $this->processor($subscribers, null, $log)->processIds($ids);
        };
    }

    private function learnerView(?int $t, string $now = self::NOW, string $zone = 'UTC', ?callable $deliver = null): QuizAttemptService
    {
        return new QuizAttemptService(self::db($t), new TerminologyService('XP', 'XP'), self::clock($now), new \DateTimeZone($zone), $deliver ?? $this->inline());
    }

    private const QUESTIONS = [
        ['prompt' => 'First question?', 'options' => ['One', 'Two', 'Three'], 'correct' => 0],
        ['prompt' => 'Second question?', 'options' => ['Yes', 'No'], 'correct' => 1],
        ['prompt' => 'Third question?', 'options' => ['Red', 'Green', 'Blue', 'Pink'], 'correct' => 2],
    ];

    private static function input(array $o = []): array
    {
        return $o + [
            'title' => 'Quiz ' . self::$seq++, 'description' => 'Three quick questions.', 'questions' => json_encode(self::QUESTIONS),
            'pass_score' => '60', 'attempts_allowed' => '3', 'time_unit' => 'min', 'time_limit' => '5', 'xp_reward' => '50', 'perfect_bonus' => '20',
            'start_date' => '2026-03-01', 'end_date' => '2026-03-31', 'badge' => '', 'leaderboard' => '1',
        ];
    }

    private function quiz(?int $t, array $o = []): int
    {
        return $this->catalog($t)->create(self::input($o), self::ADMIN);
    }

    /** @return list<array{0: int, 1: int, 2: int}> per question: [question id, right option id, a wrong option id] (read with the key - test only) */
    private function key(?int $t, int $quiz): array
    {
        $out = [];
        foreach ((new QuizRepository(self::db($t)))->questions($quiz, true) as $q) {
            $right = array_values(array_filter($q['options'], static fn($o) => $o['is_correct']))[0]['id'];
            $wrong = array_values(array_filter($q['options'], static fn($o) => !$o['is_correct']))[0]['id'];
            $out[] = [$q['id'], $right, $wrong];
        }
        return $out;
    }

    /** Answers with the first $right questions right and the others wrong. */
    private function answers(?int $t, int $quiz, int $right): array
    {
        $out = [];
        foreach ($this->key($t, $quiz) as $i => [$question, $yes, $no]) {
            $out[$question] = $i < $right ? $yes : $no;
        }
        return $out;
    }

    /**
     * A run as the server would hold it (bound to this learner, tenant and
     * quiz, on the quiz's current configuration), with any attempt number and
     * start time: what a tampered or stale session could at most contain.
     */
    private function serverRun(?int $t, int $quiz, int $user, int $attempt, string $startedAt = self::NOW): QuizRun
    {
        $repo = new QuizRepository(self::db($t));
        $found = $repo->find($quiz);
        return new QuizRun($quiz, $user, $t, $attempt, self::utc($startedAt)->getTimestamp(), $found === null ? 'none' : $repo->fingerprint($found));
    }

    /** Start + submit, as the runner does: the attempt number comes from start(), never from the learner. */
    private function take(?int $t, int $quiz, int $user, int $right, string $now = self::NOW, ?callable $deliver = null): array
    {
        $view = $this->learnerView($t, $now, 'UTC', $deliver);
        $run = $view->start($quiz, $user);
        return $view->submit($quiz, $user, $run['run'], $this->answers($t, $quiz, $right));
    }

    private function attempts(?int $t, int $quiz, ?int $user = null): int
    {
        return (int)self::db($t)->scalar('SELECT COUNT(*) AS n FROM {quiz_attempts} WHERE {tenant} AND quiz_id = :q' . ($user ? ' AND user_id = :u' : ''), ['q' => $quiz] + ($user ? ['u' => $user] : []));
    }

    private function xp(?int $t, int $user): array
    {
        $db = self::db($t);
        return [
            (int)$db->scalar('SELECT COUNT(*) AS n FROM {xp_ledger} WHERE {tenant} AND user_id = :u', ['u' => $user]),
            (int)$db->scalar('SELECT COALESCE(MAX(xp_total), 0) AS n FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $user]),
        ];
    }

    private function badges(?int $t, int $user): int
    {
        return (int)self::db($t)->scalar('SELECT COUNT(*) AS n FROM {user_badges} WHERE {tenant} AND user_id = :u AND revoked_at IS NULL', ['u' => $user]);
    }

    private function outbox(int $t, string $event = EventRegistry::QUIZ_COMPLETED): array
    {
        return self::db(null)->selectAcrossTenants('SELECT status, occurrence, occurred_at, source_ref, fields_json FROM {event_outbox} WHERE tenant_id = :t AND event_name = :e ORDER BY id', ['t' => $t, 'e' => $event]);
    }

    private function card(?int $t, int $user, int $quiz, string $now = self::NOW): ?array
    {
        foreach ($this->learnerView($t, $now)->board($user)['quizzes'] as $c) {
            if ($c['id'] === $quiz) {
                return $c;
            }
        }
        return null;
    }

    private function badge(int $t): int
    {
        return (new BadgeCatalogService(self::db($t), new BadgeArtworkStorage(sys_get_temp_dir(), $t, static fn() => true)))
            ->create(['name' => 'Badge ' . self::$seq++, 'description' => 'x', 'icon' => 'flag', 'category' => 'Learning', 'rarity' => 'Rare', 'criteria' => 'manual', 'xp_reward' => '0', 'max_obtainable' => '1', 'active' => '1'], null, self::ADMIN);
    }

    private function rule(int $t, string $event, array $rewards, array $o = []): int
    {
        return (new RuleCatalogService(self::db($t)))->create([
            'name' => 'Quiz rule ' . self::$seq++, 'event' => $event, 'conditions' => json_encode($o['conditions'] ?? []),
            'rewards' => json_encode($rewards), 'frequency' => $o['frequency'] ?? 'repeatable', 'max_per_learner' => '', 'cooldown_hours' => '0',
        ], self::ADMIN);
    }

    private function challenge(int $t, array $o): int
    {
        return (new ChallengeCatalogService(self::db($t), self::clock(), new \DateTimeZone('UTC')))->create($o + [
            'type' => 'milestone', 'title' => 'Quiz challenge ' . self::$seq++, 'icon' => 'flag', 'description' => 'Quizzes.', 'trigger' => EventRegistry::QUIZ_COMPLETED,
            'conditions' => '[]', 'target' => '2', 'xp' => '100', 'badge' => '', 'max_winners' => '0', 'eligibility' => 'all', 'opt_in' => '0',
            'start_date' => '2026-03-01', 'end_date' => '2026-03-31',
        ], self::ADMIN);
    }

    private function progress(int $t, int $challenge, int $user): array
    {
        $r = self::db($t)->selectOne('SELECT progress, completed_at FROM {challenge_participants} WHERE {tenant} AND challenge_id = :c AND user_id = :u', ['c' => $challenge, 'u' => $user]);
        return [(int)($r['progress'] ?? 0), ($r['completed_at'] ?? null) !== null];
    }

    // ------------------------------------------------------------------ admin

    public function testTheBuilderPersistsAQuizWithItsAnswerKeyForTheAdminOnly(): void
    {
        $t = self::freshTenant();
        $badge = $this->badge($t);
        $id = $this->quiz($t, ['badge' => (string)$badge, 'time_unit' => 'unlimited', 'time_limit' => '']);
        $rows = array_column((new QuizPresenter($this->catalog($t), self::db($t)))->rows(), null, 'id');
        $row = $rows[$id];
        $this->assertSame(self::QUESTIONS, $row['questions'], 'Edit loads the questions with their correct answers');
        $this->assertSame([3, 60, 3, null, 50, 20, 'Active', (string)$badge, 0, null, []], [$row['question_count'], $row['pass_score'], $row['attempts_allowed'], $row['time_limit'], $row['xp_reward'], $row['perfect_bonus'], $row['status'], $row['badge'], $row['participants'], $row['average_score'], $row['locked']]);
        $this->assertSame([3, 9], [$this->rows('quiz_questions', 'tenant_id = :t AND quiz_id = :q', ['t' => $t, 'q' => $id]), $this->rows('quiz_options', 'tenant_id = :t', ['t' => $t])]);
        $this->assertSame(3, $this->rows('quiz_options', 'tenant_id = :t AND is_correct = 1', ['t' => $t]), 'exactly one correct option per question');
        $this->assertSame(1, $this->rows('audit_log', 'tenant_id = :t AND action = :a', ['t' => $t, 'a' => 'quiz.created']));
        $timed = $this->quiz($t);
        $this->assertSame(300, (int)self::db($t)->scalar('SELECT time_limit_seconds AS n FROM {quizzes} WHERE {tenant} AND id = :id', ['id' => $timed]));
        $this->assertSame(5, $this->catalog($t)->catalog()[0]['time_limit']);
    }

    public function testInvalidBuilderInputIsRefusedFieldByField(): void
    {
        $t = self::freshTenant();
        $q = self::QUESTIONS;
        $with = static function (array $change) use ($q): string {
            $copy = $q;
            foreach ($change as $i => $fields) {
                $copy[$i] = $fields + $copy[$i];
            }
            return json_encode($copy);
        };
        $cases = [
            'title' => [['title' => ''], ['title' => str_repeat('t', 256)]],
            'description' => [['description' => str_repeat('d', 501)]],
            'questions' => [
                ['questions' => json_encode([$q[0]])], ['questions' => json_encode(array_fill(0, 11, $q[0]))], ['questions' => '{"bad":1}'], ['questions' => 'not json'],
                ['questions' => $with([0 => ['prompt' => '']])], ['questions' => $with([0 => ['prompt' => str_repeat('p', 256)]])],
                ['questions' => $with([0 => ['options' => ['Only']]])], ['questions' => $with([0 => ['options' => ['A', 'B', 'C', 'D', 'E']]])],
                ['questions' => $with([0 => ['options' => ['A', 'a']]])], ['questions' => $with([0 => ['options' => ['A', '']]])], ['questions' => $with([0 => ['options' => ['A', str_repeat('o', 121)]]])],
                ['questions' => $with([0 => ['correct' => 5]])], ['questions' => $with([0 => ['correct' => -1]])], ['questions' => $with([0 => ['correct' => null]])],
            ],
            'pass_score' => [['pass_score' => '0'], ['pass_score' => '101'], ['pass_score' => '50.5']],
            'attempts_allowed' => [['attempts_allowed' => '0'], ['attempts_allowed' => '101'], ['attempts_allowed' => 'x']],
            'time_limit' => [['time_limit' => '0'], ['time_limit' => '181'], ['time_unit' => 'hours']],
            'xp_reward' => [['xp_reward' => '-1'], ['xp_reward' => '1000001']],
            'perfect_bonus' => [['perfect_bonus' => '1.5']],
            'start_date' => [['start_date' => '2026-02-30']],
            'end_date' => [['end_date' => '2026-02-28'], ['end_date' => '']],
            'badge' => [['badge' => '999999'], ['badge' => 'x']],
        ];
        foreach ($cases as $field => $variants) {
            foreach ($variants as $o) {
                $e = $this->refused(fn() => $this->quiz($t, $o));
                $this->assertArrayHasKey($field, $e->toArray()['fields'], $field . ' ' . json_encode($o));
            }
        }
        $this->assertArrayHasKey('end_date', $this->refused(fn() => $this->quiz($t, ['start_date' => '2026-02-01', 'end_date' => '2026-02-20']))->toArray()['fields'], 'already over');
        $this->assertSame(0, $this->rows('quizzes', 'tenant_id = :t', ['t' => $t]));
    }

    public function testTheAdminHandlerIsTenantSafeAndRequiresAnAuthorisedPost(): void
    {
        $t = self::freshTenant();
        $send = function (array $body, ?callable $mutate = null) use ($t): array {
            $ctx = new FakeRequestContext();
            $ctx->userId = self::learner($t, 9);
            $ctx->body = $body;
            if ($mutate) {
                $mutate($ctx);
            }
            return (new QuizActionHandler(new RequestGuard($ctx), $this->catalog($t)))->handle();
        };
        $body = ['op' => 'save'] + self::input();
        foreach ([[401, fn($c) => $c->authenticated = false], [403, fn($c) => $c->permissions = ['view']], [419, fn($c) => $c->submittedToken = 'forged'], [405, fn($c) => $c->method = 'GET']] as [$status, $mutate]) {
            $this->assertSame($status, $send($body, $mutate)[0]);
        }
        $this->assertSame(422, $send($body + ['tenant_id' => (string)self::freshTenant()])[0], 'a forged tenant is refused');
        $this->assertSame(0, $this->rows('quizzes', 'tenant_id = :t', ['t' => $t]));
        [$status, $payload] = $send($body);
        $this->assertSame([200, 'Quiz created.'], [$status, $payload['message']]);
        $other = self::freshTenant();
        $theirs = $this->quiz($other);
        foreach ([['op' => 'save', 'id' => (string)$theirs] + self::input(), ['op' => 'close', 'id' => (string)$theirs], ['op' => 'activate', 'id' => (string)$theirs], ['op' => 'delete', 'id' => (string)$theirs]] as $request) {
            $this->assertSame(404, $send($request)[0], $request['op']);
        }
        $this->assertSame(3, count($this->key($other, $theirs)), 'their quiz and key untouched');
    }

    public function testEditingBeforeAttemptsReplacesTheKeyAndAfterAttemptsLocksEverythingThatScored(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $id = $this->quiz($t);
        $view = $this->learnerView($t);
        $run = $view->start($id, $u);
        $stale = $this->answers($t, $id, 3);
        // The admin rewrites the questions before anyone has submitted: new questions, new key.
        $changed = self::QUESTIONS;
        $changed[1]['correct'] = 0;
        $this->catalog($t)->update($id, self::input(['questions' => json_encode($changed)]), self::ADMIN);
        $e = $this->refused(fn() => $view->submit($id, $u, $run['run'], $stale), CatalogException::CONFLICT);
        $this->assertStringContainsString('updated', $e->getMessage(), 'a run of the old version is refused, never scored against a mixed key');
        $this->assertSame(0, $this->attempts($t, $id));
        $result = $this->take($t, $id, $u, 2);
        $this->assertSame(66, $result['result']['pct'], 'scored against the new key');

        $base = self::input(['questions' => json_encode($changed), 'title' => 'Same quiz']);
        foreach ([
            'questions' => ['questions' => json_encode(self::QUESTIONS)], 'pass_score' => ['pass_score' => '90'], 'attempts_allowed' => ['attempts_allowed' => '9'],
            'time_limit' => ['time_unit' => 'unlimited', 'time_limit' => ''], 'start_date' => ['start_date' => '2026-03-02'], 'xp_reward' => ['xp_reward' => '500'],
            'perfect_bonus' => ['perfect_bonus' => '0'], 'badge' => ['badge' => (string)$this->badge($t)],
        ] as $field => $o) {
            $e = $this->refused(fn() => $this->catalog($t)->update($id, $o + $base, self::ADMIN));
            $this->assertArrayHasKey($field, $e->toArray()['fields'], $field);
        }
        $reordered = [$changed[1], $changed[0], $changed[2]];
        $this->assertArrayHasKey('questions', $this->refused(fn() => $this->catalog($t)->update($id, ['questions' => json_encode($reordered)] + $base, self::ADMIN))->toArray()['fields'], 'not even reordered');
        $this->catalog($t)->update($id, ['title' => 'Renamed', 'description' => 'New text', 'end_date' => '2026-04-30', 'leaderboard' => '0'] + $base, self::ADMIN);
        $q = $this->catalog($t)->catalog()[0];
        $this->assertSame(['Renamed', 'New text', '2026-04-30 23:59:59', false], [$q['title'], $q['description'], $q['end_at'], $q['leaderboard']]);
        $this->assertSame(QuizCatalogService::LOCKED_AFTER_ATTEMPTS, (new QuizPresenter($this->catalog($t), self::db($t)))->rows()[0]['locked']);
        $this->assertSame(66, (int)self::db($t)->scalar('SELECT score_pct AS n FROM {quiz_attempts} WHERE {tenant} AND quiz_id = :q', ['q' => $id]), 'the stored attempt is unchanged');
        $this->assertArrayHasKey('end_date', $this->refused(fn() => $this->catalog($t)->update($id, ['end_date' => '2026-03-05'] + $base, self::ADMIN))->toArray()['fields'], 'not into the past');
    }

    public function testDeleteRemovesAQuizWithoutAttemptsAndArchivesOneWithAttempts(): void
    {
        $t = self::freshTenant();
        $empty = $this->quiz($t);
        $taken = $this->quiz($t);
        $u = self::learner($t);
        $this->take($t, $taken, $u, 3);
        $this->assertSame('deleted', $this->catalog($t)->delete($empty, self::ADMIN));
        $this->assertSame([0, 0, 0], [$this->rows('quizzes', 'id = :id', ['id' => $empty]), $this->rows('quiz_questions', 'quiz_id = :id', ['id' => $empty]), $this->rows('quiz_options', 'tenant_id = :t', ['t' => $t]) - 9]);
        $this->assertSame('archived', $this->catalog($t)->delete($taken, self::ADMIN));
        $this->assertSame([1, 1, 3, 1, 1, 9], [
            $this->rows('quizzes', 'id = :id AND archived_at IS NOT NULL', ['id' => $taken]), $this->attempts($t, $taken), $this->rows('quiz_answers', 'tenant_id = :t', ['t' => $t]),
            count($this->outbox($t)), count($this->outbox($t, EventRegistry::QUIZ_PASSED)), $this->rows('quiz_options', 'tenant_id = :t', ['t' => $t]),
        ], 'attempts, answers, key and events kept');
        $this->assertSame([2, 70], $this->xp($t, $u), 'rewards kept');
        $this->assertSame([], array_column($this->catalog($t)->catalog(), 'id'), 'hidden from the admin list');
        $this->assertNull($this->card($t, $u, $taken), 'and from learners');
        $this->refused(fn() => $this->learnerView($t)->start($taken, self::learner($t, 2)), CatalogException::NOT_FOUND);
        $this->refused(fn() => $this->catalog($t)->delete($taken, self::ADMIN), CatalogException::NOT_FOUND);
        $this->assertSame(['quiz.created', 'quiz.created', 'quiz.deleted', 'quiz.archived'], array_column(self::db($t)->select('SELECT action FROM {audit_log} WHERE {tenant} AND target_type = :e ORDER BY id', ['e' => 'quiz']), 'action'));
    }

    public function testCloseAndActivateDecideWhetherLearnersMayTakeTheQuiz(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $id = $this->quiz($t);
        $run = $this->learnerView($t)->start($id, $u);
        $this->catalog($t)->close($id, self::ADMIN);
        $this->assertSame('Closed', (new QuizPresenter($this->catalog($t), self::db($t)))->rows()[0]['status']);
        $this->refused(fn() => $this->learnerView($t)->start($id, $u), CatalogException::CONFLICT);
        $this->refused(fn() => $this->learnerView($t)->submit($id, $u, $run['run'], $this->answers($t, $id, 3)), CatalogException::CONFLICT);
        $this->assertSame([0, 'closed'], [$this->attempts($t, $id), $this->card($t, $u, $id)['state']]);
        $this->refused(fn() => $this->catalog($t)->close($id, self::ADMIN), CatalogException::CONFLICT);
        $this->catalog($t)->activate($id, self::ADMIN);
        $this->assertSame('recorded', $this->take($t, $id, $u, 3)['status']);
        $this->refused(fn() => $this->catalog($t)->activate($id, self::ADMIN), CatalogException::CONFLICT);
        $this->catalog($t)->close($id, self::ADMIN);
        $this->refused(fn() => $this->catalog($t, '2026-04-02 09:00:00')->activate($id, self::ADMIN), CatalogException::CONFLICT); // past its end date
        $scheduled = $this->quiz($t, ['start_date' => '2026-03-20']);
        $this->assertSame('upcoming', $this->card($t, $u, $scheduled)['state']);
        $this->refused(fn() => $this->learnerView($t)->start($scheduled, $u), CatalogException::CONFLICT);
    }

    // ------------------------------------------------------------------ answer-key security

    public function testTheLearnerNeverReceivesTheAnswerKeyBeforeOrAfterSubmitting(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $id = $this->quiz($t);
        $view = $this->learnerView($t);
        $board = $view->board($u);
        $run = $view->start($id, $u);
        $this->assertSame([3, ['id', 'label']], [count($run['quiz']['questions']), array_keys($run['quiz']['questions'][0]['options'][0])], 'questions carry option ids and labels only');
        $this->assertSame(['id', 'prompt', 'options'], array_keys($run['quiz']['questions'][0]));
        $result = $view->submit($id, $u, $run['run'], $this->answers($t, $id, 1));
        $after = $view->board($u);
        $rightIds = array_map(static fn($k) => $k[1], $this->key($t, $id));
        foreach (['board' => $board, 'start' => $run, 'submit' => $result, 'board after' => $after] as $what => $payload) {
            $json = json_encode($payload);
            foreach (['is_correct', '"correct"', 'answer_key', '"key"', 'explanation'] as $needle) {
                $this->assertStringNotContainsString($needle, $json, "$what must not carry $needle");
            }
        }
        $this->assertStringNotContainsString('"questions"', json_encode($board), 'the page carries no questions at all');
        $this->assertSame(['attempt', 'score', 'max_score', 'pct', 'passed', 'perfect', 'xp_earned'], array_keys($result['result']), 'the result is score and pass / fail only');
        $this->assertNotEmpty($rightIds);
    }

    // ------------------------------------------------------------------ scoring and validation

    public function testScoringIsServerSideAndRequestClaimsAreNeverRead(): void
    {
        $t = self::freshTenant();
        $id = $this->quiz($t);
        $cases = [0 => [0, false, false], 1 => [33, false, false], 2 => [66, true, false], 3 => [100, true, true]];
        foreach ($cases as $right => [$pct, $passed, $perfect]) {
            $u = self::learner($t, $right + 1);
            $r = $this->take($t, $id, $u, $right)['result'];
            $this->assertSame([$right, 3, $pct, $passed, $perfect], [$r['score'], $r['max_score'], $r['pct'], $r['passed'], $r['perfect']], "$right right");
            $stored = self::db($t)->selectOne('SELECT attempt_number, status, correct_count, score, max_score, score_pct, passed, is_perfect, question_count FROM {quiz_attempts} WHERE {tenant} AND quiz_id = :q AND user_id = :u', ['q' => $id, 'u' => $u]);
            $this->assertSame([1, 'completed', $right, $right, 3, $pct, (int)$passed, (int)$perfect, 3], [(int)$stored['attempt_number'], $stored['status'], (int)$stored['correct_count'], (int)$stored['score'], (int)$stored['max_score'], (int)$stored['score_pct'], (int)$stored['passed'], (int)$stored['is_perfect'], (int)$stored['question_count']]);
        }
        $this->assertSame(6, $this->rows('quiz_answers', 'tenant_id = :t AND is_correct = 1', ['t' => $t]), 'per-answer correctness is the server\'s');
        // Forged claims next to the answers are not answers: refused, nothing stored.
        $u = self::learner($t, 9);
        $view = $this->learnerView($t);
        $run = $view->start($id, $u);
        foreach (['score' => 100, 'pct' => 100, 'passed' => 1, 'correct' => 1, 'points' => 3] as $claim => $value) {
            $this->refused(fn() => $view->submit($id, $u, $run['run'], $this->answers($t, $id, 0) + [$claim => $value]), CatalogException::INVALID);
        }
        $this->assertSame(0, $this->attempts($t, $id, $u));
        $this->assertSame(0, $view->submit($id, $u, $run['run'], $this->answers($t, $id, 0))['result']['pct'], 'all wrong is 0% whatever was claimed');
    }

    public function testAnswersMustBeExactlyOneOptionOfEachQuestionOfThisQuiz(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $id = $this->quiz($t);
        $other = $this->quiz($t);
        $foreignTenant = self::freshTenant();
        $foreign = $this->quiz($foreignTenant);
        $k = $this->key($t, $id);
        $good = $this->answers($t, $id, 3);
        [$q1, $q2, $q3] = array_column($k, 0);
        $bad = [
            'nothing' => [], 'not a list' => 'all',
            'a missing answer' => [$q1 => $k[0][1], $q2 => $k[1][1]],
            'an unknown question' => $good + [999999 => 1],
            'an option of another question' => [$q1 => $k[1][1]] + $good,
            'an option of another quiz' => [$q1 => $this->key($t, $other)[0][1]] + $good,
            'an option of another tenant' => [$q1 => $this->key($foreignTenant, $foreign)[0][1]] + $good,
            'a question of another quiz too' => $good + [$this->key($t, $other)[0][0] => $this->key($t, $other)[0][1]],
            'two options for one question' => [$q1 => [$k[0][1], $k[0][2]]] + $good,
            'not an id' => [$q1 => '1 OR 1=1'] + $good,
            'a negative id' => [$q1 => -5] + $good,
            'a key that is not a question id' => ['first' => $k[0][1]] + $good,
        ];
        $view = $this->learnerView($t);
        $run = $view->start($id, $u);
        foreach ($bad as $name => $answers) {
            $this->refused(fn() => $view->submit($id, $u, $run['run'], $answers), CatalogException::INVALID);
            $this->assertSame(0, $this->attempts($t, $id), $name);
        }
        $this->refused(fn() => $view->submit($id, $u, $run['run'], $this->answers($t, $other, 3)), CatalogException::INVALID); // all questions of another quiz
        $this->assertSame([[], 0], [$this->outbox($t), $this->attempts($t, $other)]);
        $this->assertSame(100, $view->submit($id, $u, $run['run'], array_map('strval', $good))['result']['pct'], 'ids as strings are fine');
        $this->assertSame([0, 0], [$this->attempts($foreignTenant, $foreign), $this->attempts($t, $other)]);
    }

    // ------------------------------------------------------------------ attempts

    public function testTheAttemptLimitAndAPassEndTheQuizForTheLearner(): void
    {
        $t = self::freshTenant();
        [$u, $v] = [self::learner($t), self::learner($t, 2)];
        $id = $this->quiz($t, ['attempts_allowed' => '2']);
        $this->assertSame([1, 'available'], [$this->learnerView($t)->start($id, $u)['run']->attempt, $this->card($t, $u, $id)['state']]);
        $this->take($t, $id, $u, 1);
        $this->assertSame(['retry', 1, 33], [$this->card($t, $u, $id)['state'], $this->card($t, $u, $id)['attempts_left'], $this->card($t, $u, $id)['best_score']]);
        $this->take($t, $id, $u, 0);
        $card = $this->card($t, $u, $id);
        $this->assertSame(['exhausted', 'completed', 0, 2, 33], [$card['state'], $card['group'], $card['attempts_left'], $card['attempts_used'], $card['best_score']]);
        $e = $this->refused(fn() => $this->learnerView($t)->start($id, $u), CatalogException::CONFLICT);
        $this->assertStringContainsString('no attempts left', $e->getMessage());
        $this->refused(fn() => $this->learnerView($t)->submit($id, $u, $this->serverRun($t, $id, $u, 3), $this->answers($t, $id, 3)), CatalogException::CONFLICT); // a forged third attempt
        $this->assertSame(2, $this->attempts($t, $id, $u));

        $this->take($t, $id, $v, 2);
        $this->assertSame('passed', $this->card($t, $v, $id)['state']);
        $this->assertStringContainsString('already passed', $this->refused(fn() => $this->learnerView($t)->start($id, $v), CatalogException::CONFLICT)->getMessage(), 'the approved UI offers no retry after a pass');
        $this->refused(fn() => $this->learnerView($t)->submit($id, $v, $this->serverRun($t, $id, $v, 2), $this->answers($t, $id, 3)), CatalogException::CONFLICT);
        $this->assertSame(1, $this->attempts($t, $id, $v));
    }

    public function testForgedAttemptNumbersCannotSkipOrReopenAttempts(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $id = $this->quiz($t);
        $view = $this->learnerView($t);
        foreach ([0, -1, 2, 99] as $n) {
            $this->refused(fn() => $view->submit($id, $u, $this->serverRun($t, $id, $u, $n), $this->answers($t, $id, 3)), CatalogException::CONFLICT);
        }
        $this->assertSame(0, $this->attempts($t, $id));
        $first = $this->take($t, $id, $u, 1);
        $again = $view->submit($id, $u, $this->serverRun($t, $id, $u, 1), $this->answers($t, $id, 3));
        $this->assertSame(['already', 33, 1], [$again['status'], $again['result']['pct'], $again['result']['attempt']], 'attempt 1 stands: a replay with better answers changes nothing');
        $this->assertSame([1, 1, []], [$this->attempts($t, $id), count($this->outbox($t)), $this->outbox($t, EventRegistry::QUIZ_PASSED)]);
        $this->assertSame('recorded', $first['status']);
    }

    public function testAReplayedSubmissionReturnsTheStoredAttemptAndPaysOnce(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $id = $this->quiz($t);
        $view = $this->learnerView($t);
        $run = $view->start($id, $u);
        $answers = $this->answers($t, $id, 3);
        $this->assertSame('recorded', $view->submit($id, $u, $run['run'], $answers)['status']);
        foreach (['double click', 'refresh', 'network retry'] as $why) {
            $replay = $view->submit($id, $u, $run['run'], $answers);
            $this->assertSame(['already', 100], [$replay['status'], $replay['result']['pct']], $why);
        }
        $this->catalog($t)->close($id, self::ADMIN);
        $this->assertSame('already', $view->submit($id, $u, $run['run'], $answers)['status'], 'even once the quiz has closed');
        $this->assertSame([1, 1, 1, [2, 70]], [$this->attempts($t, $id), count($this->outbox($t)), count($this->outbox($t, EventRegistry::QUIZ_PASSED)), $this->xp($t, $u)]);
        $this->assertSame(3, $this->rows('quiz_answers', 'tenant_id = :t', ['t' => $t]));
    }

    public function testACompletedAttemptAndItsAnswersAreImmutable(): void
    {
        $t = self::freshTenant();
        $id = $this->quiz($t);
        $this->take($t, $id, self::learner($t), 1);
        foreach (['quiz_attempts', 'quiz_answers'] as $table) {
            try {
                self::db($t)->update($table, [$table === 'quiz_attempts' ? 'score_pct' : 'is_correct' => 1], 'id > :z', ['z' => 0]);
                $this->fail("$table must refuse updates");
            } catch (\LogicException $e) {
                $this->assertStringContainsString('append-only', $e->getMessage());
            }
            try {
                self::db($t)->execute('DELETE FROM {' . $table . '} WHERE {tenant}');
                $this->fail("$table must refuse deletes");
            } catch (\LogicException $e) {
                $this->assertStringContainsString('append-only', $e->getMessage());
            }
        }
        $this->assertSame(33, (int)self::db($t)->scalar('SELECT score_pct AS n FROM {quiz_attempts} WHERE {tenant}'));
    }

    // ------------------------------------------------------------------ transaction and outbox

    public function testTheAttemptAndItsEventsCommitOrRollBackTogether(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $id = $this->quiz($t);
        try {
            self::db($t)->transaction(function () use ($t, $id, $u): void {
                $this->take($t, $id, $u, 3);
                throw new \RuntimeException('a later step failed');
            });
            $this->fail('expected the failure');
        } catch (\RuntimeException $e) {
            $this->assertSame('a later step failed', $e->getMessage());
        }
        $this->assertSame([0, 0, [], [], [0, 0]], [$this->attempts($t, $id), $this->rows('quiz_answers', 'tenant_id = :t', ['t' => $t]), $this->outbox($t), $this->outbox($t, EventRegistry::QUIZ_PASSED), $this->xp($t, $u)], 'no attempt, no answers, no events, no reward');
        $this->take($t, $id, $u, 3);
        $this->assertSame([1, 1, 1], [$this->attempts($t, $id), count($this->outbox($t)), count($this->outbox($t, EventRegistry::QUIZ_PASSED))]);
    }

    public function testIfAQuizEventCannotBeStoredTheAttemptIsNotStoredEither(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 8);
        $id = $this->quiz($t);
        // The outbox refuses this learner's quiz.passed rows (a database trigger): the submission must fail as a whole.
        $kind = self::$connection->kind;
        self::$raw->exec($kind === 'mssql'
            ? "CREATE TRIGGER gmf_test_fail_outbox ON learning_gamification_event_outbox AFTER INSERT AS BEGIN IF EXISTS (SELECT 1 FROM inserted WHERE user_id = $u AND event_name = 'quiz.passed') THROW 50001, 'outbox unavailable', 1; END"
            : "CREATE TRIGGER gmf_test_fail_outbox BEFORE INSERT ON learning_gamification_event_outbox FOR EACH ROW BEGIN IF NEW.user_id = $u AND NEW.event_name = 'quiz.passed' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'outbox unavailable'; END IF; END");
        try {
            $this->take($t, $id, $u, 3);
            $this->fail('the submission must fail when its events cannot be stored');
        } catch (\Plugin\Gamification\Infrastructure\DbException $e) {
            if ($kind !== 'mssql') { // Tangerine365's SQL Server driver does not pass the server message through
                $this->assertStringContainsString('outbox unavailable', $e->getMessage() . ' ' . ($e->getPrevious() ? $e->getPrevious()->getMessage() : ''));
            }
        } finally {
            self::$raw->exec('DROP TRIGGER gmf_test_fail_outbox');
        }
        $this->assertSame([0, 0, []], [$this->attempts($t, $id), $this->rows('quiz_answers', 'tenant_id = :t', ['t' => $t]), $this->outbox($t)], 'no attempt and no quiz.completed without its quiz.passed');
        $this->assertSame('recorded', $this->take($t, $id, $u, 3)['status'], 'the learner can submit once the outbox is back');
    }

    public function testEventsCarryTheAttemptIdentityTheServerScoreAndTheSubmissionTime(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $id = $this->quiz($t);
        $this->take($t, $id, $u, 1, '2026-03-10 09:15:00');
        $this->take($t, $id, $u, 3, '2026-03-12 18:30:05');
        $attempts = array_map('intval', array_column(self::db($t)->select('SELECT id FROM {quiz_attempts} WHERE {tenant} AND quiz_id = :q ORDER BY attempt_number', ['q' => $id]), 'id'));
        $completed = $this->outbox($t);
        $passed = $this->outbox($t, EventRegistry::QUIZ_PASSED);
        $this->assertSame(['attempt:' . $attempts[0], 'attempt:' . $attempts[1]], array_column($completed, 'occurrence'), 'fail then pass: two quiz.completed');
        $this->assertSame(['attempt:' . $attempts[1]], array_column($passed, 'occurrence'), 'one quiz.passed, for the passing attempt');
        $this->assertSame(['2026-03-10 09:15:00', '2026-03-12 18:30:05'], array_map(static fn($r) => substr((string)$r['occurred_at'], 0, 19), $completed));
        $this->assertSame(['quiz:' . $id, 'quiz:' . $id], array_column($completed, 'source_ref'));
        $this->assertSame(['quiz_id' => $id, 'score' => 33.0, 'attempt' => 1, 'perfect' => false, 'passed' => false], json_decode((string)$completed[0]['fields_json'], true), 'trusted bounded values, no answers');
        $this->assertSame(['quiz_id' => $id, 'score' => 100.0, 'attempt' => 2, 'perfect' => true], json_decode((string)$passed[0]['fields_json'], true));
        $this->assertSame(['processed', 'processed'], array_column($completed, 'status'));
        $this->assertSame([2, 1], [
            $this->rows('event_log', 'tenant_id = :t AND event_name = :e', ['t' => $t, 'e' => EventRegistry::QUIZ_COMPLETED]),
            $this->rows('event_log', 'tenant_id = :t AND event_name = :e', ['t' => $t, 'e' => EventRegistry::QUIZ_PASSED]),
        ], 'RuleEngine logged each delivered event once (Event Log)');
    }

    // ------------------------------------------------------------------ rewards

    public function testRewardsXpOnlyBadgeOnlyXpAndBadgeAndNone(): void
    {
        $t = self::freshTenant();
        $badge = $this->badge($t);
        $cases = [
            'quiz reward only' => [['xp_reward' => '25', 'perfect_bonus' => '0'], null, null, [1, 25], 0],
            'rule on quiz.passed: XP only' => [['xp_reward' => '0', 'perfect_bonus' => '0'], EventRegistry::QUIZ_PASSED, [['type' => 'xp', 'amount' => '40']], [1, 40], 0],
            'rule on quiz.completed: badge only' => [['xp_reward' => '0', 'perfect_bonus' => '0'], EventRegistry::QUIZ_COMPLETED, [['type' => 'badge', 'badge' => (string)$badge]], [0, 0], 1],
            'rule: XP + badge, plus the quiz reward and perfect bonus' => [['xp_reward' => '10', 'perfect_bonus' => '5'], EventRegistry::QUIZ_PASSED, [['type' => 'xp', 'amount' => '40'], ['type' => 'badge', 'badge' => (string)$badge]], [3, 55], 1],
            'quiz badge only' => [['xp_reward' => '0', 'perfect_bonus' => '0', 'badge' => (string)$badge], null, null, [0, 0], 1],
            'nothing: the attempt is still valid' => [['xp_reward' => '0', 'perfect_bonus' => '0'], null, null, [0, 0], 0],
        ];
        $i = 1;
        foreach ($cases as $name => [$quiz, $event, $rewards, $xp, $badges]) {
            $u = self::learner($t, $i++);
            $id = $this->quiz($t, $quiz);
            $ruleId = $rewards ? $this->rule($t, $event, $rewards, ['conditions' => [['field' => 'quiz_id', 'operator' => 'equals', 'value' => (string)$id]]]) : null;
            $this->assertSame('recorded', $this->take($t, $id, $u, 3)['status'], $name);
            $this->assertSame([$xp, $badges], [$this->xp($t, $u), $this->badges($t, $u)], $name);
            // A redelivery pays nothing more.
            $attempt = (int)self::db($t)->scalar('SELECT id AS n FROM {quiz_attempts} WHERE {tenant} AND quiz_id = :q', ['q' => $id]);
            (new QuizRewardService(self::db($t)))->onEvent(NormalizedEvent::create(EventRegistry::QUIZ_PASSED, $u, self::utc(self::NOW), ['quiz_id' => $id, 'score' => 100, 'attempt' => 1, 'perfect' => true], 'attempt:' . $attempt));
            $this->assertSame([$xp, $badges], [$this->xp($t, $u), $this->badges($t, $u)], "$name: once");
            if ($ruleId) {
                (new RuleCatalogService(self::db($t)))->setActive($ruleId, false, self::ADMIN);
            }
        }
    }

    public function testFailThenPassPaysTheQuizRewardOnceAndRulesFollowTheirFrequency(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $id = $this->quiz($t, ['xp_reward' => '50', 'perfect_bonus' => '20']);
        $this->rule($t, EventRegistry::QUIZ_COMPLETED, [['type' => 'xp', 'amount' => '3']]);
        $this->rule($t, EventRegistry::QUIZ_PASSED, [['type' => 'xp', 'amount' => '7']], ['frequency' => 'once']);
        $failed = $this->take($t, $id, $u, 1);
        $this->assertSame([false, 0, [1, 3]], [$failed['result']['passed'], $failed['result']['xp_earned'], $this->xp($t, $u)], 'a failed attempt earns only the completion rule');
        $passed = $this->take($t, $id, $u, 2);
        $this->assertSame([true, 50], [$passed['result']['passed'], $passed['result']['xp_earned']], 'the pass reward; no perfect bonus at 66%');
        $this->assertSame([2, 1], [count($this->outbox($t)), count($this->outbox($t, EventRegistry::QUIZ_PASSED))], 'two quiz.completed, one quiz.passed');
        $this->assertSame([4, 3 + 3 + 7 + 50], $this->xp($t, $u));
        $card = $this->card($t, $u, $id);
        $this->assertSame(['passed', '+50 XP earned', 66, 2], [$card['state'], $card['earned_label'], $card['best_score'], $card['attempts_used']]);
    }

    public function testPassingTwiceKeepsBothEventsAndThePerQuizRewardOnce(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $id = $this->quiz($t, ['xp_reward' => '50', 'perfect_bonus' => '20']);
        $every = $this->rule($t, EventRegistry::QUIZ_PASSED, [['type' => 'xp', 'amount' => '5']]);
        $this->take($t, $id, $u, 2);
        // The approved UI ends a quiz at its first pass; a second passing attempt
        // can still exist (e.g. recorded before an admin raised the limit). Its
        // events are delivered like any other: nothing suppresses them.
        $repo = new QuizRepository(self::db($t));
        $second = self::db($t)->transaction(fn(): int => $repo->addAttempt($id, $u, 2, '2026-03-11 10:00:00', '2026-03-11 10:02:00', ['question_count' => 3, 'correct_count' => 3, 'score' => 3, 'max_score' => 3, 'pct' => 100, 'passed' => true, 'perfect' => true, 'answers' => []]));
        $outbox = new OutboxRepository(self::db($t));
        $at = self::utc('2026-03-11 10:02:00');
        $fields = ['quiz_id' => $id, 'score' => 100, 'attempt' => 2, 'perfect' => true];
        $ids = [$outbox->enqueue(NormalizedEvent::create(EventRegistry::QUIZ_COMPLETED, $u, $at, $fields + ['passed' => true], 'attempt:' . $second), 'gamification.quiz', $at),
            $outbox->enqueue(NormalizedEvent::create(EventRegistry::QUIZ_PASSED, $u, $at, $fields, 'attempt:' . $second), 'gamification.quiz', $at)];
        $this->processor()->processIds($ids);
        $this->assertSame([2, 2], [count($this->outbox($t)), count($this->outbox($t, EventRegistry::QUIZ_PASSED))], 'both attempts produced both events');
        $this->assertSame(2, $this->rows('xp_ledger', 'tenant_id = :t AND user_id = :u AND rule_id = :r', ['t' => $t, 'u' => $u, 'r' => $every]), 'a repeatable rule pays per passing attempt');
        $this->assertSame(50, (int)self::db($t)->scalar('SELECT SUM(applied_amount) AS n FROM {xp_ledger} WHERE {tenant} AND user_id = :u AND source_type = :s AND description LIKE :d', ['u' => $u, 's' => 'quiz', 'd' => 'Quiz passed%']), 'the quiz pass reward stays once per learner');
        $this->assertSame(20, (int)self::db($t)->scalar('SELECT SUM(applied_amount) AS n FROM {xp_ledger} WHERE {tenant} AND user_id = :u AND source_type = :s AND description LIKE :d', ['u' => $u, 's' => 'quiz', 'd' => 'Perfect score%']), 'the perfect bonus paid for the perfect attempt, once');
    }

    public function testForgedQuizEventsPayNothing(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $id = $this->quiz($t, ['xp_reward' => '99', 'perfect_bonus' => '9']);
        $service = new QuizRewardService(self::db($t));
        $forge = static fn(int $user, string $occurrence, array $f = []): NormalizedEvent => NormalizedEvent::create(EventRegistry::QUIZ_PASSED, $user, self::utc(self::NOW), $f + ['quiz_id' => $id, 'score' => 100, 'attempt' => 1, 'perfect' => true], $occurrence);
        $service->onEvent($forge($u, 'attempt:424242'));
        $this->take($t, $id, self::learner($t, 2), 3);
        $this->take($t, $id, self::learner($t, 3), 1);
        [$theirs, $failed] = array_map('intval', array_column(self::db($t)->select('SELECT id FROM {quiz_attempts} WHERE {tenant} AND quiz_id = :q ORDER BY id', ['q' => $id]), 'id'));
        $service->onEvent($forge($u, 'attempt:' . $theirs));
        $service->onEvent($forge(self::learner($t, 3), 'attempt:' . $failed));
        $service->onEvent($forge(self::learner($t, 2), 'attempt:' . $theirs, ['quiz_id' => $this->quiz($t)]));
        $this->assertSame([[0, 0], [0, 0]], [$this->xp($t, $u), $this->xp($t, self::learner($t, 3))], 'no attempt, another learner\'s attempt or a failed attempt pays nothing - whatever the event claims');
        $this->assertSame([2, 108], $this->xp($t, self::learner($t, 2)), 'the real passer was paid once');
        $other = self::freshTenant();
        (new QuizRewardService(self::db($other)))->onEvent($forge(self::learner($other), 'attempt:' . $theirs));
        $this->assertSame([0, 0], $this->xp($other, self::learner($other)), 'nor in another tenant');
    }

    public function testAFailedRewardRetriesAndIsPaidOnceWhileTheAttemptStands(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $id = $this->quiz($t, ['xp_reward' => '35', 'perfect_bonus' => '0']);
        $this->rule($t, EventRegistry::QUIZ_PASSED, [['type' => 'xp', 'amount' => '5']]);
        $fail = 2;
        $flaky = self::subscribers('UTC', static function (Db $s) use (&$fail): EventSubscriber {
            return new class ($s, $fail) implements EventSubscriber {
                private QuizRewardService $inner;
                private int $fail;

                public function __construct(Db $db, int &$fail)
                {
                    $this->inner = new QuizRewardService($db);
                    $this->fail = &$fail;
                }

                public function onEvent(NormalizedEvent $event): array
                {
                    if ($event->name() === EventRegistry::QUIZ_PASSED && $this->fail-- > 0) {
                        throw new \RuntimeException('reward store unavailable');
                    }
                    return $this->inner->onEvent($event);
                }
            };
        });
        $log = [];
        $result = $this->take($t, $id, $u, 3, self::NOW, $this->inline($flaky, $log));
        $this->assertSame(['recorded', true, 0], [$result['status'], $result['result']['passed'], $result['result']['xp_earned']], 'the attempt stands; the reward is not shown before it is paid');
        $this->assertSame([1, 'pending'], [$this->attempts($t, $id), $this->outbox($t, EventRegistry::QUIZ_PASSED)[0]['status']], 'the event waits for a retry');
        $this->assertSame([1, 5], $this->xp($t, $u), 'the rule ran; the quiz reward did not');
        $this->assertStringContainsString('reward store unavailable', implode("\n", $log));
        $later = static fn(int $minutes): callable => static fn(): \DateTimeImmutable => new \DateTimeImmutable('+' . $minutes . ' minutes', new \DateTimeZone('UTC'));
        $this->processor($flaky, $later(2))->run(10, 30.0, 10);
        $this->processor($flaky, $later(10))->run(10, 30.0, 10);
        $this->processor(null, $later(120))->run(10, 30.0, 10);
        $this->assertSame([[2, 40], 'processed', 1], [$this->xp($t, $u), $this->outbox($t, EventRegistry::QUIZ_PASSED)[0]['status'], $this->rows('event_log', 'tenant_id = :t AND event_name = :e AND result = :r', ['t' => $t, 'e' => EventRegistry::QUIZ_PASSED, 'r' => 'rewarded'])], 'paid once; the rule not paid again');
        $this->assertSame([1, 'completed', 100], [$this->attempts($t, $id), self::db($t)->scalar('SELECT status AS s FROM {quiz_attempts} WHERE {tenant}'), (int)self::db($t)->scalar('SELECT score_pct AS n FROM {quiz_attempts} WHERE {tenant}')], 'never reopened or erased');
        $this->assertSame('+35 XP earned', $this->card($t, $u, $id)['earned_label']);
    }

    public function testFrequencyUsesTheSubmissionTimeNotTheProcessingTime(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $this->rule($t, EventRegistry::QUIZ_COMPLETED, [['type' => 'xp', 'amount' => '7']], ['frequency' => 'once_per_day']);
        $late = $this->quiz($t, ['xp_reward' => '0', 'perfect_bonus' => '0']);
        $early = $this->quiz($t, ['xp_reward' => '0', 'perfect_bonus' => '0']);
        $same = $this->quiz($t, ['xp_reward' => '0', 'perfect_bonus' => '0']);
        $queue = static function (Db $db, array $ids): void {
        }; // the worker processes them later
        $this->take($t, $late, $u, 1, '2026-03-10 23:59:59', $queue);
        $this->take($t, $early, $u, 1, '2026-03-11 00:00:00', $queue);
        $this->take($t, $same, $u, 1, '2026-03-11 09:00:00', $queue);
        $this->assertSame([0, 0], $this->xp($t, $u));
        $this->processor()->run(10, 30.0, 10); // processed today: long after midnight
        $this->assertSame(['processed', 'processed', 'processed'], array_column($this->outbox($t), 'status'));
        $this->assertSame([2, 14], $this->xp($t, $u), 'the daily rule pays on 10 March and once on 11 March');
    }

    // ------------------------------------------------------------------ challenges

    public function testQuizChallengesProgressFromQuizCompletedAndQuizPassed(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $completed = $this->challenge($t, ['trigger' => EventRegistry::QUIZ_COMPLETED, 'xp' => '100']);
        $passed = $this->challenge($t, ['trigger' => EventRegistry::QUIZ_PASSED, 'xp' => '40']);
        [$a, $b] = [$this->quiz($t, ['xp_reward' => '0', 'perfect_bonus' => '0']), $this->quiz($t, ['xp_reward' => '0', 'perfect_bonus' => '0'])];
        $this->take($t, $a, $u, 0);
        $this->take($t, $a, $u, 1);
        $this->assertSame([[1, false], [0, false]], [$this->progress($t, $completed, $u), $this->progress($t, $passed, $u)], 'two attempts of one quiz: one unit; no pass yet');
        $this->take($t, $a, $u, 2);
        $this->take($t, $b, $u, 3);
        $this->assertSame([[2, true], [2, true]], [$this->progress($t, $completed, $u), $this->progress($t, $passed, $u)]);
        $this->assertSame([2, 140], $this->xp($t, $u), 'each challenge reward, once');
    }

    public function testScoreChallengesUseTheServerScoreOfTheAttempt(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $v = self::learner($t, 2);
        $score = $this->challenge($t, ['type' => 'score', 'trigger' => EventRegistry::QUIZ_COMPLETED, 'target' => '1', 'xp' => '60',
            'conditions' => json_encode([['field' => 'score', 'operator' => 'gte', 'value' => '80']])]);
        $id = $this->quiz($t, ['xp_reward' => '0', 'perfect_bonus' => '0']);
        $this->take($t, $id, $u, 2);
        $this->assertSame([0, false], $this->progress($t, $score, $u), '66% does not reach 80%');
        $this->take($t, $id, $v, 3);
        $this->assertSame([[1, true], [1, 60]], [$this->progress($t, $score, $v), $this->xp($t, $v)], '100% does');
        $this->assertSame([0, 0], $this->xp($t, $u));
    }

    // ------------------------------------------------------------------ dates and learner view

    public function testAvailabilityFollowsTheWindowAndTheLmsTimezone(): void
    {
        $t = self::freshTenant();
        $rome = new \DateTimeZone('Europe/Rome');
        $id = (new QuizCatalogService(self::db($t), self::clock('2026-03-01 00:00:00'), $rome))->create(self::input(['start_date' => '2026-03-29', 'end_date' => '2026-03-30']), self::ADMIN);
        // Rome: CET until 29 March 02:00, then CEST. Window 29 March 00:00 - 30 March 23:59:59 Rome.
        $cases = [
            1 => ['2026-03-28 22:59:59', 409, 'one second before the start'],
            2 => ['2026-03-28 23:00:00', 200, 'exactly the start'],
            3 => ['2026-03-29 01:30:00', 200, 'across the DST jump'],
            4 => ['2026-03-30 21:59:59', 200, 'exactly the end'],
            5 => ['2026-03-30 22:00:00', 409, 'one second after the end'],
        ];
        foreach ($cases as $i => [$utc, $expect, $name]) {
            $view = new QuizAttemptService(self::db($t), new TerminologyService('XP', 'XP'), self::clock($utc), $rome, $this->inline());
            if ($expect === 200) {
                $run = $view->start($id, self::learner($t, $i));
                $this->assertSame('recorded', $view->submit($id, self::learner($t, $i), $run['run'], $this->answers($t, $id, 3))['status'], $name);
            } else {
                $this->refused(fn() => $view->start($id, self::learner($t, $i)), CatalogException::CONFLICT);
                $this->refused(fn() => $view->submit($id, self::learner($t, $i), $this->serverRun($t, $id, self::learner($t, $i), 1, $utc), $this->answers($t, $id, 3)), CatalogException::CONFLICT);
            }
        }
        $this->assertSame('2026-03-29 00:00:00', substr((string)self::db($t)->scalar('SELECT submitted_at AS n FROM {quiz_attempts} WHERE {tenant} AND user_id = :u', ['u' => self::learner($t, 2)]), 0, 19), 'stored in LMS-local time');
        $this->assertSame(3, $this->attempts($t, $id));
    }

    public function testLearnerCardsAreDecidedByTheServer(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $open = $this->quiz($t, ['attempts_allowed' => '1']);
        $upcoming = $this->quiz($t, ['start_date' => '2026-03-20']);
        $closed = $this->quiz($t);
        $this->catalog($t)->close($closed, self::ADMIN);
        $draft = $this->quiz($t);
        self::db($t)->update('quizzes', ['status' => 'draft'], 'id = :id', ['id' => $draft]);
        $board = array_column($this->learnerView($t)->board($u)['quizzes'], null, 'id');
        $this->assertArrayNotHasKey($draft, $board, 'drafts are not shown');
        $this->assertSame(['available', 'upcoming', 'closed'], [$board[$open]['state'], $board[$upcoming]['state'], $board[$closed]['state']]);
        $this->assertSame(['active', 'other', 'other'], [$board[$open]['group'], $board[$upcoming]['group'], $board[$closed]['group']]);
        $this->assertSame([3, 60, 5, 1, 0, '+50 XP', '+20 XP perfect bonus', 'Closes 31 Mar 2026'], [$board[$open]['question_count'], $board[$open]['pass_score'], $board[$open]['time_limit'], $board[$open]['attempts_allowed'], $board[$open]['participants'], $board[$open]['reward_label'], $board[$open]['perfect_label'], $board[$open]['date_label']]);
        $this->take($t, $open, $u, 1, '2026-03-10 12:00:00');
        $card = $this->card($t, $u, $open);
        $this->assertSame(['exhausted', 33, 1, 0, 'Last attempt 10 Mar 2026', null, 1], [$card['state'], $card['best_score'], $card['attempts_used'], $card['attempts_left'], $card['date_label'], $card['earned_label'], $card['participants']]);
        $this->assertSame([['score' => 33, 'date' => '10 Mar 2026', 'time_taken' => 0, 'passed' => false]], $card['attempts']);
        $this->assertSame([], $this->learnerView($t)->board($u)['categories']);
    }

    public function testTimeTakenComesFromTheServerSideStart(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $id = $this->quiz($t);
        $run = $this->learnerView($t, '2026-03-10 12:00:00')->start($id, $u);
        $this->learnerView($t, '2026-03-10 12:03:20')->submit($id, $u, $run['run'], $this->answers($t, $id, 3));
        $this->assertSame(200, $this->card($t, $u, $id)['time_taken'], 'from the start the server recorded to the submission');
        $v = self::learner($t, 2);
        $this->learnerView($t, '2026-03-10 12:05:00')->submit($id, $v, $this->serverRun($t, $id, $v, 1, '2026-03-10 13:00:00'), $this->answers($t, $id, 3));
        $this->assertSame(0, $this->card($t, $v, $id)['time_taken'], 'a start after the submission (clock skew) is never negative');
    }

    // ------------------------------------------------------------------ time limit

    public function testAnUnlimitedQuizHasNoDeadline(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $id = $this->quiz($t, ['time_unit' => 'unlimited', 'time_limit' => '']);
        $run = $this->learnerView($t, '2026-03-10 12:00:00')->start($id, $u);
        $this->assertNull($run['quiz']['seconds_left'], 'no countdown');
        $result = $this->learnerView($t, '2026-03-30 18:00:00')->submit($id, $u, $run['run'], $this->answers($t, $id, 3));
        $this->assertSame(['recorded', 100], [$result['status'], $result['result']['pct']], 'twenty days later, still inside the quiz window');
    }

    public function testATimedQuizAcceptsSubmissionsUpToTheDeadlineSecondIncluded(): void
    {
        $t = self::freshTenant();
        $id = $this->quiz($t, ['time_limit' => '5']);
        $cases = [
            1 => ['2026-03-10 12:00:00', 'recorded', 'immediately after Start'],
            2 => ['2026-03-10 12:04:59', 'recorded', 'one second before the deadline'],
            3 => ['2026-03-10 12:05:00', 'recorded', 'exactly at the deadline'],
            4 => ['2026-03-10 12:05:01', 'expired', 'one second after the deadline'],
            5 => ['2026-03-10 18:00:00', 'expired', 'hours later, the page kept open'],
        ];
        foreach ($cases as $i => [$at, $expect, $name]) {
            $u = self::learner($t, $i);
            $run = $this->learnerView($t, '2026-03-10 12:00:00')->start($id, $u);
            $this->assertSame(300, $run['quiz']['seconds_left'], 'the countdown is the persisted limit');
            $this->assertSame(self::utc('2026-03-10 12:05:00')->getTimestamp(), $run['run']->deadline(300));
            if ($expect === 'recorded') {
                $this->assertSame('recorded', $this->learnerView($t, $at)->submit($id, $u, $run['run'], $this->answers($t, $id, 3))['status'], $name);
            } else {
                $e = $this->refused(fn() => $this->learnerView($t, $at)->submit($id, $u, $run['run'], $this->answers($t, $id, 3)), CatalogException::CONFLICT);
                $this->assertSame(QuizAttemptService::EXPIRED, $e->getMessage(), $name);
            }
        }
        $this->assertSame(3, $this->attempts($t, $id));
    }

    public function testALateSubmissionIsNotScoredAndUsesNoAttempt(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $badge = $this->badge($t);
        $id = $this->quiz($t, ['time_limit' => '5', 'xp_reward' => '50', 'perfect_bonus' => '20', 'badge' => (string)$badge, 'attempts_allowed' => '1']);
        $this->rule($t, EventRegistry::QUIZ_COMPLETED, [['type' => 'xp', 'amount' => '3']]);
        $this->rule($t, EventRegistry::QUIZ_PASSED, [['type' => 'xp', 'amount' => '7']]);
        $challenge = $this->challenge($t, ['trigger' => EventRegistry::QUIZ_COMPLETED, 'target' => '1', 'xp' => '100']);
        $run = $this->learnerView($t, '2026-03-10 12:00:00')->start($id, $u);
        // Late, with forged timing next to the answers: refused as expired before the answers are even read.
        $forged = $this->answers($t, $id, 3) + ['started_at' => '2026-03-10 12:04:00', 'remaining' => 120, 'deadline' => '2026-03-10 23:59:59', 'elapsed' => 10];
        $this->assertSame(QuizAttemptService::EXPIRED, $this->refused(fn() => $this->learnerView($t, '2026-03-10 12:05:01')->submit($id, $u, $run['run'], $forged), CatalogException::CONFLICT)->getMessage());
        $this->assertSame(QuizAttemptService::EXPIRED, $this->refused(fn() => $this->learnerView($t, '2026-03-10 12:05:01')->submit($id, $u, $run['run'], $this->answers($t, $id, 3)), CatalogException::CONFLICT)->getMessage(), 'a replay changes nothing');
        $this->assertSame([0, 0, [], []], [$this->attempts($t, $id), $this->rows('quiz_answers', 'tenant_id = :t', ['t' => $t]), $this->outbox($t), $this->outbox($t, EventRegistry::QUIZ_PASSED)], 'no attempt, no answers, no quiz.completed, no quiz.passed');
        $this->assertSame([[0, 0], 0, [0, false]], [$this->xp($t, $u), $this->badges($t, $u), $this->progress($t, $challenge, $u)], 'no quiz reward, no rule reward, no badge, no challenge progress');
        $card = $this->card($t, $u, $id, '2026-03-10 12:06:00');
        $this->assertSame(['available', 0, 1], [$card['state'], $card['attempts_used'], $card['attempts_left']], 'the card shows the attempt is still available');
        // The policy: an expired run uses no attempt - Start again (the only allowed attempt is still there).
        $again = $this->learnerView($t, '2026-03-10 12:06:00')->start($id, $u);
        $this->assertSame(1, $again['run']->attempt);
        $this->assertSame('recorded', $this->learnerView($t, '2026-03-10 12:07:00')->submit($id, $u, $again['run'], $this->answers($t, $id, 3))['status']);
        $this->assertSame([1, 1, 1, [1, true]], [$this->attempts($t, $id), count($this->outbox($t)), count($this->outbox($t, EventRegistry::QUIZ_PASSED)), $this->progress($t, $challenge, $u)]);
    }

    public function testTheDeadlineIsAbsoluteTimeAcrossDst(): void
    {
        $t = self::freshTenant();
        $rome = new \DateTimeZone('Europe/Rome');
        $id = (new QuizCatalogService(self::db($t), self::clock('2026-03-01 00:00:00'), $rome))->create(self::input(['start_date' => '2026-03-29', 'end_date' => '2026-03-30', 'time_limit' => '5']), self::ADMIN);
        $view = static fn(string $utc) => new QuizAttemptService(self::db($t), new TerminologyService('XP', 'XP'), self::clock($utc), $rome, static function (): void {
        });
        // Started 01:58:00 Rome (00:58 UTC); at 02:00 Rome the clocks jump to 03:00. Five real minutes later is 03:03:00 Rome.
        foreach ([1 => ['2026-03-29 01:03:00', true], 2 => ['2026-03-29 01:03:01', false]] as $i => [$utc, $ok]) {
            $u = self::learner($t, $i);
            $run = $view('2026-03-29 00:58:00')->start($id, $u);
            if ($ok) {
                $this->assertSame('recorded', $view($utc)->submit($id, $u, $run['run'], $this->answers($t, $id, 3))['status'], 'exactly five minutes after the start, across the jump');
            } else {
                $this->refused(fn() => $view($utc)->submit($id, $u, $run['run'], $this->answers($t, $id, 3)), CatalogException::CONFLICT);
            }
        }
        $stored = self::db($t)->selectOne('SELECT started_at, submitted_at FROM {quiz_attempts} WHERE {tenant}');
        $this->assertSame(['2026-03-29 01:58:00', '2026-03-29 03:03:00'], [substr((string)$stored['started_at'], 0, 19), substr((string)$stored['submitted_at'], 0, 19)], 'stored in LMS-local wall time');
    }

    public function testARunIsBoundToItsLearnerQuizAndTenant(): void
    {
        $t = self::freshTenant();
        [$u, $v] = [self::learner($t), self::learner($t, 2)];
        $id = $this->quiz($t);
        $other = $this->quiz($t);
        $run = $this->learnerView($t)->start($id, $u)['run'];
        $answers = $this->answers($t, $id, 3);
        $this->assertSame(QuizAttemptService::RUN_INVALID, $this->refused(fn() => $this->learnerView($t)->submit($id, $v, $run, $answers), CatalogException::CONFLICT)->getMessage(), 'another learner');
        $this->assertSame(QuizAttemptService::RUN_INVALID, $this->refused(fn() => $this->learnerView($t)->submit($other, $u, $run, $answers), CatalogException::CONFLICT)->getMessage(), 'another quiz');
        $foreign = new QuizRun($id, $u, self::freshTenant(), 1, $run->startedAt, $run->fingerprint);
        $this->assertSame(QuizAttemptService::RUN_INVALID, $this->refused(fn() => $this->learnerView($t)->submit($id, $u, $foreign, $answers), CatalogException::CONFLICT)->getMessage(), 'another tenant\'s run');
        $this->assertSame(QuizAttemptService::RUN_INVALID, $this->refused(fn() => $this->learnerView($t)->submit($id, $u, null, $answers), CatalogException::CONFLICT)->getMessage(), 'no run (expired session)');
        $this->assertNull(QuizRun::fromArray(['quiz' => $id, 'user' => $u, 'tenant' => $t, 'attempt' => '1', 'started_at' => $run->startedAt, 'fingerprint' => 'x']), 'a malformed session value is no run');
        $other_tenant = self::freshTenant();
        $this->refused(fn() => $this->learnerView($other_tenant)->submit($id, $u, new QuizRun($id, $u, $other_tenant, 1, $run->startedAt, $run->fingerprint), $answers), CatalogException::NOT_FOUND);
        $this->assertSame(0, $this->attempts($t, $id));
        $this->assertSame('recorded', $this->learnerView($t)->submit($id, $u, $run, $answers)['status'], 'its own learner can');
    }

    public function testAnAdminChangeDuringARunIsNeverScoredAgainst(): void
    {
        $t = self::freshTenant();
        $id = $this->quiz($t, ['time_limit' => '5']);
        $changes = ['time limit' => ['time_limit' => '1'], 'pass score' => ['pass_score' => '90'], 'reward' => ['xp_reward' => '500'], 'perfect bonus' => ['perfect_bonus' => '1'],
            'attempts' => ['attempts_allowed' => '9'], 'answer key' => ['questions' => json_encode([['correct' => 2] + self::QUESTIONS[0], self::QUESTIONS[1], self::QUESTIONS[2]])]];
        $i = 1;
        foreach ($changes as $name => $change) {
            $u = self::learner($t, $i++);
            $run = $this->learnerView($t)->start($id, $u)['run'];
            $this->catalog($t)->update($id, self::input($change + ['title' => 'Same']), self::ADMIN);
            $this->assertStringContainsString('updated', $this->refused(fn() => $this->learnerView($t)->submit($id, $u, $run, $this->answers($t, $id, 3)), CatalogException::CONFLICT)->getMessage(), $name);
            $this->catalog($t)->update($id, self::input(['title' => 'Same', 'time_limit' => '5']), self::ADMIN); // back to the original configuration
        }
        $this->assertSame(0, $this->attempts($t, $id), 'no run was scored against a changed configuration');
        $u = self::learner($t, 9);
        $run = $this->learnerView($t)->start($id, $u)['run'];
        $this->catalog($t)->update($id, self::input(['title' => 'Renamed', 'description' => 'Reworded', 'end_date' => '2026-04-30', 'leaderboard' => '0']), self::ADMIN);
        $this->assertSame('recorded', $this->learnerView($t)->submit($id, $u, $run, $this->answers($t, $id, 3))['status'], 'a title, description, end date or leaderboard change does not invalidate a run');
    }

    public function testConcurrentRequestsAtTheDeadlineNeverBothExpireAndRecord(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $today = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d');
        $id = $this->quiz($t, ['time_limit' => '1', 'start_date' => min($today, '2026-12-30'), 'end_date' => '2026-12-31']);
        $repo = new QuizRepository(self::db($t));
        // Started so that the one-minute deadline falls inside the burst (the workers start in ~2 s, staggered over 2.5 s).
        $deadline = (int)ceil(microtime(true)) + 2;
        $run = new QuizRun($id, $u, $t, 1, $deadline - 60, $repo->fingerprint($repo->find($id)));
        $ops = [];
        foreach ([0, 200, 500, 900, 1400, 2500] as $delay) {
            $ops[] = ['type' => 'quiz_submit', 'quiz' => $id, 'user' => $u, 'run' => $run->toArray(), 'answers' => $this->answers($t, $id, 3), 'now' => null, 'delay_ms' => $delay];
        }
        $results = $this->runConcurrently($t, $ops);
        $outcomes = array_map(static fn($r) => $r['ok'] ? $r['status'] : ($r['error'] === QuizAttemptService::EXPIRED ? 'expired' : json_encode($r)), $results);
        $recorded = count(array_keys($outcomes, 'recorded', true));
        $expired = count(array_keys($outcomes, 'expired', true));
        $this->assertSame(count($ops), $recorded + $expired + count(array_keys($outcomes, 'already', true)), json_encode($outcomes));
        $this->assertTrue(($recorded === 1 && $expired === 0) || ($recorded === 0 && $expired === count($ops)), 'one run: recorded once (the rest "already"), or expired for every request - never both: ' . json_encode($outcomes));
        $this->assertSame([$recorded, $recorded], [$this->attempts($t, $id), count($this->outbox($t))]);

        // A second learner's run whose deadline passed just before the burst: every request expires, nothing is stored.
        $v = self::learner($t, 2);
        $late = new QuizRun($id, $v, $t, 1, (int)floor(microtime(true)) + 1 - 60, $repo->fingerprint($repo->find($id)));
        $ops = array_map(fn($delay) => ['type' => 'quiz_submit', 'quiz' => $id, 'user' => $v, 'run' => $late->toArray(), 'answers' => $this->answers($t, $id, 3), 'now' => null, 'delay_ms' => $delay], [0, 0, 100, 300]);
        $results = $this->runConcurrently($t, $ops);
        foreach ($results as $r) {
            $this->assertSame([false, QuizAttemptService::EXPIRED], [$r['ok'], $r['error'] ?? null], json_encode($r));
        }
        $this->assertSame(0, $this->attempts($t, $id, $v));
    }

    // ------------------------------------------------------------------ tenants, overview, admin results

    public function testTenantsAndEnterpriseNeverSeeEachOthersQuizzes(): void
    {
        $a = self::freshTenant();
        $b = self::freshTenant();
        $quiz = $this->quiz($a);
        $ent = $this->quiz(null, ['title' => 'Enterprise quiz ' . self::$seq++]);
        $this->assertSame(1, $this->rows('quizzes', 'tenant_id IS NULL AND id = :id', ['id' => $ent]), 'Enterprise stores tenant_id NULL, never 0');
        $this->take($a, $quiz, self::learner($a), 3);
        $this->take(null, $ent, 77, 3);
        $this->assertSame([1, 3], [$this->rows('quiz_attempts', 'tenant_id IS NULL AND quiz_id = :q', ['q' => $ent]), $this->rows('quiz_answers', 'tenant_id IS NULL AND attempt_id IN (SELECT id FROM learning_gamification_quiz_attempts WHERE quiz_id = :q)', ['q' => $ent])]);
        foreach ([[$b, $quiz, $a], [$b, $ent, null], [null, $quiz, $a], [$a, $ent, null]] as [$scope, $id, $owner]) {
            $user = $scope === null ? 78 : self::learner($scope);
            $this->assertNotContains($id, array_column($this->catalog($scope)->catalog(), 'id'));
            $this->refused(fn() => $this->catalog($scope)->close($id, self::ADMIN), CatalogException::NOT_FOUND);
            $this->refused(fn() => $this->catalog($scope)->update($id, self::input(), self::ADMIN), CatalogException::NOT_FOUND);
            $this->refused(fn() => $this->catalog($scope)->delete($id, self::ADMIN), CatalogException::NOT_FOUND);
            $this->refused(fn() => $this->learnerView($scope)->start($id, $user), CatalogException::NOT_FOUND);
            $this->refused(fn() => $this->learnerView($scope)->submit($id, $user, $this->serverRun($scope, $id, $user, 1), $this->answers($owner, $id, 3)), CatalogException::NOT_FOUND);
            $this->assertNotContains($id, array_column($this->learnerView($scope)->board($user)['quizzes'], 'id'), 'no foreign quiz on the board');
            $repo = new QuizRepository(self::db($scope));
            $attempt = (int)self::db($owner)->scalar('SELECT MAX(id) AS n FROM {quiz_attempts} WHERE {tenant} AND quiz_id = :q', ['q' => $id]);
            $this->assertSame([[], null, [], 0, []], [$repo->questions($id, true), $repo->attempt($attempt), $repo->answersOf($attempt), $repo->attemptCount($id), $repo->stats([$id])], 'questions, options, attempts and answers resolve only through the owning tenant');
        }
        $this->assertSame(3, count($this->key($a, $quiz)));
    }

    public function testALearnerOfAnotherTenantCannotTakeThisTenantsQuiz(): void
    {
        $t = self::freshTenant();
        $id = $this->quiz($t);
        $outsider = self::learner(self::freshTenant());
        $view = $this->learnerView($t);
        $this->assertStringContainsString('not open to you', $this->refused(fn() => $view->start($id, $outsider), CatalogException::CONFLICT)->getMessage());
        $this->refused(fn() => $view->submit($id, $outsider, $this->serverRun($t, $id, $outsider, 1), $this->answers($t, $id, 3)), CatalogException::CONFLICT);
        $this->assertSame([0, []], [$this->attempts($t, $id), $this->outbox($t)]);
        $this->assertSame('recorded', $this->take($t, $id, self::learner($t), 3)['status'], 'a learner of this tenant can');
    }

    public function testAdminResultsAndTheOverviewAggregateInTheDatabase(): void
    {
        $t = self::freshTenant();
        $id = $this->quiz($t);
        $other = $this->quiz($t);
        $this->take($t, $id, self::learner($t, 1), 3);
        $this->take($t, $id, self::learner($t, 2), 1);
        $this->take($t, $id, self::learner($t, 2), 2);
        $this->take($t, $other, self::learner($t, 3), 0);
        $presenter = new QuizPresenter($this->catalog($t), self::db($t));
        $rows = array_column($presenter->rows(), null, 'id');
        $this->assertSame([2, 3, 66], [$rows[$id]['participants'], $rows[$id]['attempts'], $rows[$id]['average_score']], 'average of (100 + 33 + 66) / 3');
        $this->assertSame([1, 0], [$rows[$other]['participants'], $rows[$other]['average_score']]);
        $summary = array_column($presenter->summary(array_values($rows)), 'value', 'key');
        $this->assertSame(['2', '2', '3', '50%'], [$summary['total_quizzes'], $summary['active_quizzes'], $summary['total_participants'], $summary['average_score']]);
        $kpis = (new OverviewMetrics(self::db($t), self::utc('2026-03-20 12:00:00')))->kpis();
        $this->assertSame([0, 4], [$kpis['quiz_participation']['values']['7d'], $kpis['quiz_participation']['values']['30d']], 'the attempts were 10 days earlier');
        $this->assertSame(0, (new OverviewMetrics(self::db(self::freshTenant()), self::utc('2026-03-20 12:00:00')))->kpis()['quiz_participation']['values']['30d']);
    }

    // ------------------------------------------------------------------ concurrency

    public function testConcurrentSubmissionsOfTheSameAttemptScoreOnce(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $id = $this->quiz($t, ['xp_reward' => '15', 'perfect_bonus' => '5']);
        $right = $this->answers($t, $id, 3);
        $wrong = $this->answers($t, $id, 0);
        $run = $this->serverRun($t, $id, $u, 1)->toArray();
        $ops = array_map(static fn($answers) => ['type' => 'quiz_submit', 'quiz' => $id, 'user' => $u, 'run' => $run, 'answers' => $answers, 'now' => self::NOW], [$right, $wrong, $right, $right, $wrong]);
        $results = $this->runConcurrently($t, $ops);
        foreach ($results as $r) {
            $this->assertTrue($r['ok'], json_encode($r));
        }
        $statuses = array_column($results, 'status');
        sort($statuses);
        $this->assertSame(['already', 'already', 'already', 'already', 'recorded'], $statuses, 'one recorded, the others answered with it - no error');
        $winner = array_values(array_filter($results, static fn($r) => $r['status'] === 'recorded'))[0]['result'];
        foreach ($results as $r) {
            $this->assertSame($winner['pct'], $r['result']['pct'], 'every request sees the stored score');
        }
        $passes = $winner['passed'] ? 1 : 0;
        $this->assertSame([1, 3, 1, $passes, $passes ? [2, 20] : [0, 0]], [$this->attempts($t, $id), $this->rows('quiz_answers', 'tenant_id = :t', ['t' => $t]), count($this->outbox($t)), count($this->outbox($t, EventRegistry::QUIZ_PASSED)), $this->xp($t, $u)]);
    }

    public function testConcurrentRequestsCannotExceedTheAttemptLimit(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $id = $this->quiz($t, ['attempts_allowed' => '1']);
        $answers = $this->answers($t, $id, 1);
        $ops = [];
        foreach ([1, 1, 2, 2, 1, 3] as $n) { // several tabs, some claiming later attempt numbers
            $ops[] = ['type' => 'quiz_submit', 'quiz' => $id, 'user' => $u, 'run' => $this->serverRun($t, $id, $u, $n)->toArray(), 'answers' => $answers, 'now' => self::NOW];
        }
        $results = $this->runConcurrently($t, $ops);
        foreach ($results as $r) {
            $this->assertTrue($r['ok'] || $r['code'] === 409, json_encode($r));
        }
        $this->assertSame(1, count(array_filter($results, static fn($r) => $r['ok'] && $r['status'] === 'recorded')));
        $this->assertSame([1, 1], [$this->attempts($t, $id, $u), count($this->outbox($t))], 'never more than the one allowed attempt');
        $this->refused(fn() => $this->learnerView($t)->start($id, $u), CatalogException::CONFLICT);
    }

    public function testAnAdminEditOrCloseWhileLearnersSubmitIsDeterministic(): void
    {
        $t = self::freshTenant();
        $id = $this->quiz($t);
        $answers = $this->answers($t, $id, 3);
        $changed = self::QUESTIONS;
        $changed[0]['correct'] = 2;
        $ops = [['type' => 'quiz_edit', 'quiz' => $id, 'input' => self::input(['questions' => json_encode($changed)]), 'now' => self::NOW]];
        foreach ([1, 2, 3, 4] as $i) {
            $ops[] = ['type' => 'quiz_submit', 'quiz' => $id, 'user' => self::learner($t, $i), 'run' => $this->serverRun($t, $id, self::learner($t, $i), 1)->toArray(), 'answers' => $answers, 'now' => self::NOW];
        }
        $results = $this->runConcurrently($t, $ops);
        $recorded = array_values(array_filter(array_slice($results, 1), static fn($r) => $r['ok']));
        foreach (array_slice($results, 1) as $r) {
            $this->assertTrue($r['ok'] ? $r['status'] === 'recorded' && $r['result']['pct'] === 100 : $r['code'] === 409, json_encode($r));
        }
        if ($results[0]['ok']) {
            $this->assertSame([], $recorded, 'the edit won: every submission of the old version was refused, none scored on a mixed key');
            $this->assertSame(0, $this->attempts($t, $id));
        } else {
            $this->assertNotSame([], $recorded, 'a submission won: the edit was refused because learners had taken the quiz');
            $this->assertArrayHasKey('questions', $results[0]['fields'] ?? [], json_encode($results[0]));
            $this->assertSame(self::QUESTIONS, QuizCatalogService::builderQuestions((new QuizRepository(self::db($t)))->questions($id, true)), 'the key every stored attempt was scored against');
        }
        $this->assertSame(count($recorded), $this->attempts($t, $id));

        // Closing races the same way: every accepted submission is stored, every refused one is not.
        $quiz = $this->quiz($t);
        $ops = [['type' => 'quiz_close', 'quiz' => $quiz, 'now' => self::NOW]];
        foreach ([5, 6, 7, 8, 9] as $i) {
            $ops[] = ['type' => 'quiz_submit', 'quiz' => $quiz, 'user' => self::learner($t, $i), 'run' => $this->serverRun($t, $quiz, self::learner($t, $i), 1)->toArray(), 'answers' => $this->answers($t, $quiz, 2), 'now' => self::NOW];
        }
        $results = $this->runConcurrently($t, $ops);
        $this->assertTrue($results[0]['ok'], json_encode($results[0]));
        $accepted = 0;
        foreach (array_slice($results, 1) as $r) {
            $this->assertTrue($r['ok'] ? $r['status'] === 'recorded' : $r['code'] === 409, json_encode($r));
            $accepted += $r['ok'] ? 1 : 0;
        }
        $this->assertSame($accepted, $this->attempts($t, $quiz));
        $this->assertSame($accepted, count(array_filter($this->outbox($t), static fn($r) => $r['source_ref'] === 'quiz:' . $quiz)));
    }

    /**
     * Streak Tracking S2: a learner's own quiz submission (the learner
     * controller passes the session actor) is an assessment streak day; the
     * same submission without a trusted actor is not - and both pay the quiz
     * rewards exactly alike (rewards ignore the actor).
     */
    public function testALearnersOwnQuizSubmissionIsAStreakDayAndAnUnattributedOneIsNot(): void
    {
        $t = self::freshTenant();
        [$u, $v] = [self::learner($t), self::learner($t, 2)];
        $quiz = $this->quiz($t);
        $production = $this->inline([\Plugin\Gamification\Services\EventSubscribers::class, 'for']); // the production subscribers (StreakTracker included)
        $view = $this->learnerView($t, self::NOW, 'UTC', $production);
        $run = $view->start($quiz, $u);
        $this->assertSame('recorded', $view->submit($quiz, $u, $run['run'], $this->answers($t, $quiz, 3), \Plugin\Gamification\Events\Actor::user($u))['status']);
        $other = $this->learnerView($t, self::NOW, 'UTC', $production);
        $runV = $other->start($quiz, $v);
        $this->assertSame('recorded', $other->submit($quiz, $v, $runV['run'], $this->answers($t, $quiz, 3))['status'], 'no actor supplied: unknown');
        $day = substr(self::NOW, 0, 10);
        $days = static fn(int $user): array => array_map(static fn($r) => [substr((string)$r['d'], 0, 10), (int)$r['c']],
            self::db($t)->select('SELECT activity_date AS d, categories AS c FROM {streak_log} WHERE {tenant} AND user_id = :u', ['u' => $user]));
        $this->assertSame([[$day, \Plugin\Gamification\Streaks\StreakCategory::ASSESSMENT]], $days($u), 'quiz.completed (+ quiz.passed): one assessment day');
        $this->assertSame([], $days($v), 'unattributed submission: fail closed');
        $this->assertSame($this->xp($t, $u), $this->xp($t, $v), 'identical rewards either way');
        $stored = self::db(null)->selectAcrossTenants('SELECT user_id AS u, actor_kind AS k, actor_id AS i FROM {event_outbox} WHERE source_ref = :s ORDER BY id', ['s' => 'quiz:' . $quiz]);
        $this->assertSame([[$u, 'user', $u], [$u, 'user', $u], [$v, null, null], [$v, null, null]], array_map(static fn($r) => [(int)$r['u'], $r['k'], $r['i'] === null ? null : (int)$r['i']], $stored), 'quiz.completed and quiz.passed carry the actor');
    }
}
