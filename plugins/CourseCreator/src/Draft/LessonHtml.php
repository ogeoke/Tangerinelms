<?php

namespace Plugin\CourseCreator\Draft;

/**
 * Turns the plain text of a lesson into the HTML of a course page. Everything is escaped first, then only a few tags are made:
 * "## heading" becomes a heading, "- item" a list, "**word**" bold, and blank lines separate paragraphs. Pure function.
 */
final class LessonHtml
{
    public static function fromText(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", trim($text));
        if ($text === '') {
            return '';
        }
        $html = '';
        foreach (preg_split('/\n\s*\n/', $text) ?: [] as $block) {
            $lines = array_values(array_filter(array_map('trim', explode("\n", $block)), static function ($l) {
                return $l !== '';
            }));
            $i = 0;
            while ($i < count($lines)) {
                $line = $lines[$i];
                if (preg_match('/^#{1,3}\s+(.+)$/', $line, $m)) {
                    $html .= '<h3>' . self::inline($m[1]) . '</h3>';
                    ++$i;
                } elseif (preg_match('/^[-*]\s+(.+)$/', $line)) {
                    $html .= '<ul>';
                    while ($i < count($lines) && preg_match('/^[-*]\s+(.+)$/', $lines[$i], $m)) {
                        $html .= '<li>' . self::inline($m[1]) . '</li>';
                        ++$i;
                    }
                    $html .= '</ul>';
                } else {
                    $para = [];
                    while ($i < count($lines) && !preg_match('/^(#{1,3}\s+|[-*]\s+)/', $lines[$i])) {
                        $para[] = $lines[$i];
                        ++$i;
                    }
                    $html .= '<p>' . self::inline(implode(' ', $para)) . '</p>';
                }
            }
        }

        return $html;
    }

    private static function inline(string $text): string
    {
        $escaped = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');

        return (string)preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $escaped);
    }
}
