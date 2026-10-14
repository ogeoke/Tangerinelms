<?php

namespace Plugin\ScormConverter\Service;

use Plugin\ScormConverter\Convert\HtmlGuard;
use Plugin\ScormConverter\Input\Names;
use Plugin\ScormConverter\Package\PackageBuilder;
use Plugin\ScormConverter\Package\ScoPage;

/**
 * Makes a SCORM package from lessons that already exist as text, for example a course written elsewhere in the LMS: a title,
 * an optional introduction, and modules that hold lessons. Each lesson is one SCO (completed by reaching the end of it); a
 * module is a heading in the course outline. The HTML of every lesson goes through HtmlGuard, so only plain text tags reach the
 * package whatever the caller sent.
 */
final class LessonsPackager
{
    public const MAX_LESSONS = 300;

    private $builder;

    public function __construct(?PackageBuilder $builder = null)
    {
        $this->builder = $builder ?: new PackageBuilder();
    }

    /**
     * @param array  $course  title; intro (optional: title, html); modules: each title and lessons (each title and html)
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
        $options = ['version' => $version, 'threshold' => 100, 'minSeconds' => 0];

        $intro = is_array($course['intro'] ?? null) ? HtmlGuard::clean(self::text($course['intro']['html'] ?? '')) : '';
        if (self::hasText($intro)) {
            $introTitle = Names::clean(self::text($course['intro']['title'] ?? ''), 'About this course');
            $items[] = ['title' => $introTitle, 'page' => ScoPage::render(['mode' => ScoPage::MODE_SCROLL, 'html' => $intro, 'title' => $introTitle], $options), 'files' => []];
            $summary[] = ['title' => $introTitle, 'module' => ''];
        }
        foreach (is_array($course['modules'] ?? null) ? $course['modules'] : [] as $module) {
            $moduleTitle = Names::clean(self::text(is_array($module) ? ($module['title'] ?? '') : ''), 'Module');
            foreach (is_array($module) && is_array($module['lessons'] ?? null) ? $module['lessons'] : [] as $lesson) {
                $lessonTitle = Names::clean(self::text(is_array($lesson) ? ($lesson['title'] ?? '') : ''), 'Lesson');
                $html = HtmlGuard::clean(self::text(is_array($lesson) ? ($lesson['html'] ?? '') : ''));
                if (!self::hasText($html)) {
                    $skipped[] = $lessonTitle;
                    continue;
                }
                if (count($items) >= self::MAX_LESSONS) {
                    throw new \InvalidArgumentException('The course has more than ' . self::MAX_LESSONS . ' lessons, which is more than one package should hold.');
                }
                $items[] = ['title' => $lessonTitle, 'module' => $moduleTitle, 'page' => ScoPage::render(['mode' => ScoPage::MODE_SCROLL, 'html' => $html, 'title' => $lessonTitle], $options), 'files' => []];
                $summary[] = ['title' => $lessonTitle, 'module' => $moduleTitle];
            }
        }
        // an introduction alone is not a course
        if (!array_filter($summary, static function (array $s): bool {
            return $s['module'] !== '';
        })) {
            throw new \InvalidArgumentException('There is no lesson with text to put in a package.');
        }
        $built = $this->builder->build($items, $title, $version, $zipPath);

        return ['title' => $title, 'lessons' => $summary, 'skipped' => $skipped, 'bytes' => $built['bytes'], 'version' => $version];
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
