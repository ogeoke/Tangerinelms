<?php 

namespace FormaLms\db\queries\mssql;

class EmailRateLimitQuery
{
    public static function insertEmailRateLimit($params = []): string
    {
        extract($params, EXTR_SKIP);
        return sprintf(
                "IF EXISTS (
                    SELECT 1 FROM core_email_rate_limit
                    WHERE ip_address = '%s' AND user_agent_hash = '%s' AND window_start = '%s'
                )
                BEGIN
                    UPDATE core_email_rate_limit
                    SET ip_count = ip_count + 1,
                        fingerprint_count = fingerprint_count + 1,
                        updated_at = GETDATE()
                    WHERE ip_address = '%s' AND user_agent_hash = '%s' AND window_start = '%s'
                END
                ELSE
                BEGIN
                    INSERT INTO core_email_rate_limit (ip_address, user_agent_hash, window_start, email, ip_count, fingerprint_count, created_at, updated_at)
                    VALUES ('%s', '%s', '%s', '%s', 1, 1, GETDATE(), GETDATE())
                END",
                addslashes($ip),
                addslashes($fingerprint),
                addslashes($windowStart),
                addslashes($ip),
                addslashes($fingerprint),
                addslashes($windowStart),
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
                "SELECT TOP 1 ip_count, fingerprint_count, window_start
                FROM core_email_rate_limit
                WHERE ip_address = '%s' AND user_agent_hash = '%s' AND window_start = '%s'",
                addslashes($ip),
                addslashes($fingerprint),
                addslashes($windowStart)
            );
    }
}