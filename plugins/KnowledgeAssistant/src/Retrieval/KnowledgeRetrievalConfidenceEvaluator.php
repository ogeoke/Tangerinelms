<?php

namespace Plugin\KnowledgeAssistant\Retrieval;

use Plugin\KnowledgeAssistant\Support\Settings;

final class KnowledgeRetrievalConfidenceEvaluator
{
    public function evaluate(string $query, array $ranked): array
    {
        $top = (float)($ranked[0]['score'] ?? 0);
        $second = (float)($ranked[1]['score'] ?? 0);
        $exactFaq = isset($ranked[0]) && $ranked[0]['chunk_type'] === 'faq' && $this->normalize($ranked[0]['title']) === $this->normalize($query);
        $exactHeading = isset($ranked[0]) && $this->normalize($ranked[0]['title']) === $this->normalize($query);
        $high = Settings::int('confidence_high', 26, 10, 100);
        $medium = Settings::int('confidence_medium', 14, 4, $high);
        $related = Settings::int('confidence_related', 4, 1, $medium);
        if (!$ranked || $top < $related) $level = 'none';
        elseif ($exactFaq || $exactHeading || $top >= $high) $level = 'high';
        elseif ($top >= $medium || ($top >= $related && $top - $second >= 8)) $level = 'medium';
        else $level = 'low';
        return ['level' => $level, 'score' => min(1, $top / max(1, $high)), 'top_score' => $top, 'score_gap' => max(0, $top - $second), 'result_count' => count($ranked), 'exact_faq' => $exactFaq, 'exact_heading' => $exactHeading];
    }

    private function normalize(string $value): string { return trim((string)preg_replace('/[^\pL\pN]+/u', ' ', mb_strtolower($value))); }
}
