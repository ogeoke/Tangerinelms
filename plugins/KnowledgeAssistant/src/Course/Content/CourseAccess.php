<?php

namespace Plugin\KnowledgeAssistant\Course\Content;

/**
 * Whether the signed-in learner may use the course help for a course: enrolled in it, in their own tenant. The course id
 * comes from the request, so it is never trusted until this says yes. The caller passes the logged-in user id.
 */
class CourseAccess
{
    /** course status: available, effective */
    private const COURSE_STATUS = [1, 2];

    /** @return array|null the course (id, name, tenant_id) when the learner may use it */
    public function course(int $userId, int $courseId): ?array
    {
        if ($userId <= 0 || $courseId <= 0) {
            return null;
        }
        $tenant = function_exists('getTenantQuery') ? getTenantQuery('learning_courseuser', 'cu') . getTenantQuery('learning_course', 'c') : '';
        $result = sql_query('SELECT c.idCourse, c.name, ' . (sql_column_exists('learning_course', 'tenant_id') ? 'c.tenant_id' : 'NULL AS tenant_id')
            . ' FROM %lms_courseuser cu JOIN %lms_course c ON c.idCourse = cu.idCourse'
            . ' WHERE cu.idUser = ' . $userId . ' AND cu.idCourse = ' . $courseId . ' AND cu.status >= 0 AND c.status IN (' . implode(', ', self::COURSE_STATUS) . ')' . $tenant);
        $row = $result ? sql_fetch_assoc($result) : null;

        return $row ?: null;
    }
}
