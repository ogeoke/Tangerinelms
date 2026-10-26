<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;
use Plugin\Gamification\Quizzes\QuizRules;

/**
 * The tenant's quizzes (learning_gamification_quizzes), their questions
 * (quiz_questions), options with the answer key (quiz_options.is_correct),
 * attempts (quiz_attempts: unique per quiz, learner and attempt number) and
 * the option chosen per question in an attempt (quiz_answers). Tenant-scoped
 * by Db: an id from a request resolves only here, so another tenant's quiz,
 * question, option or attempt is "not found". Attempts and answers are
 * append-only history (Db::IMMUTABLE_TABLES).
 *
 * THE ANSWER KEY: only questions(..., true) and attempt scoring read
 * is_correct. Learner-facing code uses questions(..., false), whose rows
 * carry no correctness at all.
 *
 * Times (start_at, end_at, archived_at, started_at, submitted_at) are
 * LMS-local wall time, like polls, challenges and the Event Log.
 */
final class QuizRepository
{
    public const COMPLETED = 'completed';

    private const COLUMNS = 'z.id, z.title, z.description, z.pass_score, z.attempts_allowed, z.time_limit_seconds, z.xp_reward, z.perfect_bonus,'
        . ' z.reward_badge_id, z.include_in_leaderboard, z.start_at, z.end_at, z.status, z.archived_at, z.created_at';
    private const COUNTS = ', (SELECT COUNT(*) FROM {quiz_questions} q WHERE {tenant:q} AND q.quiz_id = z.id) AS question_count'
        . ', (SELECT COUNT(*) FROM {quiz_attempts} a WHERE {tenant:a} AND a.quiz_id = z.id) AS attempt_count';

    private Db $db;

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    /** Every quiz of the tenant that is not archived, with question / attempt counts, newest first. */
    public function all(): array
    {
        return array_map([self::class, 'normalise'], $this->db->select('SELECT ' . self::COLUMNS . self::COUNTS . ' FROM {quizzes} z WHERE {tenant:z} AND z.archived_at IS NULL ORDER BY z.created_at DESC, z.id DESC'));
    }

    /** A quiz of this tenant (archived included), or null. */
    public function find(int $id): ?array
    {
        $row = $this->db->selectOne('SELECT ' . self::COLUMNS . self::COUNTS . ' FROM {quizzes} z WHERE {tenant:z} AND z.id = :id', ['id' => $id]);
        return $row === null ? null : self::normalise($row);
    }

    /**
     * Locks one quiz row until the transaction ends. Every write that
     * touches the quiz - an admin save / close / activate / delete and a
     * learner's submission - takes this lock first, so a submission is
     * scored against one consistent answer key and the attempt limit holds
     * across tabs and simultaneous requests.
     */
    public function lock(int $id): ?array
    {
        $rows = $this->db->selectForUpdate('SELECT ' . self::COLUMNS . ', 0 AS question_count, 0 AS attempt_count FROM {quizzes} z {lock} WHERE {tenant:z} AND z.id = :id', ['id' => $id]);
        return isset($rows[0]) ? self::normalise($rows[0]) : null;
    }

    public function insert(array $v, int $actorId): int
    {
        return $this->db->insert('quizzes', $this->columns($v) + ['status' => SqlValue::string('active'), 'created_by' => SqlValue::int($actorId)]);
    }

    public function update(int $id, array $v, int $actorId): void
    {
        $this->db->update('quizzes', $this->columns($v) + ['updated_at' => SqlValue::dateTime(new \DateTimeImmutable('now')), 'updated_by' => SqlValue::int($actorId)], 'id = :id', ['id' => $id]);
    }

    public function setStatus(int $id, string $status, int $actorId): void
    {
        $this->db->update('quizzes', ['status' => SqlValue::string($status, 16), 'updated_at' => SqlValue::dateTime(new \DateTimeImmutable('now')), 'updated_by' => SqlValue::int($actorId)], 'id = :id', ['id' => $id]);
    }

    /** Deleted with attempt history: kept (attempts, answers, events and rewards stay auditable), hidden everywhere. */
    public function archive(int $id, string $local, int $actorId): void
    {
        $this->db->update('quizzes', ['archived_at' => SqlValue::dateTime($local), 'archived_by' => SqlValue::int($actorId)], 'id = :id', ['id' => $id]);
    }

    /** Removes a quiz that has NO attempts, with its questions and options. */
    public function delete(int $id): void
    {
        if ($this->attemptCount($id) > 0) {
            throw new \LogicException('A quiz with attempts is archived, never deleted.');
        }
        // The caller holds the quiz lock, which every submission takes first: no attempt can appear meanwhile.
        $this->deleteQuestions($id);
        $this->db->execute('DELETE FROM {quizzes} WHERE {tenant} AND id = :id', ['id' => $id]);
    }

    private function columns(array $v): array
    {
        return [
            'title' => SqlValue::string($v['title'], QuizRules::TITLE_MAX),
            'description' => SqlValue::nullableString($v['description'] === '' ? null : $v['description'], QuizRules::DESCRIPTION_MAX),
            'pass_score' => SqlValue::int($v['pass_score']),
            'attempts_allowed' => SqlValue::int($v['attempts_allowed']),
            'time_limit_seconds' => SqlValue::nullableInt($v['time_limit'] === null ? null : $v['time_limit'] * 60),
            'xp_reward' => SqlValue::int($v['xp_reward']),
            'perfect_bonus' => SqlValue::int($v['perfect_bonus']),
            'reward_badge_id' => SqlValue::nullableInt($v['badge_id']),
            'include_in_leaderboard' => SqlValue::bool($v['leaderboard']),
            'start_at' => SqlValue::dateTime($v['start_date'] . ' 00:00:00'),
            'end_at' => SqlValue::dateTime($v['end_date'] . ' 23:59:59'),
        ];
    }

    // ------------------------------------------------------------------ questions

    /**
     * A quiz's questions in display order, each with its options.
     *
     * @param bool $withKey true: options carry is_correct (admin editing and scoring ONLY); false: no correctness at all
     * @return list<array{id: int, prompt: string, points: int, options: list<array>}>
     */
    public function questions(int $quizId, bool $withKey): array
    {
        return $this->questionsOf([$quizId], $withKey)[$quizId] ?? [];
    }

    /** @return array<int, list<array>> quiz id => questions (see questions()) */
    public function questionsOf(array $quizIds, bool $withKey): array
    {
        $quizIds = array_values(array_unique(array_map('intval', $quizIds)));
        if ($quizIds === []) {
            return [];
        }
        $questions = [];
        $byId = [];
        foreach ($this->db->select('SELECT id, quiz_id, prompt, points FROM {quiz_questions} WHERE {tenant} AND quiz_id IN (:ids) ORDER BY quiz_id, sort_order, id', ['ids' => SqlValue::intList($quizIds)]) as $r) {
            $byId[(int)$r['id']] = [(int)$r['quiz_id'], count($questions[(int)$r['quiz_id']] ?? [])];
            $questions[(int)$r['quiz_id']][] = ['id' => (int)$r['id'], 'prompt' => (string)$r['prompt'], 'points' => (int)$r['points'], 'options' => []];
        }
        if ($byId !== []) {
            $key = $withKey ? ', is_correct' : '';
            foreach ($this->db->select('SELECT id, question_id, label' . $key . ' FROM {quiz_options} WHERE {tenant} AND question_id IN (:ids) ORDER BY question_id, sort_order, id', ['ids' => SqlValue::intList(array_keys($byId))]) as $o) {
                [$quizId, $at] = $byId[(int)$o['question_id']];
                $option = ['id' => (int)$o['id'], 'label' => (string)$o['label']];
                if ($withKey) {
                    $option['is_correct'] = (int)$o['is_correct'] !== 0;
                }
                $questions[$quizId][$at]['options'][] = $option;
            }
        }
        return $questions;
    }

    /**
     * Replaces a quiz's questions and answer key (only while it has no attempts).
     *
     * @param list<array{prompt: string, options: list<string>, correct: int}> $questions
     */
    public function replaceQuestions(int $quizId, array $questions): void
    {
        $this->deleteQuestions($quizId);
        foreach (array_values($questions) as $i => $q) {
            $questionId = $this->db->insert('quiz_questions', [
                'quiz_id' => SqlValue::int($quizId), 'prompt' => SqlValue::string($q['prompt'], 1000),
                'question_type' => SqlValue::string(QuizRules::TYPE_SINGLE, 16), 'points' => SqlValue::int(QuizRules::POINTS), 'sort_order' => SqlValue::int($i + 1),
            ]);
            foreach (array_values($q['options']) as $j => $label) {
                $this->db->insert('quiz_options', [
                    'question_id' => SqlValue::int($questionId), 'label' => SqlValue::string($label, 500),
                    'is_correct' => SqlValue::bool($j === $q['correct']), 'sort_order' => SqlValue::int($j + 1),
                ]);
            }
        }
    }

    private function deleteQuestions(int $quizId): void
    {
        $this->db->execute('DELETE FROM {quiz_options} WHERE {tenant} AND question_id IN (SELECT q.id FROM {quiz_questions} q WHERE {tenant:q} AND q.quiz_id = :id)', ['id' => $quizId]);
        $this->db->execute('DELETE FROM {quiz_questions} WHERE {tenant} AND quiz_id = :id', ['id' => $quizId]);
    }

    /**
     * The fingerprint of everything that decides or promises a result: the
     * questions and options (ids, text, order, the answer key), the pass
     * score, attempts allowed, time limit, start date and rewards. A run
     * started on one fingerprint is never scored against another (the admin
     * changed the quiz meanwhile). The key never leaves this method.
     */
    public function fingerprint(array $quiz): string
    {
        return hash('sha256', json_encode([
            $this->questions($quiz['id'], true), $quiz['pass_score'], $quiz['attempts_allowed'], $quiz['time_limit_seconds'],
            $quiz['start_at'], $quiz['xp_reward'], $quiz['perfect_bonus'], $quiz['badge_id'],
        ]));
    }

    // ------------------------------------------------------------------ attempts

    public function attemptCount(int $quizId): int
    {
        return (int)$this->db->scalar('SELECT COUNT(*) AS n FROM {quiz_attempts} WHERE {tenant} AND quiz_id = :q', ['q' => $quizId]);
    }

    /**
     * Stores a scored attempt and its answers (inside the submission's
     * transaction, holding the quiz lock). @return int the attempt id
     */
    public function addAttempt(int $quizId, int $userId, int $number, string $startedAt, string $submittedAt, array $result): int
    {
        $id = $this->db->insert('quiz_attempts', [
            'quiz_id' => SqlValue::int($quizId), 'user_id' => SqlValue::int($userId), 'attempt_number' => SqlValue::int($number),
            'status' => SqlValue::string(self::COMPLETED, 16), 'started_at' => SqlValue::dateTime($startedAt), 'submitted_at' => SqlValue::dateTime($submittedAt),
            'question_count' => SqlValue::int($result['question_count']), 'correct_count' => SqlValue::int($result['correct_count']),
            'score' => SqlValue::int($result['score']), 'max_score' => SqlValue::int($result['max_score']), 'score_pct' => SqlValue::int($result['pct']),
            'passed' => SqlValue::bool($result['passed']), 'is_perfect' => SqlValue::bool($result['perfect']),
        ]);
        foreach ($result['answers'] as $a) {
            $this->db->insert('quiz_answers', [
                'attempt_id' => SqlValue::int($id), 'question_id' => SqlValue::int($a['question_id']),
                'option_id' => SqlValue::int($a['option_id']), 'is_correct' => SqlValue::bool($a['correct']),
            ]);
        }
        return $id;
    }

    /** One attempt of this tenant, or null. */
    public function attempt(int $attemptId): ?array
    {
        $r = $this->db->selectOne('SELECT ' . self::ATTEMPT . ' FROM {quiz_attempts} WHERE {tenant} AND id = :id', ['id' => $attemptId]);
        return $r === null ? null : self::attemptRow($r);
    }

    /** The learner's attempt with this number, or null. */
    public function attemptNumbered(int $quizId, int $userId, int $number): ?array
    {
        $r = $this->db->selectOne('SELECT ' . self::ATTEMPT . ' FROM {quiz_attempts} WHERE {tenant} AND quiz_id = :q AND user_id = :u AND attempt_number = :n', ['q' => $quizId, 'u' => $userId, 'n' => $number]);
        return $r === null ? null : self::attemptRow($r);
    }

    private const ATTEMPT = 'id, quiz_id, user_id, attempt_number, status, started_at, submitted_at, question_count, correct_count, score, max_score, score_pct, passed, is_perfect';

    /**
     * The learner's attempts, by quiz (optionally only these quizzes), oldest first.
     *
     * @return array<int, list<array>> quiz id => attempts
     */
    public function attemptsOf(int $userId, ?array $quizIds = null): array
    {
        $where = 'user_id = :u';
        $params = ['u' => $userId];
        if ($quizIds !== null) {
            if ($quizIds === []) {
                return [];
            }
            $where .= ' AND quiz_id IN (:ids)';
            $params['ids'] = SqlValue::intList($quizIds);
        }
        $out = [];
        foreach ($this->db->select('SELECT ' . self::ATTEMPT . ' FROM {quiz_attempts} WHERE {tenant} AND ' . $where . ' ORDER BY quiz_id, attempt_number', $params) as $r) {
            $out[(int)$r['quiz_id']][] = self::attemptRow($r);
        }
        return $out;
    }

    /** @return list<array{question_id: int, option_id: int, correct: bool}> */
    public function answersOf(int $attemptId): array
    {
        return array_map(static fn($r) => ['question_id' => (int)$r['question_id'], 'option_id' => (int)$r['option_id'], 'correct' => (int)$r['is_correct'] !== 0],
            $this->db->select('SELECT question_id, option_id, is_correct FROM {quiz_answers} WHERE {tenant} AND attempt_id = :a ORDER BY id', ['a' => $attemptId]));
    }

    private static function attemptRow(array $r): array
    {
        return [
            'id' => (int)$r['id'], 'quiz_id' => (int)$r['quiz_id'], 'user_id' => (int)$r['user_id'], 'number' => (int)$r['attempt_number'],
            'status' => (string)$r['status'], 'started_at' => substr((string)$r['started_at'], 0, 19),
            'submitted_at' => $r['submitted_at'] === null ? null : substr((string)$r['submitted_at'], 0, 19),
            'question_count' => (int)$r['question_count'], 'correct_count' => (int)$r['correct_count'],
            'score' => $r['score'] === null ? null : (int)$r['score'], 'max_score' => $r['max_score'] === null ? null : (int)$r['max_score'],
            'pct' => $r['score_pct'] === null ? null : (int)$r['score_pct'],
            'passed' => (int)$r['passed'] !== 0, 'perfect' => (int)$r['is_perfect'] !== 0,
        ];
    }

    // ------------------------------------------------------------------ aggregates (database-side)

    /**
     * Per quiz: distinct participants, completed attempts and the average
     * score of completed attempts (null without attempts).
     *
     * @return array<int, array{participants: int, attempts: int, average: ?float}>
     */
    public function stats(array $quizIds): array
    {
        if ($quizIds === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->select('SELECT quiz_id, COUNT(DISTINCT user_id) AS participants, COUNT(*) AS attempts, AVG(1.0 * score_pct) AS average FROM {quiz_attempts}'
            . ' WHERE {tenant} AND quiz_id IN (:ids) AND status = :s GROUP BY quiz_id', ['ids' => SqlValue::intList($quizIds), 's' => self::COMPLETED]) as $r) {
            $out[(int)$r['quiz_id']] = ['participants' => (int)$r['participants'], 'attempts' => (int)$r['attempts'], 'average' => $r['average'] === null ? null : (float)$r['average']];
        }
        return $out;
    }

    /** Across the tenant's (unarchived) quizzes: distinct participants and the average score. @return array{participants: int, average: ?float} */
    public function totals(): array
    {
        $r = $this->db->selectOne('SELECT COUNT(DISTINCT a.user_id) AS participants, AVG(1.0 * a.score_pct) AS average FROM {quiz_attempts} a'
            . ' INNER JOIN {quizzes} z ON z.id = a.quiz_id AND {tenant:z} WHERE {tenant:a} AND a.status = :s AND z.archived_at IS NULL', ['s' => self::COMPLETED]);
        return ['participants' => (int)($r['participants'] ?? 0), 'average' => ($r['average'] ?? null) === null ? null : (float)$r['average']];
    }

    /** Distinct learners per quiz (learner cards). @return array<int, int> */
    public function participants(array $quizIds): array
    {
        return array_map(static fn($s) => $s['participants'], $this->stats($quizIds));
    }

    /** Attempts submitted in [from, to) (LMS-local), for the Overview's quiz participation. */
    public function attemptsBetween(\DateTimeImmutable $from, \DateTimeImmutable $to): int
    {
        return (int)$this->db->scalar('SELECT COUNT(*) AS n FROM {quiz_attempts} a JOIN {quizzes} z ON z.id = a.quiz_id AND {tenant:z} WHERE {tenant:a} AND a.status = :s AND a.submitted_at >= :f AND a.submitted_at < :t',
            ['s' => self::COMPLETED, 'f' => SqlValue::dateTime($from), 't' => SqlValue::dateTime($to)]);
    }

    /**
     * What the learner has received from each quiz's OWN reward (pass reward
     * and perfect bonus, source "quiz:<id>"), net of reversals: the ledger
     * is the authority, so a reward still waiting for the event worker is
     * not shown as earned.
     *
     * @return array<int, int> quiz id => XP
     */
    public function earned(int $userId, array $quizIds): array
    {
        if ($quizIds === []) {
            return [];
        }
        $refs = array_map(static fn($id) => 'quiz:' . (int)$id, $quizIds);
        $out = [];
        foreach ($this->db->select('SELECT source_ref, SUM(applied_amount) AS xp FROM {xp_ledger} WHERE {tenant} AND user_id = :u AND source_type = :t AND source_ref IN (:refs) AND rule_id IS NULL GROUP BY source_ref',
            ['u' => $userId, 't' => 'quiz', 'refs' => SqlValue::stringList($refs, 191)]) as $r) {
            $out[(int)substr((string)$r['source_ref'], 5)] = (int)$r['xp'];
        }
        return $out;
    }

    private static function normalise(array $r): array
    {
        $date = static fn($v): ?string => $v === null || $v === '' ? null : substr((string)$v, 0, 19);
        return [
            'id' => (int)$r['id'],
            'title' => (string)$r['title'],
            'description' => (string)($r['description'] ?? ''),
            'pass_score' => (int)$r['pass_score'],
            'attempts_allowed' => max(1, (int)($r['attempts_allowed'] ?? 1)),
            'time_limit' => $r['time_limit_seconds'] === null ? null : intdiv((int)$r['time_limit_seconds'] + 59, 60),
            'time_limit_seconds' => $r['time_limit_seconds'] === null ? null : (int)$r['time_limit_seconds'],
            'xp_reward' => (int)$r['xp_reward'],
            'perfect_bonus' => (int)$r['perfect_bonus'],
            'badge_id' => $r['reward_badge_id'] === null ? null : (int)$r['reward_badge_id'],
            'leaderboard' => (int)$r['include_in_leaderboard'] !== 0,
            'start_at' => $date($r['start_at']),
            'end_at' => $date($r['end_at']),
            'status' => (string)$r['status'],
            'archived_at' => $date($r['archived_at']),
            'created_at' => $date($r['created_at']),
            'question_count' => (int)($r['question_count'] ?? 0),
            'attempts' => (int)($r['attempt_count'] ?? 0),
        ];
    }
}
