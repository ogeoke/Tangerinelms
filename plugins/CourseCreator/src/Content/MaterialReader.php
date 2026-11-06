<?php

namespace Plugin\CourseCreator\Content;

use Plugin\KnowledgeAssistant\Core\Support\SqlRepository;
use Plugin\KnowledgeAssistant\Core\Text\FileTextExtractor;
use Plugin\CourseCreator\Text\MaterialText;

/**
 * Reads the material of a course for its author: HTML pages, lesson files (docx, pdf, txt, csv) and the lesson outline of SCORM
 * packages. Unlike a learner's view it includes lessons that are still hidden or not yet published, because the author drafts
 * before publishing. Tests, polls, FAQs and glossaries are never read, so existing test questions are not fed back to the AI.
 * The caller checks the course with CourseScope first.
 */
class MaterialReader extends SqlRepository
{
    public const TYPE_HTML = 'htmlpage';
    public const TYPE_FILE = 'item';
    public const TYPE_SCORM = 'scormorg';

    private const READ_TYPES = [self::TYPE_HTML, self::TYPE_FILE, self::TYPE_SCORM];
    private const MAX_FILE_CHARS = 60000;

    /** @return array[] id, title, type, resource_id, for each readable lesson of the course in course order */
    public function lessons(int $courseId): array
    {
        $lessons = [];
        foreach ($this->rows('SELECT idOrg, title, objectType, idResource FROM %lms_organization WHERE idCourse = ' . $courseId . " AND objectType <> '' ORDER BY path ASC") as $row) {
            if (in_array((string)$row['objectType'], self::READ_TYPES, true)) {
                $lessons[] = ['id' => (int)$row['idOrg'], 'title' => trim((string)$row['title']), 'type' => (string)$row['objectType'], 'resource_id' => (int)$row['idResource']];
            }
        }

        return $lessons;
    }

    /** @return array text (may be empty), note (why it is short or empty) */
    public function read(array $lesson): array
    {
        switch ($lesson['type']) {
            case self::TYPE_HTML:
                $page = $this->row('SELECT textof FROM %lms_htmlpage WHERE idPage = ' . (int)$lesson['resource_id']);
                $text = MaterialText::fromHtml((string)($page['textof'] ?? ''));

                return ['text' => $text, 'note' => mb_strlen($text) >= 40 ? '' : 'The page has no text.'];
            case self::TYPE_FILE:
                return $this->file($lesson);
            case self::TYPE_SCORM:
                return $this->scormOutline($lesson);
        }

        return ['text' => '', 'note' => 'Not readable.'];
    }

    /**
     * The text of the chosen lessons, one block per lesson with its title, shared fairly inside $maxChars.
     *
     * @param int[] $lessonIds ids from lessons(); any other id is ignored
     *
     * @return array text, used (titles of the lessons that gave text), skipped (title => note)
     */
    public function material(int $courseId, array $lessonIds, int $maxChars): array
    {
        $lessonIds = array_map('intval', $lessonIds);
        $texts = [];
        $skipped = [];
        foreach ($this->lessons($courseId) as $lesson) {
            if (!in_array($lesson['id'], $lessonIds, true)) {
                continue;
            }
            $read = $this->read($lesson);
            if (trim($read['text']) === '') {
                $skipped[$lesson['title']] = $read['note'] !== '' ? $read['note'] : 'No text.';
            } else {
                $texts[$lesson['title']] = $read['text'];
            }
        }

        return ['text' => self::share($texts, $maxChars), 'used' => array_keys($texts), 'skipped' => $skipped];
    }

    /**
     * Joins the texts into "### title" blocks. A short text keeps all it has; the room it leaves is given to the longer ones,
     * so no lesson is dropped and none takes the whole budget.
     *
     * @param array $texts title => text
     */
    public static function share(array $texts, int $maxChars): string
    {
        if (!$texts) {
            return '';
        }
        $room = $maxChars;
        $left = count($texts);
        $lengths = array_map('mb_strlen', $texts);
        asort($lengths);
        $allowed = [];
        foreach ($lengths as $title => $length) {
            $fair = (int)floor($room / $left);
            $allowed[$title] = min($length, $fair);
            $room -= $allowed[$title];
            --$left;
        }
        $out = '';
        foreach ($texts as $title => $text) {
            $out .= '### ' . $title . "\n" . MaterialText::clip($text, $allowed[$title]) . "\n\n";
        }

        return trim($out);
    }

    private function file(array $lesson): array
    {
        $row = $this->row('SELECT description, path FROM %lms_materials_lesson WHERE idLesson = ' . (int)$lesson['resource_id']);
        if ($row === null) {
            return ['text' => '', 'note' => 'The file is missing.'];
        }
        $description = MaterialText::fromHtml((string)$row['description']);
        $folder = rtrim(_files_, '/\\') . '/' . _folder_lms_ . '/' . trim((string)\Tangerine365\lib\Get::sett('pathlesson', 'item/'), '/\\');
        $extractor = new FileTextExtractor($folder);
        $name = basename((string)$row['path']);
        $attachment = ['original_filename' => $name, 'stored_filename' => $name];
        if (!$extractor->supports($attachment)) {
            return ['text' => $description, 'note' => 'Only the description is used: ' . strtolower((string)pathinfo($name, PATHINFO_EXTENSION)) . ' files are not read.'];
        }
        try {
            $text = MaterialText::clip(MaterialText::normalize($extractor->extract($attachment)), self::MAX_FILE_CHARS);
        } catch (\Throwable $e) {
            return ['text' => $description, 'note' => 'The file could not be read.'];
        }

        return ['text' => trim($description . "\n\n" . $text), 'note' => ''];
    }

    private function scormOutline(array $lesson): array
    {
        $titles = [];
        foreach ($this->rows('SELECT i.title FROM %lms_scorm_items i WHERE i.idscorm_organization = ' . (int)$lesson['resource_id'] . ' ORDER BY i.idscorm_item ASC') as $row) {
            if (trim((string)$row['title']) !== '') {
                $titles[] = trim((string)$row['title']);
            }
        }

        return $titles
            ? ['text' => "Lesson outline:\n- " . implode("\n- ", $titles), 'note' => 'Only the lesson titles of the package are used.']
            : ['text' => '', 'note' => 'The package has no readable outline.'];
    }
}
