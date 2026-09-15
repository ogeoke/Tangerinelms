<?php

namespace Plugin\KnowledgeRepository;

/**
 * Instance-level gate for user-facing Knowledge Repository functionality.
 *
 * KNOWLEDGE_REPOSITORY_ENABLED defaults to true. Setting it to false also
 * suppresses dependent Knowledge Assistant LMS functionality and the admin
 * Repository menu entry, while admin routes, indexing, and data remain available.
 */
final class KnowledgeRepositoryFeature
{
    public const ENV_KEY = 'KNOWLEDGE_REPOSITORY_ENABLED';

    public static function isEnabled(): bool
    {
        $filePath = realpath(_base_ . '/.env');
        $environment = $filePath ? \EnvUtil::parseEnv($filePath) : [];

        return self::normalize($environment[self::ENV_KEY] ?? null, true);
    }

    /**
     * @param mixed $value
     */
    public static function normalize($value, bool $default = true): bool
    {
        if ($value === null || $value === '') {
            return $default;
        }
        if (is_bool($value)) {
            return $value;
        }
        if ($value === 1 || $value === 0) {
            return (bool)$value;
        }

        $normalized = strtolower(trim((string)$value));
        if (in_array($normalized, ['1', 'true', 'yes', 'on'], true)) {
            return true;
        }
        if (in_array($normalized, ['0', 'false', 'no', 'off'], true)) {
            return false;
        }

        return $default;
    }
}
