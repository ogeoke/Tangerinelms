<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Catalog\CatalogException;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Quizzes\QuizRules;
use Plugin\Gamification\Quizzes\QuizState;
use Plugin\Gamification\Repositories\AuditLogRepository;
use Plugin\Gamification\Repositories\BadgeRepository;
use Plugin\Gamification\Repositories\QuizRepository;
use Plugin\Gamification\Rewards\RewardRequest;

/**
 * Admin side of quizzes (Phase 5C): validation and persistence of the Quiz
 * Builder (create, edit, duplicate), Close, Activate and Delete.
 * Tenant-scoped through Db (the tenant never comes from the form); every
 * change is audited. Nothing here scores an attempt or pays a reward.
 *
 * Edit policy: once a quiz has an attempt, everything that decided or
 * promised a result is locked - the questions, their options, order and
 * correct answers, the pass score, attempts allowed, time limit, start date,
 * pass reward, perfect bonus and badge - so a stored attempt can never come
 * to mean something else. Title, description, the leaderboard flag and the
 * end date stay editable (the end date not into the past). Every write
 * holds the quiz row lock, the same lock a learner's submission takes, so an
 * edit and a submission are serialised: a submission is scored against the
 * key before or after the edit, never a half-written one.
 *
 * Delete: a quiz without attempts is removed with its questions and options.
 * A quiz with attempts is archived instead: hidden from the admin list and
 * learners; its attempts, answers, events and rewards kept for audit.
 */
final class QuizCatalogService
{
    /** Builder fields that cannot change once the quiz has an attempt. */
    public const LOCKED_AFTER_ATTEMPTS = ['questions', 'pass_score', 'attempts_allowed', 'time_limit', 'start_date', 'xp_reward', 'perfect_bonus', 'badge'];

    private Db $db;
    private QuizRepository $quizzes;
    private BadgeRepository $badges;
    private AuditLogRepository $audit;
    /** @var callable(): \DateTimeImmutable */
    private $clock;
    private \DateTimeZone $timezone;

    public function __construct(Db $db, ?callable $clock = null, ?\DateTimeZone $timezone = null)
    {
        $this->db = $db;
        $this->quizzes = new QuizRepository($db);
        $this->badges = new BadgeRepository($db);
        $this->audit = new AuditLogRepository($db);
        $this->clock = $clock ?? static fn(): \DateTimeImmutable => new \DateTimeImmutable('now');
        $this->timezone = $timezone ?? new \DateTimeZone(date_default_timezone_get());
    }

    public static function current(): self
    {
        return new self(Db::current());
    }

    public function now(): string
    {
        return ($this->clock)()->setTimezone($this->timezone)->format('Y-m-d H:i:s');
    }

    public function catalog(): array
    {
        return $this->quizzes->all();
    }

    /**
     * Validates Quiz Builder input: title, description, questions (list or
     * JSON list of {prompt, options: [labels], correct: option index}),
     * pass_score, attempts_allowed, time_unit ("min" | "unlimited"),
     * time_limit (minutes), xp_reward, perfect_bonus, start_date, end_date
     * (Y-m-d), badge (active badge id or ""), leaderboard.
     *
     * @throws CatalogException 422 with per-field messages
     */
    public function validate(array $in): array
    {
        $errors = [];
        $text = static function ($v): ?string {
            if (!is_string($v) && !is_int($v)) {
                return null;
            }
            $v = trim((string)$v);
            return mb_check_encoding($v, 'UTF-8') ? $v : null;
        };
        $whole = static function ($v, int $max): ?int {
            if (is_int($v)) {
                return $v >= 0 && $v <= $max ? $v : null;
            }
            return is_string($v) && preg_match('/^\d{1,9}$/', trim($v)) && (int)trim($v) <= $max ? (int)trim($v) : null;
        };

        $title = $text($in['title'] ?? null);
        if ($title === null || $title === '') {
            $errors['title'] = 'Enter the quiz title.';
        } elseif (mb_strlen($title) > QuizRules::TITLE_MAX) {
            $errors['title'] = 'Keep the title to ' . QuizRules::TITLE_MAX . ' characters or fewer.';
        }
        $description = $text($in['description'] ?? '');
        if ($description === null) {
            $errors['description'] = 'Enter plain text.';
        } elseif (mb_strlen($description) > QuizRules::DESCRIPTION_MAX) {
            $errors['description'] = 'Keep the description to ' . QuizRules::DESCRIPTION_MAX . ' characters or fewer.';
        }

        $questions = [];
        $raw = $in['questions'] ?? [];
        if (is_string($raw)) {
            $raw = trim($raw) === '' ? [] : json_decode($raw, true);
        }
        if (!is_array($raw) || array_filter($raw, static fn($q) => !is_array($q)) !== []) {
            $errors['questions'] = 'The questions are invalid.';
        } else {
            foreach (array_values($raw) as $i => $q) {
                $n = $i + 1;
                $prompt = $text($q['prompt'] ?? null);
                if ($prompt === null || $prompt === '') {
                    $errors['questions'] = 'Question ' . $n . ': enter the question text.';
                    break;
                }
                if (mb_strlen($prompt) > QuizRules::PROMPT_MAX) {
                    $errors['questions'] = 'Question ' . $n . ': keep it to ' . QuizRules::PROMPT_MAX . ' characters or fewer.';
                    break;
                }
                $options = $q['options'] ?? null;
                if (!is_array($options) || count($options) < QuizRules::OPTIONS_MIN || count($options) > QuizRules::OPTIONS_MAX) {
                    $errors['questions'] = 'Question ' . $n . ': give ' . QuizRules::OPTIONS_MIN . ' to ' . QuizRules::OPTIONS_MAX . ' options.';
                    break;
                }
                $labels = [];
                $seen = [];
                foreach (array_values($options) as $j => $label) {
                    $label = $text($label);
                    if ($label === null || $label === '') {
                        $errors['questions'] = 'Question ' . $n . ': option ' . ($j + 1) . ' needs text.';
                        break 2;
                    }
                    if (mb_strlen($label) > QuizRules::OPTION_MAX) {
                        $errors['questions'] = 'Question ' . $n . ': keep each option to ' . QuizRules::OPTION_MAX . ' characters or fewer.';
                        break 2;
                    }
                    $key = mb_strtolower($label);
                    if (isset($seen[$key])) {
                        $errors['questions'] = 'Question ' . $n . ': option ' . ($j + 1) . ' repeats option ' . $seen[$key] . '.';
                        break 2;
                    }
                    $seen[$key] = $j + 1;
                    $labels[] = $label;
                }
                $correct = $q['correct'] ?? null;
                $correct = is_int($correct) ? $correct : (is_string($correct) && preg_match('/^\d$/', $correct) ? (int)$correct : -1);
                if ($correct < 0 || $correct >= count($labels)) {
                    $errors['questions'] = 'Question ' . $n . ': select the correct answer.';
                    break;
                }
                $questions[] = ['prompt' => $prompt, 'options' => $labels, 'correct' => $correct];
            }
            if (!isset($errors['questions']) && (count($questions) < QuizRules::QUESTIONS_MIN || count($questions) > QuizRules::QUESTIONS_MAX)) {
                $errors['questions'] = 'Use ' . QuizRules::QUESTIONS_MIN . ' to ' . QuizRules::QUESTIONS_MAX . ' questions.';
            }
        }

        $pass = $whole($in['pass_score'] ?? null, QuizRules::PASS_MAX);
        if ($pass === null || $pass < QuizRules::PASS_MIN) {
            $errors['pass_score'] = 'Enter a whole number from 1 to 100.';
        }
        $attempts = $whole($in['attempts_allowed'] ?? null, QuizRules::ATTEMPTS_MAX);
        if ($attempts === null || $attempts < 1) {
            $errors['attempts_allowed'] = 'Enter 1 to ' . QuizRules::ATTEMPTS_MAX . ' attempts.';
        }
        $unit = $text($in['time_unit'] ?? 'min');
        $time = null;
        if ($unit === 'min') {
            $time = $whole($in['time_limit'] ?? null, QuizRules::TIME_MAX_MINUTES);
            if ($time === null || $time < 1) {
                $errors['time_limit'] = 'Enter 1–' . QuizRules::TIME_MAX_MINUTES . ' minutes, or choose Unlimited.';
            }
        } elseif ($unit !== 'unlimited') {
            $errors['time_limit'] = 'Choose minutes or Unlimited.';
        }
        $xp = $whole($in['xp_reward'] ?? null, RewardRequest::MAX_AMOUNT);
        if ($xp === null) {
            $errors['xp_reward'] = 'Enter a whole number from 0 to ' . number_format(RewardRequest::MAX_AMOUNT) . '.';
        }
        $perfect = $whole($in['perfect_bonus'] ?? null, RewardRequest::MAX_AMOUNT);
        if ($perfect === null) {
            $errors['perfect_bonus'] = 'Enter a whole number from 0 to ' . number_format(RewardRequest::MAX_AMOUNT) . '.';
        }
        $start = self::date($in['start_date'] ?? null);
        $end = self::date($in['end_date'] ?? null);
        if ($start === null) {
            $errors['start_date'] = 'Choose a start date.';
        }
        if ($end === null) {
            $errors['end_date'] = 'Choose an end date.';
        } elseif ($start !== null && $end < $start) {
            $errors['end_date'] = 'The end date must be on or after the start date.';
        }
        $badgeId = null;
        $badgeRaw = $text($in['badge'] ?? '') ?? '';
        if ($badgeRaw !== '') {
            $badgeId = preg_match('/^\d{1,10}$/', $badgeRaw) ? (int)$badgeRaw : null;
            $badge = $badgeId === null ? null : $this->badges->find($badgeId);
            if ($badge === null || !$badge['active']) {
                $errors['badge'] = 'Choose an active badge from the list.';
            }
        }
        if ($errors) {
            throw CatalogException::invalid($errors);
        }
        return [
            'title' => $title, 'description' => $description, 'questions' => $questions,
            'pass_score' => $pass, 'attempts_allowed' => $attempts, 'time_limit' => $time,
            'xp_reward' => $xp, 'perfect_bonus' => $perfect, 'start_date' => $start, 'end_date' => $end,
            'badge_id' => $badgeId, 'leaderboard' => in_array($in['leaderboard'] ?? false, [true, 1, '1', 'true', 'on'], true),
        ];
    }

    /** New quizzes are active and open on their start date. @return int the quiz id */
    public function create(array $input, int $actorId): int
    {
        $v = $this->validate($input);
        if ($v['end_date'] < substr($this->now(), 0, 10)) {
            throw CatalogException::invalid(['end_date' => 'The end date has already passed.']);
        }
        return $this->db->transaction(function () use ($v, $actorId): int {
            $id = $this->quizzes->insert($v, $actorId);
            $this->quizzes->replaceQuestions($id, $v['questions']);
            $this->audit->record('quiz.created', 'quiz', (string)$id, $actorId, null, self::auditable($v));
            return $id;
        });
    }

    public function update(int $id, array $input, int $actorId): void
    {
        $v = $this->validate($input);
        $this->db->transaction(function () use ($id, $v, $actorId): void {
            $before = $this->quizzes->lock($id);
            if ($before === null || $before['archived_at'] !== null) {
                throw CatalogException::notFound('quiz');
            }
            $stored = self::builderQuestions($this->quizzes->questions($id, true));
            if ($this->quizzes->attemptCount($id) > 0) {
                $was = [
                    'questions' => $stored, 'pass_score' => $before['pass_score'], 'attempts_allowed' => $before['attempts_allowed'],
                    'time_limit' => $before['time_limit'], 'start_date' => substr((string)$before['start_at'], 0, 10),
                    'xp_reward' => $before['xp_reward'], 'perfect_bonus' => $before['perfect_bonus'], 'badge' => $before['badge_id'],
                ];
                $now = ['badge' => $v['badge_id']] + $v;
                $changed = array_values(array_filter(self::LOCKED_AFTER_ATTEMPTS, static fn($f) => $now[$f] !== $was[$f]));
                if ($changed !== []) {
                    throw CatalogException::invalid(array_fill_keys($changed, 'Learners have already taken this quiz, so this can no longer be changed.'));
                }
                if ($v['end_date'] !== substr((string)$before['end_at'], 0, 10) && $v['end_date'] < substr($this->now(), 0, 10)) {
                    throw CatalogException::invalid(['end_date' => 'Learners have taken this quiz: the end date cannot move into the past.']);
                }
            } elseif ($v['questions'] !== $stored) {
                $this->quizzes->replaceQuestions($id, $v['questions']);
            }
            $this->quizzes->update($id, $v, $actorId);
            $this->audit->record('quiz.updated', 'quiz', (string)$id, $actorId, self::auditable($before + ['questions' => $stored]), self::auditable($v));
        });
    }

    /** Closes an active or scheduled quiz: attempts so far stand, no new ones start or submit. */
    public function close(int $id, int $actorId): void
    {
        $this->db->transaction(function () use ($id, $actorId): void {
            $quiz = $this->lockLive($id);
            $state = QuizState::of($quiz, $this->now());
            if ($state !== QuizState::ACTIVE && $state !== QuizState::SCHEDULED) {
                throw CatalogException::conflict('Only an active or scheduled quiz can be closed.');
            }
            $this->quizzes->setStatus($id, 'closed', $actorId);
            $this->audit->record('quiz.closed', 'quiz', (string)$id, $actorId, ['status' => $quiz['status']], ['status' => 'closed']);
        });
    }

    /** Re-opens a closed (or draft) quiz whose end date has not passed. */
    public function activate(int $id, int $actorId): void
    {
        $this->db->transaction(function () use ($id, $actorId): void {
            $quiz = $this->lockLive($id);
            if ($quiz['status'] === 'active') {
                throw CatalogException::conflict('This quiz is already active.');
            }
            if ($quiz['end_at'] !== null && $this->now() > $quiz['end_at']) {
                throw CatalogException::conflict('The end date has passed: edit the end date first.');
            }
            if (count($this->quizzes->questions($id, false)) < QuizRules::QUESTIONS_MIN) {
                throw CatalogException::conflict('Add at least ' . QuizRules::QUESTIONS_MIN . ' questions first.');
            }
            $this->quizzes->setStatus($id, 'active', $actorId);
            $this->audit->record('quiz.activated', 'quiz', (string)$id, $actorId, ['status' => $quiz['status']], ['status' => 'active']);
        });
    }

    /** @return string "deleted" (no attempts) or "archived" (kept for its history) */
    public function delete(int $id, int $actorId): string
    {
        return $this->db->transaction(function () use ($id, $actorId): string {
            $quiz = $this->lockLive($id);
            $attempts = $this->quizzes->attemptCount($id);
            if ($attempts > 0) {
                $this->quizzes->archive($id, $this->now(), $actorId);
                $this->audit->record('quiz.archived', 'quiz', (string)$id, $actorId, ['attempts' => $attempts], ['archived_at' => $this->now()]);
                return 'archived';
            }
            $this->quizzes->delete($id);
            $this->audit->record('quiz.deleted', 'quiz', (string)$id, $actorId, ['title' => $quiz['title']], null);
            return 'deleted';
        });
    }

    /** True when the quiz has attempts (its scoring fields are locked). */
    public function hasAttempts(int $id): bool
    {
        return $this->quizzes->attemptCount($id) > 0;
    }

    /** Stored questions in the builder's shape: {prompt, options: [labels], correct: index}. */
    public static function builderQuestions(array $questions): array
    {
        return array_map(static function (array $q): array {
            $correct = 0;
            foreach ($q['options'] as $j => $o) {
                if ($o['is_correct']) {
                    $correct = $j;
                }
            }
            return ['prompt' => $q['prompt'], 'options' => array_column($q['options'], 'label'), 'correct' => $correct];
        }, $questions);
    }

    private function lockLive(int $id): array
    {
        $quiz = $this->quizzes->lock($id);
        if ($quiz === null || $quiz['archived_at'] !== null) {
            throw CatalogException::notFound('quiz');
        }
        return $quiz;
    }

    /** Audit payload: the answer key is recorded as each question's correct index, which the audit log keeps admin-only. */
    private static function auditable(array $v): array
    {
        return array_intersect_key($v, array_flip(['title', 'questions', 'pass_score', 'attempts_allowed', 'time_limit', 'xp_reward', 'perfect_bonus', 'badge_id', 'start_date', 'end_date', 'start_at', 'end_at', 'leaderboard', 'status']));
    }

    private static function date($value): ?string
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $d !== false && $d->format('Y-m-d') === $value && (int)$d->format('Y') >= 2000 ? $value : null;
    }
}
