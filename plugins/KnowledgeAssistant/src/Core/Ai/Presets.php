<?php

namespace Plugin\KnowledgeAssistant\Core\Ai;

/**
 * The services that speak the OpenAI chat and embeddings format, so one class (OpenAiCompatibleProvider) serves them all. Each has
 * a name, its usual address, and whether it offers embeddings. An address set in the Knowledge AI Assistant settings replaces the usual one.
 */
final class Presets
{
    private const ALL = [
        'openai_compatible' => ['label' => 'OpenAI-compatible service (LM Studio, vLLM, llama.cpp ...)', 'url' => '', 'embeddings' => true, 'embedding_model' => ''],
        'ollama' => ['label' => 'Ollama (local model)', 'url' => 'http://localhost:11434/v1', 'embeddings' => true, 'embedding_model' => 'nomic-embed-text'],
        'groq' => ['label' => 'Groq', 'url' => 'https://api.groq.com/openai/v1', 'embeddings' => false, 'embedding_model' => ''],
        'mistral' => ['label' => 'Mistral AI', 'url' => 'https://api.mistral.ai/v1', 'embeddings' => true, 'embedding_model' => 'mistral-embed'],
        'together' => ['label' => 'Together AI', 'url' => 'https://api.together.xyz/v1', 'embeddings' => true, 'embedding_model' => ''],
        'deepseek' => ['label' => 'DeepSeek', 'url' => 'https://api.deepseek.com/v1', 'embeddings' => false, 'embedding_model' => ''],
        'openrouter' => ['label' => 'OpenRouter', 'url' => 'https://openrouter.ai/api/v1', 'embeddings' => true, 'embedding_model' => ''],
    ];

    /** @return string[] name => label */
    public static function labels(): array
    {
        return array_map(static function (array $p): string {
            return $p['label'];
        }, self::ALL);
    }

    public static function has(string $name): bool
    {
        return isset(self::ALL[$name]);
    }

    public static function url(string $name): string
    {
        return self::ALL[$name]['url'] ?? '';
    }

    public static function label(string $name): string
    {
        return self::ALL[$name]['label'] ?? $name;
    }

    /** true when the service offers embeddings at all */
    public static function embeddings(string $name): bool
    {
        return self::ALL[$name]['embeddings'] ?? false;
    }

    /** the embeddings model to use when none is set ('' = the site must name one) */
    public static function embeddingModel(string $name): string
    {
        return self::ALL[$name]['embedding_model'] ?? '';
    }
}
