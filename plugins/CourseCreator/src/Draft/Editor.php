<?php

namespace Plugin\CourseCreator\Draft;

use Plugin\CourseCreator\Blocks\Blocks;

/**
 * What the lesson editor does to a course draft, as pure functions on the draft's content (no database, no files):
 *
 *   - every lesson has a stable id (lid), so the editor can say "this lesson" however the lessons were moved about;
 *   - a lesson's content is a list of blocks (see Blocks). A lesson written as plain text (by the AI, or in an older draft) is read as blocks when it is
 *     opened, with its pictures and files put back where they were; the plain text of the lesson (body) is kept up to date from the blocks, because the
 *     lesson's text is what the practice-test, search and course help read;
 *   - the pictures, videos and files a lesson has are listed on the lesson (a block can only use what is listed, and nothing else);
 *   - the course outline (title, description, objectives, modules, the order of lessons) is saved apart from the content of one lesson.
 *
 * The draft's "rev" goes up by one with every save of the editor, so a second window that was left open cannot silently undo what the first one saved.
 */
final class Editor
{
    /** how long (seconds) a picture, video or file that no block uses is kept before the next save removes it, so that an undo still finds it */
    public const ORPHAN_SECONDS = 900;

    public static function newLessonId(): string
    {
        return bin2hex(random_bytes(4));
    }

    public static function validLessonId($id): bool
    {
        return is_string($id) && preg_match('/^[a-f0-9]{8}$/', $id) === 1;
    }

    public static function rev(array $content): int
    {
        return max(0, (int)($content['rev'] ?? 0));
    }

    public static function bump(array $content): array
    {
        $content['rev'] = self::rev($content) + 1;

        return $content;
    }

    /** Gives every lesson an id it did not have; ids are unique in the draft. */
    public static function ensureIds(array $content): array
    {
        $seen = [];
        foreach ($content['modules'] ?? [] as $m => $module) {
            foreach ($module['lessons'] ?? [] as $l => $lesson) {
                $lid = $lesson['lid'] ?? null;
                while (!self::validLessonId($lid) || isset($seen[$lid])) {
                    $lid = self::newLessonId();
                }
                $seen[$lid] = true;
                $content['modules'][$m]['lessons'][$l]['lid'] = $lid;
            }
        }

        return $content;
    }

    /** @return array|null [module index, lesson index] of the lesson with this id */
    public static function find(array $content, string $lid): ?array
    {
        foreach ($content['modules'] ?? [] as $m => $module) {
            foreach ($module['lessons'] ?? [] as $l => $lesson) {
                if (($lesson['lid'] ?? '') === $lid && $lid !== '') {
                    return [$m, $l];
                }
            }
        }

        return null;
    }

    /** The videos of a lesson: key, name (what the author sees), ext, size (bytes), orphan_since (0 while a block uses it). */
    public static function videos(array $lesson): array
    {
        $out = [];
        foreach (is_array($lesson['videos'] ?? null) ? array_values($lesson['videos']) : [] as $row) {
            if (is_array($row) && is_string($row['key'] ?? null) && \Plugin\CourseCreator\Image\ImageStore::validKey($row['key'])) {
                $out[] = ['key' => $row['key'], 'name' => (string)($row['name'] ?? ''), 'ext' => ($row['ext'] ?? '') === 'webm' ? 'webm' : 'mp4', 'size' => (int)($row['size'] ?? 0), 'orphan_since' => (int)($row['orphan_since'] ?? 0)];
            }
        }

        return $out;
    }

    /** @return array key => the video as the draft has it, for every lesson */
    public static function videoRows(array $content): array
    {
        $rows = [];
        foreach ($content['modules'] ?? [] as $module) {
            foreach ($module['lessons'] ?? [] as $lesson) {
                foreach (self::videos($lesson) as $video) {
                    $rows[$video['key']] = $video;
                }
            }
        }

        return $rows;
    }

    /** The keys of the pictures, videos and files a lesson has: what its blocks may use. */
    public static function mediaKeys(array $lesson): array
    {
        $images = [];
        foreach (CourseDraft::pictures($lesson) as $picture) {
            if ($picture['key'] !== '') {
                $images[] = $picture['key'];
            }
        }

        return [
            'image' => $images,
            'video' => array_column(self::videos($lesson), 'key'),
            'file' => array_column(CourseDraft::files($lesson), 'key'),
        ];
    }

    /** All the media keys of every lesson of the draft, by kind (what the stores keep and what is swept when nothing uses it). */
    public static function allMediaKeys(array $content): array
    {
        $all = ['image' => [], 'video' => [], 'file' => []];
        foreach ($content['modules'] ?? [] as $module) {
            foreach ($module['lessons'] ?? [] as $lesson) {
                foreach (self::mediaKeys($lesson) as $kind => $keys) {
                    $all[$kind] = array_merge($all[$kind], $keys);
                }
            }
        }

        return $all;
    }

    /**
     * The blocks of a lesson, as the editor shows them. A lesson that has blocks gives them (made safe again, against its own pictures, videos and
     * files); a lesson written as text gives its text as blocks, each picture of it as a picture block where it was, and each attached file as a file
     * block at the end.
     */
    public static function lessonBlocks(array $lesson): array
    {
        $media = self::mediaKeys($lesson);
        if (is_array($lesson['blocks'] ?? null)) {
            return Blocks::normalize($lesson['blocks'], $media);
        }
        $blocks = Blocks::fromText((string)($lesson['body'] ?? ''));
        $inserts = [];
        foreach (CourseDraft::pictures($lesson) as $picture) {
            if ($picture['key'] !== '') {
                $inserts[min(max(0, $picture['after']), count($blocks))][] = ['id' => Blocks::newId(), 'type' => 'image', 'key' => $picture['key'], 'alt' => $picture['alt'], 'caption' => '', 'size' => 'full'];
            }
        }
        $out = [];
        foreach (array_merge([null], $blocks) as $i => $block) {
            if ($block !== null) {
                $out[] = $block;
            }
            foreach ($inserts[$i] ?? [] as $picture) {
                $out[] = $picture;
            }
        }
        foreach (CourseDraft::files($lesson) as $file) {
            $out[] = ['id' => Blocks::newId(), 'type' => 'file', 'key' => $file['key'], 'name' => $file['name']];
        }

        return Blocks::normalize($out, $media);
    }

    /**
     * Saves the blocks of a lesson (and its title and summary): the blocks are rebuilt against the lesson's own media; the plain text is made from them;
     * a picture, video or file that no block uses is marked, and removed by a later save once it has been unused for ORPHAN_SECONDS.
     *
     * @return array [the lesson, the media keys that were removed: ['image' => [], 'video' => [], 'file' => []]]
     */
    public static function setLesson(array $lesson, ?string $title, ?string $summary, array $blocks, int $now): array
    {
        $blocks = Blocks::normalize($blocks, self::mediaKeys($lesson));
        $used = Blocks::usedMedia($blocks);
        $removed = ['image' => [], 'video' => [], 'file' => []];
        $keepRow = static function (array $row, array $usedKeys) use ($now, &$removed, &$kind): ?array {
            if (in_array($row['key'], $usedKeys, true)) {
                unset($row['orphan_since']);

                return $row;
            }
            $since = (int)($row['orphan_since'] ?? 0);
            if ($since > 0 && $now - $since >= self::ORPHAN_SECONDS) {
                $removed[$kind][] = $row['key'];

                return null;
            }
            $row['orphan_since'] = $since > 0 ? $since : $now;

            return $row;
        };
        $images = [];
        $kind = 'image';
        foreach (CourseDraft::pictures($lesson) as $row) {
            if ($row['key'] === '') {
                continue;   // a place for an AI picture that was never made: nothing to keep
            }
            $row['orphan_since'] = (int)(self::rowOf($lesson['images'] ?? [], $row['key'])['orphan_since'] ?? 0);
            $kept = $keepRow($row, $used['image']);
            if ($kept !== null) {
                $images[] = $kept;
            }
        }
        $videos = [];
        $kind = 'video';
        foreach (self::videos($lesson) as $row) {
            $kept = $keepRow($row, $used['video']);
            if ($kept !== null) {
                $videos[] = $kept;
            }
        }
        $files = [];
        $kind = 'file';
        foreach (CourseDraft::files($lesson) as $row) {
            $row['orphan_since'] = (int)(self::rowOf($lesson['files'] ?? [], $row['key'])['orphan_since'] ?? 0);
            $kept = $keepRow($row, $used['file']);
            if ($kept !== null) {
                $files[] = $kept;
            }
        }
        $lesson['blocks'] = $blocks;
        $lesson['body'] = self::plainBody($blocks);
        if ($title !== null) {
            $lesson['title'] = CourseDraft::title($title) !== '' ? CourseDraft::title($title) : (string)($lesson['title'] ?? 'Untitled lesson');
        }
        if ($summary !== null) {
            $lesson['summary'] = mb_substr(CourseDraft::title($summary), 0, 300);
        }
        foreach (['images' => $images, 'videos' => $videos, 'files' => $files] as $field => $rows) {
            if ($rows) {
                $lesson[$field] = $rows;
            } else {
                unset($lesson[$field]);
            }
        }
        unset($lesson['image']);

        return [$lesson, $removed];
    }

    /**
     * The lesson with a text the AI wrote: the text becomes headings, text and lists at the top; what the author had put in the lesson that is not text
     * (pictures, videos, files, columns, tabs, checks and so on) is kept, after it. The lesson's plain text is the text the AI wrote.
     */
    public static function withAiText(array $lesson, string $body): array
    {
        $keep = array_values(array_filter(self::lessonBlocks($lesson), static function ($b) {
            return !in_array($b['type'], ['heading', 'text', 'list', 'quote', 'callout', 'divider'], true);
        }));
        $lesson['blocks'] = Blocks::normalize(array_merge(Blocks::fromText($body), $keep), self::mediaKeys($lesson));
        $lesson['body'] = $body;

        return $lesson;
    }

    /** the plain text kept with a lesson: what its blocks say, at most CourseDraft::MAX_BODY characters */
    public static function plainBody(array $blocks): string
    {
        return CourseDraft::body(Blocks::plainText($blocks));
    }

    /**
     * Registers a picture, video or file in a lesson, so that blocks may use it.
     *
     * @param array $row key, name, ext, size (and for a picture: alt)
     */
    public static function addMedia(array $lesson, string $kind, array $row): array
    {
        if ($kind === 'image') {
            $pictures = is_array($lesson['images'] ?? null) ? array_values($lesson['images']) : [];
            $pictures[] = ['key' => $row['key'], 'alt' => (string)($row['alt'] ?? ''), 'subject' => '', 'source' => 'upload', 'after' => 0];
            $lesson['images'] = $pictures;
        } elseif ($kind === 'video') {
            $videos = self::videos($lesson);
            $videos[] = ['key' => $row['key'], 'name' => (string)($row['name'] ?? ''), 'ext' => ($row['ext'] ?? '') === 'webm' ? 'webm' : 'mp4', 'size' => (int)($row['size'] ?? 0), 'orphan_since' => 0];
            $lesson['videos'] = $videos;
        } else {
            $files = CourseDraft::files($lesson);
            $files[] = ['key' => $row['key'], 'name' => (string)($row['name'] ?? ''), 'ext' => (string)($row['ext'] ?? ''), 'file' => (string)($row['file'] ?? ''), 'size' => (int)($row['size'] ?? 0)];
            $lesson['files'] = $files;
        }

        return $lesson;
    }

    /** What the editor needs to draw the outline: no lesson content. */
    public static function outline(array $content): array
    {
        $modules = [];
        foreach ($content['modules'] ?? [] as $module) {
            $lessons = [];
            foreach ($module['lessons'] ?? [] as $lesson) {
                $lessons[] = ['lid' => (string)($lesson['lid'] ?? ''), 'title' => (string)($lesson['title'] ?? ''), 'summary' => (string)($lesson['summary'] ?? ''), 'written' => trim((string)($lesson['body'] ?? '')) !== '' || !empty($lesson['blocks'])];
            }
            $modules[] = ['title' => (string)($module['title'] ?? ''), 'lessons' => $lessons];
        }

        return [
            'title' => (string)($content['title'] ?? ''), 'description' => (string)($content['description'] ?? ''), 'objectives' => array_values($content['objectives'] ?? []),
            'lock' => !array_key_exists('lock', $content) || !empty($content['lock']),
            'modules' => $modules,
        ];
    }

    /**
     * Saves the outline: the title, the description and the objectives, and the modules with their lessons in the order sent. A lesson with the id of a
     * lesson of the draft keeps all its content (and may move to another module); a lesson with no known id is a new, empty lesson; a lesson that is not
     * sent is removed (its media are returned so that the caller can delete the files).
     *
     * @param array $post title, description, objectives (text, one per line, or a list), modules[ title, lessons[ lid, title, summary ] ]
     *
     * @return array [the content, the media keys of the lessons that were removed by kind]
     */
    public static function restructure(array $content, array $post): array
    {
        $content = self::ensureIds($content);
        $existing = [];
        foreach ($content['modules'] ?? [] as $module) {
            foreach ($module['lessons'] ?? [] as $lesson) {
                $existing[$lesson['lid']] = $lesson;
            }
        }
        $kept = [];
        $modules = [];
        foreach (array_slice(is_array($post['modules'] ?? null) ? array_values($post['modules']) : [], 0, CourseDraft::MAX_MODULES) as $module) {
            if (!is_array($module)) {
                continue;
            }
            $lessons = [];
            foreach (array_slice(is_array($module['lessons'] ?? null) ? array_values($module['lessons']) : [], 0, CourseDraft::MAX_LESSONS) as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $lid = is_string($row['lid'] ?? null) ? $row['lid'] : '';
                $title = CourseDraft::title($row['title'] ?? '');
                if (isset($existing[$lid]) && !isset($kept[$lid])) {
                    $lesson = $existing[$lid];
                    $kept[$lid] = true;
                } else {
                    // a new lesson: the editor makes its id, so that it can go on using it (an id that is a lesson's already, or is used twice, is not taken)
                    $mine = self::validLessonId($lid) && !isset($existing[$lid]) && !isset($kept[$lid]) ? $lid : self::newLessonId();
                    $kept[$mine] = true;
                    $lesson = ['lid' => $mine, 'title' => '', 'summary' => '', 'body' => ''];
                }
                $lesson['title'] = $title !== '' ? $title : ($lesson['title'] !== '' ? $lesson['title'] : 'Untitled lesson');
                $lesson['summary'] = mb_substr(CourseDraft::title($row['summary'] ?? ''), 0, 300);
                $lessons[] = $lesson;
            }
            $title = CourseDraft::title($module['title'] ?? '');
            $modules[] = ['title' => $title !== '' ? $title : 'Untitled module', 'lessons' => $lessons];
        }
        $removed = ['image' => [], 'video' => [], 'file' => []];
        foreach ($existing as $lid => $lesson) {
            if (!isset($kept[$lid])) {
                foreach (self::mediaKeys($lesson) as $kind => $keys) {
                    $removed[$kind] = array_merge($removed[$kind], $keys);
                }
            }
        }
        if (array_key_exists('title', $post)) {
            $content['title'] = CourseDraft::title($post['title']);
        }
        if (array_key_exists('description', $post)) {
            $description = CourseDraft::body($post['description']);
            $description = str_replace(["'", '"', '\\'], ['’', '”', ' '], $description);
            $content['description'] = mb_substr($description, 0, OutlineParser::MAX_DESCRIPTION);
        }
        if (array_key_exists('lock', $post)) {
            $content['lock'] = !empty($post['lock']) && $post['lock'] !== 'false' && $post['lock'] !== '0';
        }
        if (array_key_exists('objectives', $post)) {
            $list = is_array($post['objectives']) ? $post['objectives'] : (preg_split('/\R/u', (string)$post['objectives']) ?: []);
            $objectives = [];
            foreach (array_slice($list, 0, 20) as $line) {
                $line = (string)preg_replace('/^[-*\d.\s]+/u', '', CourseDraft::title($line));
                if ($line !== '' && !in_array($line, $objectives, true)) {
                    $objectives[] = $line;
                }
                if (count($objectives) >= 8) {
                    break;
                }
            }
            $content['objectives'] = $objectives;
        }
        $content['modules'] = $modules;

        return [$content, $removed];
    }

    private static function rowOf($rows, string $key): array
    {
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (is_array($row) && ($row['key'] ?? null) === $key) {
                return $row;
            }
        }

        return [];
    }
}
