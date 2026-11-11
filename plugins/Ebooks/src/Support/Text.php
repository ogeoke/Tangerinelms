<?php

namespace Plugin\Ebooks\Support;

/**
 * Every text the plugin shows to a person goes through here, so it can be translated in the LMS's own Language management (Administration > Languages).
 *
 * The English text is the source: Text::t('Add a book') looks the text up under a key made from it (_EBK_ADD_A_BOOK_1A2B3C: the plugin's prefix, the first
 * words, six characters of a hash of the whole text) in the language module "ebooks", and shows the English text itself when no translation exists or the
 * Language management is not available. A text with a changing part has a name in braces: Text::t('Showing {from} of {total}.', ['{from}' => 1, '{total}' => 9]).
 *
 * The keys of all texts are written to translations/lang[english].xml by tests/texts.php (a test fails when the file is out of date), and the Language
 * management imports that file when the plugin is installed or updated.
 *
 * The texts a script shows are given to it by the page (a data-strings attribute made with t()), so they are translated the same way.
 */
final class Text
{
    public const MODULE = 'ebooks';
    public const PREFIX = 'EBK';

    /** for tests: fn(string $key, string $english): ?string; null = no translation */
    public static $translator = null;

    /** the key of a text in the Language management */
    public static function key(string $english): string
    {
        $slug = trim(substr(preg_replace('/[^A-Z0-9]+/', '_', strtoupper($english)), 0, 32), '_');

        return '_' . self::PREFIX . '_' . $slug . '_' . strtoupper(substr(md5($english), 0, 6));
    }

    /** the text in the language of the person using the LMS; $vars = ['{name}' => value] */
    public static function t(string $english, array $vars = []): string
    {
        $text = self::lookup($english);

        return $vars ? strtr($text, array_map('strval', $vars)) : $text;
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

    private static function lookup(string $english): string
    {
        if ($english === '') {
            return '';
        }
        $key = self::key($english);
        if (self::$translator !== null) {
            $found = (self::$translator)($key, $english);

            return $found !== null && $found !== '' ? $found : $english;
        }
        if (!class_exists('Lang')) {
            return $english;
        }
        try {
            $text = \Lang::t($key, self::MODULE, [], false, $english);
        } catch (\Throwable $e) {
            return $english;   // the Language management must never break a screen
        }

        return is_string($text) && trim($text) !== '' ? $text : $english;
    }
}
