<?php

namespace Plugin\KnowledgeAssistant\Course\Text;

/** Turns course content into plain text and cuts it into pieces. Pure functions, no database. */
final class CourseText
{
    public static function fromHtml(string $html): string
    {
        $html = preg_replace('#<(script|style|noscript|template)\b[^>]*>.*?</\1\s*>#is', ' ', $html);
        $html = preg_replace('#<!--.*?-->#s', ' ', (string)$html);
        $html = preg_replace('#<(br|hr)\b[^>]*>|</(p|div|h[1-6]|li|tr|table|section|article|ul|ol)>#i', "\n", (string)$html);
        $text = html_entity_decode(strip_tags((string)$html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return self::normalize($text);
    }

    public static function normalize(string $text): string
    {
        $text = str_replace(["\r\n", "\r", "\0", "\xC2\xA0"], ["\n", "\n", '', ' '], $text);
        $text = (string)preg_replace('/[^\P{C}\n\t]/u', '', $text);
        $text = (string)preg_replace('/[ \t]+/u', ' ', $text);
        $text = (string)preg_replace('/ ?\n ?/u', "\n", $text);

        return trim((string)preg_replace('/\n{3,}/', "\n\n", $text));
    }

    /**
     * @return string[] pieces of at most $max characters, cut at paragraph ends where possible
     */
    public static function chunk(string $text, int $max = 1500): array
    {
        $text = trim($text);
        if ($text === '') {
            return [];
        }
        $chunks = [];
        $current = '';
        foreach (preg_split('/\n\s*\n/u', $text) ?: [$text] as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            if ($current !== '' && mb_strlen($current . "\n\n" . $part) > $max) {
                $chunks[] = $current;
                $current = '';
            }
            while (mb_strlen($part) > $max) {
                $cut = mb_substr($part, 0, $max);
                $space = mb_strrpos($cut, ' ');
                $take = $space !== false && $space > $max / 2 ? $space : $max;
                $chunks[] = trim(mb_substr($part, 0, $take));
                $part = trim(mb_substr($part, $take));
            }
            $current .= ($current === '' ? '' : "\n\n") . $part;
        }
        if ($current !== '') {
            $chunks[] = $current;
        }

        return $chunks;
    }
}
