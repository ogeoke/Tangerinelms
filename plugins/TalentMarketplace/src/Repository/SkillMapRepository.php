<?php

namespace Plugin\TalentMarketplace\Repository;

use Plugin\TalentMarketplace\Support\SqlRepository;
use Plugin\TalentMarketplace\Support\TenantScope;

/**
 * Which competence a typed skill name stands for, kept once per tenant. A link is used for matching only when it is "approved": an exact
 * name match, or an AI suggestion that an HR administrator approved.
 */
class SkillMapRepository extends SqlRepository
{
    /** @return array [skill_key => id_competence] the approved links among the given skill keys (a skill linked to nothing is absent) */
    public function approved(array $skillKeys): array
    {
        $keys = array_values(array_unique(array_filter($skillKeys, 'strlen')));
        if (!$keys) {
            return [];
        }
        $quoted = array_map([$this, 'q'], $keys);
        $out = [];
        foreach ($this->rows('SELECT skill_key, id_competence FROM tm_skill_map WHERE status = \'approved\' AND id_competence IS NOT NULL AND skill_key IN (' . implode(',', $quoted) . ')' . TenantScope::andWhere()) as $row) {
            $out[(string)$row['skill_key']] = (int)$row['id_competence'];
        }

        return $out;
    }

    /** @return string[] the skill keys that already have a row (approved, suggested, rejected or "no competence") */
    public function known(array $skillKeys): array
    {
        $keys = array_values(array_unique(array_filter($skillKeys, 'strlen')));
        if (!$keys) {
            return [];
        }
        $quoted = array_map([$this, 'q'], $keys);

        return array_map(static function (array $r): string {
            return (string)$r['skill_key'];
        }, $this->rows('SELECT skill_key FROM tm_skill_map WHERE skill_key IN (' . implode(',', $quoted) . ')' . TenantScope::andWhere()));
    }

    /** Records a link once; an existing row for the skill is never overwritten by a later guess. */
    public function add(string $skillKey, ?int $competenceId, float $confidence, string $source, string $status, ?int $approvedBy = null): void
    {
        if ($skillKey === '' || in_array($skillKey, $this->known([$skillKey]), true)) {
            return;
        }
        $this->exec(
            'INSERT INTO tm_skill_map (tenant_id, skill_key, id_competence, confidence, source, status, approved_by, created_at) VALUES ('
            . TenantScope::id() . ', ' . $this->q($skillKey) . ', ' . ($competenceId ? (int)$competenceId : 'NULL') . ', ' . (float)$confidence . ', '
            . $this->q($source) . ', ' . $this->q($status) . ', ' . ($approvedBy ? (int)$approvedBy : 'NULL') . ', ' . $this->now() . ')'
        );
    }

    /** @return array [skill_key => status] of the rows that exist for the given keys */
    public function statuses(array $skillKeys): array
    {
        $keys = array_values(array_unique(array_filter($skillKeys, 'strlen')));
        if (!$keys) {
            return [];
        }
        $out = [];
        foreach ($this->rows('SELECT skill_key, status, id_competence FROM tm_skill_map WHERE skill_key IN (' . implode(',', array_map([$this, 'q'], $keys)) . ')' . TenantScope::andWhere()) as $row) {
            $out[(string)$row['skill_key']] = ['status' => (string)$row['status'], 'competence' => $row['id_competence'] === null ? 0 : (int)$row['id_competence']];
        }

        return $out;
    }

    /** An administrator links a skill to a competence by hand: it counts for matching at once. An earlier row (a guess of AI, a "no competence") is replaced. */
    public function link(string $skillKey, int $competenceId, int $by): void
    {
        if ($skillKey === '' || $competenceId <= 0) {
            return;
        }
        if (in_array($skillKey, $this->known([$skillKey]), true)) {
            $this->exec('UPDATE tm_skill_map SET id_competence = ' . $competenceId . ", status = 'approved', source = 'manual', confidence = 1, approved_by = " . $by
                . ' WHERE skill_key = ' . $this->q($skillKey) . TenantScope::andWhere());

            return;
        }
        $this->add($skillKey, $competenceId, 1.0, 'manual', 'approved', $by);
    }

    /** @return array the AI suggestions waiting for an HR administrator */
    public function suggestions(int $limit = 100): array
    {
        return $this->rows('SELECT id, skill_key, id_competence, confidence FROM tm_skill_map WHERE status = \'suggested\'' . TenantScope::andWhere() . ' ORDER BY confidence DESC, id ' . sql_get_limit($limit, 0));
    }

    public function decide(int $id, bool $approve, int $by): bool
    {
        $this->exec('UPDATE tm_skill_map SET status = ' . $this->q($approve ? 'approved' : 'rejected') . ', approved_by = ' . $by
            . ' WHERE id = ' . $id . ' AND status = \'suggested\'' . TenantScope::andWhere());

        return $this->affected() > 0;
    }
}
