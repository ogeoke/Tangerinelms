<?php

namespace Plugin\CourseCreator\Test;

use Plugin\CourseCreator\Blocks\InlineHtml;

/**
 * The questions of a test the author is building, and the options of the test. Whatever the author's browser or the AI sends is rebuilt from
 * scratch here: only known kinds of question are kept, every text is cut to its size and cleaned to the little formatting a question may hold
 * (bold, italic, underline, links, line breaks: what the editor's TinyMCE field makes), and a question that cannot work (no right answer, one answer
 * only, an empty text) is left out. Pure functions, no database.
 *
 * A question: type, question (formatted text), options (the answers, formatted text; none for true or false), correct (the numbers of the right
 * answers, from 0), explanation (formatted text, optional). The kinds are the ones the LMS's own question import makes: a single answer question
 * (the LMS's "choice"), a question with several right answers (its "choice_multiple") and true or false (the LMS makes it as a single answer
 * question with two answers, its words for true and false). Two more: match pairs (the LMS's "associate"; options are the left items and matches the right items,
 * the same number from 0, so item n goes with match n) and fill the blank (the LMS's "inline_choice"; the question holds [answer] once, where the learner picks a word
 * from the options, like a single answer question).
 */
final class Questions
{
    public const SINGLE = 'single';
    public const MULTIPLE = 'multiple';
    public const TRUEFALSE = 'truefalse';
    public const MATCH = 'match';
    public const BLANK = 'blank';
    public const TYPES = [self::SINGLE, self::MULTIPLE, self::TRUEFALSE, self::MATCH, self::BLANK];
    /** where the learner picks the word in a fill the blank question (the LMS's own marker) */
    public const BLANK_MARK = '[answer]';

    public const MAX_QUESTIONS = 40;
    public const MIN_OPTIONS = 2;
    public const MAX_OPTIONS = 6;
    private const MAX_QUESTION = 1200;
    private const MAX_OPTION = 300;
    private const MAX_EXPLANATION = 600;

    /**
     * @param mixed $list the questions as sent (a list of arrays)
     *
     * @return array[] the questions, rebuilt
     */
    public static function normalize($list, int $max = self::MAX_QUESTIONS): array
    {
        $out = [];
        foreach (is_array($list) ? $list : [] as $item) {
            if (!is_array($item)) {
                continue;
            }
            $one = self::one($item);
            if ($one !== null) {
                $out[] = $one;
            }
            if (count($out) >= max(1, $max)) {
                break;
            }
        }

        return $out;
    }

    /** a question of a draft made before there were kinds of question: one right answer in four, in plain text */
    public static function fromLegacy(array $question): array
    {
        $escape = static function ($text): string {
            return htmlspecialchars((string)$text, ENT_NOQUOTES, 'UTF-8');
        };

        return [
            'type' => self::SINGLE,
            'question' => $escape($question['question'] ?? ''),
            'options' => array_map($escape, array_values((array)($question['options'] ?? []))),
            'correct' => [(int)($question['answer'] ?? 0)],
            'explanation' => $escape($question['explanation'] ?? ''),
        ];
    }

    /**
     * The questions of a draft as the builder shows them: what the author has so far, even when a question is not complete yet (a blank answer, no right answer chosen).
     * A draft made before there were kinds of question is read as single answer questions. Use valid() or normalize() to know which ones can go in a test.
     */
    public static function ofDraft(array $content): array
    {
        $list = [];
        foreach ((array)($content['questions'] ?? []) as $question) {
            if (is_array($question)) {
                $list[] = isset($question['type']) ? $question : self::fromLegacy($question);
            }
        }

        return self::lenient($list);
    }

    /**
     * What the author has so far, cleaned like a finished question but without refusing an unfinished one: every text is cut and cleaned, answers are kept even when blank,
     * and the right answers are only the ones that point at an answer. Used to keep the author's work between saves.
     *
     * @param mixed $list
     */
    public static function lenient($list, int $max = self::MAX_QUESTIONS): array
    {
        $out = [];
        foreach (is_array($list) ? $list : [] as $item) {
            if (!is_array($item)) {
                continue;
            }
            $type = is_string($item['type'] ?? null) && in_array($item['type'], self::TYPES, true) ? $item['type'] : self::SINGLE;
            $options = [];
            if ($type !== self::TRUEFALSE) {
                foreach (array_slice(array_values(is_array($item['options'] ?? null) ? $item['options'] : []), 0, self::MAX_OPTIONS) as $option) {
                    $options[] = InlineHtml::clean($option, self::MAX_OPTION);
                }
            }
            $matches = [];
            if ($type === self::MATCH) {
                foreach (array_slice(array_values(is_array($item['matches'] ?? null) ? $item['matches'] : []), 0, count($options)) as $match) {
                    $matches[] = InlineHtml::clean($match, self::MAX_OPTION);
                }
                $matches = array_pad($matches, count($options), '');
            }
            $limit = $type === self::TRUEFALSE ? 2 : ($type === self::MATCH ? 0 : count($options));
            $correct = [];
            foreach (is_array($item['correct'] ?? null) ? $item['correct'] : [] as $n) {
                if ((is_int($n) || (is_string($n) && ctype_digit($n))) && (int)$n < $limit) {
                    $correct[(int)$n] = (int)$n;
                }
            }
            $correct = array_values($correct);
            sort($correct);
            if ($type === self::TRUEFALSE || $type === self::SINGLE || $type === self::BLANK) {
                $correct = array_slice($correct, 0, 1);
            }
            $out[] = ['type' => $type, 'question' => InlineHtml::clean($item['question'] ?? '', self::MAX_QUESTION), 'options' => $options, 'correct' => $correct, 'explanation' => InlineHtml::clean($item['explanation'] ?? '', self::MAX_EXPLANATION)] + ($type === self::MATCH ? ['matches' => $matches] : []);
            if (count($out) >= max(1, $max)) {
                break;
            }
        }

        return $out;
    }

    /** true when the question can go in a test as it is */
    public static function valid(array $question): bool
    {
        return self::one($question) !== null;
    }

    private static function one(array $item): ?array
    {
        $type = is_string($item['type'] ?? null) && in_array($item['type'], self::TYPES, true) ? $item['type'] : self::SINGLE;
        $question = InlineHtml::clean($item['question'] ?? '', self::MAX_QUESTION);
        if ($question === '') {
            return null;
        }
        $explanation = InlineHtml::clean($item['explanation'] ?? '', self::MAX_EXPLANATION);
        $correct = [];
        foreach (is_array($item['correct'] ?? null) ? $item['correct'] : [] as $n) {
            if (is_int($n) || (is_string($n) && ctype_digit($n))) {
                $correct[(int)$n] = true;
            }
        }
        if ($type === self::TRUEFALSE) {
            $right = array_key_first($correct);

            return $right === 0 || $right === 1 ? ['type' => $type, 'question' => $question, 'options' => [], 'correct' => [$right], 'explanation' => $explanation] : null;
        }

        if ($type === self::MATCH) {
            return self::pairs($item, $question, $explanation);
        }
        if ($type === self::BLANK && substr_count(InlineHtml::text($question), self::BLANK_MARK) !== 1) {
            return null;
        }

        // a blank answer is dropped, and the numbers of the right answers move with the answers that stay
        $options = [];
        $map = [];
        foreach (array_values(is_array($item['options'] ?? null) ? $item['options'] : []) as $index => $option) {
            $text = InlineHtml::clean($option, self::MAX_OPTION);
            if ($text === '') {
                continue;
            }
            $map[$index] = count($options);
            $options[] = $text;
            if (count($options) >= self::MAX_OPTIONS) {
                break;
            }
        }
        $right = [];
        foreach (array_keys($correct) as $n) {
            if (isset($map[$n])) {
                $right[$map[$n]] = $map[$n];
            }
        }
        $right = array_values($right);
        sort($right);
        if (count($options) < self::MIN_OPTIONS || count(array_unique(array_map([InlineHtml::class, 'text'], $options))) !== count($options)) {
            return null;
        }
        if (($type === self::SINGLE || $type === self::BLANK) && count($right) !== 1) {
            return null;
        }
        if ($type === self::MULTIPLE && (count($right) < 1 || count($right) >= count($options))) {
            return null;
        }

        return ['type' => $type, 'question' => $question, 'options' => $options, 'correct' => $right, 'explanation' => $explanation];
    }

    /** a match pairs question: a pair with a blank side is dropped; two to six pairs, no item twice on a side */
    private static function pairs(array $item, string $question, string $explanation): ?array
    {
        $lefts = array_values(is_array($item['options'] ?? null) ? $item['options'] : []);
        $rights = array_values(is_array($item['matches'] ?? null) ? $item['matches'] : []);
        $options = [];
        $matches = [];
        foreach ($lefts as $index => $left) {
            $a = InlineHtml::clean($left, self::MAX_OPTION);
            $b = InlineHtml::clean($rights[$index] ?? '', self::MAX_OPTION);
            if ($a === '' || $b === '') {
                continue;
            }
            $options[] = $a;
            $matches[] = $b;
            if (count($options) >= self::MAX_OPTIONS) {
                break;
            }
        }
        $unique = static function (array $list): bool {
            return count(array_unique(array_map([InlineHtml::class, 'text'], $list))) === count($list);
        };
        if (count($options) < self::MIN_OPTIONS || !$unique($options) || !$unique($matches)) {
            return null;
        }

        return ['type' => self::MATCH, 'question' => $question, 'options' => $options, 'correct' => [], 'explanation' => $explanation, 'matches' => $matches];
    }

    /** the points a question is worth: the LMS gives one point for each right answer, and one for each pair that is matched */
    public static function maxScore(array $question): int
    {
        if (($question['type'] ?? '') === self::MATCH) {
            return max(1, count($question['options']));
        }
        return max(1, count($question['correct']));
    }

    /**
     * The options of the test, rebuilt. Only what the author set is returned; an option that is left out stays as the LMS creates a new test.
     *
     * @return array pass_percent (0-100), time_minutes (1-600), max_attempts (1-50), shuffle_questions, shuffle_answers: the ones that were set
     */
    public static function options($in): array
    {
        $in = is_array($in) ? $in : [];
        $out = [];
        $whole = static function ($v, int $min, int $max): ?int {
            if (is_int($v) || (is_string($v) && ctype_digit(trim($v)))) {
                $n = (int)$v;

                return $n >= $min && $n <= $max ? $n : null;
            }

            return null;
        };
        foreach (['pass_percent' => [1, 100], 'time_minutes' => [1, 600], 'max_attempts' => [1, 50]] as $key => [$min, $max]) {
            $n = $whole($in[$key] ?? null, $min, $max);
            if ($n !== null) {
                $out[$key] = $n;
            }
        }
        foreach (['shuffle_questions', 'shuffle_answers'] as $key) {
            if (!empty($in[$key]) && $in[$key] !== 'false' && $in[$key] !== '0') {
                $out[$key] = true;
            }
        }

        return $out;
    }
}
