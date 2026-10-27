<?php

namespace Plugin\TalentMarketplace\Service;

use Plugin\TalentMarketplace\Repository\CompetenceRepository;
use Plugin\TalentMarketplace\Repository\CourseRepository;
use Plugin\TalentMarketplace\Repository\OpportunityRepository;
use Plugin\TalentMarketplace\Repository\PlanRepository;
use Plugin\TalentMarketplace\Support\Audit;
use Plugin\TalentMarketplace\Support\TenantScope;
use Plugin\TalentMarketplace\Support\Text;

/** "Add to my development plan": a choice of an existing course for the signed-in employee. No course is created, and nobody is enrolled by it. */
class PlanService
{
    private $plan;
    private $courses;
    private $competences;
    private $opportunities;

    public function __construct(?PlanRepository $plan = null, ?CourseRepository $courses = null, ?CompetenceRepository $competences = null, ?OpportunityRepository $opportunities = null)
    {
        $this->plan = $plan ?: new PlanRepository();
        $this->courses = $courses ?: new CourseRepository();
        $this->competences = $competences ?: new CompetenceRepository();
        $this->opportunities = $opportunities ?: new OpportunityRepository();
    }

    /** @return array ['ok' => bool, 'error' => string] */
    public function add(int $userId, int $courseId, int $competenceId = 0, int $opportunityId = 0): array
    {
        if (!TenantScope::owns($userId)) {
            return ['ok' => false, 'error' => Text::t('That employee was not found.')];
        }
        if ($this->courses->find($courseId) === null) {
            return ['ok' => false, 'error' => Text::t('That course is not available.')];
        }
        $competence = null;
        if ($competenceId > 0) {
            $competence = $this->competences->exists($competenceId) ? $competenceId : null;
        }
        $opportunity = null;
        if ($opportunityId > 0) {
            $opportunity = $this->opportunities->find($opportunityId) !== null ? $opportunityId : null;
        }
        $this->plan->add($userId, $courseId, $competence, $opportunity);
        Audit::record('talent.plan_course_added', 'A course was added to a development plan', 'talent.plan_course', 'plan_item', $courseId, ['Course id' => (string)$courseId, 'Competence id' => (string)($competence ?? 0), 'Vacancy id' => (string)($opportunity ?? 0)]);

        return ['ok' => true, 'error' => ''];
    }

    public function remove(int $userId, int $itemId): bool
    {
        $removed = $this->plan->remove($userId, $itemId);
        if ($removed) {
            Audit::record('talent.plan_course_removed', 'A course was removed from a development plan', 'talent.plan_course', 'plan_item', $itemId);
        }

        return $removed;
    }
}
