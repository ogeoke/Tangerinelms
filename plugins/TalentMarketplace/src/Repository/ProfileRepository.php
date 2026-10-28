<?php

namespace Plugin\TalentMarketplace\Repository;

use Plugin\TalentMarketplace\Support\SqlRepository;
use Plugin\TalentMarketplace\Support\TenantScope;

/**
 * An employee's own profile data: the skills and career preferences saved by the CV import (core_user_skill, core_user_career_pref; read only
 * here) and the marketplace consent. Every read first checks that the employee belongs to the current tenant.
 */
class ProfileRepository extends SqlRepository
{
    /** @return array [['skill_name' => string, 'skill_level' => string, 'want_to_develop' => bool, 'source' => string]] */
    public function skills(int $userId): array
    {
        if (!TenantScope::owns($userId)) {
            return [];
        }

        return array_map(static function (array $r): array {
            return ['skill_name' => (string)$r['skill_name'], 'skill_level' => (string)$r['skill_level'], 'want_to_develop' => (int)$r['want_to_develop'] === 1, 'source' => (string)$r['source']];
        }, $this->rows('SELECT skill_name, skill_level, want_to_develop, source FROM core_user_skill WHERE user_idst = ' . $userId . ' ORDER BY skill_name'));
    }

    /** @return array ['desired_role' => string, 'desired_department' => string, 'learning_goals' => string] */
    public function careerPreferences(int $userId): array
    {
        $empty = ['desired_role' => '', 'desired_department' => '', 'learning_goals' => ''];
        if (!TenantScope::owns($userId)) {
            return $empty;
        }
        $row = $this->row('SELECT desired_role, desired_department, learning_goals FROM core_user_career_pref WHERE user_idst = ' . $userId);

        return $row ? array_map('strval', array_merge($empty, array_intersect_key($row, $empty))) : $empty;
    }

    /** @return array|null ['id', 'userid', 'name', 'email'] of an employee of this tenant, or null */
    public function person(int $userId): ?array
    {
        if ($userId <= 0 || !TenantScope::owns($userId)) {
            return null;
        }
        $row = $this->row('SELECT idst, userid, firstname, lastname, email FROM core_user WHERE idst = ' . $userId);
        if (!$row) {
            return null;
        }
        $userid = (string)$row['userid'];

        return [
            'id' => (int)$row['idst'],
            'userid' => ltrim($userid, '/'),
            'name' => trim($row['firstname'] . ' ' . $row['lastname']) ?: ltrim($userid, '/'),
            'email' => (string)$row['email'],
        ];
    }

    /**
     * Employees of this tenant worth looking at for a vacancy: those the LMS holds one of the competences for, and those who allowed the marketplace to use
     * their own skills. Nobody else could show any evidence.
     *
     * @param int[] $competenceIds
     * @return int[]
     */
    public function candidateIds(array $competenceIds, int $limit = 300): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $competenceIds), static function ($i) {
            return $i > 0;
        })));
        $tenant = TenantScope::id();
        $where = !sql_column_exists('core_user', 'tenant_id')
            ? ''
            : ($tenant === 0 ? ' AND (u.tenant_id IS NULL OR u.tenant_id = 0)' : ' AND u.tenant_id = ' . $tenant);
        $sources = [];
        if ($ids) {
            $sources[] = 'u.idst IN (SELECT cu.id_user FROM learning_competence_user cu WHERE cu.id_competence IN (' . implode(',', $ids) . '))';
        }
        $sources[] = 'u.idst IN (SELECT c.id_user FROM tm_consent c WHERE c.withdrawn_at IS NULL' . TenantScope::andWhere('c') . ')';
        $rows = $this->rows(
            'SELECT u.idst FROM core_user u WHERE u.valid = 1' . $where . " AND u.userid <> '/Anonymous' AND (" . implode(' OR ', $sources) . ') ORDER BY u.idst LIMIT ' . max(1, $limit)
        );

        return array_map(static function (array $r): int {
            return (int)$r['idst'];
        }, $rows);
    }

    // ---- consent: the employee decides whether the marketplace uses their data

    public function hasConsent(int $userId): bool
    {
        $row = $this->row('SELECT withdrawn_at FROM tm_consent WHERE id_user = ' . $userId . TenantScope::andWhere());

        return $row !== null && $row['withdrawn_at'] === null;
    }

    public function giveConsent(int $userId): void
    {
        $tenant = TenantScope::id();
        if ($this->row('SELECT id FROM tm_consent WHERE id_user = ' . $userId . TenantScope::andWhere()) !== null) {
            $this->exec('UPDATE tm_consent SET withdrawn_at = NULL, consent_at = ' . $this->now() . ' WHERE id_user = ' . $userId . TenantScope::andWhere());

            return;
        }
        $this->exec('INSERT INTO tm_consent (tenant_id, id_user, consent_at) VALUES (' . $tenant . ', ' . $userId . ', ' . $this->now() . ')');
    }

    public function withdrawConsent(int $userId): void
    {
        $this->exec('UPDATE tm_consent SET withdrawn_at = ' . $this->now() . ' WHERE id_user = ' . $userId . TenantScope::andWhere());
    }
}
