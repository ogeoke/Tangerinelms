<?php

namespace Plugin\KnowledgeAssistant\Course\Assessment;

use Plugin\KnowledgeAssistant\Core\Support\SqlRepository;

/**
 * What the LMS knows about the tests of a course, read only to protect them: the text of their questions (to recognise a
 * question that is one of them) and whether the learner has an attempt in progress. The question text is never shown to the
 * learner or given to the AI, and the answers of a test are never read.
 */
class AssessmentRepository extends SqlRepository
{
    private const MAX_QUESTIONS = 1500;

    /**
     * @return string[] the question texts of every test in the course
     */
    public function testQuestions(int $courseId): array
    {
        $rows = $this->rows('SELECT q.title_quest AS question FROM %lms_testquest q JOIN %lms_organization o ON o.idResource = q.idTest AND o.objectType = \'test\''
            . ' WHERE o.idCourse = ' . $courseId . ' ORDER BY q.idQuest ASC ' . sql_get_limit(self::MAX_QUESTIONS, 0, true));

        return array_map(static function (array $row): string {
            return (string)$row['question'];
        }, $rows);
    }

    /**
     * Has the learner started a test of this course and not finished it, within the last $hours hours? An attempt left open for
     * longer does not block the course help for ever.
     */
    public function attemptInProgress(int $userId, int $courseId, int $hours): bool
    {
        $cutoff = date('Y-m-d H:i:s', time() - max(1, $hours) * 3600);
        $row = $this->row('SELECT COUNT(*) AS found FROM %lms_testtrack tt JOIN %lms_organization o ON o.idOrg = tt.idReference'
            . ' WHERE tt.idUser = ' . $userId . ' AND o.idCourse = ' . $courseId . " AND tt.score_status IN ('not_complete', 'doing')"
            . " AND (tt.date_attempt_mod >= '" . $cutoff . "' OR (tt.date_attempt_mod IS NULL AND tt.date_attempt >= '" . $cutoff . "'))");

        return (int)($row['found'] ?? 0) > 0;
    }

    /**
     * @return string[] the question texts of every test in the courses the learner is enrolled in
     */
    public function testQuestionsOfLearner(int $userId): array
    {
        $rows = $this->rows('SELECT q.title_quest AS question FROM %lms_testquest q JOIN %lms_organization o ON o.idResource = q.idTest AND o.objectType = \'test\''
            . ' JOIN %lms_courseuser cu ON cu.idCourse = o.idCourse AND cu.idUser = ' . $userId
            . ' ORDER BY q.idQuest DESC ' . sql_get_limit(self::MAX_QUESTIONS * 3, 0, true));

        return array_map(static function (array $row): string {
            return (string)$row['question'];
        }, $rows);
    }

    /** Has the learner an unfinished test attempt, in any course, within the last $hours hours? */
    public function anyAttemptInProgress(int $userId, int $hours): bool
    {
        $cutoff = date('Y-m-d H:i:s', time() - max(1, $hours) * 3600);
        $row = $this->row('SELECT COUNT(*) AS found FROM %lms_testtrack tt WHERE tt.idUser = ' . $userId . " AND tt.score_status IN ('not_complete', 'doing')"
            . " AND (tt.date_attempt_mod >= '" . $cutoff . "' OR (tt.date_attempt_mod IS NULL AND tt.date_attempt >= '" . $cutoff . "'))");

        return (int)($row['found'] ?? 0) > 0;
    }
}
