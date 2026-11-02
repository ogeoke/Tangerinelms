<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Infrastructure\Db;

/**
 * The learner's reserved / consumed reward points (user_state.xp_spent_total): the only column reward
 * redemptions ever write. It never changes xp_total, xp_earned_total, level or the XP ledger (those change
 * only through RewardEngine), so spending points cannot lower a level or a leaderboard rank. Reads and
 * locking of the row delegate to UserStateRepository, so redemptions, awards and manual XP changes of the
 * same learner are serialised on the same row lock.
 */
final class ReservedPointsRepository
{
    private Db $db;
    private UserStateRepository $state;

    public function __construct(Db $db)
    {
        $this->db = $db;
        $this->state = new UserStateRepository($db);
    }

    public function ensure(int $userId): bool
    {
        return $this->state->ensure($userId);
    }

    /** @return array|null xp_total, xp_spent_total, level_id of the learner (unlocked read) */
    public function find(int $userId): ?array
    {
        return $this->db->selectOne('SELECT s.xp_total, s.xp_earned_total, s.xp_spent_total, s.level_id FROM {user_state} s WHERE {tenant:s} AND s.user_id = :u', ['u' => $userId]);
    }

    /** Locks the learner's row until the transaction ends and returns it. */
    public function lock(int $userId): ?array
    {
        return $this->state->lock($userId);
    }

    /**
     * Moves the reserved total by $delta (positive: a redemption holds more; negative: a release).
     * The row must be locked by lock() in this transaction; the result never goes below zero.
     */
    public function adjust(int $userId, int $delta): void
    {
        $this->db->execute('UPDATE {user_state} SET xp_spent_total = xp_spent_total + :d WHERE {tenant} AND user_id = :u AND xp_spent_total + :d2 >= 0', ['d' => $delta, 'u' => $userId, 'd2' => $delta]);
    }
}
