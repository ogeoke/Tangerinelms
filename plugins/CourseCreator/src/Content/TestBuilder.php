<?php

namespace Plugin\CourseCreator\Content;

use Plugin\KnowledgeAssistant\Core\Support\SqlRepository;

/**
 * Puts the questions of a draft into a NEW test of a course. It writes nothing but what the LMS's own test creation writes, in the same way:
 * the test row as the "new test" form saves it (title and description only), every question through the LMS's own question class
 * (single-answer questions, exactly as its question import makes them), and the test as a learning object of the course through OrgDirDb.
 *
 * What it does NOT do, on purpose: it never opens, changes or adds to a test that exists, and it sets none of the test's options (time, points,
 * how questions are shown, feedback, pages, who may see the result): those stay as the LMS creates them and the administrator sets them.
 * The test is added to the course hidden, so no learner sees it until the administrator has checked it and made it visible.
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
    public function create(int $courseId, string $title, array $questions, int $userId): array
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
                $id = $question->importFromRaw(self::raw($one), $testId);
                if (!$id) {
                    throw new \RuntimeException('question');
                }
                $ids[] = (int)$id;
            }
            // one page, in the order of the draft (the LMS's import gives every question the same place and then renumbers)
            foreach ($ids as $position => $id) {
                sql_query('UPDATE %lms_testquest SET sequence = ' . ($position + 1) . ', page = 1 WHERE idQuest = ' . $id . ' AND idTest = ' . $testId);
            }
            $organisation = new \OrgDirDb($courseId);
            $organisation->addItem(0, $title, 'test', $testId, '0', '0', $userId, '1.0', '_DIFFICULT_MEDIUM', '', '', '', '', date('Y-m-d H:i:s'));
            $row = $this->row("SELECT MAX(idOrg) AS id FROM %lms_organization WHERE idCourse = " . $courseId . " AND objectType = 'test' AND idResource = " . $testId);
            $orgId = (int)($row['id'] ?? 0);
            if ($orgId <= 0) {
                throw new \RuntimeException('organization');
            }
            // hidden until the administrator has checked it and set its options
            sql_query('UPDATE %lms_organization SET visible = 0 WHERE idOrg = ' . $orgId);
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

    /**
     * The question as the LMS's own question import holds it: the text is stored the way the editor stores it (markup characters as entities),
     * the right answer scores 1 and the others 0 (the same as a question imported from a GIFT file with one correct answer), and the
     * explanation is the comment of the right answer.
     */
    public static function raw(array $question): \QuestionRaw
    {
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
            sql_query('DELETE FROM %lms_testquestanswer WHERE idQuest IN (' . implode(',', $ids) . ')');
        }
        sql_query('DELETE FROM %lms_testquest WHERE idTest = ' . $testId);
        sql_query("DELETE FROM %lms_organization WHERE objectType = 'test' AND idResource = " . $testId);
        sql_query('DELETE FROM %lms_test WHERE idTest = ' . $testId);
    }

    private function load(): void
    {
        require_once \FormaLms\lib\Forma::inc(_lms_ . '/lib/lib.quest_bank.php');
        require_once \FormaLms\lib\Forma::inc(_lms_ . '/modules/question/class.question.php');
        require_once \FormaLms\lib\Forma::inc(_lms_ . '/modules/organization/orglib.php');
        require_once \FormaLms\lib\Forma::inc(_lms_ . '/class.module/learning.test.php');
    }
}
