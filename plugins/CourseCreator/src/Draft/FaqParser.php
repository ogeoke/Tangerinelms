<?php

namespace Plugin\CourseCreator\Draft;

/**
 * Checks the FAQ answers the AI wrote for the questions learners asked. The AI is asked for JSON, one entry for each question it was given
 * (by number). The result has an entry for EVERY question given, in the order given: an answer only where the AI said the course material covers
 * it and what it wrote is usable; otherwise the entry says a person has to answer. Pure functions, no database.
 */
final class FaqParser
{
    public const MAX_ANSWER = 800;
    public const MIN_ANSWER = 20;
    public const MAX_QUESTION = 200;
    private const LINK = '~https?://|www\.|[\p{L}\p{N}._%+\-]+@[\p{L}\p{N}.\-]+\.\p{L}{2,}~iu';

    /**
     * @param array[]  $asked        what the AI was given, in order: id, question (cleaned), times
     * @param string[] $lessonTitles the lessons the AI was given; it may name only these as its sources
     *
     * @return array[] for each asked question: id, asked (as given), times, question (tidied, or as asked), covered, answer ('' when not covered), lessons
     */
    public static function parse(string $text, array $asked, array $lessonTitles = []): array
    {
        $json = self::extractJson($text);
        $data = $json === null ? null : json_decode($json, true);
        $items = is_array($data) && isset($data['faqs']) && is_array($data['faqs']) ? $data['faqs'] : (is_array($data) && isset($data[0]) ? $data : []);
        if (!$items) {
            // not an answer in the form that was asked for: nothing is usable, and the caller says so (not "every question needs a person")
            return [];
        }
        $byNumber = [];
        foreach ($items as $item) {
            $n = is_array($item) && isset($item['n']) && is_numeric($item['n']) ? (int)$item['n'] : 0;
            if ($n >= 1 && $n <= count($asked) && !isset($byNumber[$n])) {
                $byNumber[$n] = $item;
            }
        }
        $allowed = [];
        foreach ($lessonTitles as $title) {
            $allowed[mb_strtolower(trim((string)$title))] = (string)$title;
        }
        $out = [];
        foreach (array_values($asked) as $i => $one) {
            $item = $byNumber[$i + 1] ?? [];
            $question = self::clean($item['question'] ?? '');
            $question = $question !== '' && mb_strlen($question) <= self::MAX_QUESTION && !preg_match(self::LINK, $question) ? $question : (string)$one['question'];
            $answer = self::clean($item['answer'] ?? '');
            $covered = ($item['covered'] ?? false) === true && mb_strlen($answer) >= self::MIN_ANSWER && !preg_match(self::LINK, $answer);
            $lessons = [];
            foreach (is_array($item['lessons'] ?? null) ? $item['lessons'] : [] as $title) {
                $key = is_scalar($title) ? mb_strtolower(trim((string)$title)) : '';
                if ($key !== '' && isset($allowed[$key]) && !in_array($allowed[$key], $lessons, true)) {
                    $lessons[] = $allowed[$key];
                }
            }
            if ($covered && $allowed && !$lessons) {
                // an answer that names no lesson of the material it was given cannot be checked: a person must answer
                $covered = false;
            }
            $out[] = ['id' => (int)$one['id'], 'asked' => (string)$one['question'], 'times' => (int)$one['times'], 'question' => $question, 'covered' => $covered,
                'answer' => $covered ? (mb_strlen($answer) > self::MAX_ANSWER ? rtrim(mb_substr($answer, 0, self::MAX_ANSWER - 1)) . '…' : $answer) : '', 'lessons' => $covered ? array_slice($lessons, 0, 5) : []];
        }

        return $out;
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
        return is_scalar($value) ? trim((string)preg_replace('/[ \t]+/u', ' ', str_replace(["\r\n", "\r"], "\n", strip_tags((string)$value)))) : '';
    }
}
