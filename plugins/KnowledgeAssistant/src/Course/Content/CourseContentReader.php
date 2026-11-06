<?php

namespace Plugin\KnowledgeAssistant\Course\Content;

use Plugin\KnowledgeAssistant\Course\Text\CourseText;
use Plugin\KnowledgeAssistant\Core\Text\FileTextExtractor;
use Plugin\KnowledgeAssistant\Core\Support\SqlRepository;

/**
 * Reads what a learner can see of a course: its visible, published, approved learning objects. HTML pages and lesson files
 * give text; a SCORM package gives its outline (the lesson titles the LMS stored) and, when its pages are plain HTML, their
 * text. Graded tests and polls are never read, so a practice quiz cannot give away a graded answer. The course id is
 * checked by CourseAccess before anything here is called.
 */
class CourseContentReader extends SqlRepository
{
    public const TYPE_HTML = 'htmlpage';
    public const TYPE_FILE = 'item';
    public const TYPE_SCORM = 'scormorg';

    /** object types never read: graded or answer-bearing */
    private const NEVER_READ = ['test', 'poll', 'faq', 'glossary'];

    private const MAX_SCORM_FILES = 40;
    private const MAX_FILE_BYTES = 300000;
    private const MAX_TEXT_CHARS = 120000;

    /**
     * The sources of a course, cheap to build: HTML text is read here, files and SCORM pages only when extract() is called.
     * 'fingerprint' changes whenever the source's content changes.
     *
     * @return array each: id, title, type, fingerprint, resource_id, text (HTML pages), outline (SCORM), files (SCORM)
     */
    public function sources(int $courseId): array
    {
        $sources = [];
        foreach ($this->objects($courseId) as $row) {
            $type = (string)$row['objectType'];
            $base = ['id' => (int)$row['idOrg'], 'title' => trim((string)$row['title']), 'type' => $type, 'resource_id' => (int)$row['idResource']];
            if ($type === self::TYPE_HTML) {
                $page = $this->row('SELECT textof FROM %lms_htmlpage WHERE idPage = ' . (int)$row['idResource']);
                $text = CourseText::fromHtml((string)($page['textof'] ?? ''));
                $sources[] = $base + ['text' => $text, 'fingerprint' => md5($text)];
            } elseif ($type === self::TYPE_FILE) {
                $lesson = $this->row('SELECT title, description, path FROM %lms_materials_lesson WHERE idLesson = ' . (int)$row['idResource']);
                if ($lesson === null) {
                    continue;
                }
                $file = $this->lessonDirectory() . '/' . basename((string)$lesson['path']);
                $stat = is_file($file) ? filemtime($file) . ':' . filesize($file) : 'missing';
                $sources[] = $base + ['file' => basename((string)$lesson['path']), 'description' => CourseText::fromHtml((string)$lesson['description']), 'fingerprint' => md5($lesson['path'] . '|' . $stat . '|' . $lesson['description'])];
            } elseif ($type === self::TYPE_SCORM) {
                $scorm = $this->scorm((int)$row['idResource']);
                $sources[] = $base + $scorm + ['fingerprint' => md5(json_encode($scorm['outline']) . '|' . $scorm['stat'])];
            } elseif (!in_array($type, self::NEVER_READ, true) && $type !== '') {
                $sources[] = $base + ['fingerprint' => md5($type . '|' . $row['title'])];
            }
        }

        return $sources;
    }

    /**
     * @return array text (may be empty), readable (the text is the lesson itself, not only its title), note
     */
    public function extract(array $source): array
    {
        $type = $source['type'];
        if ($type === self::TYPE_HTML) {
            $text = (string)$source['text'];

            return ['text' => $text, 'readable' => mb_strlen($text) >= 40, 'note' => mb_strlen($text) >= 40 ? '' : 'The page has no text.'];
        }
        if ($type === self::TYPE_FILE) {
            return $this->extractFile($source);
        }
        if ($type === self::TYPE_SCORM) {
            return $this->extractScorm($source);
        }

        return ['text' => '', 'readable' => false, 'note' => 'Only the title can be seen (' . $type . ').'];
    }

    private function objects(int $courseId): array
    {
        $approval = class_exists('PluginManager', false) && \PluginManager::is_plugin_active('Contentapproval') && sql_column_exists('learning_organization', 'isApproved');
        $now = time();
        $rows = [];
        foreach ($this->rows('SELECT idOrg, idParent, title, objectType, idResource, visible, publish_from, publish_to, access' . ($approval ? ', isApproved' : '')
            . ' FROM %lms_organization WHERE idCourse = ' . $courseId . " AND objectType <> '' ORDER BY path ASC") as $row) {
            if ((int)$row['visible'] !== 1) {
                continue;
            }
            if (!empty($row['publish_from']) && strtotime((string)$row['publish_from']) > $now) {
                continue;
            }
            if (!empty($row['publish_to']) && strtotime((string)$row['publish_to']) < $now) {
                continue;
            }
            // access limited to some users or groups: not evaluated here, so not read
            if (trim((string)($row['access'] ?? '')) !== '') {
                continue;
            }
            if ($approval && (int)$row['isApproved'] !== 1) {
                continue;
            }
            $rows[] = $row;
        }

        return $rows;
    }

    private function lessonDirectory(): string
    {
        return rtrim(_files_, '/\\') . '/' . _folder_lms_ . '/' . trim((string)\Tangerine365\lib\Get::sett('pathlesson', 'item/'), '/\\');
    }

    private function scormDirectory(): string
    {
        return rtrim(_files_, '/\\') . '/' . _folder_lms_ . '/' . trim((string)\Tangerine365\lib\Get::sett('pathscorm', 'scorm/'), '/\\');
    }

    private function extractFile(array $source): array
    {
        $description = (string)$source['description'];
        $extractor = new FileTextExtractor($this->lessonDirectory());
        $attachment = ['original_filename' => $source['file'], 'stored_filename' => $source['file']];
        if (!$extractor->supports($attachment)) {
            return ['text' => $description, 'readable' => false, 'note' => 'Only the title and description can be seen (' . strtolower((string)pathinfo($source['file'], PATHINFO_EXTENSION)) . ' files are not read).'];
        }
        try {
            $text = mb_substr(CourseText::normalize($extractor->extract($attachment)), 0, self::MAX_TEXT_CHARS);
        } catch (\Throwable $e) {
            return ['text' => $description, 'readable' => false, 'note' => 'The file could not be read.'];
        }

        return ['text' => trim($description . "\n\n" . $text), 'readable' => mb_strlen($text) >= 40, 'note' => mb_strlen($text) >= 40 ? '' : 'The file has no readable text.'];
    }

    private function scorm(int $organizationId): array
    {
        $outline = [];
        $files = [];
        $stat = '';
        $path = null;
        foreach ($this->rows('SELECT i.title, r.href, p.path FROM %lms_scorm_items i'
            . ' JOIN %lms_scorm_organizations o ON o.idscorm_organization = i.idscorm_organization'
            . ' JOIN %lms_scorm_package p ON p.idscorm_package = o.idscorm_package'
            . ' LEFT JOIN %lms_scorm_resources r ON r.idscorm_resource = i.idscorm_resource'
            . ' WHERE i.idscorm_organization = ' . $organizationId . ' ORDER BY i.idscorm_item ASC') as $row) {
            $path = (string)$row['path'];
            if (trim((string)$row['title']) !== '') {
                $outline[] = trim((string)$row['title']);
            }
            $href = (string)preg_replace('/[?#].*$/', '', (string)$row['href']);
            if ($href !== '' && preg_match('/\.html?$/i', $href) && !in_array($href, $files, true) && count($files) < self::MAX_SCORM_FILES) {
                $files[] = $href;
                $full = $this->scormFile($path, $href);
                $stat .= $full !== null ? filemtime($full) . ':' . filesize($full) . ';' : 'x;';
            }
        }

        return ['outline' => $outline, 'files' => $files, 'package_path' => $path, 'stat' => $stat];
    }

    private function scormFile(?string $packagePath, string $href): ?string
    {
        if ($packagePath === null || $packagePath === '' || strpos($href, '..') !== false) {
            return null;
        }
        $base = realpath($this->scormDirectory() . '/' . trim($packagePath, '/\\'));
        $full = $base === false ? false : realpath($base . '/' . ltrim(rawurldecode($href), '/\\'));
        if ($base === false || $full === false || strpos($full, $base . DIRECTORY_SEPARATOR) !== 0 || !is_file($full) || filesize($full) > self::MAX_FILE_BYTES) {
            return null;
        }

        return $full;
    }

    private function extractScorm(array $source): array
    {
        $outline = $source['outline'] ?? [];
        $text = '';
        foreach ($source['files'] ?? [] as $href) {
            $full = $this->scormFile($source['package_path'] ?? null, (string)$href);
            if ($full === null) {
                continue;
            }
            $text .= CourseText::fromHtml((string)file_get_contents($full)) . "\n\n";
            if (mb_strlen($text) > self::MAX_TEXT_CHARS) {
                break;
            }
        }
        $text = mb_substr(CourseText::normalize($text), 0, self::MAX_TEXT_CHARS);
        $readable = mb_strlen($text) >= 200;
        $outlineText = $outline ? "Lesson outline:\n- " . implode("\n- ", $outline) : '';

        return [
            'text' => trim($outlineText . ($readable ? "\n\n" . $text : '')),
            'readable' => $readable,
            'note' => $readable ? '' : 'Only the lesson outline can be seen: the package content is not plain text (video, images or scripts).',
        ];
    }
}
