<?php

namespace Plugin\TalentMarketplace\Service;

use Plugin\TalentMarketplace\Repository\ApplicationRepository;
use Plugin\TalentMarketplace\Repository\CompanyRoleRepository;
use Plugin\TalentMarketplace\Repository\DepartmentRepository;
use Plugin\TalentMarketplace\Repository\OpportunityRepository;
use Plugin\TalentMarketplace\Repository\ProfileRepository;

/**
 * Recommends employees for a vacancy, for HR to choose from: the competences the vacancy asks for (they come from the company role) are checked against
 * what the LMS holds for each employee of the same company, with the same rules as the employee's own match. Self-declared skills count only for
 * employees who allowed the marketplace to use them. Nobody who holds the role already or has already applied is listed. No AI is used.
 */
class RecommendationService
{
    private $matching;
    private $profiles;
    private $opportunities;
    private $roles;
    private $applications;
    private $departments;

    public function __construct(
        ?MatchService $matching = null,
        ?ProfileRepository $profiles = null,
        ?OpportunityRepository $opportunities = null,
        ?CompanyRoleRepository $roles = null,
        ?ApplicationRepository $applications = null,
        ?DepartmentRepository $departments = null
    ) {
        $this->matching = $matching ?: new MatchService();
        $this->profiles = $profiles ?: new ProfileRepository();
        $this->opportunities = $opportunities ?: new OpportunityRepository();
        $this->roles = $roles ?: new CompanyRoleRepository();
        $this->applications = $applications ?: new ApplicationRepository();
        $this->departments = $departments ?: new DepartmentRepository();
    }

    /**
     * @param array $filter 'min_confirmed' (percent), 'only_verified' (every requirement confirmed by the LMS), 'department' (organisation chart folder id)
     *
     * @return array[] best first: ['person' => [...], 'match' => [...], 'resolved' => [...], 'consent' => bool]
     */
    public function forVacancy(array $vacancy, int $limit = 10, array $filter = []): array
    {
        $requirements = $vacancy['id'] > 0 ? $this->opportunities->requirements($vacancy['id']) : ($vacancy['requirements'] ?? []);
        if (!$requirements) {
            return [];
        }
        $skip = array_flip($this->roles->holders((int)$vacancy['id_fncrole']));
        if ($vacancy['id'] > 0) {
            foreach ($this->applications->ofOpportunity($vacancy['id']) as $a) {
                $skip[$a['id_user']] = true;
            }
        }
        $only = null;
        if (!empty($filter['department'])) {
            $only = array_flip($this->departments->members((int)$filter['department']));
        }
        $min = isset($filter['min_confirmed']) ? max(0, min(100, (int)$filter['min_confirmed'])) : 0;
        $out = [];
        foreach ($this->profiles->candidateIds(array_column($requirements, 'id_competence')) as $userId) {
            if (isset($skip[$userId]) || ($only !== null && !isset($only[$userId]))) {
                continue;
            }
            $person = $this->profiles->person($userId);
            if ($person === null) {
                continue;
            }
            $profile = $this->matching->profile($userId);
            $consent = $this->profiles->hasConsent($userId);
            if (!$consent) {
                // without consent only what the LMS itself holds is used
                $profile['selfByCompetence'] = [];
                $profile['developing'] = [];
            }
            $result = $this->matching->evaluate($profile, $vacancy, null, $requirements);
            $counts = $result['match']['counts'];
            if ($counts['met_verified'] + $counts['met_self'] < 1) {
                continue;
            }
            if (!empty($filter['only_verified']) && ($counts['met_self'] > 0 || $counts['gap'] > 0 || $counts['unknown'] > 0)) {
                continue;
            }
            if ($min > 0 && (int)$result['match']['confirmed'] < $min) {
                continue;
            }
            $out[] = ['person' => $person, 'match' => $result['match'], 'resolved' => $result['resolved'], 'consent' => $consent];
        }
        usort($out, static function (array $a, array $b): int {
            return [$b['match']['confirmed'], $b['match']['potential'], $b['person']['id']] <=> [$a['match']['confirmed'], $a['match']['potential'], $a['person']['id']];
        });

        return array_slice($out, 0, max(1, $limit));
    }

    /** how many employees are recommended (up to $cap), for the vacancy list */
    public function count(array $vacancy, int $cap = 99): int
    {
        return count($this->forVacancy($vacancy, $cap));
    }
}
