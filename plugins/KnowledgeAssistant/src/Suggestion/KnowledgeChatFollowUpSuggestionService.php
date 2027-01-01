<?php

namespace Plugin\KnowledgeAssistant\Suggestion;

use Plugin\KnowledgeAssistant\Repository\KnowledgeChatChunkRepository;

final class KnowledgeChatFollowUpSuggestionService
{
    public function getSuggestions(array $ranked, string $question, int $limit = 3): array
    {
        if (!$ranked) return [];
        $sourceItemId = (int)($ranked[0]['knowledge_item_id'] ?? 0);
        if ($sourceItemId <= 0) return [];
        $current = $this->normalize($question); $queryTerms = $this->terms($question); $seen = []; $scored = [];
        foreach ((new KnowledgeChatChunkRepository())->followUpCandidatesForItem($sourceItemId, 40) as $row) {
            $candidate = trim((string)$row['title']); $normalized = $this->normalize($candidate);
            if ($candidate === '' || $normalized === $current || isset($seen[$normalized]) || !\Plugin\KnowledgeAssistant\Learner\Audience::suits($candidate)) continue;
            $seen[$normalized] = true;
            $overlap = count(array_intersect($queryTerms, $this->terms($candidate)));
            $score = $overlap * 4 + ($row['chunk_type'] === 'faq' ? 2 : 1);
            if ($score < 5) continue;
            $scored[] = ['question' => $row['chunk_type'] === 'faq' ? $candidate : 'What does the ' . $candidate . ' section say?', '_score' => $score];
        }
        usort($scored, static function (array $a, array $b): int { return $b['_score'] <=> $a['_score']; });
        return array_map(static function (array $candidate): array { unset($candidate['_score']); return $candidate; }, array_slice($scored, 0, max(1, min(3, $limit))));
    }

    private function normalize(string $value): string { return trim((string)preg_replace('/[^\pL\pN]+/u', ' ', mb_strtolower($value))); }

    private function terms(string $value): array
    {
        $stop = ['a','an','and','are','can','do','for','from','how','i','in','is','it','my','of','on','our','the','to','what','where','with'];
        return array_values(array_unique(array_filter(explode(' ', $this->normalize($value)), static function (string $term) use ($stop): bool { return mb_strlen($term) > 2 && !in_array($term, $stop, true); })));
    }
}
