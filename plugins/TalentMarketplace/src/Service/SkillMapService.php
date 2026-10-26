<?php

namespace Plugin\TalentMarketplace\Service;

use Plugin\TalentMarketplace\Ai\AiAssist;
use Plugin\TalentMarketplace\Matching\SkillKey;
use Plugin\TalentMarketplace\Repository\CompetenceRepository;
use Plugin\TalentMarketplace\Repository\SkillMapRepository;
use Plugin\TalentMarketplace\Support\Audit;
use Plugin\TalentMarketplace\Support\TenantScope;

/**
 * Links the skills employees typed (or the CV import found) to the competences of their company, once per skill name per tenant.
 * An exact name needs no row. For the rest, AI may SUGGEST a competence; a suggestion is used for matching only after an HR administrator approves it.
 */
class SkillMapService
{
    private $map;
    private $competences;
    private $ai;

    public function __construct(?SkillMapRepository $map = null, ?CompetenceRepository $competences = null, ?AiAssist $ai = null)
    {
        $this->map = $map ?: new SkillMapRepository();
        $this->competences = $competences ?: new CompetenceRepository();
        $this->ai = $ai ?: new AiAssist();
    }

    /**
     * @param array $skills [skill_key => the skill as typed] that have no competence yet
     *
     * @return int|null how many suggestions were stored, or null when AI could not be used (nothing was changed)
     */
    public function suggest(array $skills, int $userId = 0): ?int
    {
        $known = array_flip($this->map->known(array_keys($skills)));
        $todo = array_diff_key($skills, $known);
        if (!$todo) {
            return 0;
        }
        $names = [];
        foreach ($this->competences->all() as $c) {
            $names[$c['id']] = $c['name'];
        }
        $answers = $this->ai->mapSkills($todo, $names, $userId);
        if ($answers === null) {
            return null;
        }
        $stored = 0;
        foreach ($answers as $key => $a) {
            if ($a['id'] === null) {
                // "no competence" is remembered too, so the same skill is not asked about again
                $this->map->add($key, null, $a['confidence'], 'ai', 'approved');
            } else {
                $this->map->add($key, $a['id'], $a['confidence'], 'ai', 'suggested');
                ++$stored;
            }
        }
        if ($answers) {
            Audit::record('talent.skills_suggested', 'AI suggested competences for skills', 'talent.skills_suggested', 'skill_map', null, ['Skills' => (string)count($answers), 'Suggestions' => (string)$stored]);
        }

        return $stored;
    }

    /**
     * The skills of this tenant's employees that have no competence yet (no exact name, no row), for HR's "Match skills" button.
     *
     * @return array [skill_key => the skill as typed]
     */
    public function pendingSkills(int $limit = 200): array
    {
        $exact = $this->competences->idsByNormalisedName();
        $rows = [];
        $result = sql_query('SELECT DISTINCT s.skill_name FROM core_user_skill s JOIN core_user u ON u.idst = s.user_idst WHERE 1 = 1' . TenantScope::lmsAnd('core_user', 'u') . ' ORDER BY s.skill_name');
        while ($result && ($row = sql_fetch_assoc($result))) {
            $key = SkillKey::normalize((string)$row['skill_name']);
            if ($key !== '' && !isset($exact[$key]) && !isset($rows[$key])) {
                $rows[$key] = (string)$row['skill_name'];
            }
        }
        $known = array_flip($this->map->known(array_keys($rows)));

        return array_slice(array_diff_key($rows, $known), 0, $limit, true);
    }
}
