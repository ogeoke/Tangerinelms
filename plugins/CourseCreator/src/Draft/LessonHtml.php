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
        return implode('', self::blocks($text));
    }

    /**
     * The lesson as its blocks: each heading, each list and each paragraph is one block of HTML. A picture is put between blocks.
     *
     * @return string[]
     */
    public static function blocks(string $text): array
    {
        $text = str_replace(["\r\n", "\r"], "\n", trim($text));
        if ($text === '') {
            return [];
        }
        $blocks = [];
        foreach (preg_split('/\n\s*\n/', $text) ?: [] as $block) {
            $lines = array_values(array_filter(array_map('trim', explode("\n", $block)), static function ($l) {
                return $l !== '';
            }));
            $i = 0;
            while ($i < count($lines)) {
                $line = $lines[$i];
                if (preg_match('/^#{1,3}\s+(.+)$/', $line, $m)) {
                    $blocks[] = '<h3>' . self::inline($m[1]) . '</h3>';
                    ++$i;
                } elseif (preg_match('/^[-*]\s+(.+)$/', $line)) {
                    $html = '<ul>';
                    while ($i < count($lines) && preg_match('/^[-*]\s+(.+)$/', $lines[$i], $m)) {
                        $html .= '<li>' . self::inline($m[1]) . '</li>';
                        ++$i;
                    }
                    $blocks[] = $html . '</ul>';
                } else {
                    $para = [];
                    while ($i < count($lines) && !preg_match('/^(#{1,3}\s+|[-*]\s+)/', $lines[$i])) {
                        $para[] = $lines[$i];
                        ++$i;
                    }
                    $blocks[] = '<p>' . self::inline(implode(' ', $para)) . '</p>';
                }
            }
        }

        return $blocks;
    }

    /**
     * The headings of a lesson, as text, with the number of blocks before each (so that a picture after the heading is at that number plus one).
     *
     * @return array[] each: index (the block), text
     */
    public static function headings(string $text): array
    {
        $out = [];
        foreach (self::blocks($text) as $i => $html) {
            if (strpos($html, '<h3>') === 0) {
                $out[] = ['index' => $i, 'text' => trim(html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8'))];
            }
        }

        return $out;
    }

    /**
     * The lesson with pictures between its blocks.
     *
     * @param string[][] $pictures html of the pictures to put after that many blocks: 0 = before the first block; a number past the last block puts them at the end
     */
    public static function withPictures(string $text, array $pictures): string
    {
        $blocks = self::blocks($text);
        $html = '';
        foreach ($pictures[0] ?? [] as $picture) {
            $html .= $picture;
        }
        foreach ($blocks as $i => $block) {
            $html .= $block;
            foreach ($pictures[$i + 1] ?? [] as $picture) {
                $html .= $picture;
            }
        }
        foreach ($pictures as $after => $list) {
            if ($after > count($blocks)) {
                foreach ($list as $picture) {
                    $html .= $picture;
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
