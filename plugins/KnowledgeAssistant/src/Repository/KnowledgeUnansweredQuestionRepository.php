<?php

namespace Plugin\KnowledgeAssistant\Repository;

use Plugin\KnowledgeRepository\KnowledgeService;
use Plugin\KnowledgeRepository\KnowledgeTenantScope;

/**
 * Knowledge gaps, grouped per tenant: tenant_id is the asking user's tenant, 0 for the main site and for every
 * question outside cloud mode. A tenant admin sees only its tenant's gaps; the base Super Admin sees all of them.
 */
final class KnowledgeUnansweredQuestionRepository extends SqlRepository
{
    /** Gaps the viewer may see and change (no leading AND), '' when unrestricted. */
    public static function scopeSql(string $alias): string
    {
        if (!KnowledgeTenantScope::active() || KnowledgeTenantScope::isPlatformAdmin()) {
            return '';
        }

        return $alias . '.tenant_id = ' . (int)KnowledgeTenantScope::tenantId();
    }

    public function record(int $tenantId, string $normalized, string $sample, string $confidence, ?int $itemId, ?float $score): void
    {
        $existing = $this->row('SELECT id FROM knowledge_chat_unanswered WHERE tenant_id = ' . $tenantId . ' AND normalized_question = ' . $this->q($normalized));
        if ($existing) {
            sql_query('UPDATE knowledge_chat_unanswered SET occurrence_count = occurrence_count + 1, sample_question = ' . $this->q($sample) . ', last_confidence_level = ' . $this->q($confidence) . ', best_match_item_id = ' . ($itemId ?: 'NULL') . ', best_match_score = ' . ($score === null ? 'NULL' : (float)$score) . ', last_seen_at = ' . $this->now() . ', updated_at = ' . $this->now() . ' WHERE id = ' . (int)$existing['id']);
            return;
        }
        sql_query('INSERT INTO knowledge_chat_unanswered (tenant_id, normalized_question, sample_question, occurrence_count, last_confidence_level, best_match_item_id, best_match_score, first_seen_at, last_seen_at, status, created_at, updated_at) VALUES (' . $tenantId . ', ' . $this->q($normalized) . ', ' . $this->q($sample) . ', 1, ' . $this->q($confidence) . ', ' . ($itemId ?: 'NULL') . ', ' . ($score === null ? 'NULL' : (float)$score) . ', ' . $this->now() . ', ' . $this->now() . ", 'open', " . $this->now() . ', ' . $this->now() . ')');
    }

    public function list(array $filters = [], int $limit = 200): array
    {
        return $this->getPaginatedUnansweredQuestions($filters, 1, $limit)['items'];
    }

    /** @return array{items:array,total:int,page:int,per_page:int,last_page:int} */
    public function getPaginatedUnansweredQuestions(array $filters, int $page, int $perPage): array
    {
        $page = max(1, $page);
        $perPage = max(1, $perPage);
        $total = $this->countUnansweredQuestions($filters);
        $lastPage = max(1, (int)ceil($total / $perPage));
        $page = min($page, $lastPage);
        $offset = ($page - 1) * $perPage;
        $status = $this->validStatus($filters['status'] ?? '');
        $orderBy = in_array($status, ['resolved', 'ignored'], true)
            ? 'u.last_seen_at DESC'
            : "CASE WHEN u.status = 'open' THEN 0 WHEN u.status = 'reviewing' THEN 1 ELSE 2 END, u.occurrence_count DESC, u.last_seen_at DESC";
        // linked knowledge is named only when the viewer may see it, so no other tenant's title is ever shown
        $knowledge = KnowledgeService::getInstance();
        $sql = 'SELECT u.*, ki.title AS best_match_title, resolved_ki.title AS resolved_knowledge_title'
            . ' FROM knowledge_chat_unanswered u'
            . ' LEFT JOIN knowledge_items ki ON ki.id = u.best_match_item_id' . $this->scopeAnd($knowledge->adminScope('ki'))
            . ' LEFT JOIN knowledge_items resolved_ki ON resolved_ki.id = u.resolved_knowledge_item_id' . $this->scopeAnd($knowledge->adminScope('resolved_ki'))
            . $this->whereSql($filters)
            . ' ORDER BY ' . $orderBy . ' ' . sql_get_limit($perPage, $offset, true);

        return ['items' => $this->rows($sql), 'total' => $total, 'page' => $page, 'per_page' => $perPage, 'last_page' => $lastPage];
    }

    public function countUnansweredQuestions(array $filters = []): int
    {
        $row = $this->row('SELECT COUNT(*) AS total FROM knowledge_chat_unanswered u' . $this->whereSql($filters));
        return (int)($row['total'] ?? 0);
    }

    private function whereSql(array $filters): string
    {
        $where = [];
        $scope = self::scopeSql('u');
        if ($scope !== '') $where[] = $scope;
        $status = $this->validStatus($filters['status'] ?? '');
        $confidence = $this->validConfidence($filters['confidence'] ?? '');
        if ($status !== '') $where[] = 'u.status = ' . $this->q($status);
        if ($confidence !== '') $where[] = 'u.last_confidence_level = ' . $this->q($confidence);
        return $where ? ' WHERE ' . implode(' AND ', $where) : '';
    }

    private function validStatus($status): string
    {
        $status = (string)$status;
        return in_array($status, ['open', 'reviewing', 'resolved', 'ignored'], true) ? $status : '';
    }

    private function validConfidence($confidence): string
    {
        $confidence = (string)$confidence;
        return in_array($confidence, ['high', 'medium', 'low', 'none'], true) ? $confidence : '';
    }

    public function find(int $id): ?array
    {
        if ($id <= 0) return null;
        return $this->row('SELECT * FROM knowledge_chat_unanswered u WHERE u.id = ' . $id . $this->scopeAnd(self::scopeSql('u')));
    }

    public function linkForReview(int $id, int $knowledgeItemId): bool
    {
        $result = sql_query("UPDATE knowledge_chat_unanswered SET status = 'reviewing', resolved_knowledge_item_id = " . $knowledgeItemId . ', resolved_at = NULL, resolved_by = NULL, updated_at = ' . $this->now() . " WHERE id = " . $id . " AND status IN ('open','reviewing')");
        return (bool)$result && sql_affected_rows() > 0;
    }

    public function resolveWithKnowledge(int $id, int $knowledgeItemId, int $adminUserId): bool
    {
        $result = sql_query("UPDATE knowledge_chat_unanswered SET status = 'resolved', resolved_knowledge_item_id = " . $knowledgeItemId . ', resolved_at = ' . $this->now() . ', resolved_by = ' . ($adminUserId > 0 ? $adminUserId : 'NULL') . ', updated_at = ' . $this->now() . " WHERE id = " . $id . " AND status IN ('open','reviewing')");
        return (bool)$result && sql_affected_rows() > 0;
    }

    public function resolveLinkedPublished(int $knowledgeItemId, int $adminUserId): bool
    {
        return (bool)sql_query("UPDATE knowledge_chat_unanswered SET status = 'resolved', resolved_at = " . $this->now() . ', resolved_by = ' . ($adminUserId > 0 ? $adminUserId : 'NULL') . ', updated_at = ' . $this->now() . " WHERE resolved_knowledge_item_id = " . $knowledgeItemId . " AND status = 'reviewing'");
    }

    /** @return array{unlinked:int,reopened:int} */
    public function unlinkDeletedKnowledge(int $knowledgeItemId): array
    {
        $stats = $this->row("SELECT COUNT(*) AS unlinked, SUM(CASE WHEN status IN ('resolved','reviewing') THEN 1 ELSE 0 END) AS reopened FROM knowledge_chat_unanswered WHERE resolved_knowledge_item_id = " . $knowledgeItemId);
        $unlinked = (int)($stats['unlinked'] ?? 0);
        $reopened = (int)($stats['reopened'] ?? 0);
        if ($unlinked > 0) {
            $ok = sql_query("UPDATE knowledge_chat_unanswered SET status = CASE WHEN status IN ('resolved','reviewing') THEN 'open' ELSE status END, resolved_knowledge_item_id = NULL, resolved_at = NULL, resolved_by = NULL, updated_at = " . $this->now() . ' WHERE resolved_knowledge_item_id = ' . $knowledgeItemId);
            if (!$ok) throw new \RuntimeException('Unable to unlink deleted Knowledge from unanswered questions.');
        }
        return ['unlinked' => $unlinked, 'reopened' => $reopened];
    }

    /** @return array{unlinked:int,reopened:int} */
    public function repairStaleKnowledgeLinks(): array
    {
        $where = 'resolved_knowledge_item_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM knowledge_items ki WHERE ki.id = knowledge_chat_unanswered.resolved_knowledge_item_id)';
        $stats = $this->row("SELECT COUNT(*) AS unlinked, SUM(CASE WHEN status IN ('resolved','reviewing') THEN 1 ELSE 0 END) AS reopened FROM knowledge_chat_unanswered WHERE " . $where);
        $unlinked = (int)($stats['unlinked'] ?? 0);
        $reopened = (int)($stats['reopened'] ?? 0);
        if ($unlinked > 0) {
            $ok = sql_query("UPDATE knowledge_chat_unanswered SET status = CASE WHEN status IN ('resolved','reviewing') THEN 'open' ELSE status END, resolved_knowledge_item_id = NULL, resolved_at = NULL, resolved_by = NULL, updated_at = " . $this->now() . ' WHERE ' . $where);
            if (!$ok) throw new \RuntimeException('Unable to repair stale unanswered-question Knowledge links.');
        }
        return ['unlinked' => $unlinked, 'reopened' => $reopened];
    }

    public function updateStatus(int $id, string $status): bool
    {
        if (!in_array($status, ['open','reviewing','resolved','ignored'], true)) return false;
        if ($this->find($id) === null) return false;
        return (bool)sql_query('UPDATE knowledge_chat_unanswered SET status = ' . $this->q($status) . ', updated_at = ' . $this->now() . ' WHERE id = ' . $id);
    }
}
