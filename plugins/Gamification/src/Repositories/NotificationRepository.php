<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;

/**
 * Celebration outbox (learning_gamification_notifications). RewardEngine,
 * BadgeService and AchievementService write rows in the reward transaction;
 * NotificationService delivers them (Notifications): each row is claimed
 * once with a conditional UPDATE (shown_at IS NULL), so two tabs or two
 * requests can never both deliver it. A row that is never displayed
 * (expired, or its kind switched off) is claimed with dismissed_at set too.
 * Rows are never deleted: the learner Activity feed reads level_up rows.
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

    /**
     * Up to $limit undelivered rows of the learner, oldest first.
     *
     * @return array<int, array<string, mixed>>
     */
    public function pending(int $userId, int $limit): array
    {
        return $this->db->select('SELECT id, kind, payload_json, created_at FROM {notifications} WHERE {tenant} AND user_id = :u AND shown_at IS NULL ORDER BY id', ['u' => $userId], $limit);
    }

    /**
     * Claims one undelivered row of the learner: true for exactly one caller.
     * $suppressed records that it was not displayed (dismissed_at = shown_at).
     */
    public function claim(int $userId, int $id, \DateTimeImmutable $at, bool $suppressed): bool
    {
        $set = ['shown_at' => SqlValue::dateTime($at)];
        if ($suppressed) {
            $set['dismissed_at'] = SqlValue::dateTime($at);
        }
        return $this->db->update('notifications', $set, 'id = :id AND user_id = :u AND shown_at IS NULL', ['id' => $id, 'u' => $userId]) === 1;
    }

    /** Claims, as not displayed, every undelivered row of the learner created before $before (database clock). */
    public function expire(int $userId, \DateTimeImmutable $before, \DateTimeImmutable $at): int
    {
        return $this->db->update(
            'notifications',
            ['shown_at' => SqlValue::dateTime($at), 'dismissed_at' => SqlValue::dateTime($at)],
            'user_id = :u AND shown_at IS NULL AND created_at < :before',
            ['u' => $userId, 'before' => SqlValue::dateTime($before)]
        );
    }
}
