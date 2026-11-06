<?php

namespace Plugin\CourseCreator\Scorm\Import;

/**
 * Which courses the signed-in administrator may add content to: the list the course administration shows them (all courses for
 * the god administrator; for an administrator, the courses, catalogues and course paths assigned to them; always inside their
 * own tenant). A course id from a request is never trusted until this says yes.
 */
class CourseScope
{
    /** @return array|null id, name, code of the course when the administrator may use it */
    public function course(int $courseId): ?array
    {
        if ($courseId <= 0) {
            return null;
        }
        $this->load();
        $result = (new \CourseAlms())->loadCourse(0, 1, 'c.name', 'ASC', ['idCourse' => $courseId]);
        $row = $result ? sql_fetch_assoc($result) : null;

        return $row && (int)$row['idCourse'] === $courseId ? ['id' => $courseId, 'name' => (string)$row['name'], 'code' => (string)($row['code'] ?? '')] : null;
    }

    /** @return array[] id, name, code of up to $limit courses, by name */
    public function courses(int $limit = 500): array
    {
        $this->load();
        $result = (new \CourseAlms())->loadCourse(0, $limit, 'c.name', 'ASC', []);
        $list = [];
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
