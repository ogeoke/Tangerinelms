<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Infrastructure\Db;

/**
 * Read access to the tenant's reward rules, for pickers that link to a
 * rule (badge criteria). Rule management and evaluation are a later
 * milestone; until then the tenant simply has no rules.
 */
final class RuleRepository
{
    private Db $db;

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    /** @return array<int, array{id: int, name: string}> non-archived rules by name */
    public function options(): array
    {
        return array_map(static fn($r) => ['id' => (int)$r['id'], 'name' => (string)$r['name']], $this->db->select('SELECT id, name FROM {rules} WHERE {tenant} AND archived_at IS NULL ORDER BY name, id'));
    }

    public function find(int $id): ?array
    {
        $row = $this->db->selectOne('SELECT id, name FROM {rules} WHERE {tenant} AND archived_at IS NULL AND id = :id', ['id' => $id]);
        return $row === null ? null : ['id' => (int)$row['id'], 'name' => (string)$row['name']];
    }
}
