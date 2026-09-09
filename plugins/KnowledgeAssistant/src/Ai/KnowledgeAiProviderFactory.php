<?php

namespace Plugin\KnowledgeAssistant\Ai;

use Plugin\KnowledgeAssistant\Support\Settings;

final class KnowledgeAiProviderFactory
{
    public function create(): KnowledgeAiProviderInterface
    {
        $provider = strtolower((string)Settings::get('provider', 'openai'));
        if ($provider !== 'openai') throw new KnowledgeAiException('Unsupported AI provider.');
        return new OpenAiKnowledgeProvider((string)Settings::get('api_key', ''), (string)Settings::get('model', 'gpt-4.1-mini'));
    }
}
