<?php

namespace Plugin\CourseCreator\Text;

/** Turns course material into plain text and cuts it to the size the AI is given. Pure functions, no database. */
final class MaterialText
{
    public static function fromHtml(string $html): string
    {
        $html = preg_replace('#<(script|style|noscript|template)\b[^>]*>.*?</\1\s*>#is', ' ', $html);
        $html = preg_replace('#<!--.*?-->#s', ' ', (string)$html);
        $html = preg_replace('#<(br|hr)\b[^>]*>|</(p|div|h[1-6]|li|tr|table|section|article|ul|ol)>#i', "\n", (string)$html);

        return self::normalize(html_entity_decode(strip_tags((string)$html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    public static function normalize(string $text): string
    {
        $text = str_replace(["\r\n", "\r", "\0", "\xC2\xA0"], ["\n", "\n", '', ' '], $text);
        $text = (string)preg_replace('/[^\P{C}\n\t]/u', '', $text);
        $text = (string)preg_replace('/[ \t]+/u', ' ', $text);
        $text = (string)preg_replace('/ ?\n ?/u', "\n", $text);

        return trim((string)preg_replace('/\n{3,}/', "\n\n", $text));
    }

    /** At most $max characters, cut at the end of a paragraph or sentence when there is one in the last quarter. */
    public static function clip(string $text, int $max): string
    {
        if ($max <= 0) {
            return '';
        }
        if (mb_strlen($text) <= $max) {
            return $text;
        }
        $cut = mb_substr($text, 0, $max);
        $end = max((int)mb_strrpos($cut, "\n"), (int)mb_strrpos($cut, '. '));

        return trim($end > $max * 0.75 ? mb_substr($cut, 0, $end + 1) : $cut);
    }
}
