<?php

namespace Plugin\KnowledgeAssistant\Indexing;

use Plugin\KnowledgeAssistant\Core\Text\FileTextExtractor;

/**
 * Reads the text of a Knowledge Repository attachment. The reading itself (docx, pdf, txt, csv) is done by the Knowledge AI Assistant; this class
 * only finds the attachment inside the Knowledge Repository storage and refuses anything outside it.
 */
final class KnowledgeFileTextExtractor implements KnowledgeFileTextExtractorInterface
{
    private $lastExtractor = null;

    public function supports(array $attachment): bool
    {
        return FileTextExtractor::isSupported($this->extension($attachment));
    }

    public function extract(array $attachment): string
    {
        $this->lastExtractor = null;
        $reader = new FileTextExtractor($this->storageDirectory($attachment));
        $text = $reader->extract($attachment);
        $this->lastExtractor = $reader->getLastExtractor();

        return $text;
    }

    public function getLastExtractor(): ?string
    {
        return $this->lastExtractor;
    }

    private function storageDirectory(array $attachment): string
    {
        if (function_exists('fsMethod') && fsMethod()) {
            throw new \RuntimeException('Remote file extraction is not available for this storage driver.');
        }
        $base = realpath(rtrim(_files_, '/\\') . \Plugin\KnowledgeRepository\KnowledgeAttachmentManager::BASE_STORAGE_PATH);
        $directory = realpath(rtrim(_files_, '/\\') . '/' . trim((string)($attachment['storage_path'] ?? ''), '/\\'));
        if ($base === false || $directory === false || ($directory !== $base && strpos($directory, $base . DIRECTORY_SEPARATOR) !== 0)) {
            throw new \RuntimeException('The Knowledge Repository file is missing or outside its storage directory.');
        }

        return $directory;
    }

    private function extension(array $attachment): string
    {
        return strtolower((string)pathinfo((string)($attachment['original_filename'] ?? $attachment['stored_filename'] ?? ''), PATHINFO_EXTENSION));
    }
}
