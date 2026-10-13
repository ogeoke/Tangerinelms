<?php

namespace Plugin\AiCore\Ai;

interface AiProviderInterface
{
    public function generateResponse(array $messages, array $options = []): AiResponse;

    public function isConfigured(): bool;

    public function testConnection(): array;
}
