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

    /** A row for $kind; $silent stores it already claimed and not displayed (a record that the item is known). */
    public function record(int $userId, string $kind, array $payload, \DateTimeImmutable $at, bool $silent): int
    {
        $row = [
            'user_id' => SqlValue::int($userId),
            'kind' => SqlValue::string($kind, 24),
            'payload_json' => SqlValue::string((string)json_encode($payload, JSON_UNESCAPED_UNICODE)),
        ];
        if ($silent) {
            $row['shown_at'] = SqlValue::dateTime($at);
            $row['dismissed_at'] = SqlValue::dateTime($at);
        }
        return $this->db->insert('notifications', $row);
    }

    /**
     * The learner's rows of these kinds, as [kind => [ref => true]] (a kind without an item, like the baseline marker, maps to [0 => true]).
     *
     * @param list<string> $kinds
     * @return array<string, array<int, bool>>
     */
    public function announced(int $userId, array $kinds): array
    {
        $in = [];
        $params = ['u' => $userId];
        foreach (array_values($kinds) as $i => $kind) {
            $in[] = ':k' . $i;
            $params['k' . $i] = $kind;
        }
        $out = [];
        foreach ($this->db->select('SELECT kind, payload_json FROM {notifications} WHERE {tenant} AND user_id = :u AND kind IN (' . implode(', ', $in) . ')', $params) as $row) {
            $payload = json_decode((string)$row['payload_json'], true);
            $out[(string)$row['kind']][(int)(is_array($payload) ? ($payload['ref'] ?? 0) : 0)] = true;
        }
        return $out;
    }

    /** The lowest row id of an announced item for the learner (payload starts {"ref":N,), or null. */
    public function firstRowOf(int $userId, string $kind, int $ref): ?int
    {
        $id = $this->db->scalar('SELECT MIN(id) FROM {notifications} WHERE {tenant} AND user_id = :u AND kind = :k AND payload_json LIKE :p', ['u' => $userId, 'k' => $kind, 'p' => '{"ref":' . $ref . ',%']);
        return $id === null ? null : (int)$id;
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
