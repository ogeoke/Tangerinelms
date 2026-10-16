<?php

namespace Plugin\AiCore\Unanswered;

/**
 * Makes a learner's question safe to keep: no personal details, a size that is a question and not a letter, and a key that makes the same
 * question asked twice one question. Nothing that says who asked is ever passed in or kept.
 */
final class QuestionCleaner
{
    public const MAX_LENGTH = 300;
    public const MIN_LETTERS = 8;

    /** @return string|null the question as it may be kept, or null when it is not worth keeping (too short, or only numbers and symbols) */
    public static function clean(string $question): ?string
    {
        // a backslash is kept as a slash: the LMS's text handling takes slashes off (and on SQL Server doubles them), so it could not be read back as typed
        $text = trim((string)preg_replace('/[\p{Cc}\s]+/u', ' ', str_replace('\\', '/', $question)));
        // web addresses and e-mail addresses first (they hold the other patterns), then telephone numbers and any long number (a card, an id, a date of birth)
        $text = (string)preg_replace('~\bhttps?://\S+|\bwww\.\S+~iu', '[link]', $text);
        $text = (string)preg_replace('/[\p{L}\p{N}._%+\-]+@[\p{L}\p{N}.\-]+\.\p{L}{2,}/u', '[email]', $text);
        $text = (string)preg_replace('/(?<![\p{L}\p{N}])\+?\d[\d\s().\-\/]{5,}\d(?![\p{L}\p{N}])/u', '[number]', $text);
        $text = (string)preg_replace('/\d{5,}/u', '[number]', $text);
        $text = trim((string)preg_replace('/\s+/u', ' ', $text));
        if (preg_match_all('/\p{L}/u', (string)preg_replace('/\[(?:link|email|number)\]/', '', $text)) < self::MIN_LETTERS) {
            return null;
        }
        if (mb_strlen($text) > self::MAX_LENGTH) {
            $text = mb_substr($text, 0, self::MAX_LENGTH);
            $cut = mb_strrpos($text, ' ');
            $text = rtrim($cut !== false && $cut > self::MAX_LENGTH * 0.6 ? mb_substr($text, 0, $cut) : $text) . '…';
        }

        return $text;
    }

    /** the same question in different capitals, spacing or punctuation has the same key */
    public static function key(string $cleaned): string
    {
        $flat = mb_strtolower((string)preg_replace('/[^\p{L}\p{N}]+/u', ' ', $cleaned), 'UTF-8');

        return sha1(trim($flat));
    }
}
