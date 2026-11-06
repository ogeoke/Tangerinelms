<?php

namespace Plugin\CourseCreator\Content;

use Plugin\KnowledgeAssistant\Core\Support\SqlRepository;

/**
 * Puts the questions of a draft into a NEW test of a course. It writes nothing but what the LMS's own test creation writes, in the same way:
 * the test row as the "new test" form saves it (title and description only), every question through the LMS's own question class
 * (single-answer questions, exactly as its question import makes them), and the test as a learning object of the course through OrgDirDb.
 *
 * What it does NOT do, on purpose: it makes a new test only with create(); append() adds questions at the end of a test the administrator has open (nothing else of it is changed). It sets none of the test's options (time, points,
 * how questions are shown, feedback, pages, who may see the result): those stay as the LMS creates them and the administrator sets them.
 * The test is added to the course like any test the LMS makes: it is hidden from learners only by Content Approval, while that plugin is on and the test has not been approved.
 */
class TestBuilder extends SqlRepository
{
    /** the kind of question made here: the LMS's own single answer question */
    public const QUESTION_TYPE = 'choice';

    /**
     * @param array[] $questions each: question, options (4 texts), answer (index 0-3), explanation
     *
     * @return array test_id, organization_id (the object in the course), questions (how many)
     *
     * @throws \RuntimeException when the LMS could not make the test; nothing is left behind then
     */
    public function create(int $courseId, string $title, array $questions, int $userId, array $options = []): array
    {
        $this->load();
        if (!in_array('test', (array)\Learning_Test::getTestTypes(), true)) {
            throw new \RuntimeException('This LMS has no test type that can be made here.');
        }
        if (!$questions) {
            throw new \InvalidArgumentException('There is no question to put in a test.');
        }
        $bank = new \QuestBankMan();
        $question = $bank->instanceQuestType(0, self::QUESTION_TYPE);
        if (!is_object($question)) {
            throw new \RuntimeException('This LMS has no single answer question type.');
        }

        $testId = 0;
        // the LMS's own object code ends the request when it cannot add an object (it prints the error and exits): that must not leave a half made test
        $finished = new \stdClass();
        $finished->done = false;
        $finished->testId = 0;
        register_shutdown_function(function () use ($finished): void {
            if (!$finished->done && $finished->testId > 0) {
                $this->remove($finished->testId);
            }
        });
        try {
            if (!sql_query('INSERT INTO %lms_test (author, title, description, obj_type) VALUES (' . $userId . ', ' . $this->q($title) . ", '', 'test')")) {
                throw new \RuntimeException('test');
            }
            $testId = (int)sql_insert_id();
            if ($testId <= 0) {
                throw new \RuntimeException('test id');
            }
            $finished->testId = $testId;
            $ids = [];
            foreach ($questions as $one) {
                $ids[] = $this->import($question, $one, $testId);
            }
            // one page, in the order of the draft (the LMS's import gives every question the same place and then renumbers)
            foreach ($ids as $position => $id) {
                sql_query('UPDATE %lms_testquest SET sequence = ' . ($position + 1) . ', page = 1 WHERE idQuest = ' . $id . ' AND idTest = ' . $testId);
            }
            $organisation = new \OrgDirDb($courseId);
            \Plugin\CourseCreator\Support\CurrentCourse::during($courseId, static function () use ($organisation, $title, $testId, $userId): void {
                $organisation->addItem(0, $title, 'test', $testId, '0', '0', $userId, '1.0', '_DIFFICULT_MEDIUM', '', '', '', '', date('Y-m-d H:i:s'));
            });
            $row = $this->row("SELECT MAX(idOrg) AS id FROM %lms_organization WHERE idCourse = " . $courseId . " AND objectType = 'test' AND idResource = " . $testId);
            $orgId = (int)($row['id'] ?? 0);
            if ($orgId <= 0) {
                throw new \RuntimeException('organization');
            }
            $this->applyOptions($testId, $questions, $options);
            $finished->done = true;
        } catch (\Throwable $e) {
            $finished->done = true;
            $this->remove($testId);
            if ($e instanceof \InvalidArgumentException) {
                throw $e;
            }

            throw new \RuntimeException('The LMS could not make the test, and nothing was added. Please try again.', 0, $e);
        }
        try {
            \Events::trigger('lms.test.create', ['object_test' => \Learning_Test::load($testId)]);
        } catch (\Throwable $e) {
            // what listens to a new test must not undo it
        }

        return ['test_id' => $testId, 'organization_id' => $orgId, 'questions' => count($ids)];
    }

    /** true when the course has a learning object of this type (test, faq) with this resource id */
    public function objectInCourse(int $courseId, string $type, int $resourceId): bool
    {
        return $this->row('SELECT idOrg FROM %lms_organization WHERE idCourse = ' . $courseId . ' AND objectType = ' . $this->q($type) . ' AND idResource = ' . $resourceId) !== null;
    }

    /**
     * Adds questions at the end of a test that exists in the course (the one the administrator has open). Nothing else of the test is touched:
     * its options, its visibility and its other questions stay as they are. If a question cannot be added, the ones added so far are taken away again.
     *
     * @param array[] $questions each: question, options (4 texts), answer (index 0-3), explanation
     *
     * @return array test_id, title, questions (how many were added)
     */
    public function append(int $courseId, int $testId, array $questions): array
    {
        $this->load();
        if (!$questions) {
            throw new \InvalidArgumentException('There is no question to put in a test.');
        }
        $test = $this->row('SELECT t.idTest, t.title FROM %lms_test t JOIN %lms_organization o ON o.idResource = t.idTest AND o.objectType = \'test\' AND o.idCourse = ' . $courseId . ' WHERE t.idTest = ' . $testId);
        if (!$test) {
            throw new \InvalidArgumentException('That test is not in this course.');
        }
        $bank = new \QuestBankMan();
        $question = $bank->instanceQuestType(0, self::QUESTION_TYPE);
        if (!is_object($question)) {
            throw new \RuntimeException('This LMS has no single answer question type.');
        }
        $last = $this->row('SELECT MAX(sequence) AS seq, MAX(page) AS pg FROM %lms_testquest WHERE idTest = ' . $testId);
        $sequence = (int)($last['seq'] ?? 0);
        $page = max(1, (int)($last['pg'] ?? 1));
        $added = [];
        try {
            foreach ($questions as $one) {
                $added[] = $this->import($question, $one, $testId);
            }
            foreach ($added as $id) {
                sql_query('UPDATE %lms_testquest SET sequence = ' . (++$sequence) . ', page = ' . $page . ' WHERE idQuest = ' . $id . ' AND idTest = ' . $testId);
            }
        } catch (\Throwable $e) {
            if ($added) {
                sql_query('DELETE FROM %lms_testquestanswer_associate WHERE idQuest IN (' . implode(',', $added) . ')');
                sql_query('DELETE FROM %lms_testquestanswer WHERE idQuest IN (' . implode(',', $added) . ')');
                sql_query('DELETE FROM %lms_testquest WHERE idTest = ' . $testId . ' AND idQuest IN (' . implode(',', $added) . ')');
            }

            throw new \RuntimeException('The LMS could not add the questions, and nothing was added. Please try again.', 0, $e);
        }

        return ['test_id' => $testId, 'title' => (string)$test['title'], 'questions' => count($added)];
    }

    /**
     * Puts one question in a test with the LMS's own question import (the single answer question's). A question with several right answers is made the same way and then
     * given the LMS's type for it: the LMS's import for that type reads the wrong list, so it cannot be used, and both types keep their answers in the same table.
     */
    private function import(\Question $question, array $one, int $testId): int
    {
        $id = (int)$question->importFromRaw(self::raw($one), $testId);
        if ($id <= 0) {
            throw new \RuntimeException('question');
        }
        $type = (string)($one['type'] ?? '');
        if ($type === \Plugin\CourseCreator\Test\Questions::MULTIPLE) {
            sql_query("UPDATE %lms_testquest SET type_quest = 'choice_multiple' WHERE idQuest = " . $id . ' AND idTest = ' . $testId);
        } elseif ($type === \Plugin\CourseCreator\Test\Questions::BLANK) {
            // its answers are kept as a single answer question keeps them: the LMS's fill the blank question reads the same table
            sql_query("UPDATE %lms_testquest SET type_quest = 'inline_choice' WHERE idQuest = " . $id . ' AND idTest = ' . $testId);
        } elseif ($type === \Plugin\CourseCreator\Test\Questions::MATCH) {
            sql_query("UPDATE %lms_testquest SET type_quest = 'associate' WHERE idQuest = " . $id . ' AND idTest = ' . $testId);
            $this->pairs($id, $one);
        }

        return $id;
    }

    /**
     * The pairs of a match question the way the LMS's own screen keeps them: the right items in their own table, each left item an answer whose is_correct is the number
     * of the right item it goes with, worth one point. The LMS's import for this kind cannot be used (it reads the wrong list), so the rows are written here.
     */
    private function pairs(int $questionId, array $one): void
    {
        $text = static function ($html): string {
            return sql_encodeStringForDB(self::asEditorStores((string)$html));
        };
        $comment = trim((string)($one['explanation'] ?? '')) !== '' ? $text($one['explanation']) : "''";
        $rows = [];
        foreach (array_values($one['matches']) as $match) {
            if (!sql_query('INSERT INTO %lms_testquestanswer_associate (idQuest, answer) VALUES (' . $questionId . ', ' . $text($match) . ')')) {
                throw new \RuntimeException('pairs');
            }
            $rows[] = (int)$this->row('SELECT LAST_INSERT_ID() AS id')['id'];
        }
        foreach (array_values($one['options']) as $index => $left) {
            if (!sql_query('INSERT INTO %lms_testquestanswer (idQuest, is_correct, answer, comment, score_correct, score_incorrect) VALUES (' . $questionId . ', ' . $rows[$index] . ', ' . $text($left) . ', ' . ($index === 0 ? $comment : "''") . ', 1, 0)')) {
                throw new \RuntimeException('pairs');
            }
        }
    }

    /**
     * The options the author set, written the way the LMS's own option screens write them (columns of the test row). What was not set stays as the LMS made it.
     * The points of the test are the sum of the points of its questions (one for each right answer), and the pass mark is a share of them.
     *
     * @param array $options Questions::options()
     */
    private function applyOptions(int $testId, array $questions, array $options): void
    {
        $max = 0;
        foreach ($questions as $one) {
            $max += isset($one['type']) ? \Plugin\CourseCreator\Test\Questions::maxScore($one) : 1;
        }
        $set = ['score_max = ' . (int)$max];
        if (isset($options['pass_percent'])) {
            $set[] = 'point_type = 0';
            $set[] = 'point_required = ' . round($max * (int)$options['pass_percent'] / 100, 2);
        }
        if (isset($options['time_minutes'])) {
            $set[] = 'time_dependent = 1';
            $set[] = 'time_assigned = ' . ((int)$options['time_minutes'] * 60);
        }
        if (isset($options['max_attempts'])) {
            $set[] = 'max_attempt = ' . (int)$options['max_attempts'];
        }
        if (!empty($options['shuffle_questions'])) {
            $set[] = 'order_type = 1';
        }
        if (!empty($options['shuffle_answers'])) {
            $set[] = 'shuffle_answer = 1';
        }
        if (!sql_query('UPDATE %lms_test SET ' . implode(', ', $set) . ' WHERE idTest = ' . $testId)) {
            throw new \RuntimeException('options');
        }
    }

    /**
     * The question as the LMS's own question import holds it: the text is stored the way the editor stores it (markup characters as entities),
     * the right answer scores 1 and the others 0 (the same as a question imported from a GIFT file with one correct answer), and the
     * explanation is the comment of the right answer.
     */
    public static function raw(array $question): \QuestionRaw
    {
        if (isset($question['type'])) {
            return self::rawTyped($question);
        }
        $raw = new \QuestionRaw();
        $raw->qtype = self::QUESTION_TYPE;
        $raw->quest_text = self::slashed(self::html($question['question']));
        $raw->answers = [];
        foreach ($question['options'] as $index => $option) {
            $right = (int)$question['answer'] === (int)$index;
            $answer = new \AnswerRaw();
            $answer->is_correct = $right ? 1 : 0;
            $answer->score_correct = $right ? 1 : 0;
            $answer->score_penalty = 0;
            $answer->text = self::slashed(self::html($option));
            $answer->comment = $right && trim((string)$question['explanation']) !== '' ? self::slashed(self::html($question['explanation'])) : '';
            $raw->answers[] = $answer;
        }

        return $raw;
    }

    /**
     * A question of the test builder (Questions) as the LMS's question import holds it. Its texts are already the formatted text the LMS's own editor makes (bold,
     * italic, links), so they are stored as they are. Each right answer scores one point, a wrong one nothing; the explanation is the comment of the first right answer.
     * True or false is a single answer question with two answers, in the LMS's words for them, as the LMS's own import makes it.
     */
    public static function rawTyped(array $question): \QuestionRaw
    {
        $raw = new \QuestionRaw();
        $raw->qtype = $question['type'] === \Plugin\CourseCreator\Test\Questions::MULTIPLE ? 'choice_multiple' : ($question['type'] === \Plugin\CourseCreator\Test\Questions::BLANK ? 'inline_choice' : 'choice');
        $raw->quest_text = self::slashed(self::asEditorStores((string)$question['question']));
        $raw->answers = [];
        $options = $question['type'] === \Plugin\CourseCreator\Test\Questions::TRUEFALSE
            ? [self::word('_TRUE', 'True'), self::word('_FALSE', 'False')]
            : ($question['type'] === \Plugin\CourseCreator\Test\Questions::MATCH ? [] : array_values($question['options']));
        $first = true;
        foreach ($options as $index => $option) {
            $right = in_array($index, $question['correct'], true);
            $answer = new \AnswerRaw();
            $answer->is_correct = $right ? 1 : 0;
            $answer->score_correct = $right ? 1 : 0;
            $answer->score_penalty = 0;
            $answer->text = self::slashed(self::asEditorStores((string)$option));
            $answer->comment = '';
            if ($right && $first && trim((string)$question['explanation']) !== '') {
                $answer->comment = self::slashed(self::asEditorStores((string)$question['explanation']));
            }
            $first = $first && !$right;
            $raw->answers[] = $answer;
        }

        return $raw;
    }

    /**
     * The text as the LMS's own editor (TinyMCE) stores it: a quotation mark or an apostrophe in a text is the character itself, not an entity (the LMS's lists of
     * questions show an entity as it is written). A link keeps its quotes: its address cannot hold one.
     */
    public static function asEditorStores(string $html): string
    {
        return str_replace(['&quot;', '&#039;', '&#39;'], ['"', "'", "'"], $html);
    }

    /** a word of the LMS's test screens, in the language of the site (English words when the LMS has no language yet, as in the unit tests) */
    private static function word(string $key, string $fallback): string
    {
        if (!class_exists('\Lang', false)) {
            return $fallback;
        }
        $text = (string)\Lang::t($key, 'test');

        return $text !== '' && $text !== $key ? htmlspecialchars($text, ENT_NOQUOTES, 'UTF-8') : $fallback;
    }

    /**
     * A text as the LMS's question import expects it: with slashes, which the import takes off. On MSSQL the LMS takes slashes off a second time
     * when it writes the text (sanitizeData), so a backslash in the text needs one more level there or it would be lost.
     */
    public static function slashed(string $text): string
    {
        $text = addslashes($text);

        return function_exists('getDatabaseDriver') && getDatabaseDriver() === 'mssql' ? addslashes($text) : $text;
    }

    public static function html($text): string
    {
        return htmlspecialchars(trim((string)$text), ENT_NOQUOTES, 'UTF-8');
    }

    /** takes away a test that was started and not finished: its answers, its questions and the test itself (only the rows of this test) */
    private function remove(int $testId): void
    {
        if ($testId <= 0) {
            return;
        }
        $ids = [];
        foreach ($this->rows('SELECT idQuest FROM %lms_testquest WHERE idTest = ' . $testId) as $row) {
            $ids[] = (int)$row['idQuest'];
        }
        if ($ids) {
            sql_query('DELETE FROM %lms_testquestanswer_associate WHERE idQuest IN (' . implode(',', $ids) . ')');
            sql_query('DELETE FROM %lms_testquestanswer WHERE idQuest IN (' . implode(',', $ids) . ')');
        }
        sql_query('DELETE FROM %lms_testquest WHERE idTest = ' . $testId);
        sql_query("DELETE FROM %lms_organization WHERE objectType = 'test' AND idResource = " . $testId);
        sql_query('DELETE FROM %lms_test WHERE idTest = ' . $testId);
    }

    private function load(): void
    {
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.quest_bank.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/question/class.question.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/organization/orglib.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/class.module/learning.test.php');
    }
}
