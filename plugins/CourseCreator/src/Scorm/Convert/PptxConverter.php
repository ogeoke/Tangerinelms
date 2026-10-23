<?php

namespace Plugin\CourseCreator\Scorm\Convert;

use Plugin\CourseCreator\Scorm\Input\Names;

/**
 * Turns a PowerPoint (.pptx) file into slides: for each slide its title, its text (bullets kept), its tables and its pictures.
 * The look of the slides (colours, fonts, positions), animations, sound, video and speaker notes are not carried over; a
 * slide that is mostly a picture of a diagram is better sent as a PDF. Everything typed is escaped.
 */
final class PptxConverter
{
    private const NS_A = 'http://schemas.openxmlformats.org/drawingml/2006/main';
    private const NS_P = 'http://schemas.openxmlformats.org/presentationml/2006/main';

    public const MAX_SLIDES = 300;

    private const SKIPPED_PLACEHOLDERS = ['sldNum', 'dt', 'ftr', 'hdr'];
    private const TITLE_PLACEHOLDERS = ['title', 'ctrTitle'];

    private $package;
    private $mediaDir;
    private $images = 0;
    private $imageFiles = [];
    private $notes = [];

    /**
     * @return array slides (each: title, html), images (file names written to $mediaDir), notes (things left out)
     *
     * @throws \RuntimeException when the file is not a readable presentation
     */
    public function convert(string $path, string $mediaDir): array
    {
        $this->package = new OoxmlPackage($path);
        $this->mediaDir = $mediaDir;
        $presentation = $this->package->xml('ppt/presentation.xml');
        if ($presentation === null) {
            throw new \RuntimeException('The PowerPoint file could not be read. It may be damaged or password protected.');
        }
        $rels = $this->package->relationships('ppt/presentation.xml');
        $xpath = new \DOMXPath($presentation);
        $xpath->registerNamespace('p', self::NS_P);
        $xpath->registerNamespace('r', OoxmlPackage::NS_R);
        $slides = [];
        $number = 0;
        foreach ($xpath->query('/p:presentation/p:sldIdLst/p:sldId') as $id) {
            $target = $rels[$id->getAttributeNS(OoxmlPackage::NS_R, 'id')] ?? null;
            if ($target === null) {
                continue;
            }
            if (++$number > self::MAX_SLIDES) {
                $this->notes[] = 'Only the first ' . self::MAX_SLIDES . ' slides were used.';
                break;
            }
            $slides[] = $this->slide($target, $number);
        }
        if (!$slides) {
            throw new \RuntimeException('The PowerPoint file has no slides.');
        }

        return ['slides' => $slides, 'images' => $this->imageFiles, 'notes' => array_values(array_unique($this->notes))];
    }

    /** @return array title, html */
    private function slide(string $part, int $number): array
    {
        $document = $this->package->xml($part);
        $title = '';
        $html = '';
        if ($document !== null) {
            $xpath = new \DOMXPath($document);
            $xpath->registerNamespace('a', self::NS_A);
            $xpath->registerNamespace('p', self::NS_P);
            $xpath->registerNamespace('r', OoxmlPackage::NS_R);
            $rels = $this->package->relationships($part);
            $tree = $xpath->query('/p:sld/p:cSld/p:spTree')->item(0);
            if ($tree) {
                $html = $this->shapes($tree, $xpath, $rels, $title);
            }
        }
        $title = $title !== '' ? $title : 'Slide ' . $number;

        return ['title' => $title, 'html' => $html];
    }

    private function shapes(\DOMNode $tree, \DOMXPath $xpath, array $rels, string &$title): string
    {
        $html = '';
        foreach ($tree->childNodes as $shape) {
            if ($shape->nodeType !== XML_ELEMENT_NODE) {
                continue;
            }
            switch ($shape->localName) {
                case 'sp':
                    $html .= $this->textShape($shape, $xpath, $title);
                    break;
                case 'grpSp':
                    $html .= $this->shapes($shape, $xpath, $rels, $title);
                    break;
                case 'pic':
                    $html .= $this->picture($shape, $xpath, $rels);
                    break;
                case 'graphicFrame':
                    $html .= $this->table($shape, $xpath);
                    break;
            }
        }

        return $html;
    }

    private function textShape(\DOMElement $shape, \DOMXPath $xpath, string &$title): string
    {
        $placeholder = $xpath->query('p:nvSpPr/p:nvPr/p:ph', $shape)->item(0);
        $type = $placeholder ? (string)$placeholder->getAttribute('type') : '';
        if (in_array($type, self::SKIPPED_PLACEHOLDERS, true)) {
            return '';
        }
        $inheritsBullets = $placeholder && ($type === 'body' || ($type === '' && $placeholder->hasAttribute('idx')));
        $html = '';
        $open = null;
        $lines = [];
        foreach ($xpath->query('p:txBody/a:p', $shape) as $paragraph) {
            $text = $this->paragraphText($paragraph, $xpath);
            if (trim($text) === '') {
                continue;
            }
            if (in_array($type, self::TITLE_PLACEHOLDERS, true)) {
                // the title is kept as plain text: the page escapes it when it shows it
                $lines[] = trim(html_entity_decode(strip_tags(str_replace('<br>', ' ', $text)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                continue;
            }
            $ordered = $xpath->query('a:pPr/a:buAutoNum', $paragraph)->length > 0;
            $bullet = $ordered || $xpath->query('a:pPr/a:buChar', $paragraph)->length > 0
                || ($inheritsBullets && $xpath->query('a:pPr/a:buNone', $paragraph)->length === 0);
            if ($bullet) {
                $tag = $ordered ? 'ol' : 'ul';
                if ($open !== $tag) {
                    $html .= ($open ? '</' . $open . '>' : '') . '<' . $tag . '>';
                    $open = $tag;
                }
                $html .= '<li>' . $text . '</li>';
            } else {
                $html .= ($open ? '</' . $open . '>' : '') . '<p>' . $text . '</p>';
                $open = null;
            }
        }
        if ($open) {
            $html .= '</' . $open . '>';
        }
        if ($lines) {
            $title = $title !== '' ? $title : Names::clean(implode(' ', $lines));

            return '';
        }

        return $html;
    }

    private function paragraphText(\DOMElement $paragraph, \DOMXPath $xpath): string
    {
        $text = '';
        foreach ($paragraph->childNodes as $node) {
            if ($node->nodeType !== XML_ELEMENT_NODE) {
                continue;
            }
            if ($node->localName === 'r' || $node->localName === 'fld') {
                $run = htmlspecialchars((string)$xpath->evaluate('string(a:t)', $node), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $rPr = $xpath->query('a:rPr', $node)->item(0);
                if ($run !== '' && $rPr && $rPr->getAttribute('b') === '1') {
                    $run = '<strong>' . $run . '</strong>';
                }
                if ($run !== '' && $rPr && $rPr->getAttribute('i') === '1') {
                    $run = '<em>' . $run . '</em>';
                }
                $text .= $run;
            } elseif ($node->localName === 'br') {
                $text .= '<br>';
            }
        }

        return $text;
    }

    private function picture(\DOMElement $pic, \DOMXPath $xpath, array $rels): string
    {
        $blip = $xpath->query('p:blipFill/a:blip', $pic)->item(0);
        $id = $blip ? $blip->getAttributeNS(OoxmlPackage::NS_R, 'embed') : '';
        if ($id === '' || !isset($rels[$id])) {
            return '';
        }
        $name = $this->package->copyImage($rels[$id], $this->mediaDir, 'slide-image-', ++$this->images);
        if ($name === null) {
            $this->notes[] = 'A picture that could not be used was left out.';

            return '';
        }
        $this->imageFiles[] = $name;
        $alt = (string)$xpath->evaluate('string(p:nvPicPr/p:cNvPr/@descr)', $pic);

        return '<p><img src="media/' . $name . '" alt="' . htmlspecialchars(mb_substr($alt, 0, 200), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"></p>';
    }

    private function table(\DOMElement $frame, \DOMXPath $xpath): string
    {
        $rows = $xpath->query('.//a:tbl/a:tr', $frame);
        if (!$rows->length) {
            if ($xpath->query('.//a:graphicData[contains(@uri, "chart") or contains(@uri, "diagram")]', $frame)->length) {
                $this->notes[] = 'Charts and diagrams cannot be shown. Send the presentation as a PDF if they matter.';
            }

            return '';
        }
        $html = '<table>';
        foreach ($rows as $row) {
            $html .= '<tr>';
            foreach ($xpath->query('a:tc', $row) as $cell) {
                $text = [];
                foreach ($xpath->query('a:txBody/a:p', $cell) as $paragraph) {
                    $line = $this->paragraphText($paragraph, $xpath);
                    if (trim($line) !== '') {
                        $text[] = $line;
                    }
                }
                $html .= '<td>' . implode('<br>', $text) . '</td>';
            }
            $html .= '</tr>';
        }

        return $html . '</table>';
    }
}
