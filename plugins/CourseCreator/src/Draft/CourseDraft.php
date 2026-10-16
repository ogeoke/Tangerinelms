<?php

namespace Plugin\CourseCreator\Draft;

/**
 * A whole course as the AI drafts it and the author edits it: a title, a description, learning objectives, and modules that hold
 * lessons (each with a short summary and the lesson text). Pure functions, no database.
 *
 *   title, description, objectives[], modules[ title, lessons[ title, summary, body ] ]
 *   plus what the author asked for (brief, audience, level) and the source material, kept only until the course is created.
 */
final class CourseDraft
{
    public const MAX_MODULES = 10;
    public const MAX_LESSONS = 8;
    public const MAX_TITLE = 120;
    public const MAX_BODY = 12000;
    public const MIN_BODY = 80;
    public const PLACEHOLDER = 'This lesson has not been written yet.';

    /** @return array|null the outline the AI wrote (no lesson text yet), or null when it is not a usable course */
    public static function fromAi(string $text): ?array
    {
        $json = self::extractJson($text);
        $data = $json === null ? null : json_decode($json, true);
        if (!is_array($data)) {
            return null;
        }
        $title = self::title($data['title'] ?? '');
        $description = self::paragraphs($data['description'] ?? '', OutlineParser::MAX_DESCRIPTION);
        $objectives = self::lines(is_array($data['objectives'] ?? null) ? $data['objectives'] : [], 8);
        $modules = [];
        foreach (is_array($data['modules'] ?? null) ? $data['modules'] : [] as $module) {
            if (!is_array($module)) {
                continue;
            }
            $lessons = [];
            foreach (is_array($module['lessons'] ?? null) ? $module['lessons'] : [] as $lesson) {
                $lessonTitle = self::title(is_array($lesson) ? ($lesson['title'] ?? '') : $lesson);
                if ($lessonTitle === '') {
                    continue;
                }
                $lessons[] = ['title' => $lessonTitle, 'summary' => self::oneLine(is_array($lesson) ? ($lesson['summary'] ?? '') : '', 300), 'body' => ''];
                if (count($lessons) >= self::MAX_LESSONS) {
                    break;
                }
            }
            $moduleTitle = self::title($module['title'] ?? '');
            if ($moduleTitle !== '' && $lessons) {
                $modules[] = ['title' => $moduleTitle, 'lessons' => $lessons];
            }
            if (count($modules) >= self::MAX_MODULES) {
                break;
            }
        }
        if ($title === '' || mb_strlen($description) < 40 || count($objectives) < 3 || !$modules) {
            return null;
        }

        return ['title' => $title, 'description' => $description, 'objectives' => $objectives, 'modules' => $modules];
    }

    /**
     * What the author changed on the edit form. Only the fields the form carries are taken from $post; the rest (the brief, the
     * source material) stays as it was. Lessons and modules can be removed, and new ones added, without any script on the page.
     *
     * @param array $post     the posted form
     * @param array $previous the draft as it was
     */
    public static function fromForm(array $post, array $previous): array
    {
        $draft = $previous;
        $known = self::imageKeys($previous);
        $draft['title'] = self::title($post['title'] ?? ($previous['title'] ?? ''));
        $draft['description'] = self::paragraphs($post['description'] ?? '', OutlineParser::MAX_DESCRIPTION);
        $draft['objectives'] = self::lines(preg_split('/\R/u', (string)($post['objectives'] ?? '')) ?: [], 8);
        $modules = [];
        foreach (is_array($post['modules'] ?? null) ? array_values($post['modules']) : [] as $module) {
            if (!is_array($module) || !empty($module['remove'])) {
                continue;
            }
            $lessons = [];
            foreach (is_array($module['lessons'] ?? null) ? array_values($module['lessons']) : [] as $lesson) {
                if (!is_array($lesson) || !empty($lesson['remove'])) {
                    continue;
                }
                $body = self::body($lesson['body'] ?? '');
                $title = self::title($lesson['title'] ?? '');
                if ($title === '' && $body === '') {
                    continue;
                }
                $entry = ['title' => $title !== '' ? $title : 'Untitled lesson', 'summary' => self::oneLine($lesson['summary'] ?? '', 300), 'body' => $body];
                $image = self::image($lesson, $known);
                if ($image !== null) {
                    $entry['image'] = $image;
                    // one picture, one lesson: a key used twice in the form is used by the first only
                    $known = array_values(array_diff($known, [$image['key']]));
                }
                $lessons[] = $entry;
            }
            foreach (is_array($module['new_lessons'] ?? null) ? $module['new_lessons'] : [] as $new) {
                $title = self::title($new);
                if ($title !== '') {
                    $lessons[] = ['title' => $title, 'summary' => '', 'body' => ''];
                }
            }
            $title = self::title($module['title'] ?? '');
            if ($title === '' && !$lessons) {
                continue;
            }
            $modules[] = ['title' => $title !== '' ? $title : 'Untitled module', 'lessons' => array_slice($lessons, 0, self::MAX_LESSONS)];
        }
        $newModule = self::title($post['new_module_title'] ?? '');
        if ($newModule !== '') {
            $modules[] = ['title' => $newModule, 'lessons' => []];
        }
        $draft['modules'] = array_slice($modules, 0, self::MAX_MODULES);

        return $draft;
    }

    /**
     * The picture of a lesson as the form sends it: the key of a picture the draft already has (a key that is not the draft's is ignored, so a
     * form cannot point a lesson at any other file), what a person who cannot see it reads, and what it shows.
     *
     * @param string[] $known the keys of the pictures the draft has
     */
    public static function image(array $lesson, array $known): ?array
    {
        $key = $lesson['image_key'] ?? '';
        if (!is_string($key) || !in_array($key, $known, true)) {
            return null;
        }
        $source = ($lesson['image_source'] ?? '') === 'upload' ? 'upload' : 'ai';

        return ['key' => $key, 'alt' => \Plugin\CourseCreator\Image\ImagePrompt::subject($lesson['image_alt'] ?? ''), 'subject' => \Plugin\CourseCreator\Image\ImagePrompt::subject($lesson['image_subject'] ?? ''), 'source' => $source];
    }

    /** @return string[] the keys of the pictures lessons of the draft use */
    public static function imageKeys(array $draft): array
    {
        $keys = [];
        foreach ($draft['modules'] ?? [] as $module) {
            foreach ($module['lessons'] ?? [] as $lesson) {
                if (!empty($lesson['image']['key']) && is_string($lesson['image']['key'])) {
                    $keys[] = $lesson['image']['key'];
                }
            }
        }

        return $keys;
    }

    /** @return string[] what stops the draft from becoming a course; empty when it is ready */
    public static function problems(array $draft): array
    {
        $problems = [];
        if (self::title($draft['title'] ?? '') === '') {
            $problems[] = 'The course needs a title.';
        }
        if (empty($draft['modules'])) {
            $problems[] = 'The course needs at least one module.';
        }
        foreach ($draft['modules'] ?? [] as $i => $module) {
            if (empty($module['lessons'])) {
                $problems[] = 'Module ' . ($i + 1) . ' (' . $module['title'] . ') has no lessons. Add a lesson or remove the module.';
            }
        }
        if (self::counts($draft)['lessons'] === 0 && !empty($draft['modules'])) {
            $problems[] = 'The course needs at least one lesson.';
        }

        return $problems;
    }

    /** @return array modules, lessons, written (lessons that have text), images */
    public static function counts(array $draft): array
    {
        $lessons = 0;
        $written = 0;
        $images = count(self::imageKeys($draft));
        foreach ($draft['modules'] ?? [] as $module) {
            foreach ($module['lessons'] ?? [] as $lesson) {
                ++$lessons;
                if (mb_strlen(trim((string)$lesson['body'])) >= self::MIN_BODY) {
                    ++$written;
                }
            }
        }

        return ['modules' => count($draft['modules'] ?? []), 'lessons' => $lessons, 'written' => $written, 'images' => $images];
    }

    /**
     * The text of a lesson as the AI wrote it: tags removed, light markup kept ("## heading", "- item", "**bold**"), at most
     * MAX_BODY characters.
     */
    public static function body($value): string
    {
        if (!is_scalar($value)) {
            return '';
        }
        $text = str_replace(["\r\n", "\r", "\0"], ["\n", "\n", ''], strip_tags((string)$value));
        $text = (string)preg_replace('/[^\P{C}\n\t]/u', '', $text);
        $text = (string)preg_replace('/[ \t]+/u', ' ', $text);
        $text = trim((string)preg_replace('/\n{3,}/', "\n\n", $text));

        return mb_strlen($text) > self::MAX_BODY ? rtrim(mb_substr($text, 0, self::MAX_BODY)) : $text;
    }

    /**
     * A title or name that is safe to hand to the LMS course code, which puts some fields into its SQL without escaping them:
     * no quotes, no backslashes, no tags, one line.
     */
    public static function title($value): string
    {
        if (!is_scalar($value)) {
            return '';
        }
        $text = strip_tags((string)$value);
        $text = str_replace(["'", '"', '`'], ['’', '”', '’'], $text);
        $text = (string)preg_replace('/[\\\\\p{C}]+/u', ' ', $text);
        $text = trim((string)preg_replace('/\s+/u', ' ', $text));

        return mb_strlen($text) > self::MAX_TITLE ? rtrim(mb_substr($text, 0, self::MAX_TITLE)) : $text;
    }

    private static function oneLine($value, int $max): string
    {
        $text = self::title($value);

        return mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max)) : $text;
    }

    /** paragraphs separated by blank lines, tags removed, quotes kept as typographic characters */
    private static function paragraphs($value, int $max): string
    {
        if (!is_scalar($value)) {
            return '';
        }
        $text = self::body($value);
        $text = str_replace(["'", '"'], ['’', '”'], $text);
        $text = str_replace('\\', ' ', $text);

        return mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max), " ,;:") : $text;
    }

    /** @return string[] */
    private static function lines(array $items, int $max): array
    {
        $out = [];
        foreach ($items as $item) {
            $line = self::title($item);
            $line = (string)preg_replace('/^[-*\d.\s]+/u', '', $line);
            if ($line !== '' && !in_array($line, $out, true)) {
                $out[] = $line;
            }
            if (count($out) >= $max) {
                break;
            }
        }

        return $out;
    }

    private static function extractJson(string $text): ?string
    {
        $text = trim($text);
        if (preg_match('/```(?:json)?\s*(.*?)```/is', $text, $m)) {
            $text = trim($m[1]);
        }
        $start = strpos($text, '{');
        $end = strrpos($text, '}');

        return $start !== false && $end !== false && $end > $start ? substr($text, $start, $end - $start + 1) : null;
    }
}
