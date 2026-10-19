<?php

namespace Plugin\KnowledgeAssistant\Core\Limit;

/**
 * At most N requests per user per minute for one AI feature (the scope), so one learner cannot run up the bill. The window and
 * the count are kept per user and scope.
 */
class RateLimiter
{
    private $scope;

    public function __construct(string $scope)
    {
        $this->scope = mb_substr($scope, 0, 40);
    }

    public function consume(int $userId, int $maximum = 20, int $windowSeconds = 60): bool
    {
        $where = 'user_id = ' . $userId . " AND scope = '" . sql_escape_string($this->scope) . "'";
        $result = sql_query('SELECT id, window_started_at, request_count FROM aicore_rate_limits WHERE ' . $where);
        $row = $result ? sql_fetch_assoc($result) : null;
        if (!$row) {
            return (bool)sql_query('INSERT INTO aicore_rate_limits (user_id, scope, window_started_at, request_count) VALUES (' . $userId . ", '" . sql_escape_string($this->scope) . "', " . sql_get_current_date() . ', 1)');
        }
        if (strtotime((string)$row['window_started_at']) <= time() - $windowSeconds) {
            return (bool)sql_query('UPDATE aicore_rate_limits SET window_started_at = ' . sql_get_current_date() . ', request_count = 1 WHERE id = ' . (int)$row['id']);
        }
        if ((int)$row['request_count'] >= $maximum) {
            return false;
        }

        return (bool)sql_query('UPDATE aicore_rate_limits SET request_count = request_count + 1 WHERE id = ' . (int)$row['id']);
    }
}
