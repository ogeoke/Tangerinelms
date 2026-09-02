<?php

namespace Plugin\KnowledgeAssistant\Retrieval;

final class KnowledgeRelatedFallbackService
{
    public function fromRanked(array $ranked, int $limit): array
    {
        $items = [];
        foreach ($ranked as $chunk) {
            $id = (int)$chunk['knowledge_item_id'];
            if (isset($items[$id])) continue;
            $items[$id] = ['knowledge_item_id' => $id, 'title' => (string)$chunk['source_title'], 'type' => (string)$chunk['source_type'], 'category' => '', 'url' => (string)$chunk['source_url']];
            if (count($items) >= $limit) break;
        }
        return array_values($items);
    }
}
