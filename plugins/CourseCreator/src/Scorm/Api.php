<?php

namespace Plugin\CourseCreator\Scorm;

use Plugin\CourseCreator\Scorm\Service\LessonsPackager;
use Plugin\CourseCreator\Scorm\Storage\PackageStore;
use Plugin\CourseCreator\Scorm\Support\Settings;
use Plugin\CourseCreator\Scorm\Support\Tenant;

/**
 * The door the Course Creator uses to turn a course written as text into a finished SCORM package, kept for the administrator exactly like one made from
 * uploaded files: they download it, or add it to a course, from the result page. It needs nothing from the caller but arrays and strings.
 */
final class Api
{
    /** Whether the converter is switched on (setting coursecreator_scorm_enabled). */
    public static function available(): bool
    {
        return Settings::enabled();
    }

    /** Whether lessons handed over here may bring pictures (version 1.2): a caller that cannot be sure leaves them out, because a place for a picture would show as text in an older converter. */
    public static function takesPictures(): bool
    {
        return true;
    }

    /**
     * @param array  $course  title; intro (optional: title, html); modules: each title and lessons (each title and html)
     * @param string $version "1.2" or "2004"
     * @param int    $userId  the administrator the package is kept for; only they can open it
     *
     * @return array token, url (the result page to send the administrator to), lessons, skipped, bytes
     *
     * @throws \InvalidArgumentException when nothing can be put in a package
     * @throws \RuntimeException         when the package cannot be written
     */
    public static function storeCourse(array $course, string $version, int $userId): array
    {
        $store = new PackageStore();
        $store->purge(Settings::int('retention_hours', 24, 1, 720));
        $token = PackageStore::newToken();
        $made = (new LessonsPackager())->build($course, $version, $store->zipPath($token));
        $items = [];
        foreach ($made['lessons'] as $lesson) {
            $items[] = ['title' => $lesson['title'], 'type' => $lesson['module'] !== '' ? 'Lesson in "' . $lesson['module'] . '"' : 'Introduction', 'detail' => ''];
        }
        $notes = $made['skipped'] ? ['Left out because they have no text yet: ' . implode(', ', $made['skipped']) . '.'] : [];
        try {
            $store->save($token, $userId, Tenant::currentId(), ['title' => $made['title'], 'bytes' => $made['bytes'], 'version' => $made['version'], 'items' => $items, 'notes' => $notes]);
        } catch (\Throwable $e) {
            $store->discard($token);

            throw $e;
        }

        return ['token' => $token, 'url' => 'index.php?r=alms/scormconverter/result&token=' . $token, 'lessons' => count($items), 'skipped' => $made['skipped'], 'bytes' => $made['bytes']];
    }
}
