<?php

namespace Plugin\CourseCreator\Export;

use Plugin\CourseCreator\Draft\CourseDraft;
use Plugin\CourseCreator\Draft\LessonHtml;
use Plugin\CourseCreator\Draft\OutlineParser;

/**
 * An optional extra: if the SCORM Converter plugin is installed and switched on, a course draft can be exported as a SCORM
 * package. This plugin does not depend on it: nothing here runs unless the converter is there, the manifest does not name it,
 * and without it the export button is simply not shown. It is the only file of this plugin that knows the converter exists, and
 * the only thing it uses is the converter's public door, Plugin\ScormConverter\Api, which takes arrays and strings.
 */
class ScormExport
{
    private $availability;
    private $store;
    private $takesPictures;

    /**
     * @param callable|null $availability fn(): bool, for tests
     * @param callable|null $store        fn(array $course, string $version, int $userId): array, for tests
     * @param callable|null $takesPictures fn(): bool, whether the converter puts a lesson's pictures in the package (version 1.2 does; an older one would show the place of a picture as text), for tests
     */
    public function __construct(?callable $availability = null, ?callable $store = null, ?callable $takesPictures = null)
    {
        $this->takesPictures = $takesPictures ?: static function (): bool {
            $api = 'Plugin\\ScormConverter\\Api';

            return class_exists($api) && method_exists($api, 'takesPictures') && $api::takesPictures() === true;
        };
        $this->availability = $availability ?: static function (): bool {
            $api = 'Plugin\\ScormConverter\\Api';
            $file = rtrim((string)_plugins_, '/\\') . '/ScormConverter/Plugin.php';
            if (!class_exists($api, false) && is_file($file)) {
                require_once $file;
            }

            return class_exists($api) && $api::available();
        };
        $this->store = $store ?: static function (array $course, string $version, int $userId): array {
            return \Plugin\ScormConverter\Api::storeCourse($course, $version, $userId);
        };
    }

    public function available(): bool
    {
        return (bool)($this->availability)();
    }

    /**
     * @param array         $content      a course draft (title, description, objectives, modules with lessons)
     * @param callable|null $pictureBytes fn(string $key): ?string, the bytes of a picture of the draft; with it the pictures of the lessons go into the package
     *
     * @return array token, url (the converter's result page), lessons, skipped, bytes
     *
     * @throws \RuntimeException         when the converter is not there or cannot write the package
     * @throws \InvalidArgumentException when no lesson has text yet
     */
    public function export(array $content, int $userId, string $version, ?callable $pictureBytes = null): array
    {
        if (!$this->available()) {
            throw new \RuntimeException('The SCORM Converter plugin is not installed or not switched on.');
        }

        return ($this->store)(self::course($content, ($this->takesPictures)() ? $pictureBytes : null), $version === '2004' ? '2004' : '1.2', $userId);
    }

    /**
     * The course draft as the converter wants it: an introduction (the description and the objectives), and the modules with
     * their lessons as HTML. A lesson with no text yet has empty HTML and is left out by the converter, which reports it.
     */
    public static function course(array $content, ?callable $pictureBytes = null): array
    {
        $modules = [];
        foreach ($content['modules'] ?? [] as $module) {
            $lessons = [];
            foreach ($module['lessons'] ?? [] as $lesson) {
                // a picture is a paragraph "[[image:N]]" in the lesson and the picture N beside it: the converter puts the picture there itself
                $places = [];
                $pictures = [];
                foreach (CourseDraft::pictures($lesson) as $picture) {
                    $bytes = $pictureBytes !== null && $picture['key'] !== '' ? $pictureBytes($picture['key']) : null;
                    if ($bytes !== null) {
                        $places[$picture['after']][] = '<p>[[image:' . count($pictures) . ']]</p>';
                        $pictures[] = ['bytes' => $bytes, 'alt' => \Plugin\CourseCreator\Image\ImagePrompt::alt($picture['alt'], (string)$picture['subject'], (string)$lesson['title'])];
                    }
                }
                $entry = ['title' => (string)$lesson['title'], 'html' => $places ? LessonHtml::withPictures((string)($lesson['body'] ?? ''), $places) : LessonHtml::fromText((string)($lesson['body'] ?? ''))];
                if ($pictures) {
                    $entry['images'] = $pictures;
                }
                $lessons[] = $entry;
            }
            $modules[] = ['title' => (string)$module['title'], 'lessons' => $lessons];
        }

        return [
            'title' => (string)$content['title'],
            'intro' => ['title' => 'About this course', 'html' => OutlineParser::descriptionHtml(['description' => (string)($content['description'] ?? ''), 'objectives' => $content['objectives'] ?? []], true)],
            'modules' => $modules,
        ];
    }
}
