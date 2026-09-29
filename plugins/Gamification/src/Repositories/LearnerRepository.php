<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Infrastructure\Db;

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
}
