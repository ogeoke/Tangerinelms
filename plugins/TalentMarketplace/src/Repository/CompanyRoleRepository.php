<?php

namespace Plugin\TalentMarketplace\Repository;

use Plugin\TalentMarketplace\Support\SqlRepository;
use Plugin\TalentMarketplace\Support\TenantScope;

/**
 * Reads the LMS company roles (Admin > Users > Company Roles; functional roles in the code). A role created without a role group has no core_fncrole row, so the role tables are not joined (the list would drop it). READ ONLY: the marketplace never creates, changes,
 * deletes or assigns a company role. The tenant rule is the LMS's own (getTenantQuery on the role names), the same the Company Roles page uses,
 * so HR sees here exactly the roles they see there.
 */
class CompanyRoleRepository extends SqlRepository
{
    private function language(): string
    {
        return class_exists('Lang') ? (string)\Lang::get() : 'english';
    }

    private function baseSql(): string
    {
        return 'SELECT g.idst AS id, fl.name, fl.description'
            . ' FROM core_group g'
            . ' JOIN core_fncrole_lang fl ON fl.id_fncrole = g.idst AND fl.lang_code = ' . $this->q($this->language())
            . " WHERE g.groupid LIKE '/fncroles/%'" . TenantScope::lmsAnd('core_fncrole_lang', 'fl');
    }

    /** @return array [['id' => int, 'name' => string, 'description' => string]] the company roles of this tenant, by name */
    public function all(): array
    {
        return array_map([$this, 'shape'], $this->rows($this->baseSql() . ' ORDER BY fl.name'));
    }

    /** the role, or null when it does not exist or belongs to another tenant */
    public function find(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $row = $this->row($this->baseSql() . ' AND g.idst = ' . $id);

        return $row ? $this->shape($row) : null;
    }

    /** @return array [['id_competence' => int, 'name' => string, 'min_score' => float|null]] what the role asks for */
    public function competences(int $roleId): array
    {
        if ($this->find($roleId) === null) {
            return [];
        }
        $rows = $this->rows(
            'SELECT fc.id_competence, fc.score, cl.name'
            . ' FROM core_fncrole_competence fc'
            . ' JOIN learning_competence c ON c.id_competence = fc.id_competence'
            . ' JOIN learning_competence_lang cl ON cl.id_competence = c.id_competence AND cl.lang_code = ' . $this->q($this->language())
            . ' WHERE fc.id_fncrole = ' . $roleId . TenantScope::lmsAnd('learning_competence', 'c')
            . ' ORDER BY cl.name'
        );

        return array_map(static function (array $r): array {
            return ['id_competence' => (int)$r['id_competence'], 'name' => (string)$r['name'], 'min_score' => (float)$r['score'] > 0 ? (float)$r['score'] : null];
        }, $rows);
    }

    /** @return int[] the employees who hold the role now (they do not need to be recommended for it) */
    public function holders(int $roleId): array
    {
        if ($this->find($roleId) === null) {
            return [];
        }

        return array_map(static function (array $r): int {
            return (int)$r['idstMember'];
        }, $this->rows('SELECT idstMember FROM core_group_members WHERE idst = ' . $roleId));
    }

    /** @return string[] the names of the company roles a user holds */
    public function namesOfUser(int $userId): array
    {
        if ($userId <= 0 || !TenantScope::owns($userId)) {
            return [];
        }
        $rows = $this->rows(
            'SELECT fl.name FROM core_group_members gm'
            . ' JOIN core_fncrole_lang fl ON fl.id_fncrole = gm.idst AND fl.lang_code = ' . $this->q($this->language())
            . ' WHERE gm.idstMember = ' . $userId . TenantScope::lmsAnd('core_fncrole_lang', 'fl')
        );

        return array_map(static function (array $r): string {
            return (string)$r['name'];
        }, $rows);
    }

    private function shape(array $row): array
    {
        return ['id' => (int)$row['id'], 'name' => (string)$row['name'], 'description' => (string)($row['description'] ?? '')];
    }
}
