<?php
declare(strict_types=1);

namespace Plugin\Tangerinelive\Features\Lib;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

final class GraphTokenCache
{
    private const TABLE = 'learning_tangerinelive_graph_token_cache';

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
        if ($expiresAt === false || $expiresAt <= time() + 30) {
            return null;
        }

        $decoded = SecretCodec::decrypt($row['access_token'] ?? null);

        return isset($decoded['token']) && is_string($decoded['token']) && $decoded['token'] !== ''
            ? $decoded['token']
            : null;
    }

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
