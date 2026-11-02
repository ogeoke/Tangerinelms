<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\DbException;
use Plugin\Gamification\Infrastructure\SqlValue;
use Plugin\Gamification\Rewards\RewardRequest;

/**
 * Idempotency receipts (learning_gamification_processed_events): one row per
 * automatic reward, unique on dedupe_hash. The unique index is the final
 * authority; claim() never relies on a prior SELECT.
 */
final class ProcessedEventRepository
{
    private Db $db;

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    /**
     * Claims a receipt; returns its id, or null when the hash was already
     * claimed (by this tenant). A failed insert is resolved by re-reading
     * the hash - Tangerine365's MSSQL driver does not expose error codes.
     */
    public function claim(string $hash, string $eventName, int $userId, string $sourceType, ?string $sourceRef, ?int $ruleId, ?\DateTimeImmutable $occurredAt = null): ?int
    {
        try {
            return $this->db->insert('processed_events', [
                'occurred_at' => SqlValue::nullableDateTime($occurredAt),
                'dedupe_hash' => SqlValue::string($hash, 64),
                'event_name' => SqlValue::string($eventName, 64),
                'user_id' => SqlValue::int($userId),
                'source_type' => SqlValue::string($sourceType, 32),
                'source_ref' => SqlValue::nullableString($sourceRef, 191),
                'rule_id' => SqlValue::nullableInt($ruleId),
            ]);
        } catch (DbException $e) {
            if ($this->findByHash($hash) !== null) {
                return null;
            }
            throw $e;
        }
    }

    /**
     * A learner's execution history for one rule: RuleEngine's execution
     * records (source type "rule_run"), written in the same transaction as
     * the rule's rewards, so each one is a successful execution whether the
     * rule paid XP, a badge or both. How many, and the latest occurrence
     * time. Used for max-per-learner and cooldown.
     *
     * @return array{count: int, last: ?string}
     */
    public function ruleHistory(int $ruleId, int $userId): array
    {
        $row = $this->db->selectOne('SELECT COUNT(*) AS n, MAX(occurred_at) AS last_at FROM {processed_events} WHERE {tenant} AND rule_id = :r AND user_id = :u AND source_type = :t', ['r' => $ruleId, 'u' => $userId, 't' => RewardRequest::RULE_EXECUTION]);
        return ['count' => (int)($row['n'] ?? 0), 'last' => $row['last_at'] === null ? null : substr((string)$row['last_at'], 0, 19)];
    }

    /** Execution records and XP receipts of a rule (any learner): its reward history. */
    public function countForRule(int $ruleId): int
    {
        return (int)$this->db->scalar('SELECT COUNT(*) AS n FROM {processed_events} WHERE {tenant} AND rule_id = :r', ['r' => $ruleId]);
    }

    public function findByHash(string $hash): ?array
    {
        return $this->db->selectOne('SELECT * FROM {processed_events} WHERE {tenant} AND dedupe_hash = :h', ['h' => SqlValue::string($hash, 64)]);
    }
}
