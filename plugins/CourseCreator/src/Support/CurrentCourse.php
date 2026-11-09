<?php

namespace Plugin\CourseCreator\Support;

/**
 * The LMS's own code that puts a learning object into a course (OrgDirDb::addItem) reads the language of "the current course" (the course a person is inside).
 * An administrator who works from the course list or from a screen of this plugin is inside none, and the LMS stopped with an error, so the folders or the test
 * were made and nothing was put in the course. The course is made the current one while the work is done, and the previous state is put back.
 */
final class CurrentCourse
{
    /**
     * @template T
     *
     * @param callable():T $work
     *
     * @return T
     */
    public static function during(int $courseId, callable $work)
    {
        $had = array_key_exists('course_descriptor', $GLOBALS);
        $previous = $GLOBALS['course_descriptor'] ?? null;
        if (method_exists('\Tangerine365\lib\Tangerine365', 'setCourse')) {
            \Tangerine365\lib\Tangerine365::setCourse($courseId);
        }
        try {
            return $work();
        } finally {
            if ($had) {
                $GLOBALS['course_descriptor'] = $previous;
            } else {
                unset($GLOBALS['course_descriptor']);
            }
        }
    }
}
