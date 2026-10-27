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

    /**
     * A description written in the text editor, made safe: only plain formatting is kept (paragraphs, line breaks, bold, italic, underline, lists, small headings, quotes
     * and links to web or mail addresses); every other tag, every attribute and every script is dropped. A text without any tag (written before the editor) is shown
     * as it is, with its line breaks.
     */
    public static function rich($value): string
    {
        $text = trim((string)$value);
        if ($text === '') {
            return '';
        }
        if (strpos($text, '<') === false) {
            return nl2br(self::h($text));
        }
        $allowed = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 'ul', 'ol', 'li', 'h3', 'h4', 'blockquote', 'a'];
        $previous = libxml_use_internal_errors(true);
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="tm-root">' . $text . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = $doc->getElementById('tm-root');
        if (!$root) {
            return nl2br(self::h(strip_tags($text)));
        }
        $clean = static function (\DOMNode $node) use (&$clean, $allowed, $doc): void {
            foreach (iterator_to_array($node->childNodes) as $child) {
                if ($child->nodeType === XML_ELEMENT_NODE) {
                    $name = strtolower($child->nodeName);
                    if (in_array($name, ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'template'], true)) {
                        $node->removeChild($child);
                        continue;
                    }
                    $clean($child);
                    if (!in_array($name, $allowed, true)) {
                        while ($child->firstChild) {
                            $node->insertBefore($child->firstChild, $child);
                        }
                        $node->removeChild($child);
                        continue;
                    }
                    $href = $name === 'a' ? trim((string)$child->getAttribute('href')) : '';
                    foreach (iterator_to_array($child->attributes) as $attribute) {
                        $child->removeAttribute($attribute->name);
                    }
                    if ($name === 'a') {
                        if (preg_match('#^(https?://|mailto:)#i', $href)) {
                            $child->setAttribute('href', $href);
                            $child->setAttribute('rel', 'noopener noreferrer');
                            $child->setAttribute('target', '_blank');
                        } else {
                            while ($child->firstChild) {
                                $node->insertBefore($child->firstChild, $child);
                            }
                            $node->removeChild($child);
                        }
                    }
                } elseif ($child->nodeType === XML_COMMENT_NODE) {
                    $node->removeChild($child);
                }
            }
        };
        $clean($root);
        $html = '';
        foreach ($root->childNodes as $child) {
            $html .= $doc->saveHTML($child);
        }

        return trim($html);
    }

    /** the attributes that make a table (class tm-paged) show its rows in pages: the sentence "Showing {from} - {to} of {total} ...", and the words of the buttons */
    public static function pagerAttrs(string $template): string
    {
        $attr = static function (string $name, string $english): string {
            return ' ' . $name . '="' . self::h(self::t($english)) . '"';
        };

        return $attr('data-template', $template) . $attr('data-rows', 'Rows per page') . $attr('data-label', 'Pages') . $attr('data-prev', 'Previous page') . $attr('data-next', 'Next page');
    }

    /** an HTML-safe text */
    public static function h($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}
