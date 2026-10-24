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
     * The test builder's questions: single answer, several right answers, and true or false. Each question the AI wrote is checked by Questions::normalize (the same
     * rebuilding as for what the author's browser sends); a question of a kind that was not asked for, a weak answer ("all of the above") and a repeated question are left out.
     *
     * @param string[] $types the kinds that may be used (Questions::TYPES)
     *
     * @return array[] the questions as Questions makes them
     */
    public static function parseTyped(string $text, int $max, array $types): array
    {
        $types = array_values(array_intersect($types, \Plugin\CourseCreator\Test\Questions::TYPES)) ?: [\Plugin\CourseCreator\Test\Questions::SINGLE];
        $json = self::extractJson($text);
        $data = $json === null ? null : json_decode($json, true);
        $items = is_array($data) && isset($data['questions']) && is_array($data['questions']) ? $data['questions'] : (is_array($data) && isset($data[0]) ? $data : []);
        $letter = static function ($v) {
            if (is_string($v) && preg_match('/^[A-Fa-f]$/', trim($v))) {
                return ord(strtoupper(trim($v))) - 65;
            }

            return is_numeric($v) ? (int)$v : null;
        };
        $out = [];
        $seen = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $type = is_string($item['type'] ?? null) ? strtolower(trim($item['type'])) : \Plugin\CourseCreator\Test\Questions::SINGLE;
            $type = ['multiple_choice' => 'single', 'single_answer' => 'single', 'multiple_answers' => 'multiple', 'true_false' => 'truefalse', 'true/false' => 'truefalse', 'matching' => 'match', 'match_pairs' => 'match', 'fill_blank' => 'blank', 'fill_in_the_blank' => 'blank', 'fill_the_blank' => 'blank'][$type] ?? $type;
            if (!in_array($type, $types, true)) {
                continue;
            }
            $correct = [];
            $matches = [];
            $options = [];
            if ($type === \Plugin\CourseCreator\Test\Questions::MATCH) {
                // pairs: each has a left and a right side, kept in the same order
                foreach (is_array($item['pairs'] ?? null) ? $item['pairs'] : [] as $pair) {
                    if (is_array($pair) && is_string($pair['left'] ?? null) && is_string($pair['right'] ?? null)) {
                        $options[] = htmlspecialchars(self::clean($pair['left']), ENT_NOQUOTES, 'UTF-8');
                        $matches[] = htmlspecialchars(self::clean($pair['right']), ENT_NOQUOTES, 'UTF-8');
                    }
                }
            } elseif ($type === \Plugin\CourseCreator\Test\Questions::TRUEFALSE) {
                $answer = $item['answer'] ?? ($item['correct'] ?? null);
                $true = $answer === true || (is_string($answer) && in_array(strtolower(trim($answer)), ['true', 't', 'yes'], true));
                $false = $answer === false || (is_string($answer) && in_array(strtolower(trim($answer)), ['false', 'f', 'no'], true));
                if (!$true && !$false) {
                    continue;
                }
                $correct = [$true ? 0 : 1];
            } else {
                foreach ((array)($item['answers'] ?? ($item['correct'] ?? ($item['answer'] ?? []))) as $one) {
                    $n = $letter($one);
                    if ($n !== null) {
                        $correct[] = $n;
                    }
                }
            }
            if ($type !== \Plugin\CourseCreator\Test\Questions::MATCH) {
                foreach (is_array($item['options'] ?? null) ? $item['options'] : [] as $option) {
                    $options[] = is_array($option) ? '' : htmlspecialchars(self::clean($option), ENT_NOQUOTES, 'UTF-8');
                }
            }
            $made = \Plugin\CourseCreator\Test\Questions::normalize([[
                'type' => $type,
                'question' => htmlspecialchars(self::clean($item['question'] ?? ''), ENT_NOQUOTES, 'UTF-8'),
                'options' => $options,
                'matches' => $matches,
                'correct' => $correct,
                'explanation' => htmlspecialchars(self::clean($item['explanation'] ?? ''), ENT_NOQUOTES, 'UTF-8'),
            ]], 1);
            if (!$made) {
                continue;
            }
            $one = $made[0];
            if ($one['type'] !== \Plugin\CourseCreator\Test\Questions::MATCH && $one['options'] && preg_match(self::WEAK_OPTION, strip_tags(implode(' | ', $one['options'])))) {
                continue;
            }
            $key = trim(mb_strtolower((string)preg_replace('/[^\p{L}\p{N}]+/u', ' ', strip_tags($one['question']))));
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $one;
            if (count($out) >= $max) {
                break;
            }
        }

        // the right answer of a single answer question should not always be in the same place
        $single = 0;
        foreach ($out as $i => $q) {
            if ($q['type'] !== \Plugin\CourseCreator\Test\Questions::SINGLE) {
                continue;
            }
            $target = $single++ % count($q['options']);
            $shift = ($q['correct'][0] - $target + count($q['options'])) % count($q['options']);
            if ($shift !== 0) {
                $out[$i]['options'] = array_merge(array_slice($q['options'], $shift), array_slice($q['options'], 0, $shift));
                $out[$i]['correct'] = [$target];
            }
        }

        return $out;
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
        $listAt = strpos($text, '[');
        // a reply that is a list of questions starts with [ before its first {
        if ($listAt !== false && ($start === false || $listAt < $start) && ($close = strrpos($text, ']')) !== false && $close > $listAt) {
            return substr($text, $listAt, $close - $listAt + 1);
        }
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
