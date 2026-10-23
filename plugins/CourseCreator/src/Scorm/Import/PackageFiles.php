<?php

namespace Plugin\CourseCreator\Scorm\Import;

use Plugin\CourseCreator\Scorm\Package\PackageRules;

/**
 * The files side of adding a package to a course: look inside the zip, then unpack it into the folder the LMS keeps SCORM
 * packages in. The zip is the converter's own, but it is checked again here, with the LMS's rules, before a single file is
 * written: a name that is not accepted stops everything.
 */
class PackageFiles
{
    /** the most a package may weigh once unpacked */
    public const MAX_UNPACKED_BYTES = 2147483648;

    /**
     * @return int the size of the package once unpacked
     *
     * @throws \RuntimeException when the zip cannot be read or holds anything the LMS would refuse
     */
    public function inspect(string $zipPath): int
    {
        $zip = new \ZipArchive();
        if (!is_file($zipPath) || $zip->open($zipPath) !== true || $zip->numFiles < 1) {
            throw new \RuntimeException('The package could not be read.');
        }
        $total = 0;
        $hasManifest = false;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $name = (string)$stat['name'];
            if (substr($name, -1) === '/') {
                continue;
            }
            if (PackageRules::problem($name) !== null) {
                $zip->close();

                throw new \RuntimeException('The package holds a file the LMS does not accept.');
            }
            $hasManifest = $hasManifest || $name === 'imsmanifest.xml';
            $total += (int)$stat['size'];
        }
        $zip->close();
        if (!$hasManifest) {
            throw new \RuntimeException('The package has no imsmanifest.xml.');
        }
        if ($total > self::MAX_UNPACKED_BYTES) {
            throw new \RuntimeException('The package is too large.');
        }

        return $total;
    }

    /**
     * Unpacks into a new folder. The folder must not exist yet, so a package never lands among the files of another.
     *
     * @throws \RuntimeException when the folder exists, or the files cannot be written; nothing is left behind then
     */
    public function extract(string $zipPath, string $directory): void
    {
        if (file_exists($directory)) {
            throw new \RuntimeException('The folder for the package already exists.');
        }
        if (!@mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new \RuntimeException('The folder for the package could not be made.');
        }
        $zip = new \ZipArchive();
        if ($zip->open($zipPath) !== true || !$zip->extractTo($directory)) {
            $this->remove($directory);

            throw new \RuntimeException('The package could not be unpacked.');
        }
        $zip->close();
        // the same second look the LMS takes at what landed on disk
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->isLink() || ($file->isFile() && PackageRules::problem(ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($directory))), '/')) !== null)) {
                $this->remove($directory);

                throw new \RuntimeException('The package holds a file the LMS does not accept.');
            }
        }
    }

    public function remove(string $directory): void
    {
        if (function_exists('recursiveRmdir')) {
            recursiveRmdir($directory);

            return;
        }
        \Plugin\CourseCreator\Scorm\Storage\PackageStore::removeTree($directory);
    }
}
