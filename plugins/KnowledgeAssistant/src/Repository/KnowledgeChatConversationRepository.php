<?php

namespace Plugin\KnowledgeAssistant\Repository;

use Plugin\KnowledgeRepository\KnowledgeTenantScope;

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

    /** A conversation as the administration sees it: only those of users the viewer may analyse (cloud tenants). */
    public function find(int $id): ?array
    {
        return $this->row('SELECT c.*, u.userid, u.firstname, u.lastname, (SELECT COUNT(*) FROM knowledge_chat_messages m WHERE m.conversation_id = c.id) AS message_count FROM knowledge_chat_conversations c LEFT JOIN core_user u ON u.idst = c.user_id WHERE c.id = ' . $id . $this->scopeAnd(KnowledgeTenantScope::usersSql('c.user_id')));
    }

    public function ownedActive(int $id, int $userId): ?array
    {
        return $this->row('SELECT * FROM knowledge_chat_conversations WHERE id = ' . $id . ' AND user_id = ' . $userId . ' AND archived_at IS NULL');
    }

    public function listForUser(int $userId, int $limit = 50): array
    {
        return $this->listActiveForUser($userId, $limit);
    }

    public function listActiveForUser(int $userId, int $limit = 50): array
    {
        return $this->rows('SELECT * FROM knowledge_chat_conversations WHERE user_id = ' . $userId . ' AND archived_at IS NULL ORDER BY updated_at DESC, id DESC ' . sql_get_limit($limit, 0, true));
    }

    /** Offset-aware variant of listActiveForUser(), for paginated API listings. */
    public function listActiveForUserPaged(int $userId, int $limit, int $offset): array
    {
        return $this->rows('SELECT * FROM knowledge_chat_conversations WHERE user_id = ' . $userId . ' AND archived_at IS NULL ORDER BY updated_at DESC, id DESC ' . sql_get_limit($limit, max(0, $offset), true));
    }

    public function countActiveForUser(int $userId): int
    {
        $row = $this->row('SELECT COUNT(*) AS total FROM knowledge_chat_conversations WHERE user_id = ' . $userId . ' AND archived_at IS NULL');
        return $row ? (int)$row['total'] : 0;
    }

    public function listArchivedForUser(int $userId, int $limit = 50): array
    {
        return $this->rows('SELECT * FROM knowledge_chat_conversations WHERE user_id = ' . $userId . ' AND archived_at IS NOT NULL ORDER BY archived_at DESC, id DESC ' . sql_get_limit($limit, 0, true));
    }

    /** Offset-aware variant of listArchivedForUser(), for paginated API listings. */
    public function listArchivedForUserPaged(int $userId, int $limit, int $offset): array
    {
        return $this->rows('SELECT * FROM knowledge_chat_conversations WHERE user_id = ' . $userId . ' AND archived_at IS NOT NULL ORDER BY archived_at DESC, id DESC ' . sql_get_limit($limit, max(0, $offset), true));
    }

    public function countArchivedForUser(int $userId): int
    {
        $row = $this->row('SELECT COUNT(*) AS total FROM knowledge_chat_conversations WHERE user_id = ' . $userId . ' AND archived_at IS NOT NULL');
        return $row ? (int)$row['total'] : 0;
    }

    public function archiveOwned(int $id, int $userId): bool
    {
        return (bool)sql_query('UPDATE knowledge_chat_conversations SET archived_at = ' . $this->now() . ', archived_by = ' . $userId . ' WHERE id = ' . $id . ' AND user_id = ' . $userId . ' AND archived_at IS NULL');
    }

    public function restoreOwned(int $id, int $userId): bool
    {
        return (bool)sql_query('UPDATE knowledge_chat_conversations SET archived_at = NULL, archived_by = NULL, updated_at = ' . $this->now() . ' WHERE id = ' . $id . ' AND user_id = ' . $userId . ' AND archived_at IS NOT NULL');
    }

    public function archive(int $id, int $adminId): bool
    {
        return (bool)sql_query('UPDATE knowledge_chat_conversations SET archived_at = ' . $this->now() . ', archived_by = ' . $adminId . ' WHERE id = ' . $id . ' AND archived_at IS NULL');
    }

    public function restore(int $id): bool
    {
        return (bool)sql_query('UPDATE knowledge_chat_conversations SET archived_at = NULL, archived_by = NULL, updated_at = ' . $this->now() . ' WHERE id = ' . $id . ' AND archived_at IS NOT NULL');
    }

    public function listForAdministration(int $limit = 200): array
    {
        return $this->rows('SELECT c.*, u.userid, u.firstname, u.lastname, (SELECT COUNT(*) FROM knowledge_chat_messages m WHERE m.conversation_id = c.id) AS message_count FROM knowledge_chat_conversations c LEFT JOIN core_user u ON u.idst = c.user_id WHERE 1 = 1' . $this->scopeAnd(KnowledgeTenantScope::usersSql('c.user_id')) . ' ORDER BY c.updated_at DESC, c.id DESC ' . sql_get_limit($limit, 0, true));
    }

    public function touch(int $id): void
    {
        sql_query('UPDATE knowledge_chat_conversations SET updated_at = ' . $this->now() . ' WHERE id = ' . $id);
    }

    public function updateTitle(int $id, string $title): void
    {
        sql_query('UPDATE knowledge_chat_conversations SET title = ' . $this->q($title) . ', updated_at = ' . $this->now() . ' WHERE id = ' . $id . ' AND title_is_custom = 0');
    }

    public function renameOwned(int $id, int $userId, string $title): bool
    {
        return (bool)sql_query('UPDATE knowledge_chat_conversations SET title = ' . $this->q($title) . ', title_is_custom = 1, updated_at = ' . $this->now() . ' WHERE id = ' . $id . ' AND user_id = ' . $userId);
    }

    public function permanentlyDelete(int $id): bool
    {
        if ($this->find($id) === null) {
            return false;
        }
        sql_start_transaction();
        $feedback = (bool)sql_query('DELETE FROM knowledge_chat_feedback WHERE message_id IN (SELECT id FROM knowledge_chat_messages WHERE conversation_id = ' . $id . ')');
        $messages = $feedback && (bool)sql_query('DELETE FROM knowledge_chat_messages WHERE conversation_id = ' . $id);
        $events = $messages && (bool)sql_query('DELETE FROM knowledge_chat_events WHERE conversation_id = ' . $id);
        $conversation = $events && (bool)sql_query('DELETE FROM knowledge_chat_conversations WHERE id = ' . $id);
        $conversation ? sql_commit() : sql_rollback();
        return $conversation;
    }
}
