<?php

defined('IN_FORMA') or exit('Direct access is forbidden');

$autoload = _plugins_ . '/aichatbot/vendor/autoload.php';
if (file_exists($autoload)) {
    require_once $autoload;
}

use Smalot\PdfParser\Parser;
use PhpOffice\PhpWord\IOFactory;

require_once _plugins_ . '/aichatbot/Features/lib/AichatbotAiService.php';

class AichatbotDocumentProcessor
{
    public static function process(int $documentId): void
    {
        $doc = sql_fetch_assoc(sql_query("
            SELECT * FROM ai_documents WHERE id = $documentId
        "));

        if (!$doc) {
            throw new Exception('Document not found.');
        }

        $filePath = _base_ . '/files/aichatbot/' . $doc['file_path'];

        if (!file_exists($filePath)) {
            throw new Exception('File not found.');
        }

        sql_query("UPDATE ai_documents SET status='processing' WHERE id=$documentId");

        sql_query("
            DELETE FROM ai_chunks
            WHERE source_type = 'document'
            AND source_id = $documentId
        ");

        $content = '';

        switch (strtolower($doc['type'])) {

            case 'txt':
            case 'html':
                $content = file_get_contents($filePath);
                break;

            case 'pdf':
                $content = self::extractPdfText($filePath);
                break;

            case 'docx':
                $content = self::extractDocxText($filePath);
                break;

            default:
                throw new Exception('File type extraction not implemented yet.');
        }

        if (empty(trim($content))) {
            throw new Exception('Empty or unreadable document.');
        }

        $content = strip_tags($content);
        $content = preg_replace('/\s+/', ' ', $content);

        $chunks = self::chunkText($content, 800);

        foreach ($chunks as $index => $chunk) {

            $embedding = AichatbotAiService::generateEmbedding($chunk);

            if (!$embedding) {
                throw new Exception('Skipping chunk — Embedding generation failed');
            }

            $metadata = [
                'title'       => $doc['title'],
                'section'     => 'Section ' . ($index + 1),
                'chunk_index' => $index,
                'file_type'   => $doc['type'],
                'created_at'  => date('Y-m-d H:i:s')
            ];

            sql_query("
                INSERT INTO ai_chunks (source_type,source_id,content,embedding,metadata)
                VALUES (
                    'document',
                    $documentId,
                    '" . sanitizeData($chunk) . "',
                    '" . sanitizeData(json_encode($embedding)) . "',
                    '" . sanitizeData(json_encode($metadata)) . "'
                )
            ");
        }

        sql_query("
            UPDATE ai_documents 
            SET status = 'indexed'
            WHERE id = $documentId
        ");
    }

    /* ============================
       PDF EXTRACTION
    ============================ */

    private static function extractPdfText(string $filePath): string
    {
        try {
            $parser = new Parser();
            $pdf = $parser->parseFile($filePath);
            return $pdf->getText();
        } catch (Exception $e) {
            throw new Exception('PDF extraction failed: ' . $e->getMessage());
        }
    }

    /* ============================
       DOCX EXTRACTION
    ============================ */

    private static function extractDocxText(string $filePath): string
    {
        try {
            $phpWord = IOFactory::load($filePath);

            $text = '';

            foreach ($phpWord->getSections() as $section) {
                foreach ($section->getElements() as $element) {

                    $text .= self::extractElementText($element);
                }
            }

            return $text;

        } catch (Exception $e) {
            throw new Exception('DOCX extraction failed: ' . $e->getMessage());
        }
    }

    private static function extractElementText($element): string
    {
        if ($element instanceof \PhpOffice\PhpWord\Element\Text) {
            return $element->getText() . ' ';
        }

        if ($element instanceof \PhpOffice\PhpWord\Element\TextRun) {
            $text = '';
            foreach ($element->getElements() as $child) {
                $text .= self::extractElementText($child);
            }

            return $text;
        }

        if ($element instanceof \PhpOffice\PhpWord\Element\Table) {
            $text = '';
            foreach ($element->getRows() as $row) {
                foreach ($row->getCells() as $cell) {
                    foreach ($cell->getElements() as $child) {
                        $text .= self::extractElementText($child);
                    }
                }
            }

            return $text;
        }

        return '';
    }


    /* ============================
       SMART CHUNKING
    ============================ */

    private static function chunkText(string $text, int $chunkSize = 800): array
    {
        $chunks = [];

        while (strlen($text) > $chunkSize) {

            $chunk = substr($text, 0, $chunkSize);

            $lastPeriod = strrpos($chunk, '.');
            if ($lastPeriod !== false && $lastPeriod > 400) {
                $chunk = substr($chunk, 0, $lastPeriod + 1);
            }

            $chunks[] = trim($chunk);

            $text = substr($text, strlen($chunk));
        }

        if (!empty(trim($text))) {
            $chunks[] = trim($text);
        }

        return $chunks;
    }


}
