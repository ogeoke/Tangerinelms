<?php

namespace Plugin\KnowledgeAssistant\Core\Ai;

interface AiProviderInterface
{
    public function generateResponse(array $messages, array $options = []): AiResponse;

    public function isConfigured(): bool;

    public function testConnection(): array;
}
