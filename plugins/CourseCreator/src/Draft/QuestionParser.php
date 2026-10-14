<?php

namespace Plugin\CourseCreator\Draft;

/**
 * Checks the test questions the AI wrote. The AI is asked for JSON; anything that is not a well formed multiple-choice question
 * is dropped, so the author never reviews a broken one. Pure functions, no database.
 */
final class QuestionParser
{
    /** answer options that only make sense in one fixed order or that give the answer away */
    private const WEAK_OPTION = '/\b(all|none) of the (above|these)\b|\bboth [a-d] and [a-d]\b|\ball answers\b|\bnone of them\b/iu';

    /**
     * @return array questions: [question, options (4 strings), answer (0-3), explanation]; empty when the text has no usable question
     */
    public static function parse(string $text, int $max = 15): array
    {
        $json = self::extractJson($text);
        $data = $json === null ? null : json_decode($json, true);
        $items = is_array($data) && isset($data['questions']) && is_array($data['questions']) ? $data['questions'] : (is_array($data) && isset($data[0]) ? $data : []);
        $questions = [];
        $seen = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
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
            if (preg_match(self::WEAK_OPTION, implode(' | ', $options))) {
                continue;
            }
            $key = trim(mb_strtolower((string)preg_replace('/[^\p{L}\p{N}]+/u', ' ', $question)));
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $questions[] = ['question' => $question, 'options' => $options, 'answer' => (int)$answer, 'explanation' => self::clean($item['explanation'] ?? '')];
            if (count($questions) >= $max) {
                break;
            }
        }

        return self::balanced($questions);
    }

    /**
     * Models tend to put the right answer in the same place every time. The options of each question are rotated so the correct
     * letter is spread over A to D in turn. The order of the other options is kept.
     */
    public static function balanced(array $questions): array
    {
        foreach (array_values($questions) as $i => $q) {
            $target = $i % 4;
            $shift = ($q['answer'] - $target + 4) % 4;
            if ($shift === 0) {
                continue;
            }
            $options = array_merge(array_slice($q['options'], $shift), array_slice($q['options'], 0, $shift));
            $questions[$i]['options'] = $options;
            $questions[$i]['answer'] = $target;
        }

        return array_values($questions);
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
