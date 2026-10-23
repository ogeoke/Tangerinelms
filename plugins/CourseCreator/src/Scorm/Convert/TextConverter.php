<?php

namespace Plugin\CourseCreator\Scorm\Convert;

/** Turns a plain text file into the HTML of a page: a paragraph for each block between blank lines. Everything is escaped. */
final class TextConverter
{
    public const MAX_BYTES = 2000000;

    /**
     * @throws \RuntimeException when the file is empty or too large to show as one page
     */
    public function convert(string $path): array
    {
        if (filesize($path) > self::MAX_BYTES) {
            throw new \RuntimeException('The text file is too large (over 2 MB). Split it, or send it as a PDF.');
        }
        $text = (string)file_get_contents($path);
        if (!mb_check_encoding($text, 'UTF-8')) {
            // old Windows files are not UTF-8
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }

        return ['html' => self::html($text), 'images' => [], 'notes' => []];
    }

    public static function html(string $text): string
    {
        $text = (string)preg_replace('/^\xEF\xBB\xBF/', '', $text);
        $text = str_replace(["\r\n", "\r", "\0"], ["\n", "\n", ''], $text);
        $html = '';
        foreach (preg_split('/\n\s*\n/', trim($text)) ?: [] as $block) {
            $block = trim($block);
            if ($block !== '') {
                $html .= '<p>' . str_replace("\n", '<br>', htmlspecialchars($block, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) . '</p>';
            }
        }
        if ($html === '') {
            throw new \RuntimeException('The text file is empty.');
        }

        return $html;
    }
}
