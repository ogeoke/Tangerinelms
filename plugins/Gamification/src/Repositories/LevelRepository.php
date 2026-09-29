<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Infrastructure\Db;

/**
 * Read access to the tenant's level ladder (learning_gamification_levels).
 * Catalog management (create / edit / archive) is M5.
 */
final class LevelRepository
{
    private Db $db;

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    /**
     * Active, non-archived levels ordered by threshold (ties: level number).
     *
     * @return array<int, array{id: int, level_number: int, name: string, min_xp: int}>
     */
    public function activeLadder(): array
    {
        $rows = $this->db->select('SELECT id, level_number, name, min_xp FROM {levels} WHERE {tenant} AND is_active = :active AND archived_at IS NULL ORDER BY min_xp, level_number', ['active' => 1]);
        return array_map(static fn(array $r) => ['id' => (int)$r['id'], 'level_number' => (int)$r['level_number'], 'name' => (string)$r['name'], 'min_xp' => (int)$r['min_xp']], $rows);
    }

    public function find(int $id): ?array
    {
        return $this->db->selectOne('SELECT id, level_number, name, min_xp FROM {levels} WHERE {tenant} AND id = :id', ['id' => $id]);
    }
}
