<?php

namespace Plugin\Gamification\Rewards;

/**
 * Outcome of a RewardEngine call, so callers need not re-query.
 *
 * duplicate = true: the occurrence (or reversal) had already been processed;
 * the fields describe the ORIGINAL transaction and nothing changed now.
 * appliedAmount can be smaller than requestedAmount in magnitude when a
 * deduction or reversal meets the non-negative balance rule.
 */
final class RewardResult
{
    public ?int $transactionId;
    public int $userId;
    public int $requestedAmount;
    public int $appliedAmount;
    public int $previousBalance;
    public int $currentBalance;
    public ?int $previousLevel;
    public ?int $currentLevel;
    public bool $levelChanged;
    public bool $duplicate;
    public bool $reversal;
    public ?int $reversalOf;
    public ?string $idempotencyKey;

    public function __construct(array $f)
    {
        $this->transactionId = $f['transactionId'] ?? null;
        $this->userId = $f['userId'];
        $this->requestedAmount = $f['requestedAmount'];
        $this->appliedAmount = $f['appliedAmount'];
        $this->previousBalance = $f['previousBalance'];
        $this->currentBalance = $f['currentBalance'];
        $this->previousLevel = $f['previousLevel'] ?? null;
        $this->currentLevel = $f['currentLevel'] ?? null;
        $this->levelChanged = $this->previousLevel !== $this->currentLevel;
        $this->duplicate = $f['duplicate'] ?? false;
        $this->reversal = $f['reversal'] ?? false;
        $this->reversalOf = $f['reversalOf'] ?? null;
        $this->idempotencyKey = $f['idempotencyKey'] ?? null;
    }

    /** True when the learner's requested change was reduced by the non-negative rule. */
    public function wasClamped(): bool
    {
        return $this->appliedAmount !== $this->requestedAmount;
    }

    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
