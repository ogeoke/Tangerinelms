<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\DbException;
use Plugin\Gamification\Infrastructure\SqlValue;

/**
 * The immutable reward ledger (learning_gamification_xp_ledger), scoped to
 * the Db's tenant. There is deliberately no update or delete method, and Db
 * itself refuses UPDATE / DELETE on this table: a correction is a new row
 * (a reversal with reversal_of_id pointing at the original).
 *
 *   amount         the requested signed change
 *   applied_amount the change actually applied after the non-negative
 *                  balance rule; SUM(applied_amount) = the learner's balance
 *   balance_after  the effective balance after this row
 */
final class XpLedgerRepository
{
    private Db $db;

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    /**
     * Appends one entry and returns its id. Only RewardEngine calls this.
     *
     * @param array<string, mixed> $entry column => value (SqlValue or scalar)
     */
    public function append(array $entry): int
    {
        return $this->db->insert('xp_ledger', $entry);
    }

    /**
     * Appends a reversal entry; returns null when the original already has a
     * reversal (the unique reversal_of_id index decides, then the existing
     * reversal is looked up - Tangerine365's MSSQL driver hides error codes).
     *
     * @param array<string, mixed> $entry must contain reversal_of_id
     */
    public function appendReversal(array $entry, int $originalId): ?int
    {
        try {
            return $this->db->insert('xp_ledger', $entry);
        } catch (DbException $e) {
            if ($this->reversalOf($originalId) !== null) {
                return null;
            }
            throw $e;
        }
    }

    public function find(int $id): ?array
    {
        return $this->db->selectOne('SELECT * FROM {xp_ledger} WHERE {tenant} AND id = :id', ['id' => $id]);
    }

    public function findByProcessedEvent(int $processedEventId): ?array
    {
        return $this->db->selectOne('SELECT * FROM {xp_ledger} WHERE {tenant} AND processed_event_id = :p', ['p' => $processedEventId]);
    }

    /** The reversal of an entry, if any. */
    public function reversalOf(int $originalId): ?array
    {
        return $this->db->selectOne('SELECT * FROM {xp_ledger} WHERE {tenant} AND reversal_of_id = :id', ['id' => $originalId]);
    }

    /** SUM(applied_amount) for a learner: equals the effective balance. */
    public function appliedTotal(int $userId): int
    {
        return (int)$this->db->scalar('SELECT COALESCE(SUM(applied_amount), 0) FROM {xp_ledger} WHERE {tenant} AND user_id = :u', ['u' => $userId]);
    }

    /** @return array<int, array<string, mixed>> newest first */
    public function forUser(int $userId, int $limit = 50, int $offset = 0): array
    {
        return $this->db->select('SELECT * FROM {xp_ledger} WHERE {tenant} AND user_id = :u ORDER BY id DESC', ['u' => $userId], $limit, $offset);
    }

    public function countForUser(int $userId): int
    {
        return (int)$this->db->scalar('SELECT COUNT(*) FROM {xp_ledger} WHERE {tenant} AND user_id = :u', ['u' => $userId]);
    }

    /** Helper for callers building entries. */
    public static function text(?string $value, int $max): SqlValue
    {
        return SqlValue::nullableString($value, $max);
    }
}
