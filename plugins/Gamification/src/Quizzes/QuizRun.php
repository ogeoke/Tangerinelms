<?php

namespace Plugin\Gamification\Quizzes;

/**
 * One started quiz run (Phase 5C), created by QuizAttemptService::start()
 * and kept SERVER-SIDE (the learner's session) until the submission. It is
 * bound to the learner, the tenant, the quiz and the attempt number, and it
 * carries the trusted start time (a Unix timestamp from the server clock)
 * and the fingerprint of the quiz's scoring configuration at the start.
 * Nothing in it ever comes from the browser.
 *
 * Deadline (timed quizzes): start + the quiz's time limit; a submission at
 * or before the deadline second is accepted, a later one has expired.
 * Unlimited quizzes have no deadline.
 */
final class QuizRun
{
    public int $quizId;
    public int $userId;
    public ?int $tenantId;
    public int $attempt;
    public int $startedAt;
    public string $fingerprint;

    public function __construct(int $quizId, int $userId, ?int $tenantId, int $attempt, int $startedAt, string $fingerprint)
    {
        $this->quizId = $quizId;
        $this->userId = $userId;
        $this->tenantId = $tenantId;
        $this->attempt = $attempt;
        $this->startedAt = $startedAt;
        $this->fingerprint = $fingerprint;
    }

    /** The last second a submission is accepted, or null (Unlimited). */
    public function deadline(?int $limitSeconds): ?int
    {
        return $limitSeconds === null ? null : $this->startedAt + $limitSeconds;
    }

    /** Whether a submission at $at (Unix seconds) is inside the run's window. */
    public function accepts(int $at, ?int $limitSeconds): bool
    {
        $deadline = $this->deadline($limitSeconds);
        return $deadline === null || $at <= $deadline;
    }

    public function toArray(): array
    {
        return ['quiz' => $this->quizId, 'user' => $this->userId, 'tenant' => $this->tenantId, 'attempt' => $this->attempt, 'started_at' => $this->startedAt, 'fingerprint' => $this->fingerprint];
    }

    /** A run read back from server-side storage, or null when it is not a well-formed run. */
    public static function fromArray($a): ?self
    {
        if (!is_array($a)) {
            return null;
        }
        foreach (['quiz', 'user', 'attempt', 'started_at'] as $k) {
            if (!is_int($a[$k] ?? null)) {
                return null;
            }
        }
        if (!array_key_exists('tenant', $a) || ($a['tenant'] !== null && !is_int($a['tenant'])) || !is_string($a['fingerprint'] ?? null)) {
            return null;
        }
        return new self($a['quiz'], $a['user'], $a['tenant'], $a['attempt'], $a['started_at'], $a['fingerprint']);
    }
}
