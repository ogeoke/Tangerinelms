<?php

namespace Plugin\CourseCreator\Scorm\Convert;

/**
 * Turns a Word (.docx) file into the HTML of a page: headings, paragraphs, bold, italic and underline, bulleted and numbered
 * lists, tables and pictures. Everything the author typed is escaped; the only tags that come out are the ones this class
 * writes. Macros, comments, headers, footers and links are not carried over.
 */
final class DocxConverter
{
    private const NS_W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    private const NS_A = 'http://schemas.openxmlformats.org/drawingml/2006/main';
    private const NS_WP = 'http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing';

    private const MAX_OUTPUT = 6000000;

    private $package;
    private $xpath;
    private $rels = [];
    private $numbering = [];
    private $mediaDir;
    private $images = 0;
    private $imageFiles = [];
    private $output = 0;
    private $notes = [];

    /**
     * @param string $mediaDir folder the pictures are written to
     *
     * @return array html (the page body), images (file names written to $mediaDir), notes (things left out)
     *
     * @throws \RuntimeException when the file is not a readable Word document
     */
    public function convert(string $path, string $mediaDir): array
    {
        $this->package = new OoxmlPackage($path);
        $document = $this->package->xml('word/document.xml');
        if ($document === null) {
            throw new \RuntimeException('The Word file could not be read. It may be damaged or password protected.');
        }
        $this->mediaDir = $mediaDir;
        $this->rels = $this->package->relationships('word/document.xml');
        $this->numbering = $this->readNumbering();
        $this->xpath = new \DOMXPath($document);
        $this->xpath->registerNamespace('w', self::NS_W);
        $this->xpath->registerNamespace('a', self::NS_A);
        $this->xpath->registerNamespace('wp', self::NS_WP);
        $this->xpath->registerNamespace('r', OoxmlPackage::NS_R);

        $body = $this->xpath->query('/w:document/w:body')->item(0);
        if (!$body) {
            throw new \RuntimeException('The Word file has no text.');
        }
        $html = $this->blocks($body);
        if (trim(strip_tags($html, '<img>')) === '') {
            throw new \RuntimeException('The Word file has no text or pictures to show.');
        }

        return ['html' => $html, 'images' => $this->imageFiles, 'notes' => $this->notes];
    }

    /** the paragraphs, lists and tables that are the children of $parent, as HTML */
    private function blocks(\DOMNode $parent): string
    {
        $html = '';
        $lists = [];   // open lists: each ['type' => 'ul'|'ol', 'li' => bool]
        foreach ($parent->childNodes as $node) {
            if ($node->nodeType !== XML_ELEMENT_NODE || $this->output > self::MAX_OUTPUT) {
                continue;
            }
            if ($node->localName === 'sdt') {
                $content = $this->xpath->query('w:sdtContent', $node)->item(0);
                if ($content) {
                    $html .= $this->closeLists($lists, 0) . $this->blocks($content);
                }
            } elseif ($node->localName === 'tbl') {
                $html .= $this->closeLists($lists, 0) . $this->table($node);
            } elseif ($node->localName === 'p') {
                $html .= $this->paragraph($node, $lists);
            }
        }
        $html .= $this->closeLists($lists, 0);
        $this->output += strlen($html);

        return $html;
    }

    private function paragraph(\DOMElement $p, array &$lists): string
    {
        $inline = $this->inline($p);
        $style = (string)$this->xpath->evaluate('string(w:pPr/w:pStyle/@w:val)', $p);
        $numId = (string)$this->xpath->evaluate('string(w:pPr/w:numPr/w:numId/@w:val)', $p);
        $level = (int)$this->xpath->evaluate('string(w:pPr/w:numPr/w:ilvl/@w:val)', $p);
        $hasContent = trim(strip_tags($inline, '<img>')) !== '';

        if ($numId !== '' && $numId !== '0' && $hasContent) {
            $type = ($this->numbering[$numId][$level] ?? 'bullet') === 'bullet' ? 'ul' : 'ol';

            return $this->listItem($inline, $type, min(5, max(0, $level)), $lists);
        }
        $html = $this->closeLists($lists, 0);
        if (!$hasContent) {
            return $html;
        }
        $heading = $this->headingLevel($style);

        return $html . ($heading !== null ? "<h{$heading}>" . $inline . "</h{$heading}>" : '<p>' . $inline . '</p>');
    }

    /** Heading1 is shown as a second level heading, because the page has its own title. */
    private function headingLevel(string $style): ?int
    {
        if (preg_match('/^heading\s*([1-6])$/i', $style, $m)) {
            return min(5, (int)$m[1] + 1);
        }

        return in_array(strtolower($style), ['title', 'subtitle'], true) ? 2 : null;
    }

    private function listItem(string $inline, string $type, int $level, array &$lists): string
    {
        $html = '';
        // close the lists deeper than this item
        $html .= $this->closeLists($lists, $level + 1);
        // a different kind of list at this level starts a new list
        if (isset($lists[$level]) && $lists[$level]['type'] !== $type) {
            $html .= $this->closeLists($lists, $level);
        }
        while (count($lists) < $level + 1) {
            $html .= '<' . $type . '>';
            $lists[] = ['type' => $type, 'li' => false];
        }
        if ($lists[$level]['li']) {
            $html .= '</li>';
        }
        $lists[$level]['li'] = true;

        return $html . '<li>' . $inline;
    }

    /** closes the lists from the deepest down to (and including) $keep levels left open */
    private function closeLists(array &$lists, int $keep): string
    {
        $html = '';
        while (count($lists) > $keep) {
            $list = array_pop($lists);
            $html .= ($list['li'] ? '</li>' : '') . '</' . $list['type'] . '>';
        }

        return $html;
    }

    private function table(\DOMElement $table): string
    {
        $html = '<table>';
        foreach ($this->xpath->query('w:tr', $table) as $row) {
            $html .= '<tr>';
            foreach ($this->xpath->query('w:tc', $row) as $cell) {
                $span = (int)$this->xpath->evaluate('string(w:tcPr/w:gridSpan/@w:val)', $cell);
                $html .= '<td' . ($span > 1 && $span < 50 ? ' colspan="' . $span . '"' : '') . '>' . $this->blocks($cell) . '</td>';
            }
            $html .= '</tr>';
        }

        return $html . '</table>';
    }

    /** the runs of a paragraph: text with bold, italic and underline, line breaks, and pictures */
    private function inline(\DOMNode $parent): string
    {
        $html = '';
        foreach ($parent->childNodes as $node) {
            if ($node->nodeType !== XML_ELEMENT_NODE) {
                continue;
            }
            switch ($node->localName) {
                case 'r':
                    $html .= $this->run($node);
                    break;
                case 'hyperlink':
                case 'ins':
                case 'smartTag':
                case 'fldSimple':
                case 'sdt':
                    $html .= $this->inline($node->localName === 'sdt' ? ($this->xpath->query('w:sdtContent', $node)->item(0) ?: $node) : $node);
                    break;
            }
        }

        return $html;
    }

    private function run(\DOMElement $run): string
    {
        $text = '';
        foreach ($run->childNodes as $part) {
            if ($part->nodeType !== XML_ELEMENT_NODE) {
                continue;
            }
            switch ($part->localName) {
                case 't':
                    $text .= self::escape($part->textContent);
                    break;
                case 'tab':
                    $text .= '&emsp;';
                    break;
                case 'br':
                case 'cr':
                    $text .= '<br>';
                    break;
                case 'drawing':
                    $text .= $this->picture($part);
                    break;
            }
        }
        if ($text === '' || strpos($text, '<img') === 0) {
            return $text;
        }
        if ($this->flag($run, 'b')) {
            $text = '<strong>' . $text . '</strong>';
        }
        if ($this->flag($run, 'i')) {
            $text = '<em>' . $text . '</em>';
        }
        if ((string)$this->xpath->evaluate('string(w:rPr/w:u/@w:val)', $run) !== '' && $this->xpath->evaluate('string(w:rPr/w:u/@w:val)', $run) !== 'none') {
            $text = '<u>' . $text . '</u>';
        }

        return $text;
    }

    /** a switch such as bold: present and not turned off */
    private function flag(\DOMElement $run, string $name): bool
    {
        $node = $this->xpath->query('w:rPr/w:' . $name, $run)->item(0);
        if (!$node) {
            return false;
        }
        $value = strtolower((string)$node->getAttributeNS(self::NS_W, 'val'));

        return !in_array($value, ['0', 'false', 'off'], true);
    }

    private function picture(\DOMElement $drawing): string
    {
        $blip = $this->xpath->query('.//a:blip', $drawing)->item(0);
        if (!$blip) {
            return '';
        }
        $id = $blip->getAttributeNS(OoxmlPackage::NS_R, 'embed');
        if ($id === '' || !isset($this->rels[$id])) {
            return '';
        }
        $name = $this->package->copyImage($this->rels[$id], $this->mediaDir, 'image-', ++$this->images);
        if ($name === null) {
            $this->notes[] = 'A picture that could not be used was left out.';

            return '';
        }
        $this->imageFiles[] = $name;
        $alt = '';
        $properties = $this->xpath->query('.//wp:docPr', $drawing)->item(0);
        if ($properties) {
            $alt = $properties->getAttribute('descr') ?: '';
        }

        return '<img src="media/' . $name . '" alt="' . self::escape(mb_substr($alt, 0, 200)) . '">';
    }

    /** @return array numId => [level => 'bullet'|'decimal'|...] */
    private function readNumbering(): array
    {
        $document = $this->package->xml('word/numbering.xml');
        if ($document === null) {
            return [];
        }
        $xpath = new \DOMXPath($document);
        $xpath->registerNamespace('w', self::NS_W);
        $abstract = [];
        foreach ($xpath->query('/w:numbering/w:abstractNum') as $node) {
            $id = $node->getAttributeNS(self::NS_W, 'abstractNumId');
            foreach ($xpath->query('w:lvl', $node) as $lvl) {
                $abstract[$id][(int)$lvl->getAttributeNS(self::NS_W, 'ilvl')] = (string)$xpath->evaluate('string(w:numFmt/@w:val)', $lvl);
            }
        }
        $out = [];
        foreach ($xpath->query('/w:numbering/w:num') as $node) {
            $out[$node->getAttributeNS(self::NS_W, 'numId')] = $abstract[(string)$xpath->evaluate('string(w:abstractNumId/@w:val)', $node)] ?? [];
        }

        return $out;
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
