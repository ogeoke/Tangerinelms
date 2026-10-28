<?php

namespace Plugin\TalentMarketplace\Repository;

use Plugin\TalentMarketplace\Support\SqlRepository;
use Plugin\TalentMarketplace\Support\TenantScope;

/**
 * The departments of the company: the folders of the LMS organisation chart below the company's own top folder (read only). An employee is in a department
 * when they are in that folder or in one below it (the LMS keeps this as the group /ocd_<folder>).
 */
class DepartmentRepository extends SqlRepository
{
    private function language(): string
    {
        return class_exists('Lang') ? (string)\Lang::get() : 'english';
    }

    /** @return array [['id' => int, 'name' => string]] the folders (level 2 and below) of this company, by name */
    public function all(): array
    {
        $tenant = TenantScope::id();
        if (!sql_column_exists('core_org_chart_tree', 'iLeft')) {
            return [];
        }
        if ($tenant > 0) {
            $where = ' AND t.iLeft > r.iLeft AND t.iRight < r.iRight AND r.idOrg = ' . $tenant;
        } else {
            $where = ' AND t.iLeft > r.iLeft AND t.iRight < r.iRight AND r.idOrg NOT IN (SELECT orgId FROM core_domain_configs)';
            if (!sql_column_exists('core_domain_configs', 'orgId')) {
                $where = ' AND t.iLeft > r.iLeft AND t.iRight < r.iRight';
            }
        }
        $rows = $this->rows(
            'SELECT DISTINCT t.idOrg, o.translation FROM core_org_chart_tree t'
            . ' JOIN core_org_chart_tree r ON r.lev = 1'
            . ' JOIN core_org_chart o ON o.id_dir = t.idOrg AND o.lang_code = ' . $this->q($this->language())
            . ' WHERE t.lev > 1' . $where . ' ORDER BY o.translation'
        );

        return array_map(static function (array $r): array {
            return ['id' => (int)$r['idOrg'], 'name' => (string)$r['translation']];
        }, $rows);
    }

    /** @return int[] the employees in a department (the folder and the ones below it); empty when the department is not one of this company's */
    public function members(int $orgId): array
    {
        $known = array_column($this->all(), 'id');
        if (!in_array($orgId, $known, true)) {
            return [];
        }
        $group = $this->row('SELECT idst FROM core_group WHERE groupid = ' . $this->q('/ocd_' . $orgId));
        if (!$group) {
            return [];
        }

        return array_map(static function (array $r): int {
            return (int)$r['idstMember'];
        }, $this->rows('SELECT idstMember FROM core_group_members WHERE idst = ' . (int)$group['idst']));
    }
}
