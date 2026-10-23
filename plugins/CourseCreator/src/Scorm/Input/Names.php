<?php

namespace Plugin\CourseCreator\Scorm\Input;

/**
 * Names inside a package. A file name from the author is never used as it is: the package gets plain ASCII names with no
 * dots except the one before the extension (the LMS refuses a file with a name such as "x.php.jpg" or "report.com.pdf").
 * Pure functions.
 */
final class Names
{
    /** @return string a file name such as "my-video.mp4" */
    public static function file(string $originalName, string $extension, int $position = 0): string
    {
        $stem = (string)pathinfo(str_replace('\\', '/', $originalName), PATHINFO_FILENAME);
        $stem = self::ascii($stem);
        $stem = trim((string)preg_replace('/[^A-Za-z0-9]+/', '-', $stem), '-');
        $stem = substr($stem, 0, 60);
        if ($stem === '') {
            $stem = 'file-' . ($position + 1);
        }

        return strtolower($stem) . '.' . strtolower(preg_replace('/[^A-Za-z0-9]/', '', $extension));
    }

    /** letters with accents become plain letters (Café becomes Cafe); what has no plain form is dropped later */
    private static function ascii(string $text): string
    {
        if (function_exists('transliterator_transliterate')) {
            $plain = @transliterator_transliterate('Any-Latin; Latin-ASCII', $text);
            if (is_string($plain)) {
                return $plain;
            }
        }
        if (function_exists('iconv')) {
            $plain = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
            if ($plain !== false) {
                // some systems write an accent as a separate mark after the letter
                return strtr($plain, ["\x27" => '', '`' => '', '^' => '', '~' => '', '"' => '']);
            }
        }

        return $text;
    }

    /** The title shown to learners, taken from the file name: no extension, spaces for underscores, no markup characters. */
    public static function title(string $originalName): string
    {
        $stem = (string)pathinfo(str_replace('\\', '/', $originalName), PATHINFO_FILENAME);
        $stem = str_replace('_', ' ', $stem);

        return self::clean($stem, 'Untitled');
    }

    /** One line of plain text that can sit in an XML file and a web page: control characters removed, at most 120 characters. */
    public static function clean(string $text, string $fallback = ''): string
    {
        $text = (string)preg_replace('/[^\P{C}]+/u', ' ', $text);
        $text = trim((string)preg_replace('/\s+/u', ' ', $text));
        if (mb_strlen($text) > 120) {
            $text = rtrim(mb_substr($text, 0, 120));
        }

        return $text !== '' ? $text : $fallback;
    }

    /** A name that does not repeat one already used: "notes.pdf", "notes-2.pdf", ... */
    public static function unique(string $name, array $used): string
    {
        if (!in_array($name, $used, true)) {
            return $name;
        }
        $dot = strrpos($name, '.');
        $stem = $dot === false ? $name : substr($name, 0, $dot);
        $ext = $dot === false ? '' : substr($name, $dot);
        for ($i = 2; $i < 1000; $i++) {
            if (!in_array($stem . '-' . $i . $ext, $used, true)) {
                return $stem . '-' . $i . $ext;
            }
        }

        return $stem . '-' . bin2hex(random_bytes(3)) . $ext;
    }
}
