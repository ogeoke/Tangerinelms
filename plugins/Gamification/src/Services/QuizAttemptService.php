<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Catalog\CatalogException;
use Plugin\Gamification\Events\Actor;
use Plugin\Gamification\Events\EventRegistry;
use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\DbException;
use Plugin\Gamification\Integration\InlineDelivery;
use Plugin\Gamification\Quizzes\QuizRun;
use Plugin\Gamification\Quizzes\QuizScoring;
use Plugin\Gamification\Quizzes\QuizState;
use Plugin\Gamification\Repositories\LearnerRepository;
use Plugin\Gamification\Repositories\OutboxRepository;
use Plugin\Gamification\Repositories\QuizRepository;

/**
 * The learner side of quizzes (Phase 5C): the Quizzes page view models,
 * starting a run and submitting an attempt. Server-authoritative: what a
 * card shows (open or not, attempts left, the learner's results) is decided
 * here from persisted state, the answer key never leaves the server, and the
 * browser's only input is which option it picked per question.
 *
 * Start (the runner's "Start Quiz") checks the learner may take an attempt
 * and returns the questions WITHOUT any correctness, plus a QuizRun: bound
 * to the learner, tenant, quiz and attempt number (completed attempts + 1),
 * with the trusted server start time and the fingerprint of the quiz's
 * scoring configuration. The caller keeps the run server-side (the
 * learner's session). Nothing is stored in the database: an abandoned or
 * expired run uses no attempt.
 *
 * Submit runs ONE transaction holding the quiz row lock (the lock an admin
 * edit / close takes too), and reads the submission time after the lock:
 * the run must be this learner's run of this quiz in this tenant; state
 * re-checked (active only), the attempt number must be the next one, not
 * passed before, attempts left; the quiz's scoring configuration must be
 * the one the run started on (an admin change meanwhile: 409, start again);
 * a timed quiz must be submitted by its deadline - start + the quiz's time
 * limit, the deadline second included (later: 409 "Quiz time has expired",
 * nothing stored or emitted); the answers validated against the quiz's own
 * questions and options and scored from the stored key; the attempt and its
 * answers stored (immutable), and quiz.completed - plus quiz.passed when the
 * server score passes - queued in the event outbox, occurrence
 * "attempt:<id>", occurred at the submission time. A rollback leaves no
 * attempt and no event; a commit always has both.
 *
 * An attempt is identified by (quiz, learner, attempt number), unique in the
 * database. A second submission of the same attempt - double click, replay,
 * refresh, network retry, another tab started at the same time, a
 * concurrent request - finds the stored attempt and changes nothing
 * ("already"); its stored result is returned. Rewards are never paid here:
 * the outbox delivers the events to RuleEngine, ChallengeEngine and
 * QuizRewardService.
 */
final class QuizAttemptService
{
    public const EXPIRED = 'Quiz time has expired.';
    public const RUN_INVALID = 'This quiz run is no longer valid. Start the quiz again.';

    private Db $db;
    private QuizRepository $quizzes;
    private LearnerRepository $learners;
    private TerminologyService $terms;
    /** @var callable(): \DateTimeImmutable */
    private $clock;
    private \DateTimeZone $timezone;
    /** @var callable(Db, list<int>): void */
    private $deliver;

    public function __construct(Db $db, TerminologyService $terms, ?callable $clock = null, ?\DateTimeZone $timezone = null, ?callable $deliver = null)
    {
        $this->db = $db;
        $this->quizzes = new QuizRepository($db);
        $this->learners = new LearnerRepository($db);
        $this->terms = $terms;
        $this->clock = $clock ?? static fn(): \DateTimeImmutable => new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->timezone = $timezone ?? new \DateTimeZone(date_default_timezone_get());
        $this->deliver = $deliver ?? InlineDelivery::production();
    }

    private function local(\DateTimeImmutable $at): string
    {
        return $at->setTimezone($this->timezone)->format('Y-m-d H:i:s');
    }

    /** @return array{quizzes: list<array>, categories: list<string>} the learner's quizzes (drafts and archived ones never) */
    public function board(int $userId): array
    {
        $now = $this->local(($this->clock)());
        $quizzes = array_values(array_filter($this->quizzes->all(), static fn($q) => $q['status'] !== 'draft'));
        $ids = array_column($quizzes, 'id');
        $mine = $this->quizzes->attemptsOf($userId, $ids);
        $participants = $this->quizzes->participants($ids);
        $earned = $this->quizzes->earned($userId, $ids);
        $items = [];
        foreach ($quizzes as $q) {
            $items[] = $this->card($q, $mine[$q['id']] ?? [], $participants[$q['id']] ?? 0, $earned[$q['id']] ?? 0, $now);
        }
        // The approved page filters by category; quizzes have none, so the filter stays hidden.
        return ['quizzes' => $items, 'categories' => []];
    }

    /**
     * Starts a run: the learner may take an attempt now.
     *
     * @return array{run: QuizRun, quiz: array} the run to keep server-side (bound to this learner, tenant, quiz and attempt, with the trusted start time), and the runner's questions (no answer key)
     * @throws CatalogException 404 / 409
     */
    public function start(int $quizId, int $userId): array
    {
        $at = ($this->clock)();
        $local = $this->local($at);
        $quiz = $this->quizzes->find($quizId);
        if ($quiz === null || $quiz['archived_at'] !== null || $quiz['status'] === 'draft') {
            throw CatalogException::notFound('quiz');
        }
        $attempts = $this->quizzes->attemptsOf($userId, [$quizId])[$quizId] ?? [];
        $this->assertMayAttempt($quiz, $userId, $attempts, $local);
        $questions = $this->quizzes->questions($quizId, false);
        if ($questions === []) {
            throw CatalogException::conflict('This quiz has no questions yet.');
        }
        $run = new QuizRun($quizId, $userId, $this->db->scope()->tenantId(), count($attempts) + 1, $at->getTimestamp(), $this->quizzes->fingerprint($quiz));
        return [
            'run' => $run,
            // seconds_left is display only (the runner's countdown); the server decides expiry at Submit.
            'quiz' => self::runnerQuiz($quiz, $questions) + ['seconds_left' => $quiz['time_limit_seconds']],
        ];
    }

    /**
     * Submits the answers of a started run.
     *
     * @param QuizRun|null $run the run start() returned, kept server-side by the caller (null: none or no longer available)
     * @param mixed $answers question id => option id; nothing else in the request is read
     * @param Actor|null $actor who submits, from server state (the learner controller passes Tangerine365Actor::current()); null = unknown
     * @return array{status: string, result: array, card: array} status "recorded" or "already" (the stored attempt stands)
     * @throws CatalogException 404 / 409 (EXPIRED when the run's time is up) / 422
     */
    public function submit(int $quizId, int $userId, ?QuizRun $run, $answers, ?Actor $actor = null): array
    {
        // The run must be this learner's run of this quiz in this tenant.
        if ($run === null || $run->quizId !== $quizId || $run->userId !== $userId || $run->tenantId !== $this->db->scope()->tenantId() || $run->attempt < 1) {
            if ($this->quizzes->find($quizId) === null) {
                throw CatalogException::notFound('quiz');
            }
            throw CatalogException::conflict(self::RUN_INVALID);
        }
        try {
            [$status, $attemptId, $queued, $local] = $this->db->transaction(fn(): array => $this->record($quizId, $userId, $run, $answers, $actor ?? Actor::unknown()));
        } catch (DbException $e) {
            // A concurrent submission of the same attempt won the unique (quiz, learner, number) race: its result stands.
            $stored = $this->quizzes->attemptNumbered($quizId, $userId, $run->attempt);
            if ($stored === null) {
                throw $e;
            }
            [$status, $attemptId, $queued, $local] = ['already', $stored['id'], [], $this->local(($this->clock)())];
        }
        // Delivered right away once committed; inside a caller's transaction the event worker delivers them.
        if ($queued !== [] && !$this->db->inTransaction()) {
            ($this->deliver)($this->db, $queued);
        }
        $quiz = $this->quizzes->find($quizId) ?? throw CatalogException::notFound('quiz');
        $attempts = $this->quizzes->attemptsOf($userId, [$quizId])[$quizId] ?? [];
        $earned = $this->quizzes->earned($userId, [$quizId])[$quizId] ?? 0;
        $attempt = null;
        foreach ($attempts as $a) {
            if ($a['id'] === $attemptId) {
                $attempt = $a;
            }
        }
        return [
            'status' => $status,
            'result' => self::result($attempt, $earned),
            'card' => $this->card($quiz, $attempts, $this->quizzes->participants([$quizId])[$quizId] ?? 0, $earned, $local),
        ];
    }

    /**
     * Inside the transaction, holding the quiz lock. The submission time is
     * read AFTER the lock is taken, so the lock order is the time order: of
     * two requests of one run, the later one never gets an earlier time, and
     * a run can never end up both expired and recorded.
     *
     * @return array{0: string, 1: int, 2: list<int>, 3: string} status, the attempt id, the queued outbox rows, the LMS-local submission time
     */
    private function record(int $quizId, int $userId, QuizRun $run, $answers, Actor $actor): array
    {
        $quiz = $this->quizzes->lock($quizId);
        if ($quiz === null || $quiz['archived_at'] !== null || $quiz['status'] === 'draft') {
            throw CatalogException::notFound('quiz');
        }
        $at = ($this->clock)();
        $local = $this->local($at);
        $number = $run->attempt;
        $attempts = $this->quizzes->attemptsOf($userId, [$quizId])[$quizId] ?? [];
        if ($number <= count($attempts)) {
            return ['already', $attempts[$number - 1]['id'], [], $local]; // this attempt was already submitted: nothing changes
        }
        if ($number !== count($attempts) + 1) {
            throw CatalogException::conflict(self::RUN_INVALID);
        }
        $this->assertMayAttempt($quiz, $userId, $attempts, $local);
        if (!hash_equals($this->quizzes->fingerprint($quiz), $run->fingerprint)) {
            throw CatalogException::conflict('This quiz has been updated. Start it again.');
        }
        if (!$run->accepts($at->getTimestamp(), $quiz['time_limit_seconds'])) {
            throw CatalogException::conflict(self::EXPIRED); // nothing stored, nothing emitted: the attempt is not used
        }
        $questions = $this->quizzes->questions($quizId, true);
        if ($questions === []) {
            throw CatalogException::conflict('This quiz has no questions yet.');
        }
        $result = QuizScoring::score($questions, QuizScoring::answers($questions, $answers), $quiz['pass_score']);
        $started = $this->local((new \DateTimeImmutable('@' . min($run->startedAt, $at->getTimestamp()))));
        $attemptId = $this->quizzes->addAttempt($quizId, $userId, $number, $started, $local, $result);

        $outbox = new OutboxRepository($this->db);
        $fields = ['quiz_id' => $quizId, 'score' => $result['pct'], 'attempt' => $number, 'perfect' => $result['perfect']];
        $occurrence = 'attempt:' . $attemptId;
        $queued = [$outbox->enqueue(NormalizedEvent::create(EventRegistry::QUIZ_COMPLETED, $userId, $at, $fields + ['passed' => $result['passed']], $occurrence)->withActor($actor), 'gamification.quiz', $at)];
        if ($result['passed']) {
            $queued[] = $outbox->enqueue(NormalizedEvent::create(EventRegistry::QUIZ_PASSED, $userId, $at, $fields, $occurrence)->withActor($actor), 'gamification.quiz', $at);
        }
        return ['recorded', $attemptId, $queued, $local];
    }

    /**
     * Whether the learner may take another attempt now (start and submit).
     *
     * @throws CatalogException 409
     */
    private function assertMayAttempt(array $quiz, int $userId, array $attempts, string $local): void
    {
        $state = QuizState::of($quiz, $local);
        if ($state !== QuizState::ACTIVE) {
            throw CatalogException::conflict($state === QuizState::SCHEDULED ? 'This quiz is not open yet.' : 'This quiz is closed.');
        }
        if (!$this->learners->belongsToScope($userId)) {
            throw CatalogException::conflict('This quiz is not open to you.');
        }
        foreach ($attempts as $a) {
            if ($a['passed']) {
                throw CatalogException::conflict('You have already passed this quiz.');
            }
        }
        if (count($attempts) >= $quiz['attempts_allowed']) {
            throw CatalogException::conflict('You have no attempts left for this quiz.');
        }
    }

    /** The runner's view of a quiz: what is needed to answer it, never which option is correct. */
    private static function runnerQuiz(array $quiz, array $questions): array
    {
        return [
            'id' => $quiz['id'],
            'title' => $quiz['title'],
            'description' => $quiz['description'],
            'pass_score' => $quiz['pass_score'],
            'xp_reward' => $quiz['xp_reward'],
            'perfect_bonus' => $quiz['perfect_bonus'],
            'time_limit' => $quiz['time_limit'],
            'questions' => array_map(static fn($q) => [
                'id' => $q['id'],
                'prompt' => $q['prompt'],
                'options' => array_map(static fn($o) => ['id' => $o['id'], 'label' => $o['label']], $q['options']),
            ], $questions),
        ];
    }

    /** A stored attempt's result for the learner: score and pass / fail only - no answer key, no per-question correctness. */
    private static function result(?array $attempt, int $earned): array
    {
        if ($attempt === null) {
            return [];
        }
        return [
            'attempt' => $attempt['number'], 'score' => $attempt['score'], 'max_score' => $attempt['max_score'], 'pct' => $attempt['pct'],
            'passed' => $attempt['passed'], 'perfect' => $attempt['perfect'], 'xp_earned' => $attempt['passed'] ? $earned : 0,
        ];
    }

    /**
     * One card's view model. State, for this learner:
     *   upcoming   scheduled, not started yet (no action)
     *   available  open, not attempted (Start Quiz)
     *   retry      open, not passed, attempts left (Retry Quiz)
     *   passed     a passing attempt (View Results)
     *   exhausted  every allowed attempt used without a pass, or attempted
     *              and now closed (View Results)
     *   closed     closed or ended before the learner attempted it (no action)
     */
    private function card(array $q, array $attempts, int $participants, int $earned, string $now): array
    {
        $state = QuizState::of($q, $now);
        $used = count($attempts);
        $allowed = $q['attempts_allowed'];
        $best = $used ? max(array_column($attempts, 'pct')) : null;
        $passed = array_filter($attempts, static fn($a) => $a['passed']) !== [];
        $open = $state === QuizState::ACTIVE;
        if ($passed) {
            $learner = 'passed';
        } elseif ($used && ($used >= $allowed || !$open)) {
            $learner = 'exhausted';
        } elseif ($state === QuizState::SCHEDULED) {
            $learner = 'upcoming';
        } elseif (!$open) {
            $learner = 'closed';
        } else {
            $learner = $used ? 'retry' : 'available';
        }
        $group = in_array($learner, ['available', 'retry'], true) ? 'active' : (in_array($learner, ['passed', 'exhausted'], true) ? 'completed' : 'other');
        // The attempt that counts: the best, earliest on ties.
        $bestAttempt = null;
        foreach ($attempts as $a) {
            if ($bestAttempt === null || $a['pct'] > $bestAttempt['pct']) {
                $bestAttempt = $a;
            }
        }
        $last = $used ? $attempts[$used - 1] : null;
        $date = static fn(?string $d): ?string => $d ? date('j M Y', strtotime(substr($d, 0, 10))) : null;
        $seconds = static fn(array $a): ?int => $a['submitted_at'] === null ? null : max(0, strtotime($a['submitted_at']) - strtotime($a['started_at']));
        $tones = ['blue', 'violet', 'cyan', 'pink', 'amber', 'green'];
        $endDate = substr((string)$q['end_at'], 0, 10);
        return [
            'id' => $q['id'],
            'title' => $q['title'],
            'description' => $q['description'],
            'category' => null,
            'state' => $learner,
            'group' => $group,
            'icon' => ['passed' => 'circle-check', 'exhausted' => 'circle-x', 'upcoming' => 'clock', 'closed' => 'lock'][$learner] ?? 'circle-help',
            'tone' => ['passed' => 'green', 'exhausted' => 'red', 'upcoming' => 'slate', 'closed' => 'slate'][$learner] ?? $tones[$q['id'] % count($tones)],
            'question_count' => $q['question_count'],
            'pass_score' => $q['pass_score'],
            'time_limit' => $q['time_limit'],
            'attempts_allowed' => $allowed,
            'attempts_used' => $used,
            'attempts_left' => max(0, $allowed - $used),
            'xp_reward' => $q['xp_reward'],
            'reward_label' => '+' . $this->terms->formatXp($q['xp_reward']),
            'perfect_bonus' => $q['perfect_bonus'],
            'perfect_label' => $q['perfect_bonus'] > 0 ? '+' . $this->terms->formatXp($q['perfect_bonus']) . ' perfect bonus' : null,
            'participants' => $participants,
            'start_date' => substr((string)$q['start_at'], 0, 10),
            'end_date' => $endDate,
            'date_label' => match ($learner) {
                'upcoming' => 'Opens ' . $date($q['start_at']),
                'passed' => 'Completed ' . $date($bestAttempt['submitted_at']),
                'exhausted' => 'Last attempt ' . $date($last['submitted_at']),
                'closed' => 'Closed ' . $date($q['end_at']),
                default => $endDate !== '' ? 'Closes ' . $date($q['end_at']) : null,
            },
            'best_score' => $best,
            'time_taken' => $bestAttempt === null ? null : $seconds($bestAttempt),
            'xp_earned' => $passed ? $earned : 0,
            'earned_label' => $passed && $earned > 0 ? '+' . $this->terms->formatXp($earned) . ' earned' : null,
            'attempts' => array_map(static fn($a) => ['score' => $a['pct'], 'date' => $date($a['submitted_at']), 'time_taken' => $seconds($a), 'passed' => $a['passed']], $attempts),
        ];
    }
}
