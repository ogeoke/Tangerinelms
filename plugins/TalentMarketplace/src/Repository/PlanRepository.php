<?php

namespace Plugin\TalentMarketplace\Repository;

use Plugin\TalentMarketplace\Support\SqlRepository;
use Plugin\TalentMarketplace\Support\TenantScope;

/**
 * "My development plan": courses an employee chose to take to close a gap. Only a list of choices; whether the course is started or finished
 * is always read from the LMS's own course progress, never copied here.
 */
class PlanRepository extends SqlRepository
{
    /** @return array[] the employee's plan items with the course name and the LMS enrolment status (null = not enrolled) */
    public function ofUser(int $userId): array
    {
        return $this->rows(
            'SELECT p.id, p.id_course, p.id_competence, p.id_opportunity, p.status, p.target_date, p.added_at, c.name AS course_name, c.code AS course_code, cu.status AS enrolment_status'
            . ' FROM tm_plan_item p'
            . ' JOIN learning_course c ON c.idCourse = p.id_course'
            . ' LEFT JOIN learning_courseuser cu ON cu.idCourse = p.id_course AND cu.idUser = p.id_user'
            . ' WHERE p.id_user = ' . $userId . " AND p.status <> 'removed'" . TenantScope::andWhere('p') . TenantScope::lmsAnd('learning_course', 'c')
            . ' ORDER BY p.id DESC'
        );
    }

    /** @return int[] ids of the courses already in the plan */
    public function courseIds(int $userId): array
    {
        return array_map(static function (array $r): int {
            return (int)$r['id_course'];
        }, $this->rows("SELECT id_course FROM tm_plan_item WHERE id_user = " . $userId . " AND status <> 'removed'" . TenantScope::andWhere()));
    }

    /** Adds a course once; an item the employee removed earlier is brought back. */
    public function add(int $userId, int $courseId, ?int $competenceId, ?int $opportunityId, string $targetDate = ''): void
    {
        $existing = $this->row('SELECT id, status FROM tm_plan_item WHERE id_user = ' . $userId . ' AND id_course = ' . $courseId . TenantScope::andWhere());
        if ($existing) {
            if ($existing['status'] === 'removed') {
                $this->exec("UPDATE tm_plan_item SET status = 'planned', added_at = " . $this->now() . ' WHERE id = ' . (int)$existing['id'] . TenantScope::andWhere());
            }

            return;
        }
        $this->exec(
            'INSERT INTO tm_plan_item (tenant_id, id_user, id_course, id_competence, id_opportunity, status, target_date, added_at) VALUES ('
            . TenantScope::id() . ', ' . $userId . ', ' . $courseId . ', ' . ($competenceId ? $competenceId : 'NULL') . ', ' . ($opportunityId ? $opportunityId : 'NULL') . ", 'planned', "
            . $this->qDate($targetDate) . ', ' . $this->now() . ')'
        );
    }

    public function remove(int $userId, int $itemId): bool
    {
        $this->exec("UPDATE tm_plan_item SET status = 'removed' WHERE id = " . $itemId . ' AND id_user = ' . $userId . TenantScope::andWhere());

        return $this->affected() > 0;
    }
}
