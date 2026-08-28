<?php

namespace Plugin\KnowledgeAssistant\Retrieval;

final class KnowledgeChatContextBuilder
{
    public function build(array $rankedChunks, int $sourceLimit = 8, int $maxCharacters = 14000): array
    {
        $context = []; $sources = []; $seen = []; $used = 0;
        foreach ($rankedChunks as $chunk) {
            $fingerprint = hash('sha256', mb_strtolower(trim($chunk['title'] . ' ' . $chunk['content'])));
            if (isset($seen[$fingerprint])) continue;
            $itemId = (int)$chunk['knowledge_item_id'];
            if (!isset($sources[$itemId]) && count($sources) >= $sourceLimit) continue;
            $block = '[Source ' . $itemId . ": " . $chunk['source_title'] . "]\nSection: " . $chunk['title'] . "\n" . trim($chunk['content']);
            if ($used + mb_strlen($block) > $maxCharacters) continue;
            $seen[$fingerprint] = true; $used += mb_strlen($block); $context[] = $block;
            if (!isset($sources[$itemId])) {
                $sources[$itemId] = ['id' => $itemId, 'title' => $chunk['source_title'], 'section' => $chunk['title'], 'type' => $chunk['chunk_type'], 'url' => $chunk['source_url']];
            }
        }
        return ['context' => implode("\n\n---\n\n", $context), 'sources' => array_values($sources), 'chunks' => count($context)];
    }
}
