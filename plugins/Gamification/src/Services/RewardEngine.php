<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;
use Plugin\Gamification\Repositories\AuditLogRepository;
use Plugin\Gamification\Repositories\LearnerRepository;
use Plugin\Gamification\Repositories\NotificationRepository;
use Plugin\Gamification\Repositories\ProcessedEventRepository;
use Plugin\Gamification\Repositories\UserStateRepository;
use Plugin\Gamification\Repositories\XpLedgerRepository;
use Plugin\Gamification\Rewards\RewardException;
use Plugin\Gamification\Rewards\RewardRequest;
use Plugin\Gamification\Rewards\RewardResult;

/**
 * THE ONLY WAY GAMIFICATION XP CHANGES.
 *
 * Every XP mutation - rules, challenges, polls, quizzes, achievements,
 * manual admin adjustments, reversals - goes through this class. Nothing
 * else writes xp_ledger or user_state balances (repositories persist on the
 * engine's behalf; Db refuses UPDATE / DELETE on the ledger).
 *
 * One mutation = one transaction (Db::transaction; joins a caller's
 * transaction if there is one):
 *
 *   lock the learner's state row          (serialises that learner)
 *   claim the idempotency receipt         (automatic rewards; unique hash decides)
 *   compute the applied amount            (balance never below 0)
 *   append the immutable ledger entry
 *   update balance, lifetime earned, level
 *   audit                                 (manual adjustments and reversals)
 *   enqueue celebration outbox rows       (XP gained, level up)
 *
 * Any failure rolls the whole mutation back. A duplicate occurrence returns
 * the original result without writing anything and without throwing.
 *
 * Balance rule: the effective balance is never negative. A deduction larger
 * than the balance is applied only down to 0; the ledger keeps the
 * requested amount (amount) and the applied one (applied_amount), and
 * SUM(applied_amount) always equals the balance.
 */
final class RewardEngine
{
    private const INT_MAX = 2147483647;

    private Db $db;
    private XpLedgerRepository $ledger;
    private UserStateRepository $states;
    private ProcessedEventRepository $receipts;
    private LearnerRepository $learners;
    private NotificationRepository $notifications;
    private AuditLogRepository $audit;
    private LevelService $levels;
    /** @var callable|null test / diagnostics hook, called with a stage name inside the transaction */
    private $checkpoint;

    public function __construct(Db $db, ?callable $checkpoint = null)
    {
        $this->db = $db;
        $this->ledger = new XpLedgerRepository($db);
        $this->states = new UserStateRepository($db);
        $this->receipts = new ProcessedEventRepository($db);
        $this->learners = new LearnerRepository($db);
        $this->notifications = new NotificationRepository($db);
        $this->audit = new AuditLogRepository($db);
        $this->levels = new LevelService($db);
        $this->checkpoint = $checkpoint;
    }

    public static function current(): self
    {
        return new self(Db::current());
    }

    /** Awards (automatic or manual) - see RewardRequest's constructors. */
    public function award(RewardRequest $request): RewardResult
    {
        if ($request->kind !== RewardRequest::KIND_AWARD) {
            throw new \InvalidArgumentException('award() needs an award request.');
        }
        return $this->apply($request);
    }

    /** Deductions (automatic or manual); applied only down to a balance of 0. */
    public function deduct(RewardRequest $request): RewardResult
    {
        if ($request->kind !== RewardRequest::KIND_DEDUCTION) {
            throw new \InvalidArgumentException('deduct() needs a deduction request.');
        }
        return $this->apply($request);
    }

    /**
     * Applies an award or deduction.
     *
     * @throws RewardException when the learner is not in this tenant or the balance would overflow
     */
    public function apply(RewardRequest $r): RewardResult
    {
        $hash = $r->key ? $r->key->hash($this->db->scope()->tenantId()) : null;
        if ($hash !== null && ($existing = $this->duplicateOf($r, $hash)) !== null) {
            return $existing;
        }
        $this->prepareLearner($r->userId);

        return $this->db->transaction(function () use ($r, $hash): RewardResult {
            $state = $this->lockState($r->userId);
            $processedId = null;
            if ($hash !== null) {
                $processedId = $this->receipts->claim($hash, (string)$r->eventName, $r->userId, $r->sourceType, $r->sourceRef, $r->ruleId, $r->occurredAt);
                if ($processedId === null) {
                    // Claimed concurrently: nothing was written here, report the original.
                    return $this->duplicateOf($r, $hash) ?? throw new RewardException('The reward was processed concurrently; retry to read its result.');
                }
            }
            $this->reach('receipt');

            $previous = (int)$state['xp_total'];
            $requested = $r->signedAmount();
            $applied = $this->applicable($previous, $requested);
            $current = $previous + $applied;
            $earned = (int)$state['xp_earned_total'] + ($r->kind === RewardRequest::KIND_AWARD ? $applied : 0);
            if ($earned > self::INT_MAX) {
                throw new RewardException('The lifetime total would exceed the supported maximum.');
            }

            $ledgerId = $this->ledger->append([
                'user_id' => SqlValue::int($r->userId),
                'entry_type' => SqlValue::string($r->entryType(), 24),
                'reward_type' => SqlValue::string('xp', 16),
                'status' => SqlValue::string('granted', 16),
                'amount' => SqlValue::int($requested),
                'applied_amount' => SqlValue::int($applied),
                'balance_after' => SqlValue::int($current),
                'source_type' => SqlValue::string($r->sourceType, 32),
                'source_ref' => SqlValue::nullableString($r->sourceRef, 191),
                'rule_id' => SqlValue::nullableInt($r->ruleId),
                'event_name' => SqlValue::nullableString($r->eventName, 64),
                'processed_event_id' => SqlValue::nullableInt($processedId),
                'course_id' => SqlValue::nullableInt($r->courseId),
                'description' => SqlValue::nullableString($r->description, 255),
                'reason' => SqlValue::nullableString($r->reason, 500),
                'context_json' => SqlValue::nullableString($r->context ? json_encode($r->context, JSON_UNESCAPED_UNICODE) : null),
                'created_by' => SqlValue::nullableInt($r->actorId),
            ]);
            $this->reach('ledger');

            [$previousLevel, $currentLevel] = $this->updateState($r->userId, $previous, $current, $earned);

            if ($r->isManual()) {
                $this->audit->record(
                    'xp.' . $r->entryType(), 'xp_ledger', (string)$ledgerId, $r->actorId,
                    ['balance' => $previous],
                    ['requested' => $requested, 'applied' => $applied, 'balance' => $current, 'ledger_id' => $ledgerId],
                    $r->reason, $r->userId
                );
                $this->reach('audit');
            }
            $this->enqueueCelebrations($r->userId, $applied, $current, $previousLevel, $currentLevel, $ledgerId);

            return new RewardResult([
                'transactionId' => $ledgerId, 'userId' => $r->userId, 'requestedAmount' => $requested, 'appliedAmount' => $applied,
                'previousBalance' => $previous, 'currentBalance' => $current,
                'previousLevel' => $previousLevel['level_number'] ?? null, 'currentLevel' => $currentLevel['level_number'] ?? null,
                'idempotencyKey' => $hash,
            ]);
        });
    }

    /**
     * Reverses a ledger entry with a compensating entry (the original is
     * never changed). The reversal negates the original's applied amount,
     * again applied only down to a balance of 0. Each entry can be reversed
     * once; a second attempt returns the existing reversal (duplicate).
     * Reversals themselves cannot be reversed. Audited.
     *
     * @throws RewardException for an unknown / other-tenant entry or a reversal entry
     */
    public function reverse(int $transactionId, int $actorId, string $reason): RewardResult
    {
        $reason = trim($reason);
        if ($actorId <= 0 || $reason === '' || mb_strlen($reason) > 500 || !mb_check_encoding($reason, 'UTF-8')) {
            throw new \InvalidArgumentException('A reversal needs an actor and a reason of at most 500 characters.');
        }
        $original = $this->ledger->find($transactionId);
        if ($original === null) {
            throw new RewardException('Unknown transaction.');
        }
        if ($original['reversal_of_id'] !== null || $original['entry_type'] === 'reversal') {
            throw new RewardException('A reversal cannot itself be reversed.');
        }
        $userId = (int)$original['user_id'];
        if (($existing = $this->ledger->reversalOf($transactionId)) !== null) {
            return $this->resultFromEntry($existing, true);
        }
        $this->prepareLearner($userId);

        return $this->db->transaction(function () use ($original, $transactionId, $userId, $actorId, $reason): RewardResult {
            $state = $this->lockState($userId);
            if (($existing = $this->ledger->reversalOf($transactionId)) !== null) {
                return $this->resultFromEntry($existing, true);
            }
            $previous = (int)$state['xp_total'];
            $requested = -(int)$original['applied_amount'];
            $applied = $this->applicable($previous, $requested);
            $current = $previous + $applied;
            $earned = (int)$state['xp_earned_total'];
            if (in_array($original['entry_type'], ['award', 'manual_award'], true)) {
                $earned = max(0, $earned + $applied); // taking back earned XP lowers the lifetime total
            }

            $reversalId = $this->ledger->appendReversal([
                'user_id' => SqlValue::int($userId),
                'entry_type' => SqlValue::string('reversal', 24),
                'reward_type' => SqlValue::string('xp', 16),
                'status' => SqlValue::string('granted', 16),
                'amount' => SqlValue::int($requested),
                'applied_amount' => SqlValue::int($applied),
                'balance_after' => SqlValue::int($current),
                'source_type' => SqlValue::string((string)$original['source_type'], 32),
                'source_ref' => SqlValue::nullableString($original['source_ref'] === null ? null : (string)$original['source_ref'], 191),
                'rule_id' => SqlValue::nullableInt($original['rule_id'] === null ? null : (int)$original['rule_id']),
                'event_name' => SqlValue::string('reward.reversed', 64),
                'course_id' => SqlValue::nullableInt($original['course_id'] === null ? null : (int)$original['course_id']),
                'description' => SqlValue::string('Reversal of transaction #' . $transactionId, 255),
                'reason' => SqlValue::string($reason, 500),
                'reversal_of_id' => SqlValue::int($transactionId),
                'created_by' => SqlValue::int($actorId),
            ], $transactionId);
            if ($reversalId === null) {
                return $this->resultFromEntry($this->ledger->reversalOf($transactionId), true);
            }
            $this->reach('ledger');

            [$previousLevel, $currentLevel] = $this->updateState($userId, $previous, $current, $earned);
            $this->audit->record('xp.reversal', 'xp_ledger', (string)$reversalId, $actorId,
                ['balance' => $previous, 'original' => $transactionId, 'original_applied' => (int)$original['applied_amount']],
                ['requested' => $requested, 'applied' => $applied, 'balance' => $current, 'ledger_id' => $reversalId],
                $reason, $userId);
            $this->reach('audit');

            return new RewardResult([
                'transactionId' => $reversalId, 'userId' => $userId, 'requestedAmount' => $requested, 'appliedAmount' => $applied,
                'previousBalance' => $previous, 'currentBalance' => $current,
                'previousLevel' => $previousLevel['level_number'] ?? null, 'currentLevel' => $currentLevel['level_number'] ?? null,
                'reversal' => true, 'reversalOf' => $transactionId,
            ]);
        });
    }

    /**
     * Makes sure the learner can receive rewards in this tenant (member of the
     * tenant, state row present) without changing any balance. Callers that
     * award inside their own transaction (RuleEngine) call it first, outside
     * that transaction, so a learner's first rewards never race to create the
     * state row inside overlapping transactions.
     *
     * @throws RewardException when the learner is not in this tenant
     */
    public function prepare(int $userId): void
    {
        if ($this->db->inTransaction()) {
            throw new \LogicException('prepare() runs outside a transaction.');
        }
        $this->prepareLearner($userId);
    }

    // ------------------------------------------------------------------ internals

    /** The learner must be a user of this tenant, with a state row here. */
    private function prepareLearner(int $userId): void
    {
        if (!$this->learners->belongsToScope($userId)) {
            throw new RewardException('The learner is not part of this tenant.');
        }
        if (!$this->states->ensure($userId)) {
            throw new RewardException('The learner\'s gamification state belongs to another tenant.');
        }
    }

    private function lockState(int $userId): array
    {
        $state = $this->states->lock($userId);
        if ($state === null) {
            throw new RewardException('The learner has no gamification state in this tenant.');
        }
        $this->reach('locked');
        return $state;
    }

    /** Applied change for a requested one: never below a balance of 0, never above INT max. */
    private function applicable(int $balance, int $requested): int
    {
        if ($requested < 0) {
            return -min($balance, -$requested);
        }
        if ($balance + $requested > self::INT_MAX) {
            throw new RewardException('The balance would exceed the supported maximum.');
        }
        return $requested;
    }

    /** @return array{0: ?array, 1: ?array} previous and current level */
    private function updateState(int $userId, int $previous, int $current, int $earned): array
    {
        $previousLevel = $this->levels->levelFor($previous);
        $currentLevel = $this->levels->levelFor($current);
        $this->reach('level');
        $this->states->store($userId, $current, $earned, $currentLevel['id'] ?? null);
        $this->reach('balance');
        return [$previousLevel, $currentLevel];
    }

    private function enqueueCelebrations(int $userId, int $applied, int $balance, ?array $previousLevel, ?array $currentLevel, int $ledgerId): void
    {
        if ($applied > 0) {
            $this->notifications->enqueue($userId, 'xp', ['amount' => $applied, 'balance' => $balance], $ledgerId);
        }
        if ($currentLevel !== null && ($previousLevel === null || $currentLevel['level_number'] > $previousLevel['level_number'])) {
            $this->notifications->enqueue($userId, 'level_up', ['level_number' => $currentLevel['level_number'], 'name' => $currentLevel['name']], $ledgerId);
        }
        $this->reach('notification');
    }

    private function duplicateOf(RewardRequest $r, string $hash): ?RewardResult
    {
        $receipt = $this->receipts->findByHash($hash);
        if ($receipt === null) {
            return null;
        }
        $entry = $this->ledger->findByProcessedEvent((int)$receipt['id']);
        return $entry === null ? null : $this->resultFromEntry($entry, true, $hash);
    }

    /** Result describing an existing entry (levels computed with the current ladder). */
    private function resultFromEntry(?array $entry, bool $duplicate, ?string $hash = null): RewardResult
    {
        if ($entry === null) {
            throw new RewardException('The existing transaction could not be read.');
        }
        $current = (int)$entry['balance_after'];
        $previous = $current - (int)$entry['applied_amount'];
        return new RewardResult([
            'transactionId' => (int)$entry['id'], 'userId' => (int)$entry['user_id'],
            'requestedAmount' => (int)$entry['amount'], 'appliedAmount' => (int)$entry['applied_amount'],
            'previousBalance' => $previous, 'currentBalance' => $current,
            'previousLevel' => $this->levels->levelFor($previous)['level_number'] ?? null,
            'currentLevel' => $this->levels->levelFor($current)['level_number'] ?? null,
            'duplicate' => $duplicate, 'reversal' => $entry['reversal_of_id'] !== null,
            'reversalOf' => $entry['reversal_of_id'] !== null ? (int)$entry['reversal_of_id'] : null,
            'idempotencyKey' => $hash,
        ]);
    }

    private function reach(string $stage): void
    {
        if ($this->checkpoint !== null) {
            ($this->checkpoint)($stage);
        }
    }
}
