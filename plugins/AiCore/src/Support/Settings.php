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

    public static function model(): string
    {
        return trim((string)self::get('model', 'gpt-4.1-mini')) ?: 'gpt-4.1-mini';
    }

    public static function semanticEnabled(): bool
    {
        return self::get('semantic_enabled', 'on') !== 'off';
    }

    public static function embeddingModel(): string
    {
        return trim((string)self::get('embedding_model', 'text-embedding-3-small')) ?: 'text-embedding-3-small';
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
