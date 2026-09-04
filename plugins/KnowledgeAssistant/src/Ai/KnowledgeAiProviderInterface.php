<?php

namespace Plugin\KnowledgeAssistant\Ai;

interface KnowledgeAiProviderInterface
{
    public function generateResponse(array $messages, array $options = []): KnowledgeAiResponse;

    public function isConfigured(): bool;

    public function testConnection(): array;
}
