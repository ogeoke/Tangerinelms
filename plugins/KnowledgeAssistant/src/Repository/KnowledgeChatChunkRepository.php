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

    public function clear(): bool
    {
        return (bool)sql_query('DELETE FROM knowledge_chat_chunks');
    }

    public function stats(): array
    {
        $row = $this->row('SELECT COUNT(*) AS chunks, COUNT(DISTINCT knowledge_item_id) AS items, MAX(updated_at) AS last_indexed FROM knowledge_chat_chunks');
        return ['chunks' => (int)($row['chunks'] ?? 0), 'items' => (int)($row['items'] ?? 0), 'last_indexed' => $row['last_indexed'] ?? null];
    }

    public function diagnostics(int $limit = 100): array
    {
        return $this->rows('SELECT ki.id, ki.title, ki.status, COUNT(kc.id) AS chunk_count, MAX(kc.updated_at) AS last_indexed FROM knowledge_items ki LEFT JOIN knowledge_chat_chunks kc ON kc.knowledge_item_id = ki.id GROUP BY ki.id, ki.title, ki.status ORDER BY ki.title ASC ' . sql_get_limit($limit, 0, true));
    }

    private function nullableInt($value): string
    {
        return $value === null || (int)$value <= 0 ? 'NULL' : (string)(int)$value;
    }
}
