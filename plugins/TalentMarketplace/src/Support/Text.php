<?php

namespace Plugin\TalentMarketplace\Support;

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
}
