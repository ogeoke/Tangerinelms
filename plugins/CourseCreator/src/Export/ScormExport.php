<?php

namespace Plugin\CourseCreator\Export;

use Plugin\CourseCreator\Draft\CourseDraft;
use Plugin\CourseCreator\Blocks\BlockRenderer;
use Plugin\CourseCreator\Blocks\Words;
use Plugin\CourseCreator\Draft\Editor;
use Plugin\CourseCreator\Draft\LessonHtml;
use Plugin\CourseCreator\Draft\OutlineParser;

/**
 * A course draft can be exported as a SCORM package, made by the converter that is part of this plugin (src/Scorm). The export button is shown when the
 * converter is switched on (setting coursecreator_scorm_enabled).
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
            return \Plugin\CourseCreator\Scorm\Api::takesPictures();
        };
        $this->availability = $availability ?: static function (): bool {
            return \Plugin\CourseCreator\Scorm\Api::available();
        };
        $this->store = $store ?: static function (array $course, string $version, int $userId): array {
            return \Plugin\CourseCreator\Scorm\Api::storeCourse($course, $version, $userId);
        };
    }

    public function available(): bool
    {
        return (bool)($this->availability)();
    }

    /**
     * @param array         $content      a course draft (title, description, objectives, modules with lessons)
     * @param callable|null $pictureBytes fn(string $key): ?string, the bytes of a picture of the draft; with it the pictures of the lessons go into the package
     * @param array|null    $media        for lessons made of blocks: 'image' fn(key): ?bytes, 'video' fn(key, ext): ?path of the file, 'file' fn(key): ?bytes;
     *                                    without it a lesson made of blocks has no pictures, videos or files in the package
     *
     * @return array token, url (the converter's result page), lessons, skipped, bytes
     *
     * @throws \RuntimeException         when the converter is not there or cannot write the package
     * @throws \InvalidArgumentException when no lesson has text yet
     */
    public function export(array $content, int $userId, string $version, ?callable $pictureBytes = null, ?array $media = null): array
    {
        if (!$this->available()) {
            throw new \RuntimeException('The SCORM Converter plugin is not installed or not switched on.');
        }

        return ($this->store)(self::course($content, ($this->takesPictures)() ? $pictureBytes : null, ($this->takesPictures)() ? $media : null), $version === '2004' ? '2004' : '1.2', $userId);
    }

    /**
     * The course draft as the converter wants it: an introduction (the description and the objectives), and the modules with
     * their lessons as HTML. A lesson with no text yet has empty HTML and is left out by the converter, which reports it.
     */
    public static function course(array $content, ?callable $pictureBytes = null, ?array $media = null): array
    {
        $modules = [];
        $cleanup = [];
        foreach ($content['modules'] ?? [] as $module) {
            $lessons = [];
            foreach ($module['lessons'] ?? [] as $lesson) {
                if (is_array($lesson['blocks'] ?? null)) {
                    $lessons[] = self::blocksLesson($lesson, $media ?? [], $cleanup);
                    continue;
                }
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
            'lock' => !array_key_exists('lock', $content) || !empty($content['lock']),
            'cleanup' => $cleanup,
        ];
    }

    /**
     * A lesson made of blocks, as the page the blocks make (it needs no script), with its pictures, videos and PDF files as files of the package. A
     * picture, video or file that cannot be had, and a file that is not a PDF (a package holds no other documents), is left out of the lesson.
     *
     * @param string[] $cleanup the temporary files written (filled in), to be taken away when the package is made
     */
    private static function blocksLesson(array $lesson, array $media, array &$cleanup): array
    {
        $files = [];
        $videos = array_column(Editor::videos($lesson), 'ext', 'key');
        $documents = array_column(\Plugin\CourseCreator\Draft\CourseDraft::files($lesson), 'ext', 'key');
        $temp = static function (string $bytes) use (&$cleanup): ?string {
            $local = tempnam(sys_get_temp_dir(), 'ccpkg');
            if ($local === false || file_put_contents($local, $bytes) !== strlen($bytes)) {
                return null;
            }
            $cleanup[] = $local;

            return $local;
        };
        $url = static function (string $kind, string $key) use (&$files, $media, $videos, $documents, $temp): ?string {
            if ($kind === 'image' && isset($media['image'])) {
                $bytes = ($media['image'])($key);
                $local = $bytes === null ? null : $temp($bytes);
                $name = 'media/' . $key . '.jpg';
            } elseif ($kind === 'video' && isset($media['video']) && isset($videos[$key])) {
                $local = ($media['video'])($key, $videos[$key]);
                $name = 'media/' . $key . '.' . $videos[$key];
            } elseif ($kind === 'file' && isset($media['file']) && ($documents[$key] ?? '') === 'pdf') {
                $bytes = ($media['file'])($key);
                $local = $bytes === null ? null : $temp($bytes);
                $name = 'media/' . $key . '.pdf';
            } else {
                return null;
            }
            if ($local === null || !is_file($local)) {
                return null;
            }
            $files[$name] = $local;

            return $name;
        };
        $html = BlockRenderer::render(Editor::lessonBlocks($lesson), $url, Words::translated());

        return ['title' => (string)$lesson['title'], 'trusted_html' => $html, 'files' => $files];
    }
}
