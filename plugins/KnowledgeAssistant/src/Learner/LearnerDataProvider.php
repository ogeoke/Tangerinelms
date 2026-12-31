<?php

namespace Plugin\KnowledgeAssistant\Learner;

use Plugin\KnowledgeAssistant\Repository\SqlRepository;

/**
 * Reads the signed-in learner's own enrolments, progress and certificates. Only ever the data of the user id it is given;
 * the caller passes the logged-in user, never an id from the request.
 */
final class LearnerDataProvider extends SqlRepository
{
    /** courses that are open to learners (available, effective) */
    private const COURSE_STATUS = [1, 2];

    /** learner level in a course */
    private const LEVEL_STUDENT = 3;

    /** the progress of a course costs queries: only for this many open courses, the most urgent first */
    private const MAX_PROGRESS_COURSES = 10;

    private const MAX_COURSES = 200;

    public function snapshot(int $userId, ?string $today = null): array
    {
        $today = $today ?? date('Y-m-d');
        $rows = $userId > 0 ? $this->enrolments($userId) : [];
        $certificates = $userId > 0 ? $this->certificates($userId) : [];

        // first pass without progress, to know which courses are open and most urgent
        $first = LearnerSnapshot::build($rows, $certificates, [], $today);
        $progress = $this->progress($userId, array_slice(array_column(array_filter($first['courses'], static function (array $c): bool {
            return $c['state'] !== LearnerSnapshot::STATE_COMPLETED;
        }), 'id'), 0, self::MAX_PROGRESS_COURSES));

        $snapshot = $progress ? LearnerSnapshot::build($rows, $certificates, $progress, $today) : $first;
        $snapshot['tests'] = $userId > 0 ? $this->tests($userId) : [];

        return $snapshot;
    }

    private function enrolments(int $userId): array
    {
        $tenant = function_exists('getTenantQuery') ? getTenantQuery('%lms_courseuser', 'cu') . getTenantQuery('%lms_course', 'c') : '';

        return $this->rows('SELECT cu.idCourse, c.code, c.name, cu.status, cu.date_first_access, cu.date_complete, cu.date_expire_validity, c.date_end, c.valid_time'
            . ' FROM %lms_courseuser cu JOIN %lms_course c ON c.idCourse = cu.idCourse'
            . ' WHERE cu.idUser = ' . $userId . ' AND cu.level = ' . self::LEVEL_STUDENT
            . ' AND cu.status IN (0, ' . LearnerSnapshot::STATUS_BEGIN . ', ' . LearnerSnapshot::STATUS_END . ')'
            . ' AND c.status IN (' . implode(', ', self::COURSE_STATUS) . ')' . $tenant
            . ' ORDER BY c.name ' . sql_get_limit(self::MAX_COURSES, 0, true));
    }

    /** the learner's own finished tests: the title, the score and whether it is a pass. Never questions or answers */
    private function tests(int $userId): array
    {
        $tenant = function_exists('getTenantQuery') ? getTenantQuery('%lms_course', 'c') : '';
        $rows = $this->rows('SELECT o.title, c.name AS course, tt.score, tt.score_status FROM %lms_testtrack tt'
            . ' JOIN %lms_organization o ON o.idOrg = tt.idReference JOIN %lms_course c ON c.idCourse = o.idCourse'
            . ' WHERE tt.idUser = ' . $userId . " AND tt.score_status IN ('completed', 'passed', 'not_passed')" . $tenant
            . ' ORDER BY tt.date_attempt DESC ' . sql_get_limit(20, 0, true));

        return array_map(static function (array $r): array {
            return ['title' => trim((string)$r['title']), 'course' => trim((string)$r['course']), 'score' => rtrim(rtrim(number_format((float)$r['score'], 2, '.', ''), '0'), '.'), 'passed' => $r['score_status'] !== 'not_passed'];
        }, $rows);
    }

    private function certificates(int $userId): array
    {
        return $this->rows('SELECT ca.id_course AS idCourse, c.name, ca.on_date'
            . ' FROM %lms_certificate_assign ca JOIN %lms_course c ON c.idCourse = ca.id_course'
            . ' WHERE ca.id_user = ' . $userId . ' ORDER BY ca.on_date DESC ' . sql_get_limit(self::MAX_COURSES, 0, true));
    }

    /**
     * Completed and total items of each course, counted the same way as the progress bar of the course page.
     *
     * @return array idCourse => [completed, total]
     */
    private function progress(int $userId, array $courseIds): array
    {
        $progress = [];
        if ($userId <= 0 || !$courseIds || !defined('_lms_')) {
            return $progress;
        }
        require_once _lms_ . '/lib/lib.stats.php';
        foreach ($courseIds as $idCourse) {
            $level = ob_get_level();
            try {
                // the LMS functions print their query when it fails: keep that out of the answer
                ob_start();
                $total = (int)getNumCourseItems((int)$idCourse, false, $userId, false);
                $done = $total > 0 ? (int)getStatStatusCount($userId, (int)$idCourse, ['completed', 'passed']) : 0;
                $progress[(int)$idCourse] = [$done, $total];
            } catch (\Throwable $e) {
                // no progress for this course
            } finally {
                while (ob_get_level() > $level) {
                    ob_end_clean();
                }
            }
        }

        return $progress;
    }
}
