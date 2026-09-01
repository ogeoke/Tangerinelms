<?php

namespace Plugin\KnowledgeAssistant\Conversation;

use Plugin\KnowledgeAssistant\Repository\KnowledgeChatConversationRepository;

final class KnowledgeChatConversationService
{
    private $conversations;

    public function __construct()
    {
        $this->conversations = new KnowledgeChatConversationRepository();
    }

    public function activeForUser(int $userId, int $limit = 50): array
    {
        return $this->conversations->listActiveForUser($userId, $limit);
    }

    public function archivedForUser(int $userId, int $limit = 50): array
    {
        return $this->conversations->listArchivedForUser($userId, $limit);
    }

    public function archiveOwned(int $conversationId, int $userId): void
    {
        $conversation = $this->conversations->owned($conversationId, $userId);
        if ($conversation === null) throw new \RuntimeException('Conversation not found.');
        if ($conversation['archived_at'] !== null) throw new \RuntimeException('Conversation is already archived.');
        if (!$this->conversations->archiveOwned($conversationId, $userId)) throw new \RuntimeException('Conversation could not be archived.');
    }

    public function restoreOwned(int $conversationId, int $userId): void
    {
        $conversation = $this->conversations->owned($conversationId, $userId);
        if ($conversation === null) throw new \RuntimeException('Conversation not found.');
        if ($conversation['archived_at'] === null) throw new \RuntimeException('Conversation is not archived.');
        if (!$this->conversations->restoreOwned($conversationId, $userId)) throw new \RuntimeException('Conversation could not be restored.');
    }

    public function renameOwned(int $conversationId, int $userId, string $title): array
    {
        $title = trim($title);
        if ($title === '') throw new \InvalidArgumentException('Chat title is required.');
        if (function_exists('mb_strlen') ? mb_strlen($title) > 150 : strlen($title) > 150) {
            throw new \InvalidArgumentException('Chat title must be 150 characters or fewer.');
        }
        $conversation = $this->conversations->owned($conversationId, $userId);
        if ($conversation === null) throw new \RuntimeException('Conversation not found.');
        if (!$this->conversations->renameOwned($conversationId, $userId, $title)) throw new \RuntimeException('Unable to rename chat. Please try again.');
        return ['conversation_id' => $conversationId, 'title' => $title];
    }

    public function archiveAsAdmin(int $conversationId, int $adminId): bool
    {
        $conversation = $this->conversations->find($conversationId);
        if ($conversation === null || $conversation['archived_at'] !== null) return false;
        return $this->conversations->archive($conversationId, $adminId);
    }

    public function restoreAsAdmin(int $conversationId): bool
    {
        $conversation = $this->conversations->find($conversationId);
        if ($conversation === null || $conversation['archived_at'] === null) return false;
        return $this->conversations->restore($conversationId);
    }

    public function permanentlyDeleteAsAdmin(int $conversationId): bool
    {
        return $this->conversations->permanentlyDelete($conversationId);
    }
}
