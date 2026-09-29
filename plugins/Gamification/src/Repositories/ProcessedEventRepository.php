<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\DbException;
use Plugin\Gamification\Infrastructure\SqlValue;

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
     * the hash - Forma's MSSQL driver does not expose error codes.
     */
    public function claim(string $hash, string $eventName, int $userId, string $sourceType, ?string $sourceRef, ?int $ruleId): ?int
    {
        try {
            return $this->db->insert('processed_events', [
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

    public function findByHash(string $hash): ?array
    {
        return $this->db->selectOne('SELECT * FROM {processed_events} WHERE {tenant} AND dedupe_hash = :h', ['h' => SqlValue::string($hash, 64)]);
    }
}
