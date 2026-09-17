<?php
declare(strict_types=1);

namespace Plugin\Tangerinelive\Features\Lib;

defined('IN_FORMA') or exit('Direct access is forbidden.');

/**
 * DB-backed cache for Microsoft Graph OAuth access tokens, keyed by a hash of
 * (provider, tenant/config identity) so we don't request a new token on every
 * Graph API call. There is no generic app-wide cache service in this
 * codebase to plug into (checked: no Cache/CacheManager class, and
 * symfony/cache is a transitive composer dependency with no existing
 * integration point) — a small dedicated table, consistent with how this
 * plugin already owns its other tables, is the smallest correct option here.
 *
 * Tokens are encrypted at rest via SecretCodec and are never logged.
 */
final class GraphTokenCache
{
    private const TABLE = 'learning_tangerinelive_graph_token_cache';

    /** Returns the cached access token, or null if absent/expired. */
    public static function get(string $cacheKey): ?string
    {
        $query = 'SELECT access_token, expires_at FROM ' . self::TABLE
            . ' WHERE cache_key = ' . self::sqlValue($cacheKey);

        $result = sql_query($query);
        if (!$result) {
            return null;
        }

        $row = sql_fetch_assoc($result);
        if (!$row) {
            return null;
        }

        $expiresAt = strtotime((string)$row['expires_at']);
        // 30s safety margin so we never hand out a token that expires mid-request.
        if ($expiresAt === false || $expiresAt <= time() + 30) {
            return null;
        }

        $decoded = SecretCodec::decrypt($row['access_token'] ?? null);

        return isset($decoded['token']) && is_string($decoded['token']) && $decoded['token'] !== ''
            ? $decoded['token']
            : null;
    }

    /**
     * Upserts the cached token. Deliberately attempts INSERT first rather
     * than the more obvious SELECT-then-INSERT-or-UPDATE: that pattern has a
     * race window (two requests both missing the cache, both SELECT no row,
     * both attempt INSERT, the second fails against the UNIQUE(cache_key)
     * constraint and its token write is silently lost). Trying the INSERT
     * first and falling back to UPDATE on failure means a losing INSERT
     * simply converges to an UPDATE instead of dropping a write — correct
     * under concurrency without needing application-level locking, and
     * portable (no dialect-specific "ON DUPLICATE KEY" / "MERGE" syntax).
     */
    public static function set(string $cacheKey, string $accessToken, int $expiresAtTimestamp): void
    {
        $encrypted = SecretCodec::encrypt(['token' => $accessToken]);
        $expiresAt = gmdate('Y-m-d H:i:s', $expiresAtTimestamp);

        $inserted = sql_query(
            'INSERT INTO ' . self::TABLE . ' (cache_key, access_token, expires_at) VALUES ('
            . self::sqlValue($cacheKey) . ', '
            . self::sqlValue($encrypted) . ', '
            . self::sqlValue($expiresAt) . ')'
        );

        if ($inserted) {
            return;
        }

        // Either a concurrent INSERT won the race, or a row already existed
        // (e.g. a refresh of an existing cache entry) — either way, UPDATE
        // converges to the correct final state.
        sql_query(
            'UPDATE ' . self::TABLE . ' SET access_token = ' . self::sqlValue($encrypted)
            . ', expires_at = ' . self::sqlValue($expiresAt)
            . ' WHERE cache_key = ' . self::sqlValue($cacheKey)
        );
    }

    public static function forget(string $cacheKey): void
    {
        sql_query('DELETE FROM ' . self::TABLE . ' WHERE cache_key = ' . self::sqlValue($cacheKey));
    }

    private static function sqlValue($value): string
    {
        if ($value === null) {
            return 'NULL';
        }

        return "'" . sanitizeData((string)$value) . "'";
    }
}
