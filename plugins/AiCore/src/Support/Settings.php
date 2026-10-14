<?php

namespace Plugin\AiCore\Support;

/**
 * The AI settings every AI plugin shares: provider, key, model, embeddings and the monthly limit. They are entered once, in the
 * AiCore settings.
 *
 * A setting left empty in AiCore falls back to the same setting of the Knowledge Assistant (knowledgeassistant_*), which is where
 * the key was entered before AiCore existed, so a site that already runs the Knowledge Assistant keeps working without anyone
 * entering the key again.
 */
final class Settings
{
    private const LEGACY_PREFIX = 'knowledgeassistant_';

    /** the chat model used when none is set, by provider (Azure OpenAI has none: the customer names the deployment) */
    private const CHAT_MODELS = ['openai' => 'gpt-4.1-mini', 'anthropic' => 'claude-haiku-5-5', 'gemini' => 'gemini-2.5-flash', 'azure_openai' => ''];

    /** the embeddings model used when none is set, by the provider that makes the embeddings */
    private const EMBEDDING_MODELS = ['openai' => 'text-embedding-3-small', 'gemini' => 'gemini-embedding-001', 'azure_openai' => 'text-embedding-3-small'];

    /** the providers that can make embeddings (Claude cannot) */
    public const EMBEDDING_PROVIDERS = ['openai', 'gemini', 'azure_openai'];

    /** settings that may still be found under the Knowledge Assistant's names */
    private const LEGACY = ['provider', 'api_key', 'model', 'embedding_model', 'embedding_dimensions', 'semantic_enabled', 'semantic_floor', 'semantic_ceiling', 'semantic_max_chunks'];

    public static function get(string $name, $default = null)
    {
        $value = \FormaLms\lib\Get::sett('aicore_' . $name, null);
        if ($value !== null && $value !== '') {
            return $value;
        }
        if (in_array($name, self::LEGACY, true)) {
            $legacy = \FormaLms\lib\Get::sett(self::LEGACY_PREFIX . $name, null);
            if ($legacy !== null && $legacy !== '') {
                return $legacy;
            }
        }

        return $default;
    }

    /** the master switch of all AI features */
    public static function enabled(): bool
    {
        return self::get('enabled', 'on') !== 'off';
    }

    public static function provider(): string
    {
        return strtolower(trim((string)self::get('provider', 'openai'))) ?: 'openai';
    }

    public static function apiKey(): string
    {
        return trim((string)self::get('api_key', ''));
    }

    /** the chat model (for Azure OpenAI, the name of the chat deployment, which has no default) */
    public static function model(): string
    {
        $provider = self::canonical(self::provider());
        $default = self::CHAT_MODELS[$provider] ?? 'gpt-4.1-mini';
        $model = trim((string)self::get('model', $default)) ?: $default;
        // a site that switches provider keeps the OpenAI model name it had: Claude and Gemini have no such model, so use their own
        if (in_array($provider, ['anthropic', 'gemini'], true) && preg_match('/^(gpt-|o\d|chatgpt|text-embedding)/i', $model)) {
            return $default;
        }

        return $model;
    }

    /** the provider under its one name: a few other names people type are understood */
    public static function canonical(string $provider): string
    {
        $provider = strtolower(trim($provider));
        $aliases = ['claude' => 'anthropic', 'google' => 'gemini', 'azure' => 'azure_openai', 'azure-openai' => 'azure_openai', 'azureopenai' => 'azure_openai'];

        return $aliases[$provider] ?? $provider;
    }

    /** the provider that makes the embeddings when it is not the chat provider; empty = the chat provider, if it can */
    public static function embeddingProvider(): string
    {
        return self::canonical((string)self::get('embedding_provider', ''));
    }

    /** the provider that really makes the embeddings: the one set for it, else the chat provider if it can, else OpenAI */
    public static function effectiveEmbeddingProvider(): string
    {
        $explicit = self::embeddingProvider();
        if ($explicit !== '') {
            return $explicit;
        }
        $chat = self::canonical(self::provider());

        return in_array($chat, self::EMBEDDING_PROVIDERS, true) ? $chat : 'openai';
    }

    /** the key of the embeddings provider; empty = the chat key, when both are the same provider */
    public static function embeddingApiKey(): string
    {
        return trim((string)self::get('embedding_api_key', ''));
    }

    /** the address of the customer's Azure OpenAI resource */
    public static function azureEndpoint(): string
    {
        return trim((string)self::get('azure_endpoint', ''));
    }

    public static function azureApiVersion(): string
    {
        return trim((string)self::get('azure_api_version', '')) ?: '2024-10-21';
    }

    public static function semanticEnabled(): bool
    {
        return self::get('semantic_enabled', 'on') !== 'off';
    }

    /** the embeddings model of the provider that really makes the embeddings */
    public static function embeddingModel(): string
    {
        return self::embeddingModelFor(self::effectiveEmbeddingProvider());
    }

    /** the embeddings model set by the site, or the default of the given provider */
    public static function embeddingModelFor(string $provider): string
    {
        $default = self::EMBEDDING_MODELS[$provider] ?? 'text-embedding-3-small';
        $model = trim((string)self::get('embedding_model', $default)) ?: $default;
        // after a switch to Gemini, the OpenAI model name left in the settings is of no use to it
        if ($provider === 'gemini' && preg_match('/^text-embedding-(3|ada)/i', $model)) {
            return $default;
        }

        return $model;
    }

    /** size of the embeddings: smaller is cheaper to store and faster to compare, 256 is enough for finding documents */
    public static function embeddingDimensions(): int
    {
        return self::int('embedding_dimensions', 256, 64, 1536);
    }

    /** tokens one site (the platform, or one tenant) may use per calendar month, 0 = no limit */
    public static function monthlyTokenLimit(): int
    {
        return self::int('monthly_token_limit', 0, 0, 2000000000);
    }

    public static function int(string $name, int $default, int $min, int $max): int
    {
        return max($min, min($max, (int)self::get($name, $default)));
    }
}
