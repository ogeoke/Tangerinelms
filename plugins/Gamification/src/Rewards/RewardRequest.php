<?php

namespace Plugin\Gamification\Rewards;

/**
 * What a caller asks RewardEngine to do. Built only through the named
 * constructors, which validate everything; there is no tenant field - the
 * tenant always comes from the engine's TenantScope.
 *
 * Automatic rewards (rules, challenges, polls, quizzes, achievements…) are
 * idempotent: they carry an IdempotencyKey made of trusted domain identity
 * (event, learner, source, rule, occurrence), so the same occurrence can
 * never be rewarded twice.
 *
 * Manual adjustments are deliberate admin actions: each one is a new
 * transaction, even with the same amount and reason. An optional submission
 * token (e.g. one per rendered form) protects against a double-submitted
 * form without merging two genuine adjustments.
 */
final class RewardRequest
{
    public const MAX_AMOUNT = 1000000;

    /** Automatic sources (from domain engines). */
    public const AUTOMATIC_SOURCES = ['rule', 'challenge', 'poll', 'quiz', 'achievement', 'badge', 'event', 'system'];
    /** processed_events source type of RuleEngine's execution records (never a reward source). */
    public const RULE_EXECUTION = 'rule_run';
    public const SOURCE_MANUAL = 'manual';

    public const KIND_AWARD = 'award';
    public const KIND_DEDUCTION = 'deduction';

    public string $kind;
    public int $userId;
    /** Positive magnitude; the kind gives the sign. */
    public int $amount;
    public string $sourceType;
    public ?string $sourceRef;
    public ?string $eventName;
    public ?int $ruleId;
    public ?int $courseId;
    public ?string $description;
    public ?string $reason;
    public ?int $actorId;
    public ?IdempotencyKey $key;
    public array $context;
    /** When the rewarded occurrence happened (rules: the event time); stored on the receipt. */
    public ?\DateTimeImmutable $occurredAt = null;

    private function __construct()
    {
    }

    /**
     * An automatic award, idempotent on $key.
     *
     * @param array $context small JSON-encodable metadata stored with the ledger row (e.g. conditions evaluated)
     */
    public static function automaticAward(int $userId, int $amount, IdempotencyKey $key, ?string $description = null, ?int $courseId = null, array $context = []): self
    {
        return self::automatic(self::KIND_AWARD, $userId, $amount, $key, $description, $courseId, $context);
    }

    /** An automatic deduction (e.g. a rule penalty), idempotent on $key. */
    public static function automaticDeduction(int $userId, int $amount, IdempotencyKey $key, ?string $description = null, ?int $courseId = null, array $context = []): self
    {
        return self::automatic(self::KIND_DEDUCTION, $userId, $amount, $key, $description, $courseId, $context);
    }

    /** A manual award by an admin; $reason is required. */
    public static function manualAward(int $userId, int $amount, int $actorId, string $reason, ?string $submissionToken = null): self
    {
        return self::manual(self::KIND_AWARD, $userId, $amount, $actorId, $reason, $submissionToken);
    }

    /** A manual deduction by an admin; $reason is required. */
    public static function manualDeduction(int $userId, int $amount, int $actorId, string $reason, ?string $submissionToken = null): self
    {
        return self::manual(self::KIND_DEDUCTION, $userId, $amount, $actorId, $reason, $submissionToken);
    }

    /** The same automatic request, stamped with the time of the occurrence it rewards. */
    public function withOccurredAt(\DateTimeImmutable $at): self
    {
        if ($this->isManual()) {
            throw new \LogicException('Manual adjustments are stamped with the time they are made.');
        }
        $copy = clone $this;
        $copy->occurredAt = $at;
        return $copy;
    }

    public function isManual(): bool
    {
        return $this->sourceType === self::SOURCE_MANUAL;
    }

    /** The signed requested change. */
    public function signedAmount(): int
    {
        return $this->kind === self::KIND_DEDUCTION ? -$this->amount : $this->amount;
    }

    /** Ledger entry_type for this request. */
    public function entryType(): string
    {
        return ($this->isManual() ? 'manual_' : '') . $this->kind;
    }

    private static function automatic(string $kind, int $userId, int $amount, IdempotencyKey $key, ?string $description, ?int $courseId, array $context): self
    {
        $r = new self();
        $r->kind = $kind;
        $r->userId = self::userId($userId);
        $r->amount = self::amount($amount);
        if (!in_array($key->sourceType, self::AUTOMATIC_SOURCES, true)) {
            throw new \InvalidArgumentException('This key is not a reward key.');
        }
        $r->sourceType = $key->sourceType;
        $r->sourceRef = $key->sourceRef;
        $r->eventName = $key->eventName;
        $r->ruleId = $key->ruleId;
        $r->courseId = $courseId !== null ? self::positive($courseId, 'course id') : null;
        $r->description = self::text($description, 255, false);
        $r->reason = null;
        $r->actorId = null;
        $r->key = $key;
        $r->context = self::context($context);
        if ($key->userId !== $r->userId) {
            throw new \InvalidArgumentException('The idempotency key is for another learner.');
        }
        return $r;
    }

    private static function manual(string $kind, int $userId, int $amount, int $actorId, string $reason, ?string $submissionToken): self
    {
        $r = new self();
        $r->kind = $kind;
        $r->userId = self::userId($userId);
        $r->amount = self::amount($amount);
        $r->sourceType = self::SOURCE_MANUAL;
        $r->sourceRef = null;
        $r->eventName = 'manual.adjustment';
        $r->ruleId = null;
        $r->courseId = null;
        $r->reason = self::text($reason, 500, true);
        $r->description = $kind === self::KIND_AWARD ? 'Admin adjustment' : 'Admin deduction';
        $r->actorId = self::positive($actorId, 'actor id');
        $r->key = $submissionToken === null ? null : IdempotencyKey::manualSubmission($r->userId, $submissionToken);
        $r->context = [];
        return $r;
    }

    private static function userId(int $userId): int
    {
        return self::positive($userId, 'learner id');
    }

    private static function positive(int $value, string $what): int
    {
        if ($value <= 0) {
            throw new \InvalidArgumentException('Invalid ' . $what . '.');
        }
        return $value;
    }

    private static function amount(int $amount): int
    {
        if ($amount < 1 || $amount > self::MAX_AMOUNT) {
            throw new \InvalidArgumentException('Amounts must be between 1 and ' . number_format(self::MAX_AMOUNT) . '.');
        }
        return $amount;
    }

    private static function text(?string $value, int $max, bool $required): ?string
    {
        $value = $value === null ? null : trim($value);
        if ($value === null || $value === '') {
            if ($required) {
                throw new \InvalidArgumentException('A reason is required.');
            }
            return null;
        }
        if (!mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > $max) {
            throw new \InvalidArgumentException('Text must be valid and at most ' . $max . ' characters.');
        }
        return $value;
    }

    private static function context(array $context): array
    {
        $json = json_encode($context, JSON_UNESCAPED_UNICODE);
        if ($json === false || strlen($json) > 4000) {
            throw new \InvalidArgumentException('Reward context must be JSON-encodable and at most 4,000 bytes.');
        }
        return $context;
    }
}
