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
    /**
     * @param int $replaceItem 0 = the package becomes a new item at the end of the course; the id of a SCORM item of the course (idOrg) = the package takes the place of the one that item has now
     */
    public function import(string $zipPath, int $courseId, int $userId, string $title, int $replaceItem = 0): array
    {
        $course = $this->scope->course($courseId);
        if ($course === null) {
            throw new \RuntimeException('That course was not found.');
        }
        $old = null;
        if ($replaceItem > 0) {
            $old = $this->db->itemPackage($courseId, $replaceItem);
            if ($old === null) {
                throw new \RuntimeException('That item was not found in this course.');
            }
        }
        $bytes = $this->files->inspect($zipPath);
        if (!$this->db->localStorage()) {
            return $this->importRemote($zipPath, $courseId, $userId, $title, $course, $bytes, $replaceItem, $old);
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
            $itemId = $this->putInCourse($courseId, $packageId, $title, $userId, $replaceItem);
            if ($itemId <= 0) {
                throw new \RuntimeException($replaceItem > 0 ? 'The item could not be updated.' : 'The package could not be added to the course.');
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
        if ($old !== null) {
            $this->removeOld($replaceItem, $old, rtrim((string)_files_, '/\\') . $this->db->packageFolder() . $old['path']);
        }

        return ['course' => $course, 'package_id' => $packageId, 'item_id' => $itemId, 'bytes' => $bytes, 'replaced' => $old !== null];
    }

    /**
     * A site that keeps its files with a file service: the package goes to the service, which unpacks it, and the LMS keeps its address (as the LMS's own SCORM upload
     * does in this mode). The service decides where files live and how much space a course has, so there is no disk quota here; if the package row or the course
     * cannot be written the rows are taken away again (the LMS's own undo, which leaves the files at the service, as its own upload does).
     */
    private function importRemote(string $zipPath, int $courseId, int $userId, string $title, array $course, int $bytes, int $replaceItem = 0, ?array $old = null): array
    {
        $name = $userId . '_' . random_int(0, 100) . '_' . time() . '_' . substr(pathinfo(Names::file($title, 'zip'), PATHINFO_FILENAME), 0, 100) . '.zip';
        $url = $this->db->uploadPackage($zipPath, $this->db->packageFolder() . $name);
        $packageId = 0;
        try {
            $packageId = $this->db->importPackage($url, $url, $userId);
            $itemId = $this->putInCourse($courseId, $packageId, $title, $userId, $replaceItem);
            if ($itemId <= 0) {
                throw new \RuntimeException($replaceItem > 0 ? 'The item could not be updated.' : 'The package could not be added to the course.');
            }
        } catch (\Throwable $e) {
            if ($packageId > 0) {
                $this->db->rollback($packageId, null);
            }

            throw $e instanceof \RuntimeException ? $e : new \RuntimeException('The package could not be added to the course.');
        }

        if ($old !== null) {
            // the files of the old package stay at the file service, as the LMS's own re-upload leaves them
            $this->removeOld($replaceItem, $old, null);
        }

        return ['course' => $course, 'package_id' => $packageId, 'item_id' => $itemId, 'bytes' => $bytes, 'replaced' => $old !== null];
    }

    /** the item the package becomes: a new one at the end of the course, or the one that is being updated (its id is the same afterwards) */
    private function putInCourse(int $courseId, int $packageId, string $title, int $userId, int $replaceItem): int
    {
        return (int)\Plugin\CourseCreator\Support\CurrentCourse::during($courseId, function () use ($courseId, $packageId, $title, $userId, $replaceItem) {
            $title = Names::clean($title, 'SCORM package');

            return $replaceItem > 0
                ? ($this->db->repointItem($courseId, $replaceItem, $packageId, $title) ? $replaceItem : 0)
                : $this->db->addToCourse($courseId, $packageId, $title, $userId);
        });
    }

    /** the package an update replaced is taken away with the LMS's own undo, and what learners did in it with it; if that fails the update still stands */
    private function removeOld(int $idOrg, array $old, ?string $directory): void
    {
        try {
            $this->db->clearTracking($idOrg);
            $this->db->rollback((int)$old['package'], $directory);
        } catch (\Throwable $e) {
            // an old package that could not be taken away is only left unused
        }
    }
}
