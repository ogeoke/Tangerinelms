<?php

defined('IN_FORMA') or exit('Direct access is forbidden');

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

        $content = '';

        switch ($doc['type']) {

            case 'txt':
            case 'html':
                $content = file_get_contents($filePath);
                break;

            default:
                throw new Exception('File type extraction not implemented yet.');
        }

        if (empty($content)) {
            throw new Exception('Empty document.');
        }

        // Simple chunking (500 characters)
        $chunks = str_split($content, 500);

        foreach ($chunks as $chunk) {
            sql_query("
                INSERT INTO ai_chunks (document_id, content, embedding, metadata)
                VALUES (
                    $documentId,
                    '" . sanitizeData($chunk) . "',
                    '',
                    NULL
                )
            ");
        }

        sql_query("
            UPDATE ai_documents 
            SET status = 'indexed'
            WHERE id = $documentId
        ");
    }
}
