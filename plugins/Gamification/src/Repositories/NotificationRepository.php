<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;

/**
 * Celebration outbox (learning_gamification_notifications). RewardEngine
 * writes rows in the reward transaction; delivery (polling endpoint,
 * mark-shown, toasts, per-kind settings) is Phase 3 M8 / Phase 8 work.
 */
final class NotificationRepository
{
    private Db $db;

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    public function enqueue(int $userId, string $kind, array $payload, ?int $ledgerId): int
    {
        return $this->db->insert('notifications', [
            'user_id' => SqlValue::int($userId),
            'kind' => SqlValue::string($kind, 24),
            'payload_json' => SqlValue::string((string)json_encode($payload, JSON_UNESCAPED_UNICODE)),
            'ledger_id' => SqlValue::nullableInt($ledgerId),
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    public function pendingFor(int $userId): array
    {
        return $this->db->select('SELECT * FROM {notifications} WHERE {tenant} AND user_id = :u AND shown_at IS NULL ORDER BY id', ['u' => $userId]);
    }
}
