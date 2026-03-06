<?php

defined('IN_FORMA') or exit('Direct access is forbidden.');

class AichatbotLms extends Model
{
    public function getOrCreateActiveConversation(int $userId): int
    {
        $conv = sql_fetch_row(sql_query("
            SELECT id 
            FROM ai_conversations 
            WHERE user_id = $userId AND status = 'active' 
            AND deleted_at IS NULL
            ORDER BY id DESC 
            LIMIT 1
        "));

        if ($conv) {
            return (int)$conv[0];
        }

        sql_query("INSERT INTO ai_conversations (user_id) VALUES ($userId)");
        $conversationId = sql_insert_id();

//        $initialMessage = "Ask me anything from the knowledge repository.";
        $initialMessage = '
            <p><strong>System Notice – Internal Knowledge Assistant</strong></p>
            
            <p>This assistant operates strictly within the organization\'s approved internal knowledge repository.</p>
            
            <p>You may ask questions related to:</p>
            <ul>
                <li>Policies</li>
                <li>Standard Operating Procedures (SOPs)</li>
                <li>Compliance requirements</li>
                <li>Internal procedures</li>
                <li>Frequently Asked Questions (FAQs)</li>
            </ul>
            
            <p>The assistant cannot access external websites, the internet, or non-indexed sources.</p>
            ';

        sql_query("
            INSERT INTO ai_messages (conversation_id, sender, message, message_type)
            VALUES ($conversationId, 'bot', '" . sanitizeData($initialMessage) . "', 'system')
        ");

        return $conversationId;
    }

    public function archiveActiveConversation(int $userId): void
    {
        sql_query("
            UPDATE ai_conversations 
            SET status = 'archived' 
            WHERE user_id = $userId AND status = 'active'
        ");
    }

    public function setActiveConversation(int $userId, int $conversationId): bool
    {
        $check = sql_fetch_row(sql_query("
            SELECT id FROM ai_conversations 
            WHERE id = $conversationId AND user_id = $userId 
            LIMIT 1
        "));

        if (!$check) return false;

        $this->archiveActiveConversation($userId);

        sql_query("
            UPDATE ai_conversations 
            SET status = 'active' 
            WHERE id = $conversationId
        ");

        return true;
    }

    public function getUserConversations(int $userId): array
    {
        $res = sql_query("
            SELECT id, title, status, created_at
            FROM ai_conversations 
            WHERE user_id = $userId 
            AND deleted_at IS NULL
            ORDER BY id DESC 
            LIMIT 20
        ");

        $list = [];

        while ($row = sql_fetch_assoc($res)) {
            $list[] = [
                'id' => $row['id'],
                'title' => $row['title'] ?: 'Untitled Chat',
                'active' => $row['status'] === 'active'
            ];
        }

        return $list;
    }


    public function archiveAllUserConversations(int $userId): void
    {
        $currentDate = date('Y-m-d h:i:s');
        sql_query("
            UPDATE ai_conversations
            SET status = 'archived',
                deleted_at = '$currentDate'
            WHERE user_id = $userId
            AND deleted_at IS NULL
        ");
    }

    public function getConversationMessages(int $conversationId): array
    {
        $res = sql_query("
            SELECT id, sender, message, rating, message_type
            FROM ai_messages
            WHERE conversation_id = $conversationId
            ORDER BY id ASC
        ");

        $messages = [];

        while ($row = sql_fetch_assoc($res)) {
            $messages[] = $row;
        }

        return $messages;
    }

    public function saveUserMessage(int $conversationId, string $message): void
    {
        sql_query("
            INSERT INTO ai_messages (conversation_id, sender, message)
            VALUES ($conversationId, 'user', '" . sanitizeData($message) . "')
        ");
    }

    public function saveBotMessage(int $conversationId, string $message, string $type = 'ai'): int
    {
        sql_query("
            INSERT INTO ai_messages (conversation_id, sender, message, message_type)
            VALUES ($conversationId, 'bot', '" . sanitizeData($message) . "', '$type')
        ");

        return sql_insert_id();
    }

    public function updateRating(int $messageId, int $rating): void
    {
        sql_query("
            UPDATE ai_messages
            SET rating = $rating
            WHERE id = $messageId AND sender = 'bot'
        ");

        sql_query("
            UPDATE ai_query_logs
            SET rating = $rating
            WHERE message_id = $messageId
            LIMIT 1
        ");
    }

    public function getConversationTitle(int $conversationId): ?string
    {
        $row = sql_fetch_row(sql_query("
            SELECT title 
            FROM ai_conversations 
            WHERE id = $conversationId 
            LIMIT 1
        "));

        return $row[0] ?? null;
    }

    public function setConversationTitle(int $conversationId, string $title): void
    {
        sql_query("
            UPDATE ai_conversations
            SET title = '" . sanitizeData($title) . "'
            WHERE id = $conversationId
        ");
    }

    public function getIndexedDocuments(): array
    {
        $res = sql_query("
            SELECT id, title, status, created_at
            FROM ai_documents
            WHERE status = 'indexed'
            ORDER BY title ASC
        ");

        $sources = [];

        while ($row = sql_fetch_assoc($res)) {
            $sources[] = $row;
        }

        return $sources;
    }

    public function createNewConversation(int $userId): int
    {
        // Archive existing active conversation
        $this->archiveActiveConversation($userId);

        // Create and return new active conversation using shared logic
        return $this->getOrCreateActiveConversation($userId);
    }

    public function userOwnsConversation(int $userId, int $conversationId): bool
    {
        $check = sql_fetch_row(sql_query("
            SELECT id
            FROM ai_conversations
            WHERE id = $conversationId
            AND user_id = $userId
            AND deleted_at IS NULL
            LIMIT 1
        "));

        return (bool)$check;
    }

    public function logQuery(int $userId, int $conversationId, int $messageId, string $query, string $response, array $chunks): void
    {
        $sources = [];

        foreach ($chunks as $chunk) {
            if (!empty($chunk['metadata']['title'])) {
                $sources[] = $chunk['metadata']['title'];
            }
        }

        $sources = array_values(array_unique($sources));

        sql_query("
            INSERT INTO ai_query_logs (
                user_id,
                conversation_id,
                message_id,
                query,
                response,
                sources
            )
            VALUES (
                $userId,
                $conversationId,
                $messageId,
                '" . sanitizeData($query) . "',
                '" . sanitizeData($response) . "',
                '" . sanitizeData(json_encode($sources)) . "'
            )
        ");
    }

}