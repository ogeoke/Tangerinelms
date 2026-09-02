<?php

namespace Plugin\KnowledgeAssistant\Analytics;

use Plugin\KnowledgeAssistant\Repository\KnowledgeUnansweredQuestionRepository;

final class KnowledgeUnansweredQuestionService
{
    public function record(string $question, array $confidence, array $ranked): void
    {
        $normalized = mb_strtolower(trim((string)preg_replace('/[^\pL\pN+#.-]+/u', ' ', $question)));
        $normalized = mb_substr($normalized, 0, 190);
        if ($normalized === '') return;
        $best = $ranked[0] ?? null;
        (new KnowledgeUnansweredQuestionRepository())->record($normalized, mb_substr(trim($question), 0, 500), (string)$confidence['level'], $best ? (int)$best['knowledge_item_id'] : null, $best ? (float)$best['score'] : null);
    }
}
