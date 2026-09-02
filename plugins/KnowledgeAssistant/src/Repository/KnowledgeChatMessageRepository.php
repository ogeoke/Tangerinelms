<?php

namespace Plugin\KnowledgeAssistant\Repository;

final class KnowledgeChatMessageRepository extends SqlRepository
{
    public function add(int $conversationId, string $role, string $message, array $sources = [], ?int $tokens = null, string $status = 'answered'): int
    {
        sql_query('INSERT INTO knowledge_chat_messages (conversation_id, role, message, sources_json, token_usage, status, created_at) VALUES ('
            . $conversationId . ', ' . $this->q($role) . ', ' . $this->q($message) . ', '
            . ($sources ? $this->q(json_encode($sources, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) : 'NULL') . ', '
            . ($tokens === null ? 'NULL' : $tokens) . ', ' . $this->q($status) . ', ' . $this->now() . ')');
        return (int)sql_insert_id();
    }

    public function list(int $conversationId): array
    {
        $rows = $this->rows('SELECT * FROM knowledge_chat_messages WHERE conversation_id = ' . $conversationId . ' ORDER BY id ASC');
        foreach ($rows as &$row) {
            $row['sources'] = json_decode((string)($row['sources_json'] ?? ''), true) ?: [];
        }
        unset($row);
        return $rows;
    }

    public function find(int $id): ?array
    {
        $row = $this->row('SELECT * FROM knowledge_chat_messages WHERE id = ' . $id);
        if ($row !== null) {
            $row['sources'] = json_decode((string)($row['sources_json'] ?? ''), true) ?: [];
        }
        return $row;
    }

    public function history(int $conversationId, int $limit): array
    {
        $rows = $this->rows('SELECT role, message FROM knowledge_chat_messages WHERE conversation_id = ' . $conversationId . ' ORDER BY id DESC ' . sql_get_limit($limit, 0, true));
        return array_reverse($rows);
    }
}
