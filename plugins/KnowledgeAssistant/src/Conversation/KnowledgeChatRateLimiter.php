<?php

namespace Plugin\KnowledgeAssistant\Conversation;

final class KnowledgeChatRateLimiter
{
    public function consume(int $userId, int $maximum = 20, int $windowSeconds = 60): bool
    {
        $result = sql_query('SELECT id, window_started_at, request_count FROM knowledge_chat_rate_limits WHERE user_id = ' . $userId);
        $row = $result ? sql_fetch_assoc($result) : null;
        if (!$row) {
            return (bool)sql_query('INSERT INTO knowledge_chat_rate_limits (user_id, window_started_at, request_count) VALUES (' . $userId . ', ' . sql_get_current_date() . ', 1)');
        }
        if (strtotime((string)$row['window_started_at']) <= time() - $windowSeconds) {
            return (bool)sql_query('UPDATE knowledge_chat_rate_limits SET window_started_at = ' . sql_get_current_date() . ', request_count = 1 WHERE id = ' . (int)$row['id']);
        }
        if ((int)$row['request_count'] >= $maximum) return false;
        return (bool)sql_query('UPDATE knowledge_chat_rate_limits SET request_count = request_count + 1 WHERE id = ' . (int)$row['id']);
    }
}
