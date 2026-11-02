<?php

namespace Plugin\Gamification\Quizzes;

use Plugin\Gamification\Catalog\CatalogException;

/**
 * Server-side validation and scoring of a quiz submission (Phase 5C). The
 * browser sends only WHICH option it picked for each question; everything
 * else - correctness, points, score, percentage, pass / fail, perfect - is
 * computed here from the stored answer key. Nothing the request says about
 * a score, a result or correctness is read.
 *
 * Valid submission (single choice, the only type of the approved builder):
 * exactly one option id for EVERY question of the quiz, each option one of
 * that question's own options; no unknown, foreign, duplicate or missing
 * question, no list where one id is expected.
 *
 * Score: the points of the correctly answered questions (1 each); maximum:
 * the points of all questions. Percentage: floor(100 * score / maximum), so
 * "passed" (percentage >= pass score) never rounds a learner up to a pass.
 * Perfect: score = maximum.
 */
final class QuizScoring
{
    /**
     * @param list<array{id: int, points: int, options: list<array{id: int, is_correct: bool}>}> $questions the quiz's questions WITH the key
     * @param mixed $raw the request's answers: question id => option id
     * @return array<int, int> question id => option id, in question order
     * @throws CatalogException 422
     */
    public static function answers(array $questions, $raw): array
    {
        if (!is_array($raw)) {
            throw CatalogException::invalid(['answers' => 'Answer every question.']);
        }
        $id = static function ($v): ?int {
            if (is_int($v)) {
                return $v > 0 ? $v : null;
            }
            return is_string($v) && preg_match('/^[1-9]\d{0,9}$/', $v) ? (int)$v : null;
        };
        $given = [];
        foreach ($raw as $questionId => $optionId) {
            $q = $id($questionId);
            $o = $id($optionId);
            if ($q === null || $o === null) {
                throw CatalogException::invalid(['answers' => 'An answer is not in the expected form.']);
            }
            $given[$q] = $o;
        }
        $out = [];
        foreach ($questions as $question) {
            if (!isset($given[$question['id']])) {
                throw CatalogException::invalid(['answers' => 'Answer every question.']);
            }
            if (!in_array($given[$question['id']], array_column($question['options'], 'id'), true)) {
                throw CatalogException::invalid(['answers' => 'That option is not part of this question.']);
            }
            $out[$question['id']] = $given[$question['id']];
            unset($given[$question['id']]);
        }
        if ($given !== []) {
            throw CatalogException::invalid(['answers' => 'That question is not part of this quiz.']);
        }
        return $out;
    }

    /**
     * @param array<int, int> $answers validated by answers()
     * @return array{answers: list<array{question_id: int, option_id: int, correct: bool}>, question_count: int, correct_count: int, score: int, max_score: int, pct: int, passed: bool, perfect: bool}
     */
    public static function score(array $questions, array $answers, int $passScore): array
    {
        $rows = [];
        $score = $max = $correct = 0;
        foreach ($questions as $question) {
            $points = max(0, (int)$question['points']);
            $max += $points;
            $chosen = $answers[$question['id']];
            $right = false;
            foreach ($question['options'] as $option) {
                if ($option['id'] === $chosen) {
                    $right = $option['is_correct'] === true;
                }
            }
            if ($right) {
                $score += $points;
                $correct++;
            }
            $rows[] = ['question_id' => $question['id'], 'option_id' => $chosen, 'correct' => $right];
        }
        $pct = $max > 0 ? intdiv($score * 100, $max) : 0;
        return [
            'answers' => $rows, 'question_count' => count($questions), 'correct_count' => $correct,
            'score' => $score, 'max_score' => $max, 'pct' => $pct,
            'passed' => $max > 0 && $pct >= $passScore, 'perfect' => $max > 0 && $score === $max,
        ];
    }
}
