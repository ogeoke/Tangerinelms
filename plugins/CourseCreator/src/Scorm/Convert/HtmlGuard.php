<?php

namespace Plugin\CourseCreator\Scorm\Convert;

/**
 * Makes HTML handed over by another part of the system safe to put in a lesson page. Only a short list of text tags is kept, and
 * no tag keeps any attribute but the width of a table cell; everything else (scripts, styles, frames, forms, pictures, links,
 * event handlers, odd namespaces) is removed, keeping the text where there is any. Whatever the caller did to escape the HTML,
 * a lesson page never depends on it.
 */
final class HtmlGuard
{
    private const ALLOWED = ['p', 'br', 'h2', 'h3', 'h4', 'h5', 'ul', 'ol', 'li', 'strong', 'em', 'u', 'table', 'tbody', 'tr', 'td', 'th', 'blockquote'];

    /** elements whose content is never text for the learner */
    private const DROPPED_WITH_CONTENT = ['script', 'style', 'iframe', 'object', 'embed', 'noscript', 'template', 'svg', 'math', 'head', 'title', 'form', 'select', 'textarea', 'button', 'frameset'];

    public static function clean(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><body>' . $html . '</body>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $body = $document->getElementsByTagName('body')->item(0);

        return $body ? self::children($body) : '';
    }

    private static function children(\DOMNode $parent): string
    {
        $out = '';
        foreach ($parent->childNodes as $node) {
            if ($node->nodeType === XML_TEXT_NODE || $node->nodeType === XML_CDATA_SECTION_NODE) {
                $out .= htmlspecialchars($node->textContent, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            } elseif ($node->nodeType === XML_ELEMENT_NODE) {
                $name = strtolower($node->nodeName);
                if (in_array($name, self::DROPPED_WITH_CONTENT, true)) {
                    continue;
                }
                $inner = self::children($node);
                if (!in_array($name, self::ALLOWED, true)) {
                    $out .= $inner;
                } elseif ($name === 'br') {
                    $out .= '<br>';
                } else {
                    $span = '';
                    if (($name === 'td' || $name === 'th') && $node instanceof \DOMElement && preg_match('/^[2-9]$|^[1-4][0-9]$/', $node->getAttribute('colspan'))) {
                        $span = ' colspan="' . $node->getAttribute('colspan') . '"';
                    }
                    $out .= '<' . $name . $span . '>' . $inner . '</' . $name . '>';
                }
            }
        }

        return $out;
    }
}
