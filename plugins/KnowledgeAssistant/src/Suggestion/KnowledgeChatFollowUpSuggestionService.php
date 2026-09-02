<?php

namespace Plugin\KnowledgeAssistant\Suggestion;

use Plugin\KnowledgeAssistant\Repository\KnowledgeChatChunkRepository;

final class KnowledgeChatFollowUpSuggestionService
{
    public function getSuggestions(array $ranked, string $question, int $limit = 3): array
    {
        $itemIds = [];
        foreach ($ranked as $chunk) $itemIds[(int)$chunk['knowledge_item_id']] = true;
        if (!$itemIds) return [];
        $normalizedCurrent = $this->normalize($question); $seen = []; $result = [];
        foreach ((new KnowledgeChatChunkRepository())->faqQuestionsForItems(array_keys($itemIds), 20) as $faq) {
            $candidate = trim((string)$faq['title']); $normalized = $this->normalize($candidate);
            if ($candidate === '' || $normalized === $normalizedCurrent || isset($seen[$normalized])) continue;
            $seen[$normalized] = true; $result[] = ['question' => $candidate];
            if (count($result) >= max(1, min(3, $limit))) break;
        }
        return $result;
    }

    private function normalize(string $value): string { return trim((string)preg_replace('/[^\pL\pN]+/u', ' ', mb_strtolower($value))); }
}
