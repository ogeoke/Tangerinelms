<?php

namespace Plugin\CourseCreator\Scorm\Import;

/** The disk space of a course: a package counts against it like any other file added to the course, and is given back if the import fails. */
class CourseQuota
{
    private $courseId;
    private $course;

    public function __construct(int $courseId)
    {
        $this->courseId = $courseId;
    }

    public function fits(int $bytes): bool
    {
        $course = $this->course();

        return !\Util::exceed_quota(false, (int)$course->getQuotaLimit(), (int)$course->getUsedSpace(), $bytes);
    }

    public function add(int $bytes): void
    {
        $this->course()->addFileToUsedSpace(false, $bytes);
    }

    public function release(int $bytes): void
    {
        $this->course()->subFileToUsedSpace(false, $bytes);
    }

    private function course()
    {
        if ($this->course === null) {
            require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.course.php');
            $this->course = new \Tangerine365Course($this->courseId);
        }

        return $this->course;
    }
}
