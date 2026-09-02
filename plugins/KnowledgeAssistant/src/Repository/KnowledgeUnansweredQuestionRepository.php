<?php

namespace Plugin\KnowledgeAssistant\Repository;

final class KnowledgeUnansweredQuestionRepository extends SqlRepository
{
    public function record(string $normalized, string $sample, string $confidence, ?int $itemId, ?float $score): void
    {
        $existing = $this->row('SELECT id FROM knowledge_chat_unanswered WHERE normalized_question = ' . $this->q($normalized));
        if ($existing) {
            sql_query('UPDATE knowledge_chat_unanswered SET occurrence_count = occurrence_count + 1, sample_question = ' . $this->q($sample) . ', last_confidence_level = ' . $this->q($confidence) . ', best_match_item_id = ' . ($itemId ?: 'NULL') . ', best_match_score = ' . ($score === null ? 'NULL' : (float)$score) . ', last_seen_at = ' . $this->now() . ', updated_at = ' . $this->now() . ' WHERE id = ' . (int)$existing['id']);
            return;
        }
        sql_query('INSERT INTO knowledge_chat_unanswered (normalized_question, sample_question, occurrence_count, last_confidence_level, best_match_item_id, best_match_score, first_seen_at, last_seen_at, status, created_at, updated_at) VALUES (' . $this->q($normalized) . ', ' . $this->q($sample) . ', 1, ' . $this->q($confidence) . ', ' . ($itemId ?: 'NULL') . ', ' . ($score === null ? 'NULL' : (float)$score) . ', ' . $this->now() . ', ' . $this->now() . ", 'open', " . $this->now() . ', ' . $this->now() . ')');
    }

    public function list(array $filters = [], int $limit = 200): array
    {
        $where = [];
        if (!empty($filters['status']) && in_array($filters['status'], ['open','reviewing','resolved','ignored'], true)) $where[] = 'u.status = ' . $this->q($filters['status']);
        if (!empty($filters['confidence']) && in_array($filters['confidence'], ['low','none'], true)) $where[] = 'u.last_confidence_level = ' . $this->q($filters['confidence']);
        return $this->rows('SELECT u.*, ki.title AS best_match_title FROM knowledge_chat_unanswered u LEFT JOIN knowledge_items ki ON ki.id = u.best_match_item_id ' . ($where ? 'WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY u.occurrence_count DESC, u.last_seen_at DESC ' . sql_get_limit($limit, 0, true));
    }

    public function updateStatus(int $id, string $status): bool
    {
        if (!in_array($status, ['open','reviewing','resolved','ignored'], true)) return false;
        return (bool)sql_query('UPDATE knowledge_chat_unanswered SET status = ' . $this->q($status) . ', updated_at = ' . $this->now() . ' WHERE id = ' . $id);
    }
}
