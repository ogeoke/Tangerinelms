<?php

namespace Plugin\TalentMarketplace\Repository;

use Plugin\TalentMarketplace\Support\SqlRepository;
use Plugin\TalentMarketplace\Support\TenantScope;

/** Reads the existing courses and their link to competences (learning_competence_course). READ ONLY: no course is created or changed. */
class CourseRepository extends SqlRepository
{
    /** course status 2 and 3 in the LMS: available, and in progress for everyone */
    private const OPEN = '2,3';

    /**
     * Courses that teach the given competences, in this tenant, with the employee's enrolment status (null = not enrolled).
     *
     * @return array [id_competence => [['id_course', 'name', 'code', 'retraining', 'enrolment_status'], ...]]
     */
    public function forCompetences(array $competenceIds, int $userId, int $perCompetence = 3): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $competenceIds), static function ($i) {
            return $i > 0;
        })));
        if (!$ids) {
            return [];
        }
        $rows = $this->rows(
            'SELECT cc.id_competence, c.idCourse AS id_course, c.name, c.code, cc.retraining, cu.status AS enrolment_status'
            . ' FROM learning_competence_course cc'
            . ' JOIN learning_course c ON c.idCourse = cc.id_course'
            . ' LEFT JOIN learning_courseuser cu ON cu.idCourse = c.idCourse AND cu.idUser = ' . $userId
            . ' WHERE cc.id_competence IN (' . implode(',', $ids) . ') AND c.status IN (' . self::OPEN . ')' . TenantScope::lmsAnd('learning_course', 'c')
            . ' ORDER BY cc.id_competence, cc.score DESC, c.name'
        );
        $out = [];
        foreach ($rows as $row) {
            $id = (int)$row['id_competence'];
            if (isset($out[$id]) && count($out[$id]) >= $perCompetence) {
                continue;
            }
            $out[$id][] = [
                'id_course' => (int)$row['id_course'],
                'name' => (string)$row['name'],
                'code' => (string)$row['code'],
                'retraining' => (int)$row['retraining'] === 1,
                'enrolment_status' => $row['enrolment_status'] === null ? null : (int)$row['enrolment_status'],
            ];
        }

        return $out;
    }

    /** the course, when it exists in this tenant and is open */
    public function find(int $courseId): ?array
    {
        $row = $this->row('SELECT c.idCourse AS id_course, c.name, c.code FROM learning_course c WHERE c.idCourse = ' . (int)$courseId . ' AND c.status IN (' . self::OPEN . ')' . TenantScope::lmsAnd('learning_course', 'c'));

        return $row ? ['id_course' => (int)$row['id_course'], 'name' => (string)$row['name'], 'code' => (string)$row['code']] : null;
    }
}
