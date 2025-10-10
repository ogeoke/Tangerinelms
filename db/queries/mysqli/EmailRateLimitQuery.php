<?php 

namespace FormaLms\db\queries\mysqli;

class EmailRateLimitQuery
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
}