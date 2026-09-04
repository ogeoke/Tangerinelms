<?php

namespace Plugin\KnowledgeAssistant\Support;

/** Escape-first formatter for the limited Markdown emitted by chat responses. */
final class KnowledgeChatMessageFormatter
{
    public static function format(string $message): string
    {
        $lines = preg_split('/\R/u', trim($message)) ?: [];
        $html = [];
        $paragraph = [];
        $listType = null;

        $flushParagraph = static function () use (&$html, &$paragraph): void {
            if (!$paragraph) return;
            $html[] = '<p>' . implode('<br>', array_map([self::class, 'inline'], $paragraph)) . '</p>';
            $paragraph = [];
        };
        $closeList = static function () use (&$html, &$listType): void {
            if ($listType === null) return;
            $html[] = '</' . $listType . '>';
            $listType = null;
        };

        foreach ($lines as $line) {
            if (trim($line) === '') {
                $flushParagraph();
                $closeList();
                continue;
            }
            if (preg_match('/^\s*[-*]\s+(.+)$/u', $line, $match)) {
                $flushParagraph();
                if ($listType !== 'ul') { $closeList(); $listType = 'ul'; $html[] = '<ul>'; }
                $html[] = '<li>' . self::inline($match[1]) . '</li>';
                continue;
            }
            if (preg_match('/^\s*\d+[.)]\s+(.+)$/u', $line, $match)) {
                $flushParagraph();
                if ($listType !== 'ol') { $closeList(); $listType = 'ol'; $html[] = '<ol>'; }
                $html[] = '<li>' . self::inline($match[1]) . '</li>';
                continue;
            }
            $closeList();
            $paragraph[] = $line;
        }
        $flushParagraph();
        $closeList();
        return implode('', $html);
    }

    public static function inline(string $text): string
    {
        $escaped = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
        return (string)preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $escaped);
    }
}
