<?php

namespace Plugin\KnowledgeAssistant\Core\Support;

/**
 * JSON kept in a text column. Two things of the LMS make plain text handling wrong for JSON, which is full of backslashes (a line break is "\n",
 * a quote is "\""):
 *   - the repositories' q() takes slashes off the text first (the LMS's habit for text from a form), which turns every line break in the data
 *     into the letter n and a quote into a broken document;
 *   - the LMS's own MSSQL driver doubles every backslash it writes and does not undo it when it reads.
 * So JSON is written with the escaping of the driver and nothing else, and read back with the doubling taken off on MSSQL.
 */
final class JsonColumn
{
    /** @return string the text, quoted and escaped, ready to put in a statement */
    public static function literal($data, int $flags = JSON_UNESCAPED_UNICODE): string
    {
        return "'" . sql_escape_string((string)json_encode($data, $flags)) . "'";
    }

    /** @return array the data; an empty array for an empty or unreadable text */
    public static function decode($text): array
    {
        $text = (string)$text;
        if ($text === '') {
            return [];
        }
        if (self::mssql() && strpos($text, '\\\\') !== false) {
            // each backslash that was written came back as two: pairs first, so a document that holds a backslash reads as it was written
            $data = json_decode(str_replace('\\\\', '\\', $text), true);
            if (is_array($data)) {
                return $data;
            }
        }
        $data = json_decode($text, true);

        return is_array($data) ? $data : [];
    }

    private static function mssql(): bool
    {
        return function_exists('getDatabaseDriver') && getDatabaseDriver() === 'mssql';
    }
}
