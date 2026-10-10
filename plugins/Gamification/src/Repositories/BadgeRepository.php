<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;

/**
 * The tenant's badge catalog (learning_gamification_badges). Tenant-scoped
 * by Db: an id from the request resolves only here, so another tenant's
 * badge reads as "not found". Awarded badges are never hard-deleted (FK
 * from user_badges); archived rows are hidden from the catalog.
 */
final class BadgeRepository
{
    private const COLUMNS = 'b.id, b.tenant_id, b.name, b.description, b.icon, b.image_path, b.category, b.rarity, b.criteria_type, b.criteria_rule_id, b.xp_reward, b.max_obtainable, b.is_active, b.created_at';

    private Db $db;

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    /**
     * Every non-archived badge with how many learners hold it (active
     * grants), newest first.
     */
    public function all(): array
    {
        $rows = $this->db->select('SELECT ' . self::COLUMNS . ', (SELECT COUNT(DISTINCT g.user_id) FROM {user_badges} g WHERE {tenant:g} AND g.badge_id = b.id AND g.revoked_at IS NULL) AS earned_count FROM {badges} b WHERE {tenant:b} AND b.archived_at IS NULL ORDER BY b.id DESC');
        return array_map([self::class, 'normalise'], $rows);
    }

    public function find(int $id): ?array
    {
        $row = $this->db->selectOne('SELECT ' . self::COLUMNS . ', (SELECT COUNT(DISTINCT g.user_id) FROM {user_badges} g WHERE {tenant:g} AND g.badge_id = b.id AND g.revoked_at IS NULL) AS earned_count FROM {badges} b WHERE {tenant:b} AND b.archived_at IS NULL AND b.id = :id', ['id' => $id]);
        return $row === null ? null : self::normalise($row);
    }

    /** Locks one badge row until the transaction ends (serialises its grants and edits). */
    public function lock(int $id): ?array
    {
        $rows = $this->db->selectForUpdate('SELECT ' . self::COLUMNS . ', 0 AS earned_count FROM {badges} b {lock} WHERE {tenant:b} AND b.archived_at IS NULL AND b.id = :id', ['id' => $id]);
        return isset($rows[0]) ? self::normalise($rows[0]) : null;
    }

    public function insert(array $v, ?int $actorId): int
    {
        return $this->db->insert('badges', $this->columns($v) + ['created_by' => SqlValue::nullableInt($actorId)]);
    }

    public function update(int $id, array $v, ?int $actorId): void
    {
        $this->db->update('badges', $this->columns($v) + [
            'updated_at' => SqlValue::dateTime(new \DateTimeImmutable('now')),
            'updated_by' => SqlValue::nullableInt($actorId),
        ], 'id = :id', ['id' => $id]);
    }

    public function setImage(int $id, ?string $path): void
    {
        $this->db->update('badges', ['image_path' => SqlValue::nullableString($path, 255)], 'id = :id', ['id' => $id]);
    }

    public function setActive(int $id, bool $active, ?int $actorId): void
    {
        $this->db->update('badges', ['is_active' => SqlValue::bool($active), 'updated_at' => SqlValue::dateTime(new \DateTimeImmutable('now')), 'updated_by' => SqlValue::nullableInt($actorId)], 'id = :id', ['id' => $id]);
    }

    public function delete(int $id): void
    {
        $this->db->execute('DELETE FROM {badges} WHERE {tenant} AND id = :id', ['id' => $id]);
    }

    /** All grants ever made of this badge (revoked included): history that blocks a delete. */
    public function grantCount(int $id): int
    {
        return (int)$this->db->scalar('SELECT COUNT(*) AS n FROM {user_badges} WHERE {tenant} AND badge_id = :id', ['id' => $id]);
    }

    /** Rules whose THEN step awards this badge (actions_json {"xp": n, "badge_id": id}). */
    public function ruleReferences(int $id): int
    {
        return (int)$this->db->scalar('SELECT COUNT(*) AS n FROM {rules} WHERE {tenant} AND archived_at IS NULL AND actions_json LIKE :p', ['p' => '%"badge_id":' . $id . '}']);
    }

    /** Achievements that reward or target this badge. */
    public function achievementReferences(int $id): int
    {
        return (int)$this->db->scalar('SELECT COUNT(*) AS n FROM {achievements} WHERE {tenant} AND archived_at IS NULL AND (badge_id = :id OR (scope_type = :type AND scope_ref = :ref))', ['id' => $id, 'type' => 'badge', 'ref' => 'badge:' . $id]);
    }

    /**
     * Catalog statistics for the summary cards: badges, learners holding at
     * least one, the most held badge, grants in the last 30 days.
     */
    public function stats(): array
    {
        $top = $this->db->select('SELECT b.id, b.name, b.icon, b.rarity, COUNT(DISTINCT g.user_id) AS holders FROM {badges} b JOIN {user_badges} g ON g.badge_id = b.id AND {tenant:g} AND g.revoked_at IS NULL WHERE {tenant:b} AND b.archived_at IS NULL GROUP BY b.id, b.name, b.icon, b.rarity ORDER BY holders DESC, b.id', [], 5);
        return [
            'badges' => (int)$this->db->scalar('SELECT COUNT(*) AS n FROM {badges} WHERE {tenant} AND archived_at IS NULL'),
            'holders' => (int)$this->db->scalar('SELECT COUNT(DISTINCT g.user_id) AS n FROM {user_badges} g JOIN {badges} b ON b.id = g.badge_id AND {tenant:b} WHERE {tenant:g} AND g.revoked_at IS NULL'),
            'awarded_30d' => $this->awardedBetween(new \DateTimeImmutable('-30 days'), new \DateTimeImmutable('+1 second')),
            'top' => array_map(static fn($r) => ['id' => (int)$r['id'], 'name' => (string)$r['name'], 'icon' => (string)($r['icon'] ?: 'award'), 'rarity' => $r['rarity'] === null ? null : (string)$r['rarity'], 'holders' => (int)$r['holders']], $top),
        ];
    }

    /** Badge grants (not revoked) awarded in [from, to). */
    public function awardedBetween(\DateTimeImmutable $from, \DateTimeImmutable $to): int
    {
        return (int)$this->db->scalar('SELECT COUNT(*) AS n FROM {user_badges} g JOIN {badges} b ON b.id = g.badge_id AND {tenant:b} WHERE {tenant:g} AND g.revoked_at IS NULL AND g.awarded_at >= :f AND g.awarded_at < :t', ['f' => SqlValue::dateTime($from), 't' => SqlValue::dateTime($to)]);
    }

    private function columns(array $v): array
    {
        return [
            'name' => SqlValue::string($v['name'], 150),
            'description' => SqlValue::string($v['description'], 255),
            'icon' => SqlValue::string($v['icon'], 64),
            'category' => SqlValue::string($v['category'], 64),
            'rarity' => SqlValue::string($v['rarity'], 16),
            'criteria_type' => SqlValue::string($v['criteria_rule_id'] === null ? 'manual' : 'rule', 16),
            'criteria_rule_id' => SqlValue::nullableInt($v['criteria_rule_id']),
            'xp_reward' => SqlValue::int($v['xp_reward']),
            'max_obtainable' => SqlValue::int($v['max_obtainable']),
            'is_active' => SqlValue::bool($v['active']),
        ];
    }

    private static function normalise(array $r): array
    {
        return [
            'id' => (int)$r['id'],
            'name' => (string)$r['name'],
            'description' => $r['description'] === null ? '' : (string)$r['description'],
            'icon' => $r['icon'] === null || $r['icon'] === '' ? 'award' : (string)$r['icon'],
            'image_path' => $r['image_path'] === null || $r['image_path'] === '' ? null : (string)$r['image_path'],
            'category' => $r['category'] === null ? '' : (string)$r['category'],
            'rarity' => $r['rarity'] === null || $r['rarity'] === '' ? 'Common' : (string)$r['rarity'],
            'criteria_rule_id' => $r['criteria_rule_id'] === null ? null : (int)$r['criteria_rule_id'],
            'xp_reward' => (int)$r['xp_reward'],
            'max_obtainable' => max(1, (int)$r['max_obtainable']),
            'active' => (int)$r['is_active'] === 1,
            'earned_count' => (int)($r['earned_count'] ?? 0),
            'created_at' => $r['created_at'] === null ? null : (string)$r['created_at'],
        ];
    }
}
