<?php

namespace Plugin\KnowledgeAssistant\Indexing;

final class KnowledgeFileTextExtractor implements KnowledgeFileTextExtractorInterface
{
    private const SUPPORTED = ['docx', 'pdf', 'txt', 'csv'];

    public function supports(array $attachment): bool
    {
        return in_array($this->extension($attachment), self::SUPPORTED, true);
    }

    public function extract(array $attachment): string
    {
        $path = $this->localPath($attachment);
        $extension = $this->extension($attachment);
        if (!in_array($extension, self::SUPPORTED, true)) {
            throw new \RuntimeException('Unsupported file type: ' . $extension);
        }

        if ($extension === 'docx') return $this->docx($path);
        if ($extension === 'pdf') return $this->pdf($path);

        $text = file_get_contents($path);
        if ($text === false) throw new \RuntimeException('The file could not be read.');
        return $this->normalize($text);
    }

    private function localPath(array $attachment): string
    {
        if (function_exists('fsMethod') && fsMethod()) {
            throw new \RuntimeException('Remote file extraction is not available for this storage driver.');
        }
        $base = realpath(rtrim(_files_, '/\\') . '/appLms/knowledgerepo');
        $candidate = rtrim(_files_, '/\\') . '/' . trim((string)($attachment['storage_path'] ?? ''), '/\\') . '/' . basename((string)($attachment['stored_filename'] ?? ''));
        $path = realpath($candidate);
        if ($base === false || $path === false || ($path !== $base && strpos($path, $base . DIRECTORY_SEPARATOR) !== 0) || !is_file($path)) {
            throw new \RuntimeException('The Knowledge Repository file is missing or outside its storage directory.');
        }
        return $path;
    }

    private function docx(string $path): string
    {
        if (!class_exists('ZipArchive')) throw new \RuntimeException('The PHP zip extension is required for DOCX extraction.');
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) throw new \RuntimeException('The DOCX package could not be opened.');
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        if (!is_string($xml) || $xml === '') throw new \RuntimeException('The DOCX document body is missing.');

        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$loaded) throw new \RuntimeException('The DOCX document body is invalid.');
        $xpath = new \DOMXPath($document);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $lines = [];
        foreach ($xpath->query('//w:body/w:p | //w:body/w:tbl//w:tr') as $node) {
            $values = [];
            foreach ($xpath->query('.//w:t | .//w:tab | .//w:br', $node) as $part) {
                $values[] = $part->localName === 't' ? $part->textContent : ($part->localName === 'tab' ? "\t" : "\n");
            }
            $line = trim(implode('', $values));
            if ($line === '') continue;
            $style = $node->localName === 'p' ? $xpath->evaluate('string(./w:pPr/w:pStyle/@w:val)', $node) : '';
            $outline = $node->localName === 'p' ? $xpath->evaluate('string(./w:pPr/w:outlineLvl/@w:val)', $node) : '';
            $lines[] = (preg_match('/^(heading|title)/i', $style) || $outline !== '') ? "\n[[HEADING]]" . $line . "\n" : $line;
        }
        $text = $this->normalize(implode("\n", $lines));
        if ($text === '') throw new \RuntimeException('The DOCX file contains no extractable text.');
        return $text;
    }

    private function pdf(string $path): string
    {
        $binary = null;
        foreach (['/usr/local/bin/pdftotext', '/usr/bin/pdftotext'] as $candidate) {
            if (is_executable($candidate)) { $binary = $candidate; break; }
        }
        if ($binary === null || !function_exists('exec')) throw new \RuntimeException('pdftotext is not available.');
        $output = []; $code = 1;
        exec(escapeshellarg($binary) . ' -layout -nopgbrk ' . escapeshellarg($path) . ' - 2>/dev/null', $output, $code);
        $text = $this->normalize(implode("\n", $output));
        if ($code !== 0 || $text === '') throw new \RuntimeException('The PDF contains no extractable text.');
        return $text;
    }

    private function normalize(string $text): string
    {
        $text = str_replace(["\r\n", "\r", "\0"], ["\n", "\n", ''], $text);
        $text = preg_replace('/[^\P{C}\n\t]/u', '', $text);
        $text = preg_replace('/[ \t]+/u', ' ', (string)$text);
        return trim((string)preg_replace('/\n{3,}/', "\n\n", (string)$text));
    }

    private function extension(array $attachment): string
    {
        return strtolower((string)pathinfo((string)($attachment['original_filename'] ?? $attachment['stored_filename'] ?? ''), PATHINFO_EXTENSION));
    }
}
