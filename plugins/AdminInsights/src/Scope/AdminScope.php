<?php

namespace Plugin\AdminInsights\Scope;

/**
 * The scope of the signed-in administrator, from the LMS's own rules: the god administrator sees everything in the tenant; an
 * administrator sees the learners of the org chart branches and groups assigned to them, and the courses of their course
 * administration list (the same lists the subscription and course screens use). When the lists cannot be read, nothing is shown.
 */
class AdminScope implements Scope
{
    /** most courses of an administrator put into a query; more are not asked for, so the result is smaller, never larger */
    private const MAX_COURSES = 5000;

    private $godAdmin;
    private $adminId;
    private $courses;

    public function __construct()
    {
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        $this->adminId = (int)$user->getIdSt();
        // the levels are text ("/framework/level/godadmin"): compared as text, and only an exact match is the god administrator
        $this->godAdmin = (string)$user->getUserLevelId() === (string)ADMIN_GROUP_GODADMIN;
    }

    public function learners(string $column): string
    {
        $this->assertColumn($column);
        if ($this->godAdmin) {
            return '';
        }
        if ($this->adminId <= 0) {
            return ' AND 1 = 0';
        }
        require_once _base_ . '/lib/lib.preference.php';
        $condition = trim((new \AdminPreference())->getAdminUsersQuery($this->adminId, $column));

        // the LMS answers "no learners" with a bare 0, which is not a condition on MSSQL
        return ($condition === '' || $condition === '0') ? ' AND 1 = 0' : ' AND ' . $condition;
    }

    public function courses(string $column): string
    {
        $this->assertColumn($column);
        if ($this->godAdmin) {
            return '';
        }
        $ids = array_column($this->courseList(), 'id');

        return $ids ? ' AND ' . $column . ' IN (' . implode(',', array_map('intval', $ids)) . ')' : ' AND 1 = 0';
    }

    public function tenant(string $table, string $alias): string
    {
        return function_exists('getTenantQuery') ? (string)getTenantQuery($table, $alias) : '';
    }

    public function courseList(): array
    {
        if ($this->courses === null) {
            $this->courses = [];
            if ($this->adminId > 0) {
                if (!class_exists('CourseAlms', false)) {
                    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/admin/models/CourseAlms.php');
                }
                // the course administration list: already limited to the administrator's courses, catalogues and course paths, and the tenant
                $result = (new \CourseAlms())->loadCourse(0, self::MAX_COURSES, 'c.name', 'ASC', []);
                while ($result && ($row = sql_fetch_assoc($result))) {
                    $this->courses[] = ['id' => (int)$row['idCourse'], 'name' => (string)$row['name'], 'code' => (string)($row['code'] ?? '')];
                }
            }
        }

        return $this->courses;
    }

    /** the column name is put into SQL, so it is only ever a plain "alias.column" written in this plugin */
    private function assertColumn(string $column): void
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)?$/', $column)) {
            throw new \InvalidArgumentException('Not a column name.');
        }
    }
}
