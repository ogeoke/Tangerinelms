<?php

namespace Plugin\TalentMarketplace\Service;

use Plugin\TalentMarketplace\Matching\EvidenceResolver;
use Plugin\TalentMarketplace\Matching\Explainer;
use Plugin\TalentMarketplace\Matching\InterestMatcher;
use Plugin\TalentMarketplace\Matching\MatchEngine;
use Plugin\TalentMarketplace\Matching\SkillKey;
use Plugin\TalentMarketplace\Repository\CompanyRoleRepository;
use Plugin\TalentMarketplace\Repository\CompetenceRepository;
use Plugin\TalentMarketplace\Repository\CourseRepository;
use Plugin\TalentMarketplace\Repository\OpportunityRepository;
use Plugin\TalentMarketplace\Repository\ProfileRepository;
use Plugin\TalentMarketplace\Repository\SkillMapRepository;
use Plugin\TalentMarketplace\Support\Settings;

/**
 * Brings an employee's data and a vacancy together: reads what the LMS knows, and hands it to the pure matching rules.
 * No AI is used here: the match, the matched skills and the gaps are rules, so they are repeatable and can be explained.
 */
class MatchService
{
    private $opportunities;
    private $competences;
    private $profiles;
    private $skillMap;
    private $courses;
    private $roles;

    public function __construct(
        ?OpportunityRepository $opportunities = null,
        ?CompetenceRepository $competences = null,
        ?ProfileRepository $profiles = null,
        ?SkillMapRepository $skillMap = null,
        ?CourseRepository $courses = null,
        ?CompanyRoleRepository $roles = null
    ) {
        $this->opportunities = $opportunities ?: new OpportunityRepository();
        $this->competences = $competences ?: new CompetenceRepository();
        $this->profiles = $profiles ?: new ProfileRepository();
        $this->skillMap = $skillMap ?: new SkillMapRepository();
        $this->courses = $courses ?: new CourseRepository();
        $this->roles = $roles ?: new CompanyRoleRepository();
    }

    /**
     * Everything the matching needs to know about an employee, read once.
     *
     * @return array ['skills', 'earned', 'selfByCompetence', 'career', 'roles', 'unmapped' => skill keys with no competence link, 'hash']
     */
    public function profile(int $userId): array
    {
        $skills = $this->profiles->skills($userId);
        $earned = $this->competences->earnedBy($userId);
        $keys = [];
        foreach ($skills as $s) {
            $keys[$s['skill_name']] = SkillKey::normalize($s['skill_name']);
        }
        // a typed skill is linked to a competence by its exact name, or by a link an HR administrator approved
        $link = $this->competences->idsByNormalisedName() + [];
        $approved = $this->skillMap->approved(array_values($keys));
        $self = [];
        $unmapped = [];
        $developing = [];
        foreach ($skills as $s) {
            $key = $keys[$s['skill_name']];
            if ($key === '') {
                continue;
            }
            $id = $approved[$key] ?? ($link[$key] ?? null);
            if ($id === null) {
                $unmapped[$key] = $s['skill_name'];
                continue;
            }
            $fraction = SkillKey::levelFraction($s['skill_level']);
            if (!isset($self[$id]) || $fraction > $self[$id]['fraction']) {
                $self[$id] = ['name' => $s['skill_name'], 'fraction' => $fraction];
            }
            if ($s['want_to_develop']) {
                $developing[$id] = true;
            }
        }
        $career = $this->profiles->careerPreferences($userId);

        return [
            'skills' => $skills,
            'earned' => $earned,
            'selfByCompetence' => $self,
            'developing' => $developing,
            'career' => $career,
            'roles' => $this->roles->namesOfUser($userId),
            'unmapped' => $unmapped,
            'hash' => sha1(json_encode([$self, $earned, $career], JSON_UNESCAPED_UNICODE)),
        ];
    }

    /**
     * The match of one employee with one vacancy (or, with $requirements, with the competences of a company role).
     *
     * @return array opportunity, resolved, match, facts, summary, interest, rank, gaps (competence ids to close)
     */
    public function evaluate(array $profile, array $opportunity, ?int $today = null, ?array $requirements = null): array
    {
        $reqs = $requirements ?? $this->opportunities->requirements($opportunity['id']);
        $names = $this->competences->names(array_column($reqs, 'id_competence'));
        $rows = [];
        foreach ($reqs as $r) {
            if (!isset($names[$r['id_competence']])) {
                continue;   // a competence that is no longer in this company's catalogue is left out
            }
            $rows[] = ['id_competence' => $r['id_competence'], 'name' => $names[$r['id_competence']], 'min_score' => $r['min_score'], 'importance' => $r['importance']];
        }
        $threshold = Settings::selfThreshold();
        $resolved = EvidenceResolver::resolve($rows, $profile['earned'], $profile['selfByCompetence'], $threshold);
        $match = MatchEngine::evaluate($resolved, Settings::selfWeight(), Settings::unknownWeight(), $threshold);
        $facts = Explainer::facts($resolved);

        $developMet = 0;
        foreach ($resolved as $row) {
            if (isset($profile['developing'][$row['id_competence']])) {
                ++$developMet;
            }
        }
        $interest = InterestMatcher::score((string)$profile['career']['desired_role'], (string)$profile['career']['desired_department'], $opportunity['role_name'], $opportunity['department_code'], $developMet);
        $urgency = 0.0;
        if ($opportunity['apply_by'] !== '') {
            $days = (strtotime($opportunity['apply_by']) - ($today ?? time())) / 86400;
            $urgency = $days >= 0 && $days <= 14 ? 1.0 : 0.0;
        }
        $gaps = [];
        foreach ($resolved as $row) {
            if ($row['status'] === EvidenceResolver::GAP || $row['status'] === EvidenceResolver::UNKNOWN) {
                $gaps[] = $row['id_competence'];
            }
        }

        return [
            'opportunity' => $opportunity,
            'resolved' => $resolved,
            'match' => $match,
            'facts' => $facts,
            'summary' => Explainer::summary($match, $facts, $opportunity['role_name']),
            'interest' => $interest,
            'rank' => MatchEngine::rank($match, $interest, $urgency),
            'gaps' => $gaps,
        ];
    }

    /**
     * Every open vacancy for an employee, best first. A vacancy is never hidden because the match is low: ranking only decides the order.
     *
     * @return array[] results of evaluate()
     */
    public function suggestions(int $userId): array
    {
        $profile = $this->profile($userId);
        $out = [];
        foreach ($this->opportunities->listOpen() as $o) {
            $out[] = $this->evaluate($profile, $o);
        }
        usort($out, static function (array $a, array $b): int {
            return $b['rank'] <=> $a['rank'] ?: $b['opportunity']['id'] <=> $a['opportunity']['id'];
        });

        return $out;
    }

    /**
     * Courses that close the gaps of a result, from the competence-to-course links of the LMS.
     *
     * @return array [id_competence => ['name' => string, 'courses' => [...]]]
     */
    public function coursesForGaps(array $result, int $userId): array
    {
        $byCompetence = $this->courses->forCompetences($result['gaps'], $userId);
        $names = [];
        foreach ($result['resolved'] as $row) {
            $names[$row['id_competence']] = $row['name'];
        }
        $out = [];
        foreach ($result['gaps'] as $id) {
            if (!empty($byCompetence[$id])) {
                $out[$id] = ['name' => $names[$id] ?? '', 'courses' => $byCompetence[$id]];
            }
        }

        return $out;
    }

    /** What is kept with an application: the figures and the status of each requirement, never the employee's other skills or interests. */
    public function snapshot(array $result): array
    {
        return [
            'confirmed' => $result['match']['confirmed'],
            'potential' => $result['match']['potential'],
            'counts' => $result['match']['counts'],
            'requirements' => array_map(static function (array $r): array {
                return ['name' => $r['name'], 'importance' => $r['importance'], 'status' => $r['status'], 'evidence' => $r['evidence']];
            }, $result['resolved']),
        ];
    }
}
