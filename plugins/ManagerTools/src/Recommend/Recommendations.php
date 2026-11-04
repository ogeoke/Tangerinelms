<?php

namespace Plugin\ManagerTools\Recommend;

use Plugin\ManagerTools\Support\Audit;
use Plugin\ManagerTools\Team\TeamResolver;
use Plugin\TalentMarketplace\Repository\CourseRepository;
use Plugin\TalentMarketplace\Support\SqlRepository;
use Plugin\TalentMarketplace\Support\TenantScope;

/**
 * A manager recommends a course to a person of their team, for a skill gap. The recommendation itself is the one of the Course Recommendation plugin
 * (Coursereco): the same table, the e-mail to the learner and the block "Recommended by your supervisor" on their dashboard, so there is one recommendation
 * path, not two. This class adds what Manager Tools needs: only people of the manager's team, only open courses of the tenant, and suggestions taken from the
 * competence-to-course links of the LMS.
 */
class Recommendations extends SqlRepository
{
    /** @var callable|null for tests: fn(int $managerId, int[] $userIds, int[] $courseIds): bool, instead of CourserecoAlms::addRecommendation */
    public static $adder = null;

    /** the course statuses that can be recommended (the same as the Talent Marketplace uses: available, and the open ones) */
    private const OPEN = '2,3';

    private $resolver;
    private $courses;

    public function __construct(?TeamResolver $resolver = null, ?CourseRepository $courses = null)
    {
        $this->resolver = $resolver ?: new TeamResolver();
        $this->courses = $courses ?: new CourseRepository();
    }

    /** True when the Course Recommendation plugin that does the recommending is active. */
    public static function available(): bool
    {
        return self::$adder !== null || (class_exists('PluginManager') && \PluginManager::is_plugin_active('Coursereco'));
    }

    /**
     * Courses that could close the gaps of a person, from the links between competences and courses. A course the person is already enrolled in, or has
     * completed, is left out.
     *
     * @param int[] $competenceIds
     * @return array [competenceId => [['id_course' => int, 'name' => string, 'code' => string]]]
     */
    public function suggestionsFor(int $userId, array $competenceIds): array
    {
        $out = [];
        foreach ($this->courses->forCompetences($competenceIds, $userId, 5) as $competenceId => $courses) {
            foreach ($courses as $c) {
                if ($c['enrolment_status'] === null) {
                    $out[$competenceId][] = ['id_course' => $c['id_course'], 'name' => $c['name'], 'code' => $c['code']];
                }
            }
        }

        return $out;
    }

    /**
     * @param int[] $courseIds
     * @return array ['ok' => bool, 'message' => string, 'sent' => int (courses recommended)]
     */
    public function recommend(int $managerId, int $userId, array $courseIds): array
    {
        $fail = static function (string $message): array {
            return ['ok' => false, 'message' => $message, 'sent' => 0];
        };
        if (!$this->resolver->manages($managerId, $userId)) {
            return $fail('You can recommend a course only to a person in your team.');
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $courseIds), static function (int $v): bool {
            return $v > 0;
        })));
        if (!$ids) {
            return $fail('Choose at least one course.');
        }
        $valid = array_map(static function (array $r): int {
            return (int)$r['idCourse'];
        }, $this->rows('SELECT c.idCourse FROM learning_course c WHERE c.idCourse IN (' . implode(',', $ids) . ') AND c.status IN (' . self::OPEN . ')' . TenantScope::lmsAnd('learning_course', 'c')));
        if (count($valid) !== count($ids)) {
            return $fail('One of the courses is not available.');
        }
        if (!self::available()) {
            return $fail('Course recommendations are not available on this site.');
        }
        $added = self::$adder !== null ? (bool)(self::$adder)($managerId, [$userId], $ids) : $this->viaCoursereco($managerId, $userId, $ids);
        if (!$added) {
            return $fail('Nothing was recommended: the person may already be enrolled in the course.');
        }
        Audit::record('Course Recommended By Manager', 'A manager recommended courses to a person of their team', 'manager_tools.course_recommended', [$managerId, $userId], ['Courses' => count($ids)]);

        return ['ok' => true, 'message' => 'The recommendation was sent.', 'sent' => count($ids)];
    }

    private function viaCoursereco(int $managerId, int $userId, array $courseIds): bool
    {
        $model = _plugins_ . '/Coursereco/Features/appLms/admin/models/CourserecoAlms.php';
        if (!is_file($model)) {
            return false;
        }
        require_once $model;

        return (bool)(new \CourserecoAlms())->addRecommendation($managerId, [$userId], $courseIds);
    }
}
