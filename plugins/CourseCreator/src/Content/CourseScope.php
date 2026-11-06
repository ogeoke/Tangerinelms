<?php

namespace Plugin\CourseCreator\Content;

/**
 * Which courses the signed-in administrator may work on: the same list the course administration shows them (all courses for
 * the god administrator; for an administrator, the courses, catalogues and course paths assigned to them; always inside their own
 * tenant). The course id comes from the request, so it is never trusted until this says yes.
 */
class CourseScope
{
    private $loader;

    /** @param callable|null $loader fn(int $courseId): ?array, for tests; the default asks the course administration model */
    public function __construct(?callable $loader = null)
    {
        $this->loader = $loader;
    }

    /** @return array|null the course (id, name, code, description) when the administrator may use it */
    public function course(int $courseId): ?array
    {
        if ($courseId <= 0) {
            return null;
        }
        if ($this->loader !== null) {
            return ($this->loader)($courseId);
        }
        $this->load();
        $result = (new \CourseAlms())->loadCourse(0, 1, 'c.name', 'ASC', ['idCourse' => $courseId]);
        $row = $result ? sql_fetch_assoc($result) : null;
        if (!$row || (int)$row['idCourse'] !== $courseId) {
            return null;
        }

        return ['id' => (int)$row['idCourse'], 'name' => (string)$row['name'], 'code' => (string)($row['code'] ?? ''), 'description' => (string)($row['description'] ?? '')];
    }

    /** @return array[] id, name, code of up to $limit courses the administrator may work on, by name */
    public function courses(int $limit = 500): array
    {
        $list = [];
        $this->load();
        $result = (new \CourseAlms())->loadCourse(0, $limit, 'c.name', 'ASC', []);
        while ($result && ($row = sql_fetch_assoc($result))) {
            $list[] = ['id' => (int)$row['idCourse'], 'name' => (string)$row['name'], 'code' => (string)($row['code'] ?? '')];
        }

        return $list;
    }

    private function load(): void
    {
        if (!class_exists('CourseAlms', false)) {
            require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/admin/models/CourseAlms.php');
        }
    }
}
