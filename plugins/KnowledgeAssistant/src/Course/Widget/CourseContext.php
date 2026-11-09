<?php

namespace Plugin\KnowledgeAssistant\Course\Widget;

use Plugin\KnowledgeAssistant\Core\Support\Settings as AiSettings;
use Plugin\KnowledgeAssistant\Course\Assessment\AssessmentGuard;
use Plugin\KnowledgeAssistant\Course\Content\CourseAccess;
use Plugin\KnowledgeAssistant\Course\Support\Settings;

/**
 * Whether the page the learner is on belongs to a course they are enrolled in, so that the assistant's panel can offer help with that course. The assistant
 * is not given the course by the page: it is read here from the learner's session and checked against their enrolment.
 */
final class CourseContext
{
    /**
     * @return array|null id, name of the course; null when the page is not a page of a course the learner may use, or the course help is off, or the page is
     *                    a test (the player of a test or a quiz, a poll: never helped with)
     */
    public static function forCurrentPage(int $userId, string $route): ?array
    {
        if ($userId <= 0 || !Settings::enabled() || !AiSettings::enabled()) {
            return null;
        }
        if (AssessmentGuard::isAssessmentPage((string)($_REQUEST['modname'] ?? ''), (string)($_REQUEST['r'] ?? $route))) {
            return null;
        }
        $courseId = (int)\Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
        if ($courseId <= 0) {
            return null;
        }
        $course = (new CourseAccess())->course($userId, $courseId);

        return $course === null ? null : ['id' => $courseId, 'name' => (string)($course['name'] ?? '')];
    }
}
