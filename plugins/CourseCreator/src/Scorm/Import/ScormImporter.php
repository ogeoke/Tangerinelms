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
        $bytes = $this->files->inspect($zipPath);
        if (!$this->db->localStorage()) {
            return $this->importRemote($zipPath, $courseId, $userId, $title, $course, $bytes);
        }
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
            $itemId = (int)\Plugin\CourseCreator\Support\CurrentCourse::during($courseId, function () use ($courseId, $packageId, $title, $userId) {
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
     * A site that keeps its files with a file service: the package goes to the service, which unpacks it, and the LMS keeps its address (as the LMS's own SCORM upload
     * does in this mode). The service decides where files live and how much space a course has, so there is no disk quota here; if the package row or the course
     * cannot be written the rows are taken away again (the LMS's own undo, which leaves the files at the service, as its own upload does).
     */
    private function importRemote(string $zipPath, int $courseId, int $userId, string $title, array $course, int $bytes): array
    {
        $name = $userId . '_' . random_int(0, 100) . '_' . time() . '_' . substr(pathinfo(Names::file($title, 'zip'), PATHINFO_FILENAME), 0, 100) . '.zip';
        $url = $this->db->uploadPackage($zipPath, $this->db->packageFolder() . $name);
        $packageId = 0;
        try {
            $packageId = $this->db->importPackage($url, $url, $userId);
            $itemId = (int)\Plugin\CourseCreator\Support\CurrentCourse::during($courseId, function () use ($courseId, $packageId, $title, $userId) {
                return $this->db->addToCourse($courseId, $packageId, Names::clean($title, 'SCORM package'), $userId);
            });
            if ($itemId <= 0) {
                throw new \RuntimeException('The package could not be added to the course.');
            }
        } catch (\Throwable $e) {
            if ($packageId > 0) {
                $this->db->rollback($packageId, null);
            }

            throw $e instanceof \RuntimeException ? $e : new \RuntimeException('The package could not be added to the course.');
        }

        return ['course' => $course, 'package_id' => $packageId, 'item_id' => $itemId, 'bytes' => $bytes];
    }
}
