<?php

namespace Plugin\ManagerTools\Team;

use Plugin\TalentMarketplace\Support\SqlRepository;
use Plugin\TalentMarketplace\Support\TenantScope;

/**
 * Who the managers are and what was chosen for each of them with the people selector (the idst of a user, a group, an organization chart node, a
 * company role or a level). Every query is limited to the tenant of the signed-in user, including the ones that look one manager up.
 */
class ManagerRepository extends SqlRepository
{
    /** @return array [['manager_id' => int, 'chosen' => int (how many things were chosen)], ...] the managers of this tenant */
    public function managers(): array
    {
        $t = TenantScope::id();
        $rows = $this->rows(
            'SELECT m.manager_id, (SELECT COUNT(*) FROM mgt_assignment a WHERE a.tenant_id = m.tenant_id AND a.manager_id = m.manager_id) AS chosen'
            . ' FROM mgt_manager m WHERE m.tenant_id = ' . $t . ' ORDER BY m.id'
        );

        return array_map(static function (array $r): array {
            return ['manager_id' => (int)$r['manager_id'], 'chosen' => (int)$r['chosen']];
        }, $rows);
    }

    public function isManager(int $userId): bool
    {
        return $userId > 0 && $this->row('SELECT 1 AS x FROM mgt_manager WHERE tenant_id = ' . TenantScope::id() . ' AND manager_id = ' . $userId) !== null;
    }

    /** Makes a person a manager. Safe to call again. @return bool true when the person was not a manager before */
    public function add(int $managerId, int $actorId): bool
    {
        if ($managerId <= 0 || !$this->isActiveUserOfTenant($managerId) || $this->isManager($managerId)) {
            return false;
        }

        return $this->exec(
            'INSERT INTO mgt_manager (tenant_id, manager_id, created_by) VALUES (' . TenantScope::id() . ', ' . $managerId . ', ' . $actorId . ')'
        );
    }

    /** an active person of this tenant (a person who does not exist is nobody's, not the main site's) */
    private function isActiveUserOfTenant(int $userId): bool
    {
        return $this->row('SELECT 1 AS x FROM core_user u WHERE u.idst = ' . $userId . ' AND u.valid = 1' . TenantScope::lmsAnd('core_user', 'u')) !== null;
    }

    /** Takes a person out of the managers, with everything chosen for them. */
    public function remove(int $managerId): bool
    {
        if (!$this->isManager($managerId)) {
            return false;
        }
        $t = TenantScope::id();
        $this->exec('DELETE FROM mgt_assignment WHERE tenant_id = ' . $t . ' AND manager_id = ' . $managerId);

        return $this->exec('DELETE FROM mgt_manager WHERE tenant_id = ' . $t . ' AND manager_id = ' . $managerId);
    }

    /** @return int[] what was chosen for the manager (idst values) */
    public function selection(int $managerId): array
    {
        $rows = $this->rows('SELECT target_idst FROM mgt_assignment WHERE tenant_id = ' . TenantScope::id() . ' AND manager_id = ' . $managerId . ' ORDER BY id');

        return array_map(static function (array $r): int {
            return (int)$r['target_idst'];
        }, $rows);
    }

    /**
     * Makes the manager's choices exactly $idsts.
     *
     * @param int[] $idsts
     * @return array ['added' => int[], 'removed' => int[]] what changed
     */
    public function replaceSelection(int $managerId, array $idsts, int $actorId): array
    {
        $none = ['added' => [], 'removed' => []];
        if (!$this->isManager($managerId)) {
            return $none;
        }
        $new = array_values(array_unique(array_filter(array_map('intval', $idsts), static function (int $v): bool {
            return $v > 0 && $v !== 1;   // 1 is the root of the organization chart ("everybody"): it is not a choice
        })));
        $old = $this->selection($managerId);
        $added = array_values(array_diff($new, $old));
        $removed = array_values(array_diff($old, $new));
        $t = TenantScope::id();
        if ($removed) {
            $this->exec('DELETE FROM mgt_assignment WHERE tenant_id = ' . $t . ' AND manager_id = ' . $managerId . ' AND target_idst IN (' . implode(',', $removed) . ')');
        }
        foreach ($added as $idst) {
            $this->exec('INSERT INTO mgt_assignment (tenant_id, manager_id, target_idst, created_by) VALUES (' . $t . ', ' . $managerId . ', ' . $idst . ', ' . $actorId . ')');
        }

        return ['added' => $added, 'removed' => $removed];
    }
}
