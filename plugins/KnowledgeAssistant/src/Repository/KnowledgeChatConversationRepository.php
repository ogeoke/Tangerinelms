<?php

namespace Plugin\KnowledgeAssistant\Repository;

final class KnowledgeChatConversationRepository extends SqlRepository
{
    public function create(int $userId, string $title): int
    {
        sql_query('INSERT INTO knowledge_chat_conversations (user_id, title, created_at, updated_at) VALUES (' . $userId . ', ' . $this->q($title) . ', ' . $this->now() . ', ' . $this->now() . ')');
        return (int)sql_insert_id();
    }

    public function owned(int $id, int $userId): ?array
    {
        return $this->row('SELECT * FROM knowledge_chat_conversations WHERE id = ' . $id . ' AND user_id = ' . $userId);
    }

    public function listForUser(int $userId, int $limit = 50): array
    {
        return $this->rows('SELECT * FROM knowledge_chat_conversations WHERE user_id = ' . $userId . ' ORDER BY updated_at DESC, id DESC ' . sql_get_limit($limit, 0, true));
    }

    public function touch(int $id): void
    {
        sql_query('UPDATE knowledge_chat_conversations SET updated_at = ' . $this->now() . ' WHERE id = ' . $id);
    }

    public function updateTitle(int $id, string $title): void
    {
        sql_query('UPDATE knowledge_chat_conversations SET title = ' . $this->q($title) . ', updated_at = ' . $this->now() . ' WHERE id = ' . $id);
    }

    public function deleteOwned(int $id, int $userId): bool
    {
        if ($this->owned($id, $userId) === null) {
            return false;
        }
        sql_query('DELETE FROM knowledge_chat_feedback WHERE message_id IN (SELECT id FROM knowledge_chat_messages WHERE conversation_id = ' . $id . ')');
        sql_query('DELETE FROM knowledge_chat_messages WHERE conversation_id = ' . $id);
        return (bool)sql_query('DELETE FROM knowledge_chat_conversations WHERE id = ' . $id . ' AND user_id = ' . $userId);
    }
}
