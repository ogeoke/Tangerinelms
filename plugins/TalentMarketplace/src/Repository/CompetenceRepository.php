<?php

namespace Plugin\TalentMarketplace\Repository;

use Plugin\TalentMarketplace\Matching\SkillKey;
use Plugin\TalentMarketplace\Support\SqlRepository;
use Plugin\TalentMarketplace\Support\TenantScope;

/** Reads the LMS competences of the tenant, and what an employee has earned. READ ONLY. */
class CompetenceRepository extends SqlRepository
{
    private function language(): string
    {
        return class_exists('Lang') ? (string)\Lang::get() : 'english';
    }

    private function baseSql(): string
    {
        return 'SELECT c.id_competence AS id, c.type, c.score, cl.name'
            . ' FROM learning_competence c'
            . ' JOIN learning_competence_lang cl ON cl.id_competence = c.id_competence AND cl.lang_code = ' . $this->q($this->language())
            . ' WHERE 1 = 1' . TenantScope::lmsAnd('learning_competence', 'c');
    }

    /** @return array [['id' => int, 'name' => string, 'type' => 'score'|'flag']] the competences of this tenant, by name */
    public function all(): array
    {
        return array_map([$this, 'shape'], $this->rows($this->baseSql() . ' ORDER BY cl.name'));
    }

    /** @return array [id => name] for the ids that belong to this tenant (an id of another tenant is simply absent) */
    public function names(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static function ($i) {
            return $i > 0;
        })));
        if (!$ids) {
            return [];
        }
        $out = [];
        foreach ($this->rows($this->baseSql() . ' AND c.id_competence IN (' . implode(',', $ids) . ')') as $row) {
            $out[(int)$row['id']] = (string)$row['name'];
        }

        return $out;
    }

    public function exists(int $id): bool
    {
        return $id > 0 && isset($this->names([$id])[$id]);
    }

    /** @return array [normalised name => id] to match a typed skill to a competence of the same name */
    public function idsByNormalisedName(): array
    {
        $out = [];
        foreach ($this->all() as $c) {
            $key = SkillKey::normalize($c['name']);
            if ($key !== '' && !isset($out[$key])) {
                $out[$key] = $c['id'];
            }
        }

        return $out;
    }

    /**
     * What the LMS holds for an employee (earned through a course or assigned). A competence with an expiry (in days) that has passed is flagged.
     *
     * @return array [id_competence => ['score' => float, 'expired' => bool]]
     */
    public function earnedBy(int $userId, ?int $now = null): array
    {
        if ($userId <= 0 || !TenantScope::owns($userId)) {
            return [];
        }
        $now = $now ?? time();
        $rows = $this->rows(
            'SELECT cu.id_competence, cu.score_got, cu.last_assign_date, c.expiration'
            . ' FROM learning_competence_user cu'
            . ' JOIN learning_competence c ON c.id_competence = cu.id_competence'
            . ' WHERE cu.id_user = ' . $userId . TenantScope::lmsAnd('learning_competence', 'c')
        );
        $out = [];
        foreach ($rows as $row) {
            $expired = false;
            $days = (int)($row['expiration'] ?? 0);
            if ($days > 0 && !empty($row['last_assign_date'])) {
                $assigned = strtotime((string)$row['last_assign_date']);
                $expired = $assigned !== false && $assigned + $days * 86400 < $now;
            }
            $score = (float)$row['score_got'];
            $id = (int)$row['id_competence'];
            // two rows for one competence: keep the one that still counts, then the higher score
            if (!isset($out[$id]) || ($out[$id]['expired'] && !$expired) || ($out[$id]['expired'] === $expired && $score > $out[$id]['score'])) {
                $out[$id] = ['score' => $score, 'expired' => $expired];
            }
        }

        return $out;
    }

    private function shape(array $row): array
    {
        return ['id' => (int)$row['id'], 'name' => (string)$row['name'], 'type' => (string)$row['type'] === 'flag' ? 'flag' : 'score'];
    }
}
