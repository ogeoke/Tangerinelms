<?php

namespace Plugin\CourseCreator\Blocks;

/**
 * The little bit of formatting a text block can hold: bold, italic, underline, links and line breaks. What the author's browser sends is read as HTML
 * and rebuilt from scratch: only those tags are made, every other tag is dropped (its text is kept; scripts and styles are dropped with their content),
 * every attribute but a safe link address is dropped, and every text is escaped. Pure function, no database.
 */
final class InlineHtml
{
    /** the schemes a link may use */
    private const SCHEMES = ['http', 'https', 'mailto', 'tel'];

    /** marks where a line of its own began or ended while the piece is being built (turned into line breaks at the end) */
    private const LINE = "\x01";

    /** @param int $max most characters of text (not counting tags) */
    public static function clean($html, int $max = 6000): string
    {
        $html = is_string($html) ? $html : '';
        $html = str_replace(["\0", self::LINE], '', trim($html));
        if ($html === '' || $max <= 0) {
            return '';
        }
        if (strlen($html) > 200000) {
            $html = (string)substr($html, 0, 200000);
        }
        $previous = libxml_use_internal_errors(true);
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $loaded = $dom->loadHTML('<?xml encoding="UTF-8"><div id="cc-root">' . $html . '</div>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = $loaded ? $dom->getElementById('cc-root') : null;
        if ($root === null) {
            return self::escape(self::limit(strip_tags($html), $max));
        }
        $left = $max;
        $out = self::children($root, $left);
        // lines: a line of its own is one break; an empty line the browser made (a line holding only a break) adds one more
        $out = (string)preg_replace_callback('/(?:\x01|<br>)+/', static function (array $m): string {
            $breaks = substr_count($m[0], '<br>');

            return str_repeat('<br>', strpos($m[0], self::LINE) !== false ? $breaks + 1 : $breaks);
        }, $out);

        return (string)preg_replace('#^(?:<br>)+|(?:<br>)+$#', '', $out);
    }

    /** The text of a cleaned (or any) piece, without tags, for a place that shows plain text. */
    public static function text(string $html): string
    {
        $html = (string)preg_replace('#<br\s*/?>#i', ' ', $html);

        return trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    /** @return string|null the address when it is an http, https, mailto or tel address of a sensible size, else null */
    public static function url($url): ?string
    {
        if (!is_string($url)) {
            return null;
        }
        $url = trim($url);
        if ($url === '' || strlen($url) > 500 || preg_match('/[\x00-\x20\x7F"<>\\\\]/', $url)) {
            return null;
        }
        $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
        if (!in_array($scheme, self::SCHEMES, true)) {
            return null;
        }
        if (in_array($scheme, ['http', 'https'], true) && (string)parse_url($url, PHP_URL_HOST) === '') {
            return null;
        }

        return $url;
    }

    private static function children(\DOMNode $node, int &$left): string
    {
        $out = '';
        foreach ($node->childNodes as $child) {
            if ($left <= 0) {
                break;
            }
            $out .= self::node($child, $left);
        }

        return $out;
    }

    private static function node(\DOMNode $node, int &$left): string
    {
        if ($node instanceof \DOMText) {
            $text = (string)preg_replace('/[^\P{C}\n\t]/u', '', str_replace("\xC2\xA0", ' ', (string)$node->nodeValue));
            $text = (string)preg_replace('/\s+/u', ' ', $text);
            $text = self::limit($text, $left);
            $left -= mb_strlen($text);

            return self::escape($text);
        }
        if (!$node instanceof \DOMElement) {
            return '';
        }
        $name = strtolower($node->nodeName);
        if (in_array($name, ['script', 'style', 'template', 'noscript', 'iframe', 'object', 'embed', 'svg', 'math', 'head', 'title'], true)) {
            return '';
        }
        $inner = self::children($node, $left);
        switch ($name) {
            case 'strong':
            case 'b':
                return trim($inner, self::LINE) === '' ? $inner : '<strong>' . $inner . '</strong>';
            case 'em':
            case 'i':
                return trim($inner, self::LINE) === '' ? $inner : '<em>' . $inner . '</em>';
            case 'u':
                return trim($inner, self::LINE) === '' ? $inner : '<u>' . $inner . '</u>';
            case 'br':
                return '<br>';
            case 'a':
                $href = self::url($node->getAttribute('href'));
                if ($href === null || trim($inner, self::LINE) === '') {
                    return $inner;
                }

                return '<a href="' . self::escape($href) . '" target="_blank" rel="noopener noreferrer">' . $inner . '</a>';
            case 'div':
            case 'p':
            case 'li':
            case 'h1':
            case 'h2':
            case 'h3':
            case 'h4':
            case 'h5':
            case 'h6':
                // a line of its own: the browser's editors make a div for each line
                return self::LINE . $inner . self::LINE;
            default:
                return $inner;
        }
    }

    private static function limit(string $text, int $left): string
    {
        return mb_strlen($text) > $left ? mb_substr($text, 0, max(0, $left)) : $text;
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }
}
