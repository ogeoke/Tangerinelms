<?php

use Plugin\KnowledgeAssistant\Indexing\KnowledgeChatIndexer;

\Plugin\KnowledgeAssistant\Plugin::bootstrap();

Events::listen('knowledge.repository.changed', static function ($event): void {
    try {
        $action = (string)($event['action'] ?? 'update');
        $itemId = (int)($event['knowledge_item_id'] ?? 0);
        $indexer = new KnowledgeChatIndexer();
        if ($action === 'delete') {
            $indexer->removeItem($itemId);
        } elseif ($itemId > 0) {
            $indexer->reindexItem($itemId);
        }
    } catch (\Throwable $e) {
        if (class_exists('Log')) {
            \Log::add('Knowledge Assistant indexing failed: ' . $e->getMessage(), 'knowledgeassistant');
        }
    }
});

Events::listen('knowledge.repository.rebuild', static function (): void {
    try {
        (new KnowledgeChatIndexer())->rebuildIndex();
    } catch (\Throwable $e) {
        if (class_exists('Log')) {
            \Log::add('Knowledge Assistant rebuild failed: ' . $e->getMessage(), 'knowledgeassistant');
        }
    }
});
