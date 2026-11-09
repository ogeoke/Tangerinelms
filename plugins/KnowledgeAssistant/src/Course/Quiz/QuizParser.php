<?php

namespace Plugin\KnowledgeAssistant\Course\Quiz;

/**
 * Checks the quiz the AI wrote. The AI is asked for JSON; anything that is not a well formed quiz is refused, so the
 * learner never sees a broken question. Pure functions, no database.
 */
final class QuizParser
{
    /**
     * @return array questions: [question, options (4 strings), answer (0-3), explanation]; empty when the text is not a usable quiz
     */
    public static function parse(string $text, int $max = 10): array
    {
        $json = self::extractJson($text);
        $data = $json === null ? null : json_decode($json, true);
        $items = is_array($data) && isset($data['questions']) && is_array($data['questions']) ? $data['questions'] : (is_array($data) && isset($data[0]) ? $data : []);
        $quiz = [];
        foreach ($items as $item) {
            $question = self::clean($item['question'] ?? '');
            $options = [];
            foreach (is_array($item['options'] ?? null) ? $item['options'] : [] as $option) {
                $options[] = self::clean(is_array($option) ? '' : $option);
            }
            $answer = $item['answer'] ?? null;
            if (is_string($answer) && preg_match('/^[A-Da-d]$/', trim($answer))) {
                $answer = ord(strtoupper(trim($answer))) - 65;
            }
            if ($question === '' || count($options) !== 4 || in_array('', $options, true) || count(array_unique(array_map('mb_strtolower', $options))) !== 4
                || !is_numeric($answer) || (int)$answer < 0 || (int)$answer > 3) {
                continue;
            }
            $quiz[] = ['question' => $question, 'options' => $options, 'answer' => (int)$answer, 'explanation' => self::clean($item['explanation'] ?? '')];
            if (count($quiz) >= $max) {
                break;
            }
        }

        return $quiz;
    }

    private static function extractJson(string $text): ?string
    {
        $text = trim($text);
        if (preg_match('/```(?:json)?\s*(.*?)```/is', $text, $m)) {
            $text = trim($m[1]);
        }
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        if ($start !== false && $end !== false && $end > $start) {
            return substr($text, $start, $end - $start + 1);
        }
        $start = strpos($text, '[');
        $end = strrpos($text, ']');

        return $start !== false && $end !== false && $end > $start ? substr($text, $start, $end - $start + 1) : null;
    }

    private static function clean($value): string
    {
        return is_scalar($value) ? trim(strip_tags((string)$value)) : '';
    }
}
