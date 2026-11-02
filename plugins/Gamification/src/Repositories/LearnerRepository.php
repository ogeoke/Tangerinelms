<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;

/**
 * Read-only checks against the LMS user table (core_user), so Gamification
 * never creates reward state for a user outside the current tenant.
 *
 * With a core_user.tenant_id column (Cloud installs) the user must carry
 * the scope's tenant (IS NULL for Enterprise / main instance); without it
 * (Enterprise installs) the user must simply exist.
 */
final class LearnerRepository
{
    private Db $db;
    private ?bool $hasTenantColumn = null;

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    public function belongsToScope(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        $this->hasTenantColumn ??= $this->db->columnExists('core_user', 'tenant_id');
        if ($this->hasTenantColumn) {
            return (int)$this->db->scalar('SELECT COUNT(*) FROM {core_user} u WHERE {tenant:u} AND u.idst = :id', ['id' => $userId]) === 1;
        }
        if (!$this->db->scope()->isEnterprise()) {
            return false; // a tenant scope on a table without tenants cannot be verified
        }
        return (int)$this->db->selectAcrossTenants('SELECT COUNT(*) AS n FROM {core_user} u WHERE u.idst = :id', ['id' => $userId])[0]['n'] === 1;
    }

    /**
     * The users of $userIds that belong to this scope (belongsToScope() for
     * a batch, one query), ascending.
     *
     * @param list<int> $userIds
     * @return list<int>
     */
    public function inScope(array $userIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn($id) => $id > 0)));
        if ($ids === []) {
            return [];
        }
        $this->hasTenantColumn ??= $this->db->columnExists('core_user', 'tenant_id');
        if ($this->hasTenantColumn) {
            $rows = $this->db->select('SELECT u.idst AS id FROM {core_user} u WHERE {tenant:u} AND u.idst IN (:ids)', ['ids' => SqlValue::intList($ids)]);
        } elseif ($this->db->scope()->isEnterprise()) {
            $rows = $this->db->selectAcrossTenants('SELECT u.idst AS id FROM {core_user} u WHERE u.idst IN (:ids)', ['ids' => SqlValue::intList($ids)]);
        } else {
            return []; // a tenant scope on a table without tenants cannot be verified
        }
        $found = array_map(static fn(array $r): int => (int)$r['id'], $rows);
        sort($found);
        return array_values(array_unique($found));
    }

    /**
     * Display names of LMS users of this scope, from core_user (Tangerine365's user
     * table: firstname, lastname, userid stored as "/username"). Users
     * outside the scope or unknown are absent.
     *
     * @param list<int> $userIds
     * @return array<int, array{name: string, username: string}>
     */
    public function profiles(array $userIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn($id) => $id > 0)));
        if ($ids === []) {
            return [];
        }
        $this->hasTenantColumn ??= $this->db->columnExists('core_user', 'tenant_id');
        $sql = 'SELECT u.idst AS id, u.firstname AS firstname, u.lastname AS lastname, u.userid AS userid FROM {core_user} u WHERE u.idst IN (:ids)';
        if ($this->hasTenantColumn) {
            $rows = $this->db->select($sql . ' AND {tenant:u}', ['ids' => SqlValue::intList($ids)]);
        } elseif ($this->db->scope()->isEnterprise()) {
            $rows = $this->db->selectAcrossTenants($sql, ['ids' => SqlValue::intList($ids)]);
        } else {
            return [];
        }
        $out = [];
        foreach ($rows as $r) {
            $username = ltrim((string)$r['userid'], '/');
            $name = trim(trim((string)$r['firstname']) . ' ' . trim((string)$r['lastname']));
            $out[(int)$r['id']] = ['name' => $name !== '' ? $name : $username, 'username' => $username];
        }
        return $out;
    }
}
