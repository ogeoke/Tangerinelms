<?php

namespace Plugin\KnowledgeAssistant\Retrieval;

final class KnowledgeChatContextBuilder
{
    public function build(array $rankedChunks, int $sourceLimit = 8, int $maxCharacters = 14000): array
    {
        $rankedChunks = $this->relevantChunks($rankedChunks);
        $context = []; $sources = []; $seen = []; $used = 0;
        foreach ($rankedChunks as $chunk) {
            $fingerprint = hash('sha256', mb_strtolower(trim($chunk['title'] . ' ' . $chunk['content'])));
            if (isset($seen[$fingerprint])) continue;
            $itemId = (int)$chunk['knowledge_item_id'];
            $sourceKey = $itemId . '|' . $this->normalize((string)($chunk['title'] ?? ''));
            if (!isset($sources[$sourceKey]) && count($sources) >= $sourceLimit) continue;
            $block = '[Source ' . $itemId . ": " . $chunk['source_title'] . "]\n" . (!empty($chunk['filename']) ? 'Document: ' . $chunk['filename'] . "\n" : '') . "Section: " . $chunk['title'] . "\n" . trim($chunk['content']);
            if ($used + mb_strlen($block) > $maxCharacters) continue;
            $seen[$fingerprint] = true; $used += mb_strlen($block); $context[] = $block;
            if (!isset($sources[$sourceKey])) {
                $sources[$sourceKey] = ['id' => $itemId, 'title' => $chunk['source_title'], 'section' => $chunk['title'], 'type' => !empty($chunk['extension']) ? strtoupper($chunk['extension']) : $chunk['chunk_type'], 'url' => $chunk['source_url'], 'score' => (float)($chunk['score'] ?? 0)];
            }
        }
        return ['context' => implode("\n\n---\n\n", $context), 'sources' => array_values($sources), 'chunks' => count($context)];
    }

    private function relevantChunks(array $chunks): array
    {
        if (!$chunks) return [];
        usort($chunks, static function (array $a, array $b): int { return ((float)($b['score'] ?? 0)) <=> ((float)($a['score'] ?? 0)); });
        $topScore = (float)($chunks[0]['score'] ?? 0);
        $topItem = (int)($chunks[0]['knowledge_item_id'] ?? 0);
        $minimum = max(4.0, $topScore * .5);
        $otherItemMinimum = max($minimum, $topScore * .8);
        return array_values(array_filter($chunks, static function (array $chunk) use ($topItem, $minimum, $otherItemMinimum): bool {
            $score = (float)($chunk['score'] ?? 0);
            return $score >= ((int)($chunk['knowledge_item_id'] ?? 0) === $topItem ? $minimum : $otherItemMinimum);
        }));
    }

    private function normalize(string $value): string
    {
        return trim((string)preg_replace('/[^\pL\pN]+/u', ' ', mb_strtolower($value)));
    }
}
