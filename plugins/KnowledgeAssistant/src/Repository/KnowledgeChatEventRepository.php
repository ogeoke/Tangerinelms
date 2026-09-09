<?php

namespace Plugin\KnowledgeAssistant\Repository;

final class KnowledgeChatEventRepository extends SqlRepository
{
    public function recordMaintenance(string $type, ?int $userId, array $details): bool
    {
        return (bool)sql_query('INSERT INTO knowledge_chat_events (event_type, user_id, conversation_id, details_json, created_at) VALUES ('
            . $this->q($type) . ', ' . ($userId && $userId > 0 ? $userId : 'NULL') . ', NULL, '
            . $this->q(json_encode($details, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . ', ' . $this->now() . ')');
    }
}
