<?php

namespace Tangerine365\lib\CvImport;

/*
 * Tangerine365 - The E-Learning Suite
 * https://www.tangerine365.com
 */

/**
 * Turns an uploaded CV (DOCX or PDF) into plain text, one paragraph per line.
 * DOCX is read with ZipArchive + DOM (no extra library). PDF needs smalot/pdfparser.
 */
final class TextExtractor
{
    public const MIN_TEXT_LENGTH = 200;

    /**
     * @throws CvImportException
     */
    public static function fromFile(string $path, string $extension): string
    {
        $extension = strtolower($extension);
        if ($extension === 'docx') {
            $text = self::fromDocx($path);
        } elseif ($extension === 'pdf') {
            $text = self::fromPdf($path);
        } else {
            throw new CvImportException('Only PDF and DOCX files are supported.', 'unsupported_type');
        }

        $text = self::normalize($text);
        if (strlen($text) < self::MIN_TEXT_LENGTH) {
            throw new CvImportException(
                'We could not read text from this file. If it is a scanned image, upload a text-based PDF or a DOCX instead.',
                'no_text'
            );
        }

        return $text;
    }

    public static function fromDocx(string $path): string
    {
        if (!class_exists('ZipArchive')) {
            throw new CvImportException('DOCX reading is not available on this server.', 'zip_missing');
        }
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            throw new CvImportException('The DOCX file is damaged or not a valid document.', 'bad_docx');
        }
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        if ($xml === false) {
            throw new CvImportException('The DOCX file is damaged or not a valid document.', 'bad_docx');
        }

        $dom = new \DOMDocument();
        // LIBXML_NONET blocks network access; entities are never substituted.
        if (!@$dom->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            throw new CvImportException('The DOCX file is damaged or not a valid document.', 'bad_docx');
        }

        $lines = [];
        foreach ($dom->getElementsByTagName('p') as $paragraph) {
            $lines[] = self::paragraphText($paragraph);
        }

        return implode("\n", $lines);
    }

    private static function paragraphText(\DOMNode $node): string
    {
        $out = '';
        foreach ($node->childNodes as $child) {
            switch ($child->localName) {
                case 't':
                    $out .= $child->textContent;
                    break;
                case 'tab':
                    $out .= "\t";
                    break;
                case 'noBreakHyphen':
                    $out .= '-';
                    break;
                case 'softHyphen':
                    break;
                case 'br':
                case 'cr':
                    $out .= "\n";
                    break;
                default:
                    if ($child->hasChildNodes()) {
                        $out .= self::paragraphText($child);
                    }
            }
        }

        return $out;
    }

    public static function fromPdf(string $path): string
    {
        if (!class_exists('\Smalot\PdfParser\Parser')) {
            throw new CvImportException('PDF reading is not installed on this server. Please upload a DOCX file.', 'pdf_missing');
        }
        try {
            $parser = new \Smalot\PdfParser\Parser();
            $text = $parser->parseFile($path)->getText();
        } catch (\Throwable $e) {
            throw new CvImportException('The PDF could not be read. It may be protected or damaged.', 'bad_pdf');
        }

        return (string) $text;
    }

    public static function normalize(string $text): string
    {
        $text = str_replace(["\r\n", "\r", "\xC2\xA0", "\xE2\x80\x8B"], ["\n", "\n", ' ', ''], $text);
        // bullets to a plain marker that the parsers strip
        $text = preg_replace('/[\x{2022}\x{25CF}\x{25AA}\x{2023}\x{25E6}\x{F0B7}\x{F0A7}]/u', '•', $text) ?? $text;
        $text = preg_replace('/[ ]{2,}/', ' ', $text) ?? $text;
        $text = preg_replace("/[ ]*\n[ \t]*/", "\n", $text) ?? $text;
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return trim($text);
    }
}
