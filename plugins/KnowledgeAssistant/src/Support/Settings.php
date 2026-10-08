<?php

namespace Plugin\KnowledgeAssistant\Support;

final class Settings
{
    public static function get(string $name, $default = null)
    {
        return \FormaLms\lib\Get::sett('knowledgeassistant_' . $name, $default);
    }

    public static function enabled(): bool
    {
        return self::get('enabled', 'on') === 'on';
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

    public static function int(string $name, int $default, int $min, int $max): int
    {
        return max($min, min($max, (int)self::get($name, $default)));
    }
}
