<?php

namespace Plugin\CourseCreator\Scorm\Service;

use Plugin\CourseCreator\Scorm\Convert\HtmlGuard;
use Plugin\CourseCreator\Scorm\Input\Names;
use Plugin\CourseCreator\Scorm\Package\PackageBuilder;
use Plugin\CourseCreator\Scorm\Package\ScoPage;

/**
 * Makes a SCORM package from lessons that already exist as text, for example a course written elsewhere in the LMS: a title,
 * an optional introduction, and modules that hold lessons. Each lesson is one SCO (completed by reaching the end of it); a
 * module is a heading in the course outline. The HTML of every lesson goes through HtmlGuard, so only plain text tags reach the
 * package whatever the caller sent.
 */
final class LessonsPackager
{
    public const MAX_LESSONS = 300;
    /** pictures one lesson may bring, and the size of one (they are drawn again by the caller; this is a limit of the package) */
    public const MAX_PICTURES = 12;
    public const MAX_PICTURE_BYTES = 3000000;

    private $builder;

    public function __construct(?PackageBuilder $builder = null)
    {
        $this->builder = $builder ?: new PackageBuilder();
    }

    /**
     * @param array  $course  title; intro (optional: title, html); modules: each title and lessons (each title and html, and optionally images)
     *                        A lesson's pictures are a list, each with bytes (a PNG, JPEG or WebP file) and alt; in the html a paragraph that holds only
     *                        "[[image:N]]" is the place of the N-th picture (from 0). Nothing else in the html can bring a picture: the pictures are
     *                        checked here and written as files of the package.
     * @param string $version "1.2" or "2004"
     *
     * @return array title, lessons (the SCOs written: title, module), skipped (titles of lessons without text), bytes, version
     *
     * @throws \InvalidArgumentException when there is no lesson with text
     * @throws \RuntimeException         when the package cannot be written
     */
    public function build(array $course, string $version, string $zipPath): array
    {
        $title = Names::clean(self::text($course['title'] ?? ''), 'Course');
        $version = $version === '2004' ? '2004' : '1.2';
        $items = [];
        $summary = [];
        $skipped = [];
        $lock = !empty($course['lock']) && $version === '1.2';
        $options = ['version' => $version, 'threshold' => 100, 'minSeconds' => 0];
        $lessonOptions = $options + ['lock' => $lock];
        $first = true;
        $temporary = [];

        $intro = is_array($course['intro'] ?? null) ? HtmlGuard::clean(self::text($course['intro']['html'] ?? '')) : '';
        if (self::hasText($intro)) {
            $introTitle = Names::clean(self::text($course['intro']['title'] ?? ''), 'About this course');
            $items[] = ['title' => $introTitle, 'page' => ScoPage::render(['mode' => ScoPage::MODE_SCROLL, 'html' => self::inLessonLook($intro), 'title' => $introTitle, 'role' => 'cover', 'cover' => $title], $options), 'files' => []];
            $summary[] = ['title' => $introTitle, 'module' => ''];
        }
        foreach (is_array($course['modules'] ?? null) ? $course['modules'] : [] as $module) {
            $moduleTitle = Names::clean(self::text(is_array($module) ? ($module['title'] ?? '') : ''), 'Module');
            foreach (is_array($module) && is_array($module['lessons'] ?? null) ? $module['lessons'] : [] as $lesson) {
                $lessonTitle = Names::clean(self::text(is_array($lesson) ? ($lesson['title'] ?? '') : ''), 'Lesson');
                // a lesson made of blocks arrives as the page the Course Creator's own block renderer made (escaped there, with no script), with the
                // files it uses; the paths of those files are checked again by the package builder
                $trusted = is_array($lesson) && is_string($lesson['trusted_html'] ?? null) ? $lesson['trusted_html'] : null;
                if ($trusted !== null) {
                    $html = self::withoutRepeatedTitle($trusted, $lessonTitle);
                    $files = is_array($lesson['files'] ?? null) ? $lesson['files'] : [];
                    if ($html === '') {
                        $skipped[] = $lessonTitle;
                        continue;
                    }
                } else {
                    $html = HtmlGuard::clean(self::text(is_array($lesson) ? ($lesson['html'] ?? '') : ''));
                    if (!self::hasText(self::withoutPlaces($html))) {
                        $skipped[] = $lessonTitle;
                        continue;
                    }
                    [$html, $files] = self::pictures($html, is_array($lesson) && is_array($lesson['images'] ?? null) ? $lesson['images'] : [], $temporary);
                }
                if (count($items) >= self::MAX_LESSONS) {
                    throw new \InvalidArgumentException('The course has more than ' . self::MAX_LESSONS . ' lessons, which is more than one package should hold.');
                }
                $items[] = ['title' => $lessonTitle, 'module' => $moduleTitle, 'page' => ScoPage::render(['mode' => ScoPage::MODE_SCROLL, 'html' => $html, 'title' => $lessonTitle], $lessonOptions), 'files' => $files, 'lock' => $lock && !$first];
                $first = false;
                $summary[] = ['title' => $lessonTitle, 'module' => $moduleTitle];
            }
        }
        // an introduction alone is not a course
        if (!array_filter($summary, static function (array $s): bool {
            return $s['module'] !== '';
        })) {
            throw new \InvalidArgumentException('There is no lesson with text to put in a package.');
        }
        // the last page of the course: it says the course is done, lists the lessons and leaves with the Exit course button (not counted among the lessons)
        $outroTitle = 'Conclusion';
        $items[] = ['title' => $outroTitle, 'page' => ScoPage::render(['mode' => ScoPage::MODE_SCROLL, 'html' => self::inLessonLook(self::outroHtml($title, $summary)), 'title' => $outroTitle, 'role' => 'outro'], $lessonOptions), 'files' => [], 'lock' => $lock];
        try {
            $built = $this->builder->build($items, $title, $version, $zipPath);
        } finally {
            foreach (array_merge($temporary, array_filter(array_map('strval', is_array($course['cleanup'] ?? null) ? $course['cleanup'] : []))) as $file) {
                @unlink($file);
            }
        }

        return ['title' => $title, 'lessons' => $summary, 'skipped' => $skipped, 'bytes' => $built['bytes'], 'version' => $version];
    }

    /**
     * A page that is not a lesson (the cover, the exit page) in the look of the lessons: their stylesheet and wrapper, and the classes of their text and lists.
     * The stylesheet is the one of the Course Creator's own block renderer, which is trusted, so it is added after the text has been cleaned.
     */
    private static function inLessonLook(string $html): string
    {
        $html = str_replace(['<p>', '<ul>'], ['<p class="cc-p">', '<ul class="cc-list">'], $html);

        // the converter works on its own too: without the block renderer the page simply has no lesson stylesheet
        $css = class_exists('\Plugin\CourseCreator\Blocks\BlockRenderer') ? \Plugin\CourseCreator\Blocks\BlockRenderer::css() : '';

        return ($css !== '' ? '<style>' . $css . '</style>' : '') . '<div class="cc-lesson">' . $html . '</div>';
    }

    /** the title of a lesson is in the title bar of its page: a first heading with the same words is not shown a second time (a heading with a picture stays) */
    private static function withoutRepeatedTitle(string $html, string $lessonTitle): string
    {
        $heading = '<h2 class="cc-h">' . htmlspecialchars($lessonTitle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</h2>';

        return preg_replace('~(<div class="cc-lesson">)' . preg_quote($heading, '~') . '~', '$1', $html, 1) ?? $html;
    }

    /** the exit page: well done, the lessons of the course, and how to leave (the Exit course button is the one the page gets from the player) */
    private static function outroHtml(string $courseTitle, array $summary): string
    {
        $e = static function (string $v): string {
            return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        };
        $list = '';
        foreach ($summary as $lesson) {
            if (($lesson['module'] ?? '') !== '') {
                $list .= '<li>' . $e((string)$lesson['title']) . '</li>';
            }
        }

        return '<div class="sco-outro"><p class="sco-kicker">Well done</p><p class="sco-cover-title">You have reached the end of the course</p>'
            . '<p>You have completed <strong>' . $e($courseTitle) . '</strong>.</p>'
            . ($list !== '' ? '<p>What you covered:</p><ul>' . $list . '</ul>' : '')
            . '<p>You can go back to any lesson from the menu, or leave the course now.</p></div>';
    }

    /**
     * Puts the pictures of a lesson where it has their places. A picture that is not a real PNG, JPEG or WebP file, is too big or is one too many is
     * left out, and so is a place that has no picture: the lesson is still made.
     *
     * @param string[] $temporary the temporary files written, to be taken away when the package is made (filled in)
     *
     * @return array [html, files (path inside the lesson's folder => local file)]
     */
    private static function pictures(string $html, array $images, array &$temporary): array
    {
        $files = [];
        $figures = [];
        // only a picture that has its place in the lesson goes into the package
        preg_match_all('~<p>\[\[image:(\d{1,2})\]\]</p>~', $html, $used);
        $used = array_map('intval', $used[1]);
        foreach (array_slice(array_values($images), 0, self::MAX_PICTURES) as $n => $image) {
            if (!in_array($n, $used, true)) {
                continue;
            }
            $bytes = is_array($image) && is_string($image['bytes'] ?? null) ? $image['bytes'] : '';
            $info = $bytes !== '' && strlen($bytes) <= self::MAX_PICTURE_BYTES ? @getimagesizefromstring($bytes) : false;
            $extension = is_array($info) ? ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$info['mime'] ?? ''] ?? null : null;
            $local = $extension !== null ? tempnam(sys_get_temp_dir(), 'scopic') : false;
            if ($extension === null || $local === false || file_put_contents($local, $bytes) !== strlen($bytes)) {
                continue;
            }
            $temporary[] = $local;
            $name = 'picture-' . ($n + 1) . '.' . $extension;
            $files['media/' . $name] = $local;
            $figures[$n] = '<figure><img src="media/' . $name . '" alt="' . htmlspecialchars(mb_substr(trim(self::text($image['alt'] ?? '')), 0, 200), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"></figure>';
        }
        $html = (string)preg_replace_callback('~<p>\[\[image:(\d{1,2})\]\]</p>~', static function (array $m) use ($figures): string {
            return $figures[(int)$m[1]] ?? '';
        }, $html);

        return [$html, $files];
    }

    /** the lesson's html without the places of its pictures, to tell whether it has any text */
    private static function withoutPlaces(string $html): string
    {
        return (string)preg_replace('~<p>\[\[image:\d{1,2}\]\]</p>~', '', $html);
    }

    /** a value from the caller as text: anything that is not a string or a number is nothing */
    private static function text($value): string
    {
        return is_scalar($value) ? (string)$value : '';
    }

    private static function hasText(string $html): bool
    {
        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')) !== '';
    }
}
