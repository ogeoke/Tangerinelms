<?php

namespace Plugin\KnowledgeAssistant\Repository;

final class KnowledgeChatChunkRepository extends SqlRepository
{
    public function replaceItem(int $itemId, array $chunks): bool
    {
        sql_start_transaction();
        if (!sql_query('DELETE FROM knowledge_chat_chunks WHERE knowledge_item_id = ' . $itemId)) {
            sql_rollback();
            return false;
        }
        foreach ($chunks as $chunk) {
            $sql = 'INSERT INTO knowledge_chat_chunks (knowledge_item_id, content_id, faq_item_id, attachment_id, chunk_type, title, content, content_hash, metadata_json, sort_order, created_at, updated_at) VALUES ('
                . $itemId . ', ' . $this->nullableInt($chunk['content_id'] ?? null) . ', ' . $this->nullableInt($chunk['faq_item_id'] ?? null) . ', '
                . $this->nullableInt($chunk['attachment_id'] ?? null) . ', ' . $this->q($chunk['chunk_type']) . ', ' . $this->q($chunk['title']) . ', '
                . $this->q($chunk['content']) . ', ' . $this->q(hash('sha256', $chunk['content'])) . ', '
                . $this->q(json_encode($chunk['metadata'] ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . ', '
                . (int)($chunk['sort_order'] ?? 0) . ', ' . $this->now() . ', ' . $this->now() . ')';
            if (!sql_query($sql)) {
                sql_rollback();
                return false;
            }
        }
        sql_commit();
        return true;
    }

    public function removeItem(int $itemId): bool
    {
        return (bool)sql_query('DELETE FROM knowledge_chat_chunks WHERE knowledge_item_id = ' . $itemId);
    }

    public function countForItem(int $itemId): int
    {
        $row = $this->row('SELECT COUNT(*) AS total FROM knowledge_chat_chunks WHERE knowledge_item_id = ' . $itemId);
        return (int)($row['total'] ?? 0);
    }

    public function clear(): bool
    {
        return (bool)sql_query('DELETE FROM knowledge_chat_chunks');
    }

    /** $itemCondition (alias ki, no leading AND) limits the figures to some knowledge items, e.g. one tenant's. */
    public function stats(string $itemCondition = ''): array
    {
        $where = $itemCondition === '' ? '' : ' WHERE knowledge_item_id IN (SELECT ki.id FROM knowledge_items ki WHERE ' . $itemCondition . ')';
        $row = $this->row('SELECT COUNT(*) AS chunks, COUNT(DISTINCT knowledge_item_id) AS items, MAX(updated_at) AS last_indexed FROM knowledge_chat_chunks' . $where);
        return ['chunks' => (int)($row['chunks'] ?? 0), 'items' => (int)($row['items'] ?? 0), 'last_indexed' => $row['last_indexed'] ?? null];
    }

    public function diagnostics(int $limit = 100, string $itemCondition = ''): array
    {
        return $this->rows("SELECT ki.id, ki.title, ki.status, COUNT(kc.id) AS chunk_count, COUNT(DISTINCT kc.attachment_id) AS file_count, "
            . "COUNT(DISTINCT CASE WHEN kc.metadata_json LIKE '%\"extraction_status\":\"success\"%' THEN kc.attachment_id ELSE NULL END) AS extracted_files, "
            . "COUNT(DISTINCT CASE WHEN kc.metadata_json LIKE '%\"extraction_status\":\"failed\"%' THEN kc.attachment_id ELSE NULL END) AS failed_files, "
            . 'MAX(kc.updated_at) AS last_indexed FROM knowledge_items ki LEFT JOIN knowledge_chat_chunks kc ON kc.knowledge_item_id = ki.id' . ($itemCondition === '' ? '' : ' WHERE ' . $itemCondition) . ' GROUP BY ki.id, ki.title, ki.status ORDER BY ki.title ASC ' . sql_get_limit($limit, 0, true));
    }

    public function faqQuestionsForItems(array $itemIds, int $limit = 20): array
    {
        $ids = array_values(array_filter(array_map('intval', $itemIds), static function ($id) { return $id > 0; }));
        if (!$ids) return [];
        return $this->rows("SELECT knowledge_item_id, title FROM knowledge_chat_chunks WHERE chunk_type = 'faq' AND knowledge_item_id IN (" . implode(',', $ids) . ') ORDER BY knowledge_item_id ASC, sort_order ASC, id ASC ' . sql_get_limit(max(1, min(50, $limit)), 0, true));
    }

    public function followUpCandidatesForItem(int $itemId, int $limit = 30): array
    {
        if ($itemId <= 0) return [];
        return $this->rows("SELECT knowledge_item_id, chunk_type, title, metadata_json FROM knowledge_chat_chunks WHERE knowledge_item_id = " . $itemId . " AND chunk_type IN ('faq', 'file') ORDER BY sort_order ASC, id ASC " . sql_get_limit(max(1, min(60, $limit)), 0, true));
    }

    private function nullableInt($value): string
    {
        return $value === null || (int)$value <= 0 ? 'NULL' : (string)(int)$value;
    }
}
