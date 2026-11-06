<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\DbException;
use Plugin\Gamification\Infrastructure\SqlValue;

/**
 * The per-learner projection (learning_gamification_user_state): current
 * effective balance, lifetime earned, level. The ledger is the source of
 * truth; RewardEngine keeps this row in step inside the same transaction.
 *
 * user_id is unique across the whole install, so a learner's state can
 * only ever belong to one tenant.
 */
final class UserStateRepository
{
    private Db $db;

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    public function find(int $userId): ?array
    {
        return $this->db->selectOne('SELECT * FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $userId]);
    }

    /**
     * Makes sure the learner has a state row in this tenant. Safe to race
     * (the unique user_id index decides). Returns false when the learner's
     * row exists in another tenant - the caller must refuse.
     */
    public function ensure(int $userId): bool
    {
        if ($this->find($userId) !== null) {
            return true;
        }
        try {
            $this->db->insert('user_state', ['user_id' => SqlValue::int($userId)]);
            return true;
        } catch (DbException $e) {
            // Created concurrently in this tenant (fine), or it belongs to another tenant (refuse).
            return $this->find($userId) !== null;
        }
    }

    /**
     * Locks the learner's row until the transaction ends and returns its
     * current committed values. Every balance mutation starts here, which
     * serialises concurrent mutations of the same learner.
     */
    public function lock(int $userId): ?array
    {
        $rows = $this->db->selectForUpdate('SELECT id, user_id, xp_total, xp_earned_total, xp_spent_total, level_id FROM {user_state} s {lock} WHERE {tenant:s} AND s.user_id = :u', ['u' => $userId]);
        return $rows[0] ?? null;
    }

    /** Writes the new projection for a locked row. */
    public function store(int $userId, int $xpTotal, int $earnedTotal, ?int $levelId): void
    {
        if ($xpTotal < 0 || $earnedTotal < 0) {
            throw new \LogicException('Balances are never negative.');
        }
        // The row was locked by lock() in this transaction, so it exists. The
        // affected-row count is not checked: MySQL reports only changed rows.
        $this->db->execute(
            'UPDATE {user_state} SET xp_total = :xp, xp_earned_total = :earned, level_id = :level, updated_at = :now WHERE {tenant} AND user_id = :u',
            ['xp' => $xpTotal, 'earned' => $earnedTotal, 'level' => SqlValue::nullableInt($levelId), 'now' => SqlValue::dateTime(new \DateTimeImmutable('now')), 'u' => $userId]
        );
    }
}
