<?php

namespace Plugin\KnowledgeAssistant\Indexing;

use Plugin\KnowledgeRepository\KnowledgeService;
use Plugin\KnowledgeAssistant\Repository\KnowledgeChatChunkRepository;

final class KnowledgeChatIndexer
{
    private $knowledge;
    private $chunks;
    private $extractor;
    private $embeddings;

    public function __construct(?KnowledgeService $knowledge = null, ?KnowledgeChatChunkRepository $chunks = null, ?KnowledgeFileTextExtractorInterface $extractor = null, ?KnowledgeChatEmbeddingIndexer $embeddings = null)
    {
        $this->embeddings = $embeddings ?: new KnowledgeChatEmbeddingIndexer();
        $this->knowledge = $knowledge ?: KnowledgeService::getInstance();
        $this->chunks = $chunks ?: new KnowledgeChatChunkRepository();
        $this->extractor = $extractor ?: new KnowledgeFileTextExtractor();
    }

    /**
     * @param bool $embed also make the embeddings (for search by meaning) of the item's new or changed chunks; a rebuild
     *                    turns this off and makes them all at the end, in batches
     */
    public function reindexItem(int $knowledgeItemId, bool $embed = true): bool
    {
        if ($knowledgeItemId <= 0) {
            return false;
        }
        $item = $this->knowledge->getVisibleItem($knowledgeItemId, false);
        if ($item === null) {
            return $this->removeItem($knowledgeItemId);
        }
        $ok = $this->chunks->replaceItem($knowledgeItemId, $this->buildChunks($item));
        if ($ok && $embed) {
            $this->embeddings->embedMissing(10.0, $knowledgeItemId);
        }

        return $ok;
    }

    public function removeItem(int $knowledgeItemId): bool
    {
        return $knowledgeItemId > 0 && $this->chunks->removeItem($knowledgeItemId);
    }

    public function rebuildIndex(): array
    {
        $this->chunks->clear();
        $result = $this->indexAllEligibleItems();
        $this->embeddings->purge();
        $result['embeddings'] = $this->embeddings->embedMissing(20.0);

        return $result;
    }

    public function indexAllEligibleItems(): array
    {
        $indexed = 0;
        $failed = [];
        $start = 0;
        do {
            $page = $this->knowledge->listItems(['public_only' => true], $start, 100, 'id', 'asc');
            foreach ($page['rows'] as $item) {
                try {
                    $this->reindexItem((int)$item['id'], false) ? ++$indexed : $failed[] = (int)$item['id'];
                } catch (\Throwable $e) {
                    $failed[] = (int)$item['id'];
                }
            }
            $start += count($page['rows']);
        } while ($start < (int)$page['total'] && $page['rows']);
        return ['indexed' => $indexed, 'failed' => $failed, 'stats' => $this->chunks->stats()];
    }

    private function buildChunks(array $item): array
    {
        $chunks = [];
        $tags = array_column($item['tags'] ?? [], 'name');
        $trail = $item['category_id'] ? $this->knowledge->getCategoryBreadcrumbs((int)$item['category_id']) : [];
        $categories = array_column($trail, 'name');
        if (!$categories && !empty($item['category_name'])) {
            $categories[] = $item['category_name'];
        }
        $summary = implode("\n", array_filter([
            'Title: ' . $item['title'], 'Type: ' . ucfirst($item['type']),
            $categories ? 'Category: ' . implode(' > ', $categories) : '',
            $tags ? 'Tags: ' . implode(', ', $tags) : '', $this->plain((string)$item['summary']),
        ]));
        $chunks[] = $this->chunk($item, 'item_summary', (string)$item['title'], $summary, null, null, null, 0, ['tags' => $tags, 'categories' => $categories]);

        foreach ($item['contents'] ?? [] as $content) {
            $type = (string)$content['content_type'];
            $title = trim((string)$content['title']) ?: (string)$item['title'];
            if ($type === KnowledgeService::CONTENT_FAQ) {
                foreach ($content['faq_items'] ?? [] as $faq) {
                    $text = $this->plain((string)$faq['answer']);
                    $chunks[] = $this->chunk($item, 'faq', (string)$faq['question'], $text, (int)$content['id'], (int)$faq['id'], null, (int)$faq['sort_order'], ['section' => $title, 'tags' => $tags, 'categories' => $categories]);
                }
                continue;
            }
            if ($type === KnowledgeService::CONTENT_HTML) {
                foreach ($this->split($this->plain((string)$content['content'])) as $part => $text) {
                    $chunks[] = $this->chunk($item, 'rich_text', $title, $text, (int)$content['id'], null, null, (int)$content['sort_order'] + $part, ['section' => $title]);
                }
                continue;
            }
            $mapped = ['file' => 'file', 'link' => 'link', 'video' => 'video'][$type] ?? $type;
            $details = array_filter([$this->plain((string)$content['description']), $type === 'link' ? (string)$content['content'] : '', $type === 'video' ? 'Source: ' . (string)$content['source_type'] . ' ' . (string)$content['content'] : '']);
            $chunks[] = $this->chunk($item, $mapped, $title, implode("\n", $details), (int)$content['id'], null, null, (int)$content['sort_order'], ['section' => $title]);
        }
        $seenFiles = [];
        foreach ($item['attachments'] ?? [] as $attachment) {
            $extension = strtolower((string)pathinfo($attachment['original_filename'], PATHINFO_EXTENSION));
            $fileKey = (string)($attachment['storage_path'] ?? '') . '/' . (string)($attachment['stored_filename'] ?? '');
            if (isset($seenFiles[$fileKey])) continue;
            $seenFiles[$fileKey] = true;
            $text = '';
            $error = null;
            if ($this->extractor->supports($attachment)) {
                try {
                    $text = $this->extractor->extract($attachment);
                } catch (\Throwable $e) {
                    $error = $e->getMessage();
                    require_once _base_ . '/lib/logging/ApplicationLogger.php';
                    \ApplicationLogger::logError('Knowledge Assistant file extraction failed.', [
                        'component' => 'knowledgeassistant',
                        'operation' => 'extract_attachment',
                        'knowledge_item_id' => (int)$item['id'],
                        'attachment_id' => (int)$attachment['id'],
                        'filename' => (string)$attachment['original_filename'],
                        'mime_type' => (string)$attachment['mime_type'],
                        'extension' => $extension,
                        'extractor' => method_exists($this->extractor, 'getLastExtractor') ? $this->extractor->getLastExtractor() : get_class($this->extractor),
                        'exception_class' => get_class($e),
                        'exception_message' => $e->getMessage(),
                    ]);
                }
            }
            $parts = $text !== '' ? $this->splitDocument($text, (string)$attachment['original_filename']) : [];
            if (!$parts) $parts[] = ['heading' => (string)$attachment['original_filename'], 'text' => 'Filename: ' . $attachment['original_filename'] . "\nFile type: " . ($attachment['mime_type'] ?: $extension)];
            foreach ($parts as $part => $fileChunk) {
                $metadata = ['section' => $fileChunk['heading'], 'filename' => $attachment['original_filename'], 'extension' => $extension, 'mime_type' => $attachment['mime_type'], 'chunk_index' => $part, 'extraction_status' => $error === null && $text !== '' ? 'success' : ($error ? 'failed' : 'unsupported'), 'extractor' => method_exists($this->extractor, 'getLastExtractor') ? $this->extractor->getLastExtractor() : null];
                if ($error !== null) $metadata['extraction_error'] = mb_substr($error, 0, 500);
                $chunks[] = $this->chunk($item, 'file', $fileChunk['heading'], $fileChunk['text'], $attachment['content_id'] ?: null, null, (int)$attachment['id'], 1000 + ((int)$attachment['id'] * 100) + $part, $metadata);
            }
        }
        return array_values(array_filter($chunks, static function (array $chunk): bool { return trim($chunk['content']) !== ''; }));
    }

    private function chunk(array $item, string $type, string $title, string $content, ?int $contentId, ?int $faqId, ?int $attachmentId, int $sort, array $metadata): array
    {
        return ['knowledge_item_id' => (int)$item['id'], 'content_id' => $contentId, 'faq_item_id' => $faqId, 'attachment_id' => $attachmentId, 'chunk_type' => $type, 'title' => $title, 'content' => trim($content), 'sort_order' => $sort, 'metadata' => array_merge($metadata, ['source_title' => $item['title'], 'slug' => $item['slug'], 'type' => $item['type'], 'source_url' => 'index.php?r=lms/knowledgerepo/view&id=' . (int)$item['id']])];
    }

    private function plain(string $html): string
    {
        $html = preg_replace('#<(br|/p|/div|/h[1-6]|/li)>#i', "\n", $html);
        $text = html_entity_decode(strip_tags((string)$html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[ \t]+/', ' ', $text);
        return trim((string)preg_replace('/\n{3,}/', "\n\n", $text));
    }

    private function split(string $text, int $max = 1800): array
    {
        if (mb_strlen($text) <= $max) return [$text];
        $parts = preg_split('/\n\s*\n/', $text) ?: [$text];
        $chunks = []; $current = '';
        foreach ($parts as $part) {
            if ($current !== '' && mb_strlen($current . "\n\n" . $part) > $max) { $chunks[] = $current; $current = ''; }
            while (mb_strlen($part) > $max) { $chunks[] = mb_substr($part, 0, $max); $part = mb_substr($part, $max); }
            $current .= ($current === '' ? '' : "\n\n") . $part;
        }
        if ($current !== '') $chunks[] = $current;
        return $chunks;
    }

    private function splitDocument(string $text, string $fallbackTitle): array
    {
        $sections = []; $heading = $fallbackTitle; $body = '';
        foreach (preg_split('/\n/', $text) ?: [] as $line) {
            if (strpos($line, '[[HEADING]]') === 0) {
                if (trim($body) !== '') $sections[] = ['heading' => $heading, 'text' => trim($body)];
                $heading = trim(substr($line, 11)) ?: $fallbackTitle; $body = '';
                continue;
            }
            $body .= ($body === '' ? '' : "\n") . $line;
        }
        if (trim($body) !== '') $sections[] = ['heading' => $heading, 'text' => trim($body)];
        if (!$sections && trim($text) !== '') $sections[] = ['heading' => $fallbackTitle, 'text' => trim($text)];
        $result = [];
        foreach ($sections as $section) {
            foreach ($this->split($section['text']) as $part) $result[] = ['heading' => $section['heading'], 'text' => $section['heading'] . "\n" . $part];
        }
        return $result;
    }
}
