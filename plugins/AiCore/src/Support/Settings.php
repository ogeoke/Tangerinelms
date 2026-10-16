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

    /** settings that belong to one provider: a value left over from another provider must never be used with this one */
    private const PROVIDER_BOUND = ['api_key', 'model', 'embedding_model'];

    public static function get(string $name, $default = null)
    {
        $value = \FormaLms\lib\Get::sett('aicore_' . $name, null);
        if ($value !== null && $value !== '') {
            return $value;
        }
        if (in_array($name, self::LEGACY, true) && (!in_array($name, self::PROVIDER_BOUND, true) || self::legacyMatchesProvider())) {
            $legacy = \FormaLms\lib\Get::sett(self::LEGACY_PREFIX . $name, null);
            if ($legacy !== null && $legacy !== '') {
                return $legacy;
            }
        }

        return $default;
    }

    /**
     * True when the Knowledge Assistant's own key and model may be used: AiCore has no provider of its own set, or has the same one the
     * Knowledge Assistant has. Otherwise an OpenAI key entered long ago would be sent to whatever provider AiCore was switched to.
     */
    private static function legacyMatchesProvider(): bool
    {
        $own = trim((string)\FormaLms\lib\Get::sett('aicore_provider', ''));
        if ($own === '') {
            return true;
        }
        $legacy = trim((string)\FormaLms\lib\Get::sett(self::LEGACY_PREFIX . 'provider', '')) ?: 'openai';

        return self::canonical($own) === self::canonical($legacy);
    }

    /** answers appear as they are written (server-sent events); off = the whole answer at once, as before */
    public static function streamingEnabled(): bool
    {
        return strtolower(trim((string)self::get('streaming', 'on'))) !== 'off';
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
        $default = self::CHAT_MODELS[$provider] ?? (\Plugin\AiCore\Ai\Presets::has($provider) ? '' : 'gpt-4.1-mini');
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
        $aliases = ['claude' => 'anthropic', 'google' => 'gemini', 'azure' => 'azure_openai', 'azure-openai' => 'azure_openai', 'azureopenai' => 'azure_openai',
            'compatible' => 'openai_compatible', 'openai-compatible' => 'openai_compatible', 'lmstudio' => 'openai_compatible', 'lm_studio' => 'openai_compatible', 'vllm' => 'openai_compatible',
            'llamacpp' => 'openai_compatible', 'local' => 'ollama', 'mistralai' => 'mistral', 'togetherai' => 'together'];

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

        return self::canEmbed($chat) ? $chat : 'openai';
    }

    /** true for a provider that offers embeddings (Claude, Groq and DeepSeek do not) */
    public static function canEmbed(string $provider): bool
    {
        return in_array($provider, self::EMBEDDING_PROVIDERS, true) || (\Plugin\AiCore\Ai\Presets::has($provider) && \Plugin\AiCore\Ai\Presets::embeddings($provider));
    }

    /** the address of an OpenAI-compatible service or local model; empty = the usual address of the chosen service */
    public static function compatibleBaseUrl(): string
    {
        return trim((string)self::get('compatible_base_url', ''));
    }

    /** the address of the embeddings service when it is an OpenAI-compatible one; empty = the same as for chat */
    public static function embeddingBaseUrl(): string
    {
        return trim((string)self::get('embedding_base_url', ''));
    }

    /** seconds a local or hosted compatible model may take to answer (a local model can be slow) */
    public static function compatibleTimeout(): int
    {
        return self::int('compatible_timeout', 120, 10, 600);
    }

    /** whether the server may call a private-network address (a local model); set by the platform administrator, off by default */
    public static function allowPrivateEndpoints(): bool
    {
        return strtolower(trim((string)self::get('allow_private_endpoints', 'off'))) === 'on';
    }

    /** the model that makes pictures; OpenAI's gpt-image-1 unless the site names another */
    public static function imageModel(): string
    {
        return trim((string)self::get('image_model', '')) ?: 'gpt-image-1';
    }

    /** low, medium or high: higher costs more; low is enough for a lesson banner */
    public static function imageQuality(): string
    {
        $quality = strtolower(trim((string)self::get('image_quality', 'low')));

        return in_array($quality, ['low', 'medium', 'high'], true) ? $quality : 'low';
    }

    /** the address of an OpenAI-compatible picture service; empty = OpenAI itself */
    public static function imageBaseUrl(): string
    {
        return trim((string)self::get('image_base_url', ''));
    }

    /**
     * The key for pictures: the one set for them, else the chat key when the chat provider is OpenAI (the only chat key that is also a picture
     * key). A key of another provider is never sent to OpenAI.
     */
    public static function imageApiKey(): string
    {
        $own = trim((string)self::get('image_api_key', ''));
        if ($own !== '') {
            return $own;
        }

        return self::canonical(self::provider()) === 'openai' ? self::apiKey() : '';
    }

    /** the e-mail addresses told when a site passes 80% and 100% of its allowance (the platform's setting; up to 5 valid addresses) */
    public static function alertEmails(): array
    {
        $out = [];
        foreach (preg_split('/[\s,;]+/', (string)self::get('alert_email', ''), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $address) {
            if (filter_var($address, FILTER_VALIDATE_EMAIL) && !in_array($address, $out, true)) {
                $out[] = $address;
            }
        }

        return array_slice($out, 0, 5);
    }

    /** the price of a million tokens of a kind (chat, image, embedding), for the estimate in money; null when the platform has not set it */
    public static function price(string $kind): ?float
    {
        $value = str_replace(',', '.', trim((string)self::get('price_' . $kind, '')));

        return $value !== '' && is_numeric($value) && (float)$value >= 0 && (float)$value <= 100000 ? (float)$value : null;
    }

    /** the symbol shown before an estimate in money */
    public static function currency(): string
    {
        $symbol = trim((string)self::get('currency', '$'));

        return $symbol !== '' && mb_strlen($symbol) <= 4 ? htmlspecialchars_decode(strip_tags($symbol)) : '$';
    }

    /**
     * The address of the page where the customer explains how the AI features use people's data (its privacy notice); learners are given a link to it
     * next to the Course Assistant. Only an http or https address is used: anything else (a script address, a file) is nothing.
     */
    public static function privacyUrl(): string
    {
        $url = trim((string)self::get('privacy_url', ''));

        return $url !== '' && mb_strlen($url) <= 255 && preg_match('~^https?://[^\s<>"\'\\\\]+$~i', $url) === 1 && filter_var($url, FILTER_VALIDATE_URL) !== false ? $url : '';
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
        $default = self::EMBEDDING_MODELS[$provider] ?? (\Plugin\AiCore\Ai\Presets::has($provider) ? \Plugin\AiCore\Ai\Presets::embeddingModel($provider) : 'text-embedding-3-small');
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
