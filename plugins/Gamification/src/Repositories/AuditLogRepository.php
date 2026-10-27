<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;

/**
 * Append-only audit trail of manual/admin actions (learning_gamification_audit_log),
 * scoped to the Db's tenant. Rows are never updated or deleted.
 */
final class AuditLogRepository
{
    private Db $db;

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    /**
     * @param array|null $before JSON-encodable state before the change
     * @param array|null $after  JSON-encodable state after the change
     */
    public function record(string $action, string $targetType, ?string $targetId, ?int $actorId, ?array $before = null, ?array $after = null, ?string $reason = null, ?int $subjectUserId = null): int
    {
        return $this->db->insert('audit_log', [
            'actor_user_id' => SqlValue::nullableInt($actorId),
            'action' => SqlValue::string($action, 64),
            'target_type' => SqlValue::string($targetType, 32),
            'target_id' => SqlValue::nullableString($targetId, 64),
            'subject_user_id' => SqlValue::nullableInt($subjectUserId),
            'reason' => SqlValue::nullableString($reason, 500),
            'before_json' => SqlValue::nullableString($before === null ? null : json_encode($before, JSON_UNESCAPED_UNICODE)),
            'after_json' => SqlValue::nullableString($after === null ? null : json_encode($after, JSON_UNESCAPED_UNICODE)),
            'ip_address' => SqlValue::nullableString(self::clientIp(), 45),
        ]);
    }

    private static function clientIp(): ?string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? null;
        return is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null;
    }
}
