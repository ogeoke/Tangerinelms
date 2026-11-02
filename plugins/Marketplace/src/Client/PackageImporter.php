<?php

namespace Plugin\Marketplace\Client;

/**
 * Puts a SCORM package into a course. The work is done by the SCORM importer of the Course Creator plugin (it checks the room of the course, unpacks the package,
 * writes the SCORM tables and puts the lesson in the course, and undoes everything if a step fails), so that plugin must be active on the site.
 */
final class PackageImporter
{
    /** @var callable|null fn(string $zip, int $courseId, int $userId, string $title): array, for tests */
    public static $import = null;

    /** @return array course, package_id, item_id, bytes; throws RuntimeException with a message for the administrator */
    public function import(string $zip, int $courseId, int $userId, string $title): array
    {
        if (self::$import !== null) {
            return (array)(self::$import)($zip, $courseId, $userId, $title);
        }
        if (!class_exists('PluginManager') || !\PluginManager::is_plugin_active('CourseCreator')) {
            throw new \RuntimeException('The package is downloaded, but this site needs the Course Creator plugin to be active to put it into the course. Activate it and press "Try again".');
        }
        require_once _plugins_ . '/CourseCreator/Plugin.php';
        \Plugin\CourseCreator\Plugin::bootstrap();

        return (new \Plugin\CourseCreator\Scorm\Import\ScormImporter())->import($zip, $courseId, $userId, $title);
    }
}
