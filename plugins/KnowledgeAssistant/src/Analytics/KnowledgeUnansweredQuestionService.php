<?php

namespace Plugin\KnowledgeAssistant\Analytics;

use Plugin\KnowledgeAssistant\Repository\KnowledgeUnansweredQuestionRepository;
use Plugin\KnowledgeRepository\KnowledgeTenantScope;

final class KnowledgeUnansweredQuestionService
{
    /** Records a gap under the asking user's tenant (0: the main site, and always outside cloud mode). */
    public function record(int $userId, string $question, array $confidence, array $ranked): void
    {
        $normalized = mb_strtolower(trim((string)preg_replace('/[^\pL\pN+#.-]+/u', ' ', $question)));
        $normalized = mb_substr($normalized, 0, 190);
        if ($normalized === '') return;
        $best = $ranked[0] ?? null;
        $tenantId = (int)KnowledgeTenantScope::asUser($userId, static function (): ?int { return KnowledgeTenantScope::tenantId(); });
        (new KnowledgeUnansweredQuestionRepository())->record($tenantId, $normalized, mb_substr(trim($question), 0, 500), (string)$confidence['level'], $best ? (int)$best['knowledge_item_id'] : null, $best ? (float)$best['score'] : null);
    }

    public function getCreateContext(int $unansweredQuestionId): ?array
    {
        $record = (new KnowledgeUnansweredQuestionRepository())->find($unansweredQuestionId);
        if (!$record || !in_array($record['status'], ['open', 'reviewing'], true)) return null;
        return ['id' => (int)$record['id'], 'question' => (string)$record['sample_question']];
    }

    public function linkCreatedKnowledge(int $unansweredQuestionId, int $knowledgeItemId, string $knowledgeStatus, int $adminUserId): bool
    {
        $repository = new KnowledgeUnansweredQuestionRepository();
        $record = $repository->find($unansweredQuestionId);
        if (!$record || !in_array($record['status'], ['open', 'reviewing'], true) || $knowledgeItemId <= 0) return false;
        return $knowledgeStatus === 'published'
            ? $repository->resolveWithKnowledge($unansweredQuestionId, $knowledgeItemId, $adminUserId)
            : $repository->linkForReview($unansweredQuestionId, $knowledgeItemId);
    }

    public function resolvePublishedKnowledge(int $knowledgeItemId, int $adminUserId): bool
    {
        return $knowledgeItemId > 0 && (new KnowledgeUnansweredQuestionRepository())->resolveLinkedPublished($knowledgeItemId, $adminUserId);
    }

    /** @return array{unlinked:int,reopened:int} */
    public function handleDeletedKnowledge(int $knowledgeItemId): array
    {
        if ($knowledgeItemId <= 0) return ['unlinked' => 0, 'reopened' => 0];
        return (new KnowledgeUnansweredQuestionRepository())->unlinkDeletedKnowledge($knowledgeItemId);
    }

    /** @return array{unlinked:int,reopened:int} */
    public function repairStaleKnowledgeLinks(): array
    {
        return (new KnowledgeUnansweredQuestionRepository())->repairStaleKnowledgeLinks();
    }
}
