<?php

namespace Plugin\KnowledgeAssistant\Core\Support;

/**
 * Every text the AI features show to a person goes through here, so it can be translated in the LMS's own Language management (Administration > Languages).
 *
 * The English text is the source: Text::t('Summarise this course.') looks the text up under a key made from it (_KA_SUMMARISE_THIS_COURSE_1A2B3C: the plugin's
 * prefix, the first words, six characters of a hash of the whole text), and shows the English text itself when no translation exists or the language
 * management is not available. A text with a changing part has a name in braces: Text::t('Showing {shown} of {total}.', ['{shown}' => 5, '{total}' => 9]).
 *
 * The keys of all texts are written to each plugin's translations/lang[english].xml by tests/texts.php (a test fails when the file is out of date), and the
 * language management imports that file when the plugin is installed or updated.
 *
 * Messages that services throw stay in English (the mobile API and the tests recognise them by their words); the screens translate them where they are shown,
 * with message(). A message with a number or a name in it is matched by one of PATTERNS.
 */
final class Text
{
    /** the plugin that owns a language module, and the prefix of its keys */
    public const MODULES = ['knowledgeassistant' => 'KA', 'coursecreator' => 'CC', 'admininsights' => 'AI', 'atrisknudges' => 'AR'];

    /** messages with a changing part: pattern => the English text with {1}, {2} for what the pattern captured */
    public const PATTERNS = [
        'knowledgeassistant' => [
            '/^Please keep the question under (\d+) characters\.$/' => 'Please keep the question under {1} characters.',
            '/^You have reached the limit of (\d+) questions an hour\. Please try again later\.$/' => 'You have reached the limit of {1} questions an hour. Please try again later.',
            '/^You have reached the limit of (\d+) questions a day\. Please come back tomorrow\.$/' => 'You have reached the limit of {1} questions a day. Please come back tomorrow.',
            '/^You already have (\d+) conversations in this course\. Archive one to start a new one\.$/' => 'You already have {1} conversations in this course. Archive one to start a new one.',
            '/^I can only see the lesson titles of this course, not the lessons themselves, so I cannot (write a quiz|summarise it)\.$/' => 'I can only see the lesson titles of this course, not the lessons themselves, so I cannot {1}.',
        ],
        'coursecreator' => [
            '/^A lesson can have up to (\d+) pictures\.$/' => 'A lesson can have up to {1} pictures.',
            '/^A lesson can have up to (\d+) files\.$/' => 'A lesson can have up to {1} files.',
            '/^A lesson can have up to (\d+) videos\.$/' => 'A lesson can have up to {1} videos.',
            '/^The video is larger than (\d+) MB, the most that can be uploaded\.$/' => 'The video is larger than {1} MB, the most that can be uploaded.',
            '/^The file is larger than this server accepts \((\d+) MB\)\. Ask the administrator of the server to raise the PHP limits upload_max_filesize and post_max_size, or use a smaller file\.$/' => 'The file is larger than this server accepts ({1} MB). Ask the administrator of the server to raise the PHP limits upload_max_filesize and post_max_size, or use a smaller file.',
            '/^This site does not accept \.(\w+) files as uploads\.$/' => 'This site does not accept .{1} files as uploads.',
            '/^The picture must be a file of up to (\d+) MB\.$/' => 'The picture must be a file of up to {1} MB.',
            '/^The picture is too large to use\. Use one of up to (\d+) pixels on a side\.$/' => 'The picture is too large to use. Use one of up to {1} pixels on a side.',
            '/^The file is larger than ([\d.,]+) MB\.$/' => 'The file is larger than {1} MB.',
            '/^That kind of file cannot be attached\. Allowed: (.+)\.$/' => 'That kind of file cannot be attached. Allowed: {1}.',
            '/^That is not a (.+) document\.$/' => 'That is not a {1} document.',
            '/^The course was created but could not be found again\. Look for the code (.+) in the course list\.$/' => 'The course was created but could not be found again. Look for the code {1} in the course list.',
            '/^The LMS could not create the course \((.*)\)\.$/' => 'The LMS could not create the course ({1}).',
            // the SCORM converter
            '/^Choose at most (\d+) files at a time\.$/' => 'Choose at most {1} files at a time.',
            '/^The course has more than (\d+) lessons, which is more than one package should hold\.$/' => 'The course has more than {1} lessons, which is more than one package should hold.',
            '/^"(.+)" has no file type after its name\.$/' => '"{1}" has no file type after its name.',
            '/^"(.+)" is empty\.$/' => '"{1}" is empty.',
            '/^"(.+)" is not really a (\w+) file\. Check that it is not damaged and that it was not renamed\.$/' => '"{1}" is not really a {2} file. Check that it is not damaged and that it was not renamed.',
            '/^"(.+)": (.+)$/' => '"{1}": {2}',
            '/^The LMS could not read the package \((.*)\)\.$/' => 'The LMS could not read the package ({1}).',
            '/^A file of the converter is missing: (.+)\.$/' => 'A file of the converter is missing: {1}.',
            '/^The package would contain a file the LMS does not accept \((.+): (.+)\)\.$/' => 'The package would contain a file the LMS does not accept ({1}: {2}).',
            '/^The package would contain the same file twice \((.+)\)\.$/' => 'The package would contain the same file twice ({1}).',
            '/^The file could not be converted because it took too long\.$/' => 'The file could not be converted because it took too long.',
            '/^The file could not be converted\. It may be damaged or use a format ffmpeg cannot read\.$/' => 'The file could not be converted. It may be damaged or use a format ffmpeg cannot read.',
        ],
        'admininsights' => [],
        'atrisknudges' => [],
    ];

    /** for tests: fn(string $key, string $module, string $english): ?string; null = no translation */
    public static $translator = null;

    /** the key of a text in the language management */
    public static function key(string $english, string $module = 'knowledgeassistant'): string
    {
        $slug = trim(substr(preg_replace('/[^A-Z0-9]+/', '_', strtoupper($english)), 0, 32), '_');

        return '_' . (self::MODULES[$module] ?? 'KA') . '_' . $slug . '_' . strtoupper(substr(md5($english), 0, 6));
    }

    /** the text in the language of the person using the LMS; $subs = ['{name}' => value] */
    public static function t(string $english, array $subs = [], string $module = 'knowledgeassistant'): string
    {
        $text = self::lookup($english, $module);

        return $subs ? strtr($text, array_map('strval', $subs)) : $text;
    }

    /** a message a service threw (English), translated for the screen; one that has no translation is shown as it is */
    public static function message(string $english, string $module = 'knowledgeassistant'): string
    {
        $direct = self::lookup($english, $module);
        if ($direct !== $english) {
            return $direct;
        }
        // a message of the AI engine (the provider failed, the AI is off ...) can reach the screen of any plugin: it is the Knowledge AI Assistant's text
        if ($module !== 'knowledgeassistant') {
            $engine = self::message($english, 'knowledgeassistant');
            if ($engine !== $english) {
                return $engine;
            }
        }
        foreach (self::PATTERNS[$module] ?? [] as $pattern => $template) {
            if (preg_match($pattern, $english, $m)) {
                $subs = [];
                foreach (array_slice($m, 1) as $i => $value) {
                    $subs['{' . ($i + 1) . '}'] = strlen($value) > 20 ? self::lookup($value, $module) : $value;   // a long part (an advice, a reason) may be a text of its own
                }

                return strtr(self::lookup($template, $module), $subs);
            }
        }

        return $english;
    }

    /** the texts a script shows, for the language of the person: english => translated (the script asks for them by their English words) */
    public static function forScript(string $file, string $module = 'knowledgeassistant'): array
    {
        static $cache = [];
        $key = $file . '|' . $module . '|' . (string)@filemtime($file);
        if (!isset($cache[$key])) {
            $map = [];
            foreach (self::scriptTexts($file) as $english) {
                $map[$english] = self::lookup($english, $module);
            }
            $cache[$key] = $map;
        }

        return $cache[$key];
    }

    /** @return string[] the English texts a script asks for: tr('...') */
    public static function scriptTexts(string $file): array
    {
        $js = (string)@file_get_contents($file);
        preg_match_all("/\\btr\\('((?:[^'\\\\\\n]|\\\\.)*)'/", $js, $m);

        return array_values(array_unique(array_map(static function (string $s): string {
            return stripcslashes($s);
        }, $m[1])));
    }

    private static function lookup(string $english, string $module): string
    {
        if ($english === '') {
            return '';
        }
        $key = self::key($english, $module);
        if (self::$translator !== null) {
            $found = (self::$translator)($key, $module, $english);

            return $found !== null && $found !== '' ? $found : $english;
        }
        if (!class_exists('Lang')) {
            return $english;
        }
        try {
            $text = \Lang::t($key, $module, [], false, $english);
        } catch (\Throwable $e) {
            return $english;   // the language management must never break a screen
        }

        return is_string($text) && trim($text) !== '' ? $text : $english;
    }
}
