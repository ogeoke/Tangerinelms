<?php

namespace Plugin\CourseCreator\Scorm\Import;

use Plugin\CourseCreator\Scorm\Input\Names;

/**
 * Adds a package the converter made to a course as a SCORM learning object, so the author does not have to download it and
 * upload it again. In order: the course must be one the administrator may work on; the site must keep files on its own
 * disk; the package is checked again against the LMS's rules; the course must have room; the package is unpacked into the
 * LMS's SCORM folder, written into the SCORM tables, and put into the course at the top level.
 *
 * If any step fails, everything done before it is undone (rows, files, used space), and the message says what went wrong.
 */
class ScormImporter
{
    private $scope;
    private $files;
    private $db;
    private $quotaFactory;

    /** @param callable|null $quotaFactory fn(int $courseId): CourseQuota, for tests */
    public function __construct(?CourseScope $scope = null, ?PackageFiles $files = null, ?ScormDbWriter $db = null, ?callable $quotaFactory = null)
    {
        $this->scope = $scope ?: new CourseScope();
        $this->files = $files ?: new PackageFiles();
        $this->db = $db ?: new ScormDbWriter();
        $this->quotaFactory = $quotaFactory ?: static function (int $courseId): CourseQuota {
            return new CourseQuota($courseId);
        };
    }

    /**
     * @param string $title the name of the learning object in the course
     *
     * @return array course (id, name), package_id, item_id, bytes
     *
     * @throws \RuntimeException with a message fit to show the administrator
     */
    public function import(string $zipPath, int $courseId, int $userId, string $title): array
    {
        $course = $this->scope->course($courseId);
        if ($course === null) {
            throw new \RuntimeException('That course was not found.');
        }
        if (!$this->db->localStorage()) {
            throw new \RuntimeException('This site keeps course files outside the server, which the converter cannot write to. Download the package and upload it to the course as a SCORM object.');
        }
        $bytes = $this->files->inspect($zipPath);
        $quota = ($this->quotaFactory)($courseId);
        if (!$quota->fits($bytes)) {
            throw new \RuntimeException('The course does not have enough free space for this package.');
        }

        $stored = $userId . '_' . random_int(0, 100) . '_' . time() . '_' . substr(pathinfo(Names::file($title, 'zip'), PATHINFO_FILENAME), 0, 100) . '.zip_content';
        $directory = rtrim((string)_files_, '/\\') . $this->db->packageFolder() . $stored;

        $quota->add($bytes);
        $packageId = 0;
        try {
            $this->files->extract($zipPath, $directory);
            $packageId = $this->db->importPackage($directory, $stored, $userId);
            $itemId = $this->withCourse($courseId, function () use ($courseId, $packageId, $title, $userId): int {
                return $this->db->addToCourse($courseId, $packageId, Names::clean($title, 'SCORM package'), $userId);
            });
            if ($itemId <= 0) {
                throw new \RuntimeException('The package could not be added to the course.');
            }
        } catch (\Throwable $e) {
            if ($packageId > 0) {
                $this->db->rollback($packageId, $directory);
            } else {
                $this->files->remove($directory);
            }
            $quota->release($bytes);

            throw $e instanceof \RuntimeException ? $e : new \RuntimeException('The package could not be added to the course.');
        }

        return ['course' => $course, 'package_id' => $packageId, 'item_id' => $itemId, 'bytes' => $bytes];
    }

    /**
     * The LMS's own code that puts a learning object into a course (OrgDirDb::addItem) reads the language of "the current course" (the course the person is inside).
     * An administrator who adds a package from the converter page, or from the lesson editor, is inside no course, and it stopped with an error. The course is made the
     * current one while the object is added, and the previous state is put back.
     */
    private function withCourse(int $courseId, callable $work): int
    {
        $had = array_key_exists('course_descriptor', $GLOBALS);
        $previous = $GLOBALS['course_descriptor'] ?? null;
        if (method_exists('\FormaLms\lib\Forma', 'setCourse')) {
            \FormaLms\lib\Forma::setCourse($courseId);
        }
        try {
            return (int)$work();
        } finally {
            if ($had) {
                $GLOBALS['course_descriptor'] = $previous;
            } else {
                unset($GLOBALS['course_descriptor']);
            }
        }
    }
}
