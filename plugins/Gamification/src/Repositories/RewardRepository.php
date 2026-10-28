<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;

/**
 * The shared reward catalogue (learning_gamification_rewards) and its
 * append-only audit (reward_events), for the Db's tenant only.
 */
final class RewardRepository
{
    private Db $db;

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    /** @return list<array> newest first */
    public function all(bool $withArchived = false): array
    {
        return $this->db->select('SELECT * FROM {rewards} r WHERE {tenant:r}' . ($withArchived ? '' : ' AND r.archived_at IS NULL') . ' ORDER BY r.id DESC');
    }

    public function find(int $id): ?array
    {
        return $this->db->selectOne('SELECT * FROM {rewards} r WHERE {tenant:r} AND r.id = :id', ['id' => $id]);
    }

    /** Locks the row until the transaction ends (stock changes and redemptions start here). */
    public function lock(int $id): ?array
    {
        $rows = $this->db->selectForUpdate('SELECT * FROM {rewards} r {lock} WHERE {tenant:r} AND r.id = :id', ['id' => $id]);
        return $rows[0] ?? null;
    }

    public function insert(array $v, int $actorId): int
    {
        return $this->db->insert('rewards', $this->columns($v) + ['created_by' => SqlValue::int($actorId), 'created_at' => SqlValue::dateTime(new \DateTimeImmutable('now'))]);
    }

    public function update(int $id, array $v, int $actorId): void
    {
        $this->db->update('rewards', $this->columns($v) + ['updated_by' => SqlValue::int($actorId), 'updated_at' => SqlValue::dateTime(new \DateTimeImmutable('now'))], 'id = :id', ['id' => $id]);
    }

    public function setImage(int $id, ?string $path, ?string $hash): void
    {
        $this->db->update('rewards', ['image_path' => SqlValue::nullableString($path, 255), 'image_hash' => SqlValue::nullableString($hash, 16)], 'id = :id', ['id' => $id]);
    }

    public function setActive(int $id, bool $active, int $actorId): void
    {
        $this->db->update('rewards', ['is_active' => SqlValue::int($active ? 1 : 0), 'updated_by' => SqlValue::int($actorId), 'updated_at' => SqlValue::dateTime(new \DateTimeImmutable('now'))], 'id = :id', ['id' => $id]);
    }

    public function archive(int $id, int $actorId): void
    {
        $now = SqlValue::dateTime(new \DateTimeImmutable('now'));
        $this->db->update('rewards', ['archived_at' => $now, 'archived_by' => SqlValue::int($actorId), 'is_active' => SqlValue::int(0)], 'id = :id AND archived_at IS NULL', ['id' => $id]);
    }

    /** Changes a limited stock by $delta (the row is locked by the caller); unlimited stock (NULL) is left alone. */
    public function adjustStock(int $id, int $delta): void
    {
        $this->db->execute('UPDATE {rewards} SET stock_remaining = stock_remaining + :d WHERE {tenant} AND id = :id AND stock_remaining IS NOT NULL', ['d' => $delta, 'id' => $id]);
    }

    /** How many rewards, redemptions and gift awards still reference a stored image path (apart from one reward). */
    public function imageReferences(string $path, ?int $exceptRewardId = null): int
    {
        $n = (int)$this->db->scalar('SELECT COUNT(*) FROM {rewards} r WHERE {tenant:r} AND r.image_path = :p AND r.id <> :x', ['p' => $path, 'x' => $exceptRewardId ?? 0]);
        $n += (int)$this->db->scalar('SELECT COUNT(*) FROM {reward_redemptions} d WHERE {tenant:d} AND d.snap_image_path = :p', ['p' => $path]);
        $n += (int)$this->db->scalar('SELECT COUNT(*) FROM {challenge_gift_awards} g WHERE {tenant:g} AND g.snap_image_path = :p', ['p' => $path]);
        return $n;
    }

    /** One audit row (reward_events); call inside the transaction that made the change. */
    public function event(string $subjectType, int $subjectId, ?string $from, ?string $to, string $actorKind, ?int $actorId, ?string $note = null): void
    {
        $this->db->insert('reward_events', [
            'subject_type' => SqlValue::string($subjectType, 16), 'subject_id' => SqlValue::int($subjectId),
            'from_status' => SqlValue::nullableString($from, 24), 'to_status' => SqlValue::nullableString($to, 24),
            'actor_kind' => SqlValue::string($actorKind, 16), 'actor_id' => SqlValue::nullableInt($actorId),
            'note' => SqlValue::nullableString($note === null ? null : mb_substr($note, 0, 500), 500),
            'created_at' => SqlValue::dateTime(new \DateTimeImmutable('now')), // the same clock as the request and award times
        ]);
    }

    /**
     * Status history of several subjects of one type, oldest first.
     *
     * @param list<int> $ids
     * @return array<int, list<array>> subject id => events
     */
    public function eventsFor(string $subjectType, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->select('SELECT * FROM {reward_events} e WHERE {tenant:e} AND e.subject_type = :t AND e.subject_id IN (:ids) ORDER BY e.id', ['t' => $subjectType, 'ids' => SqlValue::intList($ids)]) as $e) {
            $out[(int)$e['subject_id']][] = $e;
        }
        return $out;
    }

    /** @return list<array> */
    public function events(string $subjectType, int $subjectId): array
    {
        return $this->db->select('SELECT * FROM {reward_events} e WHERE {tenant:e} AND e.subject_type = :t AND e.subject_id = :i ORDER BY e.id', ['t' => $subjectType, 'i' => $subjectId]);
    }

    private function columns(array $v): array
    {
        return [
            'name' => SqlValue::string($v['name'], 150), 'description' => SqlValue::nullableString($v['description'], 1000),
            'reward_type' => SqlValue::string($v['reward_type'], 16), 'points_cost' => SqlValue::nullableInt($v['points_cost']),
            'instructions' => SqlValue::nullableString($v['instructions'], 1000), 'course_id' => SqlValue::nullableInt($v['course_id']),
            'stock_remaining' => SqlValue::nullableInt($v['stock_remaining']), 'max_per_learner' => SqlValue::nullableInt($v['max_per_learner']),
            'available_from' => SqlValue::nullableDateTime($v['available_from']), 'available_until' => SqlValue::nullableDateTime($v['available_until']),
            'eligibility_json' => SqlValue::nullableString($v['eligibility_json']),
            'is_active' => SqlValue::int($v['active'] ? 1 : 0), 'auto_approve' => SqlValue::int($v['auto_approve'] ? 1 : 0),
        ];
    }
}
