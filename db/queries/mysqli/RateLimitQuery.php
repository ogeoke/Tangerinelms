<?php 

namespace Tangerine365\db\queries\mysqli;

class RateLimitQuery
{
    public static function insertEmailRateLimit($params = []): string
    {
        extract($params, EXTR_SKIP);
        return sprintf(
                "INSERT INTO core_email_rate_limit (ip_address, user_agent_hash, window_start, email, ip_count, fingerprint_count) VALUES ('%s', '%s', '%s', '%s', 1, 1)
                ON DUPLICATE KEY UPDATE ip_count = ip_count + 1, fingerprint_count = fingerprint_count + 1, updated_at = NOW()",
                addslashes($ip),
                addslashes($fingerprint),
                addslashes($windowStart),
                addslashes($email)
            );
    }

    public static function selectEmailRateLimit($params = []): string
    {
        extract($params, EXTR_SKIP);
        return sprintf(
                "SELECT ip_count, fingerprint_count, window_start
                FROM core_email_rate_limit
                WHERE ip_address = '%s' AND user_agent_hash = '%s' AND window_start = '%s'
                LIMIT 1",
                addslashes($ip),
                addslashes($fingerprint),
                addslashes($windowStart)
            );
    }

    public static function insertRateLimit($params = []): string
    {
        extract($params, EXTR_SKIP);
        return sprintf(
            "INSERT INTO core_rate_limit (scope, ip, fingerprint, window_start, ip_count, fingerprint_count, created_at, updated_at) VALUES ('%s', '%s', '%s', '%s', 1, 1, '%s', '%s')
                ON DUPLICATE KEY UPDATE ip_count = ip_count + 1, fingerprint_count = fingerprint_count + 1, updated_at = '%s'",
            sanitizeData($scope),
            sanitizeData($ip),
            sanitizeData($fingerprint),
            sanitizeData($windowStart),
            $now = date('Y-m-d H:i:s'),
            $now,
            $now,
        );
    }

    /** attempts of the last window, whatever clock window they fell in, and when the last one happened (PHP time, like insertRateLimit) */
    public static function selectRecentRateLimit($params = []): string
    {
        extract($params, EXTR_SKIP);
        return sprintf(
            "SELECT SUM(ip_count) AS ip_count, SUM(fingerprint_count) AS fingerprint_count, MAX(updated_at) AS last_attempt_at
                FROM core_rate_limit
                WHERE scope = '%s' AND updated_at >= '%s' AND (ip = '%s' OR fingerprint = '%s')",
            sanitizeData($scope),
            sanitizeData($since),
            sanitizeData($ip),
            sanitizeData($fingerprint)
        );
    }

    public static function deleteRateLimit($params = []): string
    {
        extract($params, EXTR_SKIP);
        return sprintf(
            "DELETE FROM core_rate_limit WHERE scope = '%s' AND (ip = '%s' OR fingerprint = '%s')",
            sanitizeData($scope),
            sanitizeData($ip),
            sanitizeData($fingerprint)
        );
    }

    public static function selectRateLimit($params = []): string
    {
        extract($params, EXTR_SKIP);
        return sprintf(
            "SELECT *
                FROM core_rate_limit
                WHERE scope = '%s' AND window_start = '%s' AND (ip = '%s' OR fingerprint = '%s')
                LIMIT 1",
            sanitizeData($scope),
            sanitizeData($windowStart),
            sanitizeData($ip),
            sanitizeData($fingerprint)
        );
    }

    public static function tableExists($params = []): string
    {
        extract($params, EXTR_SKIP);

        return "SELECT COUNT(*) AS cnt FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'core_rate_limit'";
    }

    public static function deleteExpiredWindows($params = []): string
    {
        extract($params, EXTR_SKIP);

        $currentDate = date('Y-m-d H:i:s');

        return sprintf("DELETE FROM core_rate_limit
         WHERE window_start < '$currentDate' - INTERVAL %d MINUTE",
            $minutes);
    }

}