<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;

/**
 * Badges awarded to learners (learning_gamification_user_badges). Rows are
 * history: never updated except to attach the XP ledger entry, never
 * deleted. Uniqueness is enforced by the database:
 *   (badge_id, user_id, grant_seq)  one row per grant number, so a badge
 *                                   is held at most max_obtainable times;
 *   grant_key                       one row per deterministic grant identity
 *                                   (a replayed event / double submit).
 */
final class UserBadgeRepository
{
    private Db $db;

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    public function findByKey(string $key): ?array
    {
        return $this->db->selectOne('SELECT id, user_id, badge_id, grant_seq, ledger_id, awarded_at FROM {user_badges} WHERE {tenant} AND grant_key = :k', ['k' => SqlValue::string($key, 64)]);
    }

    /** Active (not revoked) grants of a badge held by a learner. */
    public function activeCount(int $badgeId, int $userId): int
    {
        return (int)$this->db->scalar('SELECT COUNT(*) AS n FROM {user_badges} WHERE {tenant} AND badge_id = :b AND user_id = :u AND revoked_at IS NULL', ['b' => $badgeId, 'u' => $userId]);
    }

    /** The next grant number for (badge, learner); revoked grants keep their number. */
    public function nextSeq(int $badgeId, int $userId): int
    {
        return (int)$this->db->scalar('SELECT COALESCE(MAX(grant_seq), 0) + 1 AS n FROM {user_badges} WHERE {tenant} AND badge_id = :b AND user_id = :u', ['b' => $badgeId, 'u' => $userId]);
    }

    public function insert(int $userId, int $badgeId, int $seq, ?string $key, string $sourceType, ?string $sourceRef, ?int $awardedBy, ?int $ledgerId): int
    {
        return $this->db->insert('user_badges', [
            'user_id' => SqlValue::int($userId),
            'badge_id' => SqlValue::int($badgeId),
            'grant_seq' => SqlValue::int($seq),
            'grant_key' => SqlValue::nullableString($key, 64),
            'source_type' => SqlValue::string($sourceType, 32),
            'source_ref' => SqlValue::nullableString($sourceRef, 191),
            'awarded_by' => SqlValue::nullableInt($awardedBy),
            'ledger_id' => SqlValue::nullableInt($ledgerId),
            'awarded_at' => SqlValue::dateTime(new \DateTimeImmutable('now')),
        ]);
    }

    /**
     * A learner's badges: one row per badge they hold (active grants), with
     * the latest award date and how many times they hold it.
     *
     * @return array<int, array{badge_id: int, times: int, earned_at: string}> keyed by badge id
     */
    public function heldBy(int $userId): array
    {
        $rows = $this->db->select('SELECT badge_id, COUNT(*) AS times, MAX(awarded_at) AS earned_at FROM {user_badges} WHERE {tenant} AND user_id = :u AND revoked_at IS NULL GROUP BY badge_id', ['u' => $userId]);
        $out = [];
        foreach ($rows as $r) {
            $out[(int)$r['badge_id']] = ['badge_id' => (int)$r['badge_id'], 'times' => (int)$r['times'], 'earned_at' => substr((string)$r['earned_at'], 0, 19)];
        }
        return $out;
    }
}
