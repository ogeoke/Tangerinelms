<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;

/**
 * The one write to learner state outside RewardEngine: re-deriving each
 * learner's level (user_state.level_id) after the tenant's ladder changed.
 * It writes ONLY level_id and updated_at - never a balance, a lifetime
 * total or the ledger (RewardInvariantTest checks this file for that).
 */
final class LevelProjectionRepository
{
    private Db $db;

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    /**
     * Re-derives every learner's level_id from their CURRENT balance and the
     * given active ladder (ordered by min_xp), after the ladder changed.
     * Only level_id is written - never xp_total, xp_earned_total or the
     * ledger. Set-based: one UPDATE per band, plus one for balances below
     * the lowest threshold (no level). Returns the rows touched.
     *
     * @param array<int, array{id: int, min_xp: int}> $ladder
     */
    public function reprojectLevels(array $ladder): int
    {
        $touched = 0;
        $now = SqlValue::dateTime(new \DateTimeImmutable('now'));
        $lowest = $ladder[0]['min_xp'] ?? null;
        if ($lowest === null) {
            return $this->db->execute('UPDATE {user_state} SET level_id = NULL, updated_at = :now WHERE {tenant} AND level_id IS NOT NULL', ['now' => $now]);
        }
        $touched += $this->db->execute('UPDATE {user_state} SET level_id = NULL, updated_at = :now WHERE {tenant} AND xp_total < :lo AND level_id IS NOT NULL', ['now' => $now, 'lo' => $lowest]);
        foreach ($ladder as $i => $level) {
            $next = $ladder[$i + 1]['min_xp'] ?? null;
            $params = ['id' => (int)$level['id'], 'now' => $now, 'lo' => (int)$level['min_xp']];
            $band = 'xp_total >= :lo';
            if ($next !== null) {
                $band .= ' AND xp_total < :hi';
                $params['hi'] = (int)$next;
            }
            $params['id2'] = (int)$level['id'];
            $touched += $this->db->execute('UPDATE {user_state} SET level_id = :id, updated_at = :now WHERE {tenant} AND ' . $band . ' AND (level_id IS NULL OR level_id <> :id2)', $params);
        }
        return $touched;
    }
}
