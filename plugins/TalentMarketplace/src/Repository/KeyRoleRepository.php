<?php

namespace Plugin\TalentMarketplace\Repository;

use Plugin\TalentMarketplace\Support\SqlRepository;
use Plugin\TalentMarketplace\Support\TenantScope;

/** The company roles HR marked as key roles (the ones that need a successor), and the last readiness seen for each employee, so a change can be told. */
class KeyRoleRepository extends SqlRepository
{
    /** @return array[] [['id_fncrole' => int, 'no_successor_told' => bool]] the key roles of this tenant */
    public function all(): array
    {
        return array_map(static function (array $r): array {
            return ['id_fncrole' => (int)$r['id_fncrole'], 'no_successor_told' => (int)$r['no_successor_told'] === 1];
        }, $this->rows('SELECT id_fncrole, no_successor_told FROM tm_key_role WHERE 1 = 1' . TenantScope::andWhere() . ' ORDER BY id'));
    }

    public function isKey(int $roleId): bool
    {
        return $this->row('SELECT id FROM tm_key_role WHERE id_fncrole = ' . $roleId . TenantScope::andWhere()) !== null;
    }

    public function mark(int $roleId, int $by): bool
    {
        if ($this->isKey($roleId)) {
            return true;
        }

        return $this->exec('INSERT INTO tm_key_role (tenant_id, id_fncrole, marked_by, marked_at) VALUES (' . TenantScope::id() . ', ' . $roleId . ', ' . $by . ', ' . $this->now() . ')');
    }

    public function unmark(int $roleId): bool
    {
        $this->exec('DELETE FROM tm_readiness WHERE id_fncrole = ' . $roleId . TenantScope::andWhere());

        return $this->exec('DELETE FROM tm_key_role WHERE id_fncrole = ' . $roleId . TenantScope::andWhere());
    }

    public function setNoSuccessorTold(int $roleId, bool $told): void
    {
        $this->exec('UPDATE tm_key_role SET no_successor_told = ' . ($told ? 1 : 0) . ' WHERE id_fncrole = ' . $roleId . TenantScope::andWhere());
    }

    /** @return array [id_user => level] what was seen the last time */
    public function lastLevels(int $roleId): array
    {
        $out = [];
        foreach ($this->rows('SELECT id_user, level FROM tm_readiness WHERE id_fncrole = ' . $roleId . TenantScope::andWhere()) as $r) {
            $out[(int)$r['id_user']] = (string)$r['level'];
        }

        return $out;
    }

    /** @param array $levels [id_user => ['level' => string, 'confirmed' => int|null]] replaces what was kept for the role */
    public function saveLevels(int $roleId, array $levels): void
    {
        $this->exec('DELETE FROM tm_readiness WHERE id_fncrole = ' . $roleId . TenantScope::andWhere());
        foreach ($levels as $userId => $l) {
            $this->exec(
                'INSERT INTO tm_readiness (tenant_id, id_fncrole, id_user, level, confirmed, computed_at) VALUES ('
                . TenantScope::id() . ', ' . $roleId . ', ' . (int)$userId . ', ' . $this->q($l['level']) . ', ' . ($l['confirmed'] === null ? 'NULL' : (int)$l['confirmed']) . ', ' . $this->now() . ')'
            );
        }
    }

    /** @return int[] the tenants that have key roles (0 = the main site), for the scheduled check */
    public function tenants(): array
    {
        return array_map(static function (array $r): int {
            return (int)$r['tenant_id'];
        }, $this->rows('SELECT DISTINCT tenant_id FROM tm_key_role ORDER BY tenant_id'));
    }
}
