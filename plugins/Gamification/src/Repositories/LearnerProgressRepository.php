<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Infrastructure\Db;

/**
 * Read-only view of a learner's stored balance, for learner screens. The
 * balance is only ever written by RewardEngine.
 */
final class LearnerProgressRepository
{
    private Db $db;

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    /** The learner's effective balance (0 before their first reward). */
    public function balance(int $userId): int
    {
        return (int)($this->db->scalar('SELECT xp_total FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $userId]) ?? 0);
    }
}
