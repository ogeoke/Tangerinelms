<?php

namespace Plugin\TalentMarketplace\Service;

use Plugin\TalentMarketplace\Repository\CompanyRoleRepository;
use Plugin\TalentMarketplace\Repository\CourseRepository;
use Plugin\TalentMarketplace\Repository\PlanRepository;
use Plugin\TalentMarketplace\Repository\ProfileRepository;
use Plugin\TalentMarketplace\Support\TenantScope;

/**
 * A learning path to a company role: the competences of the role the employee cannot show yet, each with the existing courses that teach it, in the order
 * to take them (the biggest gap first). Nothing is created and nobody is enrolled: the courses are the ones the LMS already links to the competences, and
 * "add to my plan" only records the employee's choice. Self-declared skills count only for an employee who allowed the marketplace to use them.
 */
class LearningPathService
{
    private $roles;
    private $matching;
    private $courses;
    private $profiles;
    private $plan;

    public function __construct(?CompanyRoleRepository $roles = null, ?MatchService $matching = null, ?CourseRepository $courses = null, ?ProfileRepository $profiles = null, ?PlanRepository $plan = null)
    {
        $this->roles = $roles ?: new CompanyRoleRepository();
        $this->matching = $matching ?: new MatchService();
        $this->courses = $courses ?: new CourseRepository();
        $this->profiles = $profiles ?: new ProfileRepository();
        $this->plan = $plan ?: new PlanRepository();
    }

    /**
     * @return array|null ['role', 'match', 'covered' => int, 'total' => int, 'steps' => [['competence_id', 'competence', 'status', 'courses' => [...], 'in_plan' => bool]], 'no_course' => [competence names]], null when the role is not this company's
     */
    public function forRole(int $userId, int $roleId): ?array
    {
        if (!TenantScope::owns($userId)) {
            return null;
        }
        $role = $this->roles->find($roleId);
        if ($role === null) {
            return null;
        }
        $competences = $this->roles->competences($roleId);
        $requirements = array_map(static function (array $c): array {
            return ['id_competence' => $c['id_competence'], 'min_score' => $c['min_score'], 'importance' => 'required'];
        }, $competences);
        $profile = $this->matching->profile($userId);
        if (!$this->profiles->hasConsent($userId)) {
            $profile['selfByCompetence'] = [];
            $profile['developing'] = [];
        }
        $stand = ['id' => 0, 'id_fncrole' => $roleId, 'role_name' => $role['name'], 'department_code' => '', 'apply_by' => '', 'description' => '', 'title' => $role['name']];
        $result = $this->matching->evaluate($profile, $stand, null, $requirements);

        $open = [];
        foreach ($result['resolved'] as $row) {
            if ($row['status'] !== 'met_verified') {
                $open[$row['id_competence']] = $row;
            }
        }
        $byCompetence = $this->courses->forCompetences(array_keys($open), $userId, 2);
        $inPlan = array_flip($this->plan->courseIds($userId));
        $steps = [];
        $noCourse = [];
        // the biggest gap first: a gap before something unknown, unknown before skills the employee only declared
        $order = ['gap' => 0, 'unknown' => 1, 'met_self' => 2];
        uasort($open, static function (array $a, array $b) use ($order): int {
            return [$order[$a['status']] ?? 3, $a['name']] <=> [$order[$b['status']] ?? 3, $b['name']];
        });
        foreach ($open as $id => $row) {
            $list = $byCompetence[$id] ?? [];
            if (!$list) {
                $noCourse[] = $row['name'];
                continue;
            }
            $steps[] = [
                'competence_id' => $id,
                'competence' => $row['name'],
                'status' => $row['status'],
                'courses' => array_map(static function (array $c) use ($inPlan): array {
                    return $c + ['in_plan' => isset($inPlan[$c['id_course']])];
                }, $list),
            ];
        }

        return [
            'role' => $role,
            'match' => $result['match'],
            'covered' => count($result['resolved']) - count($open),
            'total' => count($result['resolved']),
            'steps' => $steps,
            'no_course' => $noCourse,
        ];
    }

    /**
     * Adds the first course of each step to the employee's plan (a course already completed, or already in the plan, is skipped).
     *
     * @return int how many courses were added
     */
    public function addToPlan(int $userId, int $roleId, ?PlanService $plan = null): int
    {
        $path = $this->forRole($userId, $roleId);
        if ($path === null) {
            return 0;
        }
        $plan = $plan ?: new PlanService();
        $added = 0;
        foreach ($path['steps'] as $step) {
            foreach ($step['courses'] as $course) {
                if ($course['enrolment_status'] === 2 || $course['in_plan']) {
                    continue;
                }
                if ($plan->add($userId, $course['id_course'], $step['competence_id'], 0)['ok']) {
                    ++$added;
                }
                break;
            }
        }

        return $added;
    }
}
