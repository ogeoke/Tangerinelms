<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;

/**
 * The tenant's level ladder (learning_gamification_levels). Every query is
 * tenant-scoped by Db; an id from the request is only ever resolved here,
 * so another tenant's level reads as "not found".
 *
 * Ordering is the threshold: min_xp is unique per tenant (gmf_levels_threshold)
 * and level_number is always the 1-based position by min_xp (renumber()).
 */
final class LevelRepository
{
    private const COLUMNS = 'id, tenant_id, level_number, name, description, min_xp, icon, tone, is_active, sort_order, created_at, updated_at';

    private Db $db;

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    /**
     * Active levels ordered by threshold (what learners climb).
     *
     * @return array<int, array{id: int, level_number: int, name: string, min_xp: int}>
     */
    public function activeLadder(): array
    {
        $rows = $this->db->select('SELECT id, level_number, name, min_xp, icon, tone FROM {levels} WHERE {tenant} AND is_active = :active AND archived_at IS NULL ORDER BY min_xp, level_number', ['active' => 1]);
        return array_map(static fn(array $r) => ['id' => (int)$r['id'], 'level_number' => (int)$r['level_number'], 'name' => (string)$r['name'], 'min_xp' => (int)$r['min_xp'], 'icon' => $r['icon'] === null ? null : (string)$r['icon'], 'tone' => $r['tone'] === null ? null : (string)$r['tone']], $rows);
    }

    /** Every level (active or not) ordered by threshold, normalised. */
    public function all(): array
    {
        return array_map([self::class, 'normalise'], $this->db->select('SELECT ' . self::COLUMNS . ' FROM {levels} WHERE {tenant} AND archived_at IS NULL ORDER BY min_xp, id'));
    }

    public function find(int $id): ?array
    {
        $row = $this->db->selectOne('SELECT ' . self::COLUMNS . ' FROM {levels} WHERE {tenant} AND archived_at IS NULL AND id = :id', ['id' => $id]);
        return $row === null ? null : self::normalise($row);
    }

    /**
     * Locks the tenant's whole ladder until the transaction ends, so admin
     * changes to it are serialised, and returns it ordered by threshold.
     */
    public function lockLadder(): array
    {
        return array_map([self::class, 'normalise'], $this->db->selectForUpdate('SELECT ' . self::COLUMNS . ' FROM {levels} l {lock} WHERE {tenant:l} AND l.archived_at IS NULL ORDER BY l.min_xp, l.id'));
    }

    public function count(): int
    {
        return (int)$this->db->scalar('SELECT COUNT(*) AS n FROM {levels} WHERE {tenant} AND archived_at IS NULL');
    }

    public function insert(array $values, int $levelNumber, ?int $actorId): int
    {
        return $this->db->insert('levels', [
            'level_number' => SqlValue::int($levelNumber),
            'name' => SqlValue::string($values['name'], 100),
            'description' => SqlValue::nullableString($values['description'], 255),
            'min_xp' => SqlValue::int($values['min_xp']),
            'icon' => SqlValue::string($values['icon'], 64),
            'tone' => SqlValue::string($values['tone'], 16),
            'is_active' => SqlValue::bool($values['active']),
            'sort_order' => SqlValue::int($levelNumber),
            'created_by' => SqlValue::nullableInt($actorId),
        ]);
    }

    public function update(int $id, array $values, ?int $actorId): void
    {
        $this->db->update('levels', [
            'name' => SqlValue::string($values['name'], 100),
            'description' => SqlValue::nullableString($values['description'], 255),
            'min_xp' => SqlValue::int($values['min_xp']),
            'icon' => SqlValue::string($values['icon'], 64),
            'is_active' => SqlValue::bool($values['active']),
            'updated_at' => SqlValue::dateTime(new \DateTimeImmutable('now')),
            'updated_by' => SqlValue::nullableInt($actorId),
        ], 'id = :id', ['id' => $id]);
    }

    public function setThreshold(int $id, int $minXp, ?int $actorId): void
    {
        $this->db->update('levels', ['min_xp' => SqlValue::int($minXp), 'updated_at' => SqlValue::dateTime(new \DateTimeImmutable('now')), 'updated_by' => SqlValue::nullableInt($actorId)], 'id = :id', ['id' => $id]);
    }

    public function setActive(int $id, bool $active, ?int $actorId): void
    {
        $this->db->update('levels', ['is_active' => SqlValue::bool($active), 'updated_at' => SqlValue::dateTime(new \DateTimeImmutable('now')), 'updated_by' => SqlValue::nullableInt($actorId)], 'id = :id', ['id' => $id]);
    }

    public function delete(int $id): void
    {
        $this->db->execute('DELETE FROM {levels} WHERE {tenant} AND id = :id', ['id' => $id]);
    }

    /**
     * Makes level_number (and sort_order) the 1-based position by threshold.
     * Two passes so the unique (tenant, level_number) index never sees a
     * transient duplicate: first every row to a distinct negative number,
     * then to its position. Call inside the transaction holding lockLadder().
     */
    public function renumber(): void
    {
        $rows = $this->db->select('SELECT id, level_number FROM {levels} WHERE {tenant} AND archived_at IS NULL ORDER BY min_xp, id');
        $changed = [];
        foreach ($rows as $position => $row) {
            if ((int)$row['level_number'] !== $position + 1) {
                $changed[(int)$row['id']] = $position + 1;
            }
        }
        foreach (array_keys($changed) as $id) {
            $this->db->update('levels', ['level_number' => SqlValue::int(-$id)], 'id = :id', ['id' => $id]);
        }
        foreach ($changed as $id => $number) {
            $this->db->update('levels', ['level_number' => SqlValue::int($number), 'sort_order' => SqlValue::int($number)], 'id = :id', ['id' => $id]);
        }
    }

    /** Achievements whose "Level reached" target is this level. */
    public function achievementReferences(int $id): int
    {
        return (int)$this->db->scalar('SELECT COUNT(*) AS n FROM {achievements} WHERE {tenant} AND scope_type = :type AND scope_ref = :ref', ['type' => 'level', 'ref' => 'level:' . $id]);
    }

    private static function normalise(array $r): array
    {
        return [
            'id' => (int)$r['id'],
            'level_number' => (int)$r['level_number'],
            'name' => (string)$r['name'],
            'description' => $r['description'] === null ? '' : (string)$r['description'],
            'min_xp' => (int)$r['min_xp'],
            'icon' => $r['icon'] === null || $r['icon'] === '' ? 'star' : (string)$r['icon'],
            'tone' => $r['tone'] === null || $r['tone'] === '' ? 'blue' : (string)$r['tone'],
            'active' => (int)$r['is_active'] === 1,
        ];
    }
}
