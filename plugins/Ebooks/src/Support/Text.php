<?php

namespace Plugin\Ebooks\Support;

/**
 * Every text the plugin shows goes through t(): the English text is the source; a text with a changing part has a name in braces
 * ("Showing {shown} of {total}.") that is replaced from the second argument. The same texts can later be put in the language files of the LMS.
 */
final class Text
{
    public static function t(string $english, array $vars = []): string
    {
        return $vars ? strtr($english, $vars) : $english;
    }

    /** an HTML-safe text */
    public static function h($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }

    /** a description written in plain text, made safe, with its line breaks */
    public static function plain($value): string
    {
        return nl2br(self::h(trim((string)$value)));
    }

    /** a size in bytes as people read it: "820 KB", "12.4 MB" */
    public static function size(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1) . ' MB';
        }

        return max(1, (int)round($bytes / 1024)) . ' KB';
    }
}
