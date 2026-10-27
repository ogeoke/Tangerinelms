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

    /**
     * For the administrators: every course an employee of this client chose, newest first, with the LMS enrolment status (null = not enrolled).
     *
     * @param string $filter '' (all) | 'notenrolled' | 'enrolled'
     *
     * @return array[]
     */
    public function forHr(string $filter = '', int $limit = 500): array
    {
        $where = '';
        if ($filter === 'notenrolled') {
            $where = ' AND cu.status IS NULL';
        } elseif ($filter === 'enrolled') {
            $where = ' AND cu.status IS NOT NULL';
        }

        return $this->rows(
            'SELECT p.id, p.id_user, p.id_course, p.added_at, c.name AS course_name, c.code AS course_code, cu.status AS enrolment_status,'
            . ' u.userid, u.firstname, u.lastname, cl.name AS competence_name, o.id AS vacancy_id, o.title AS vacancy_title, o.role_name AS vacancy_role'
            . ' FROM tm_plan_item p'
            . ' JOIN learning_course c ON c.idCourse = p.id_course'
            . ' JOIN core_user u ON u.idst = p.id_user'
            . ' LEFT JOIN learning_courseuser cu ON cu.idCourse = p.id_course AND cu.idUser = p.id_user'
            . " LEFT JOIN learning_competence_lang cl ON cl.id_competence = p.id_competence AND cl.lang_code = 'english'"
            . ' LEFT JOIN tm_opportunity o ON o.id = p.id_opportunity'
            . " WHERE p.status <> 'removed'" . $where . TenantScope::andWhere('p') . TenantScope::lmsAnd('learning_course', 'c')
            . ' ORDER BY p.id DESC'
            . ' ' . sql_get_limit($limit, 0)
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
