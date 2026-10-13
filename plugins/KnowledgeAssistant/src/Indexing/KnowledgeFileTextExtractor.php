<?php

namespace Plugin\KnowledgeAssistant\Indexing;

final class KnowledgeFileTextExtractor implements KnowledgeFileTextExtractorInterface
{
    private const SUPPORTED = ['docx', 'pdf', 'txt', 'csv'];
    private $lastExtractor = null;
    private $baseDirectory;

    /** @param string|null $baseDirectory read files from this directory instead of the Knowledge Repository storage (the course help reads lesson files) */
    public function __construct(?string $baseDirectory = null)
    {
        $this->baseDirectory = $baseDirectory;
    }

    public function supports(array $attachment): bool
    {
        return in_array($this->extension($attachment), self::SUPPORTED, true);
    }

    public function extract(array $attachment): string
    {
        $this->lastExtractor = null;
        $path = $this->localPath($attachment);
        $extension = $this->extension($attachment);
        if (!in_array($extension, self::SUPPORTED, true)) {
            throw new \RuntimeException('Unsupported file type: ' . $extension);
        }

        if ($extension === 'docx') { $this->lastExtractor = 'docx'; return $this->docx($path); }
        if ($extension === 'pdf') return $this->pdf($path);

        $text = file_get_contents($path);
        if ($text === false) throw new \RuntimeException('The file could not be read.');
        $this->lastExtractor = $extension;
        return $this->normalize($text);
    }

    public function getLastExtractor(): ?string
    {
        return $this->lastExtractor;
    }

    private function localPath(array $attachment): string
    {
        if (function_exists('fsMethod') && fsMethod()) {
            throw new \RuntimeException('Remote file extraction is not available for this storage driver.');
        }
        if ($this->baseDirectory !== null) {
            $base = realpath($this->baseDirectory);
            $candidate = rtrim($this->baseDirectory, '/\\') . '/' . basename((string)($attachment['stored_filename'] ?? ''));
        } else {
            $base = realpath(rtrim(_files_, '/\\') . \Plugin\KnowledgeRepository\KnowledgeAttachmentManager::BASE_STORAGE_PATH);
            $candidate = rtrim(_files_, '/\\') . '/' . trim((string)($attachment['storage_path'] ?? ''), '/\\') . '/' . basename((string)($attachment['stored_filename'] ?? ''));
        }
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
        $smalotError = null;
        if (class_exists(\Smalot\PdfParser\Parser::class)) {
            try {
                $parser = new \Smalot\PdfParser\Parser();
                $text = $this->normalize((string)$parser->parseFile($path)->getText());
                if ($text !== '') {
                    $this->lastExtractor = 'smalot';
                    return $text;
                }
                $smalotError = 'No extractable text found. The PDF may be scanned or image-based.';
            } catch (\Throwable $e) {
                $smalotError = $e->getMessage();
            }
        } else {
            $smalotError = 'Knowledge Assistant PDF parser dependency is not installed. Run Composer install in plugins/KnowledgeAssistant.';
        }

        $binary = $this->pdfToTextBinary();
        if ($binary !== null && function_exists('exec')) {
            $output = []; $code = 1;
            $nullDevice = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
            exec(escapeshellarg($binary) . ' -layout -nopgbrk ' . escapeshellarg($path) . ' - 2>' . $nullDevice, $output, $code);
            $text = $this->normalize(implode("\n", $output));
            if ($code === 0 && $text !== '') {
                $this->lastExtractor = 'pdftotext';
                return $text;
            }
        }

        $this->lastExtractor = class_exists(\Smalot\PdfParser\Parser::class) ? 'smalot' : 'unavailable';
        throw new \RuntimeException($smalotError ?: 'No extractable text found. The PDF may be scanned or image-based.');
    }

    private function pdfToTextBinary(): ?string
    {
        $names = PHP_OS_FAMILY === 'Windows' ? ['pdftotext.exe', 'pdftotext'] : ['pdftotext'];
        $candidates = ['/usr/local/bin/pdftotext', '/usr/bin/pdftotext', '/bin/pdftotext'];
        foreach (explode(PATH_SEPARATOR, (string)getenv('PATH')) as $directory) {
            foreach ($names as $name) $candidates[] = rtrim($directory, '/\\') . DIRECTORY_SEPARATOR . $name;
        }
        foreach (array_unique($candidates) as $candidate) {
            if ($candidate !== '' && is_file($candidate) && is_executable($candidate)) return $candidate;
        }
        return null;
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
