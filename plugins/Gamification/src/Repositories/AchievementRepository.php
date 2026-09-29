<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;

/**
 * The tenant's achievement catalog (learning_gamification_achievements) and
 * learners' unlocks (learning_gamification_user_achievements, one row per
 * learner and achievement - unique). Tenant-scoped by Db; an id from the
 * request resolves only here. Unlock rows are history: never deleted.
 */
final class AchievementRepository
{
    private const COLUMNS = 'a.id, a.name, a.description, a.icon, a.progress_type, a.target, a.scope_type, a.scope_ref, a.config_json, a.xp_reward, a.badge_id, a.is_active, a.created_at';

    private Db $db;

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    /** Non-archived achievements with how many learners unlocked each, newest first. */
    public function all(): array
    {
        $rows = $this->db->select('SELECT ' . self::COLUMNS . ', (SELECT COUNT(*) FROM {user_achievements} u WHERE u.achievement_id = a.id AND u.unlocked_at IS NOT NULL AND u.revoked_at IS NULL) AS unlocked_count FROM {achievements} a WHERE {tenant:a} AND a.archived_at IS NULL ORDER BY a.id DESC');
        return array_map([self::class, 'normalise'], $rows);
    }

    public function find(int $id): ?array
    {
        $row = $this->db->selectOne('SELECT ' . self::COLUMNS . ', (SELECT COUNT(*) FROM {user_achievements} u WHERE u.achievement_id = a.id AND u.unlocked_at IS NOT NULL AND u.revoked_at IS NULL) AS unlocked_count FROM {achievements} a WHERE {tenant:a} AND a.archived_at IS NULL AND a.id = :id', ['id' => $id]);
        return $row === null ? null : self::normalise($row);
    }

    /** Locks one achievement row until the transaction ends (serialises its unlocks and edits). */
    public function lock(int $id): ?array
    {
        $rows = $this->db->selectForUpdate('SELECT ' . self::COLUMNS . ', 0 AS unlocked_count FROM {achievements} a {lock} WHERE {tenant:a} AND a.archived_at IS NULL AND a.id = :id', ['id' => $id]);
        return isset($rows[0]) ? self::normalise($rows[0]) : null;
    }

    public function insert(array $v, ?int $actorId): int
    {
        return $this->db->insert('achievements', $this->columns($v) + ['created_by' => SqlValue::nullableInt($actorId)]);
    }

    public function update(int $id, array $v, ?int $actorId): void
    {
        $this->db->update('achievements', $this->columns($v) + ['updated_at' => SqlValue::dateTime(new \DateTimeImmutable('now')), 'updated_by' => SqlValue::nullableInt($actorId)], 'id = :id', ['id' => $id]);
    }

    public function setActive(int $id, bool $active, ?int $actorId): void
    {
        $this->db->update('achievements', ['is_active' => SqlValue::bool($active), 'updated_at' => SqlValue::dateTime(new \DateTimeImmutable('now')), 'updated_by' => SqlValue::nullableInt($actorId)], 'id = :id', ['id' => $id]);
    }

    public function delete(int $id): void
    {
        $this->db->execute('DELETE FROM {achievements} WHERE {tenant} AND id = :id', ['id' => $id]);
    }

    /** Learner rows for this achievement (unlocks, revoked unlocks, tracked progress): history that blocks a delete. */
    public function historyRows(int $id): int
    {
        return (int)$this->db->scalar('SELECT COUNT(*) AS n FROM {user_achievements} WHERE {tenant} AND achievement_id = :id', ['id' => $id]);
    }

    // ------------------------------------------------------------------ learner unlocks

    /** A learner's row for an achievement (progress / unlock), or null. */
    public function learnerRow(int $achievementId, int $userId): ?array
    {
        return $this->db->selectOne('SELECT id, current_progress, unlocked_at, ledger_id, revoked_at FROM {user_achievements} WHERE {tenant} AND achievement_id = :a AND user_id = :u', ['a' => $achievementId, 'u' => $userId]);
    }

    public function insertUnlock(int $achievementId, int $userId, int $progress, ?int $actorId, ?int $ledgerId): int
    {
        $now = SqlValue::dateTime(new \DateTimeImmutable('now'));
        return $this->db->insert('user_achievements', [
            'user_id' => SqlValue::int($userId), 'achievement_id' => SqlValue::int($achievementId),
            'current_progress' => SqlValue::int($progress), 'unlocked_at' => $now, 'unlocked_by' => SqlValue::nullableInt($actorId),
            'ledger_id' => SqlValue::nullableInt($ledgerId), 'updated_at' => $now,
        ]);
    }

    /** Marks an existing (progress-only) row unlocked. */
    public function markUnlocked(int $rowId, int $progress, ?int $actorId, ?int $ledgerId): void
    {
        $now = SqlValue::dateTime(new \DateTimeImmutable('now'));
        $this->db->update('user_achievements', ['current_progress' => SqlValue::int($progress), 'unlocked_at' => $now, 'unlocked_by' => SqlValue::nullableInt($actorId), 'ledger_id' => SqlValue::nullableInt($ledgerId), 'updated_at' => $now], 'id = :id AND unlocked_at IS NULL', ['id' => $rowId]);
    }

    /** @return array<int, array{current_progress: int, unlocked_at: ?string}> a learner's rows keyed by achievement id */
    public function rowsForLearner(int $userId): array
    {
        $out = [];
        foreach ($this->db->select('SELECT achievement_id, current_progress, unlocked_at, revoked_at FROM {user_achievements} WHERE {tenant} AND user_id = :u', ['u' => $userId]) as $r) {
            $out[(int)$r['achievement_id']] = [
                'current_progress' => (int)$r['current_progress'],
                'unlocked_at' => $r['unlocked_at'] !== null && $r['revoked_at'] === null ? substr((string)$r['unlocked_at'], 0, 19) : null,
            ];
        }
        return $out;
    }

    /** Catalog statistics for the summary cards. */
    public function stats(): array
    {
        $top = $this->db->select('SELECT a.id, a.name, COUNT(*) AS unlocked FROM {achievements} a JOIN {user_achievements} u ON u.achievement_id = a.id AND u.unlocked_at IS NOT NULL AND u.revoked_at IS NULL WHERE {tenant:a} AND a.archived_at IS NULL GROUP BY a.id, a.name ORDER BY unlocked DESC, a.id', [], 1);
        return [
            'achievements' => (int)$this->db->scalar('SELECT COUNT(*) AS n FROM {achievements} WHERE {tenant} AND archived_at IS NULL'),
            'learners' => (int)$this->db->scalar('SELECT COUNT(DISTINCT user_id) AS n FROM {user_achievements} WHERE {tenant} AND unlocked_at IS NOT NULL AND revoked_at IS NULL'),
            'unlocked_30d' => $this->unlockedBetween(new \DateTimeImmutable('-30 days'), new \DateTimeImmutable('+1 second')),
            'top' => isset($top[0]) ? ['id' => (int)$top[0]['id'], 'name' => (string)$top[0]['name'], 'unlocked' => (int)$top[0]['unlocked']] : null,
        ];
    }

    public function unlockedBetween(\DateTimeImmutable $from, \DateTimeImmutable $to): int
    {
        return (int)$this->db->scalar('SELECT COUNT(*) AS n FROM {user_achievements} WHERE {tenant} AND revoked_at IS NULL AND unlocked_at >= :f AND unlocked_at < :t', ['f' => SqlValue::dateTime($from), 't' => SqlValue::dateTime($to)]);
    }

    private function columns(array $v): array
    {
        return [
            'name' => SqlValue::string($v['name'], 150),
            'description' => SqlValue::string($v['description'], 255),
            'icon' => SqlValue::string($v['icon'], 64),
            'progress_type' => SqlValue::string($v['type'], 32),
            'target' => SqlValue::int($v['target']),
            'scope_type' => SqlValue::nullableString($v['scope_type'], 16),
            'scope_ref' => SqlValue::nullableString($v['scope_ref'], 191),
            'config_json' => SqlValue::nullableString($v['config'] ? json_encode($v['config']) : null),
            'xp_reward' => SqlValue::int($v['xp_reward']),
            'badge_id' => SqlValue::nullableInt($v['badge_id']),
            'is_active' => SqlValue::bool($v['active']),
        ];
    }

    private static function normalise(array $r): array
    {
        $config = $r['config_json'] === null ? [] : (json_decode((string)$r['config_json'], true) ?: []);
        return [
            'id' => (int)$r['id'],
            'name' => (string)$r['name'],
            'description' => $r['description'] === null ? '' : (string)$r['description'],
            'icon' => $r['icon'] === null || $r['icon'] === '' ? 'trophy' : (string)$r['icon'],
            'type' => (string)$r['progress_type'],
            'target' => (int)$r['target'],
            'scope_type' => $r['scope_type'] === null ? null : (string)$r['scope_type'],
            'scope_ref' => $r['scope_ref'] === null ? null : (string)$r['scope_ref'],
            'config' => is_array($config) ? $config : [],
            'xp_reward' => (int)$r['xp_reward'],
            'badge_id' => $r['badge_id'] === null ? null : (int)$r['badge_id'],
            'active' => (int)$r['is_active'] === 1,
            'unlocked_count' => (int)($r['unlocked_count'] ?? 0),
        ];
    }
}
