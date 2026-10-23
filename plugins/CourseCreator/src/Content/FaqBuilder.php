<?php

namespace Plugin\CourseCreator\Content;

use Plugin\KnowledgeAssistant\Core\Support\SqlRepository;
use Plugin\CourseCreator\Draft\LessonHtml;

/**
 * Puts the answers of an FAQ draft into a NEW FAQ of a course: the LMS's own FAQ (a category, and the questions in it) as a learning object of
 * the course, written the way the LMS's FAQ screens write it and added with its own learning object code (OrgDirDb). An FAQ that exists is never
 * opened or changed. It is added to the course hidden, so no learner sees it until the administrator has read it and made it visible.
 */
class FaqBuilder extends SqlRepository
{
    public const QUESTION_MAX = 250;

    /**
     * @param array[] $items each: question, answer (plain text)
     *
     * @return array faq_id (the category), organization_id, items (how many)
     *
     * @throws \RuntimeException when the LMS could not make the FAQ; nothing is left behind then
     */
    public function create(int $courseId, string $title, array $items, int $userId): array
    {
        $this->load();
        if (!$items) {
            throw new \InvalidArgumentException('There is no answer to put in an FAQ.');
        }
        $faqId = 0;
        // the LMS's own object code ends the request when it cannot add an object (it prints the error and exits): that must not leave a half made FAQ
        $finished = new \stdClass();
        $finished->done = false;
        $finished->faqId = 0;
        register_shutdown_function(function () use ($finished): void {
            if (!$finished->done && $finished->faqId > 0) {
                $this->remove($finished->faqId);
            }
        });
        try {
            if (!sql_query('INSERT INTO %lms_faq_cat (title, description, author) VALUES (' . $this->text($title) . ", '', " . $userId . ')')) {
                throw new \RuntimeException('category');
            }
            $faqId = (int)sql_insert_id();
            if ($faqId <= 0) {
                throw new \RuntimeException('category id');
            }
            $finished->faqId = $faqId;
            foreach (array_values($items) as $position => $item) {
                $question = mb_substr(trim((string)$item['question']), 0, self::QUESTION_MAX);
                if (!sql_query('INSERT INTO %lms_faq (idCategory, question, title, keyword, answer, sequence) VALUES (' . $faqId . ', ' . $this->text(self::html($question)) . ', ' . $this->text(self::html($question)) . ", '', "
                    . $this->text(LessonHtml::fromText((string)$item['answer'])) . ', ' . ($position + 1) . ')')) {
                    throw new \RuntimeException('item');
                }
            }
            $organisation = new \OrgDirDb($courseId);
            \Plugin\CourseCreator\Support\CurrentCourse::during($courseId, static function () use ($organisation, $title, $faqId, $userId): void {
                $organisation->addItem(0, $title, 'faq', $faqId, '0', '0', $userId, '1.0', '_DIFFICULT_MEDIUM', '', '', '', '', date('Y-m-d H:i:s'));
            });
            $row = $this->row("SELECT MAX(idOrg) AS id FROM %lms_organization WHERE idCourse = " . $courseId . " AND objectType = 'faq' AND idResource = " . $faqId);
            $orgId = (int)($row['id'] ?? 0);
            if ($orgId <= 0) {
                throw new \RuntimeException('organization');
            }
            // hidden until the administrator has read it and made it visible
            sql_query('UPDATE %lms_organization SET visible = 0 WHERE idOrg = ' . $orgId);
            $finished->done = true;
        } catch (\Throwable $e) {
            $finished->done = true;
            $this->remove($faqId);

            throw new \RuntimeException('The LMS could not make the FAQ, and nothing was added. Please try again.', 0, $e);
        }

        return ['faq_id' => $faqId, 'organization_id' => $orgId, 'items' => count($items)];
    }

    /**
     * Adds questions with answers at the end of an FAQ that exists in the course (the one the administrator has open). Nothing else of it is touched.
     *
     * @param array[] $items each: question, answer (plain text)
     *
     * @return array faq_id, title, items (how many were added)
     */
    public function append(int $courseId, int $faqId, array $items): array
    {
        $this->load();
        if (!$items) {
            throw new \InvalidArgumentException('There is no answer to put in an FAQ.');
        }
        $faq = $this->row('SELECT c.idCategory, c.title FROM %lms_faq_cat c JOIN %lms_organization o ON o.idResource = c.idCategory AND o.objectType = \'faq\' AND o.idCourse = ' . $courseId . ' WHERE c.idCategory = ' . $faqId);
        if (!$faq) {
            throw new \InvalidArgumentException('That FAQ is not in this course.');
        }
        $last = $this->row('SELECT MAX(sequence) AS seq FROM %lms_faq WHERE idCategory = ' . $faqId);
        $sequence = (int)($last['seq'] ?? 0);
        $first = $sequence;
        try {
            foreach (array_values($items) as $item) {
                $question = mb_substr(trim((string)$item['question']), 0, self::QUESTION_MAX);
                if (!sql_query('INSERT INTO %lms_faq (idCategory, question, title, keyword, answer, sequence) VALUES (' . $faqId . ', ' . $this->text(self::html($question)) . ', ' . $this->text(self::html($question)) . ", '', "
                    . $this->text(LessonHtml::fromText((string)$item['answer'])) . ', ' . (++$sequence) . ')')) {
                    throw new \RuntimeException('item');
                }
            }
        } catch (\Throwable $e) {
            sql_query('DELETE FROM %lms_faq WHERE idCategory = ' . $faqId . ' AND sequence > ' . $first);

            throw new \RuntimeException('The LMS could not add the answers, and nothing was added. Please try again.', 0, $e);
        }

        return ['faq_id' => $faqId, 'title' => (string)$faq['title'], 'items' => count($items)];
    }

    public static function html($text): string
    {
        return htmlspecialchars(trim((string)$text), ENT_NOQUOTES, 'UTF-8');
    }

    /**
     * A text for SQL as the LMS's own screens write it (they use sanitizeData: slashes taken off, then the driver's escaping; N'...' on MSSQL).
     * A backslash needs one more level of slashes on MSSQL, where the LMS takes them off twice.
     */
    private function text(string $value): string
    {
        $isMssql = function_exists('getDatabaseDriver') && getDatabaseDriver() === 'mssql';
        $clean = sanitizeData($isMssql ? addslashes($value) : $value);

        return $isMssql ? "N'" . $clean . "'" : "'" . $clean . "'";
    }

    private function remove(int $faqId): void
    {
        if ($faqId <= 0) {
            return;
        }
        sql_query("DELETE FROM %lms_organization WHERE objectType = 'faq' AND idResource = " . $faqId);
        sql_query('DELETE FROM %lms_faq WHERE idCategory = ' . $faqId);
        sql_query('DELETE FROM %lms_faq_cat WHERE idCategory = ' . $faqId);
    }

    private function load(): void
    {
        require_once \FormaLms\lib\Forma::inc(_lms_ . '/modules/organization/orglib.php');
    }
}
