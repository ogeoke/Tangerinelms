<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;

/**
 * The tenant's challenges (learning_gamification_challenges), learner
 * participation (challenge_participants: one row per challenge and learner -
 * unique; completion rank unique per challenge) and the counted progress
 * events (challenge_progress: unique progress_key). Tenant-scoped by Db: an
 * id from a request resolves only here, so another tenant's challenge is
 * "not found". Participation and progress rows are history: never deleted.
 *
 * Times in start_at / end_at / joined_at / completed_at / occurred_at are
 * LMS-local wall time (the LMS timezone), like the Event Log.
 */
final class ChallengeRepository
{
    private const COLUMNS = 'c.id, c.title, c.description, c.icon, c.challenge_type, c.trigger_event, c.conditions_json, c.target, c.participation, c.max_winners,'
        . ' c.start_at, c.end_at, c.reward_xp, c.reward_badge_id, c.reward_id, c.config_json, c.eligibility_json, c.status, c.ended_at, c.created_at';
    private const COUNTS = ', (SELECT COUNT(*) FROM {challenge_participants} p WHERE {tenant:p} AND p.challenge_id = c.id) AS participant_count,'
        . ' (SELECT COUNT(*) FROM {challenge_participants} q WHERE {tenant:q} AND q.challenge_id = c.id AND q.completed_at IS NOT NULL) AS completed_count';

    private Db $db;

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    /** Every challenge of the tenant with participant / completion counts, newest first. */
    public function all(): array
    {
        return array_map([self::class, 'normalise'], $this->db->select('SELECT ' . self::COLUMNS . self::COUNTS . ' FROM {challenges} c WHERE {tenant:c} ORDER BY c.id DESC'));
    }

    public function find(int $id): ?array
    {
        $row = $this->db->selectOne('SELECT ' . self::COLUMNS . self::COUNTS . ' FROM {challenges} c WHERE {tenant:c} AND c.id = :id', ['id' => $id]);
        return $row === null ? null : self::normalise($row);
    }

    /** Locks one challenge row until the transaction ends: serialises its edits, joins and completions. */
    public function lock(int $id): ?array
    {
        $rows = $this->db->selectForUpdate('SELECT ' . self::COLUMNS . ', 0 AS participant_count, 0 AS completed_count FROM {challenges} c {lock} WHERE {tenant:c} AND c.id = :id', ['id' => $id]);
        return isset($rows[0]) ? self::normalise($rows[0]) : null;
    }

    /** Enabled, not ended challenges counting $event whose window contains $local. */
    public function openFor(string $event, string $local): array
    {
        return array_map([self::class, 'normalise'], $this->db->select(
            'SELECT ' . self::COLUMNS . ', 0 AS participant_count, 0 AS completed_count FROM {challenges} c WHERE {tenant:c} AND c.status = :s AND c.ended_at IS NULL'
            . ' AND c.trigger_event = :e AND c.start_at <= :t AND c.end_at >= :t2 ORDER BY c.id',
            ['s' => 'active', 'e' => $event, 't' => SqlValue::dateTime($local), 't2' => SqlValue::dateTime($local)]
        ));
    }

    /**
     * New challenges are 'active' (ChallengeCatalogService::create). The
     * default-configuration seeder inserts its templates 'disabled' with the
     * system actor (null): a disabled challenge is never counted (openFor())
     * and never shown to learners until an administrator enables it.
     */
    public function insert(array $v, ?int $actorId, string $status = 'active'): int
    {
        if (!in_array($status, ['active', 'disabled'], true)) {
            throw new \InvalidArgumentException('A new challenge is active or disabled.');
        }
        return $this->db->insert('challenges', $this->columns($v) + ['status' => SqlValue::string($status, 16), 'created_by' => SqlValue::nullableInt($actorId)]);
    }

    public function update(int $id, array $v, int $actorId): void
    {
        $this->db->update('challenges', $this->columns($v) + ['updated_at' => SqlValue::dateTime(new \DateTimeImmutable('now')), 'updated_by' => SqlValue::int($actorId)], 'id = :id', ['id' => $id]);
    }

    public function setStatus(int $id, string $status, int $actorId): void
    {
        $this->db->update('challenges', ['status' => SqlValue::string($status, 16), 'updated_at' => SqlValue::dateTime(new \DateTimeImmutable('now')), 'updated_by' => SqlValue::int($actorId)], 'id = :id', ['id' => $id]);
    }

    public function end(int $id, string $local, int $actorId): void
    {
        $this->db->update('challenges', ['ended_at' => SqlValue::dateTime($local), 'ended_by' => SqlValue::int($actorId)], 'id = :id', ['id' => $id]);
    }

    /** Participation or counted progress exists: the challenge has history. */
    public function hasHistory(int $id): bool
    {
        return (int)$this->db->scalar('SELECT COUNT(*) AS n FROM {challenge_participants} WHERE {tenant} AND challenge_id = :id', ['id' => $id])
            + (int)$this->db->scalar('SELECT COUNT(*) AS n FROM {challenge_progress} WHERE {tenant} AND challenge_id = :id', ['id' => $id]) > 0;
    }

    // ------------------------------------------------------------------ participants

    public function participant(int $challengeId, int $userId): ?array
    {
        $row = $this->db->selectOne('SELECT id, challenge_id, user_id, progress, joined_at, last_progress_at, completed_at, winner_rank FROM {challenge_participants} WHERE {tenant} AND challenge_id = :c AND user_id = :u', ['c' => $challengeId, 'u' => $userId]);
        return $row === null ? null : self::participantRow($row);
    }

    /** @return array<int, array> challenge id => the learner's participant row */
    public function participationOf(int $userId): array
    {
        $out = [];
        foreach ($this->db->select('SELECT id, challenge_id, user_id, progress, joined_at, last_progress_at, completed_at, winner_rank FROM {challenge_participants} WHERE {tenant} AND user_id = :u', ['u' => $userId]) as $row) {
            $out[(int)$row['challenge_id']] = self::participantRow($row);
        }
        return $out;
    }

    /** Must run while the challenge row is locked (no concurrent duplicate). */
    public function addParticipant(int $challengeId, int $userId, string $joinedLocal): array
    {
        $this->db->insert('challenge_participants', ['challenge_id' => SqlValue::int($challengeId), 'user_id' => SqlValue::int($userId), 'progress' => SqlValue::int(0), 'joined_at' => SqlValue::dateTime($joinedLocal)]);
        return $this->participant($challengeId, $userId);
    }

    public function setProgress(int $participantId, int $progress, string $local): void
    {
        $this->db->update('challenge_participants', ['progress' => SqlValue::int($progress), 'last_progress_at' => SqlValue::dateTime($local)], 'id = :id', ['id' => $participantId]);
    }

    public function complete(int $participantId, string $local, int $rank): void
    {
        $this->db->update('challenge_participants', ['completed_at' => SqlValue::dateTime($local), 'winner_rank' => SqlValue::int($rank)], 'id = :id AND completed_at IS NULL', ['id' => $participantId]);
    }

    public function completedCount(int $challengeId): int
    {
        return (int)$this->db->scalar('SELECT COUNT(*) AS n FROM {challenge_participants} WHERE {tenant} AND challenge_id = :c AND completed_at IS NOT NULL', ['c' => $challengeId]);
    }

    /** @return list<array{user_id: int, progress: int, joined_at: ?string, completed_at: ?string, winner_rank: ?int}> completed first (by rank), then by progress */
    public function participantsOf(int $challengeId, int $limit): array
    {
        $rows = $this->db->select(
            'SELECT user_id, progress, joined_at, completed_at, winner_rank, id, challenge_id, last_progress_at FROM {challenge_participants} WHERE {tenant} AND challenge_id = :c'
            . ' ORDER BY CASE WHEN winner_rank IS NULL THEN 1 ELSE 0 END, winner_rank, progress DESC, id',
            ['c' => $challengeId],
            $limit
        );
        return array_map([self::class, 'participantRow'], $rows);
    }

    /** Distinct learners who take part in any challenge, and how many of their participations are completed. */
    public function totals(): array
    {
        $row = $this->db->selectOne('SELECT COUNT(DISTINCT p.user_id) AS learners, COUNT(*) AS participations, SUM(CASE WHEN p.completed_at IS NOT NULL THEN 1 ELSE 0 END) AS completions FROM {challenge_participants} p JOIN {challenges} c ON c.id = p.challenge_id AND {tenant:c} WHERE {tenant:p}');
        return ['learners' => (int)($row['learners'] ?? 0), 'participations' => (int)($row['participations'] ?? 0), 'completions' => (int)($row['completions'] ?? 0)];
    }

    /** Completions in [from, to) (LMS-local), for the Overview. */
    public function completionsBetween(\DateTimeImmutable $from, \DateTimeImmutable $to): int
    {
        return (int)$this->db->scalar('SELECT COUNT(*) AS n FROM {challenge_participants} p JOIN {challenges} c ON c.id = p.challenge_id AND {tenant:c} WHERE {tenant:p} AND p.completed_at >= :f AND p.completed_at < :t', ['f' => SqlValue::dateTime($from), 't' => SqlValue::dateTime($to)]);
    }

    // ------------------------------------------------------------------ progress log

    /** Records one counted event; false when this occurrence was already counted. */
    public function addProgress(int $challengeId, int $userId, string $key, string $event, string $unit, string $local): bool
    {
        return $this->db->insertIfAbsent('challenge_progress', [
            'challenge_id' => SqlValue::int($challengeId),
            'user_id' => SqlValue::int($userId),
            'progress_key' => SqlValue::string($key, 64),
            'event_name' => SqlValue::string($event, 64),
            'unit_key' => SqlValue::string($unit, 191),
            'activity_date' => SqlValue::date(substr($local, 0, 10)),
            'occurred_at' => SqlValue::dateTime($local),
        ], 'progress_key') !== null;
    }

    public function distinctUnits(int $challengeId, int $userId): int
    {
        return (int)$this->db->scalar('SELECT COUNT(DISTINCT unit_key) AS n FROM {challenge_progress} WHERE {tenant} AND challenge_id = :c AND user_id = :u', ['c' => $challengeId, 'u' => $userId]);
    }

    /** @return list<string> distinct activity dates ('Y-m-d'), ascending */
    public function activityDates(int $challengeId, int $userId): array
    {
        return array_map(static fn($r) => substr((string)$r['d'], 0, 10), $this->db->select(
            'SELECT DISTINCT activity_date AS d FROM {challenge_progress} WHERE {tenant} AND challenge_id = :c AND user_id = :u ORDER BY activity_date',
            ['c' => $challengeId, 'u' => $userId]
        ));
    }

    // ------------------------------------------------------------------ mapping

    private function columns(array $v): array
    {
        return [
            'title' => SqlValue::string($v['title'], 150),
            'description' => SqlValue::string($v['description'], 500),
            'icon' => SqlValue::string($v['icon'], 64),
            'challenge_type' => SqlValue::string($v['type'], 32),
            'trigger_event' => SqlValue::string($v['trigger'], 64),
            'conditions_json' => SqlValue::string(json_encode(array_map(static fn($c) => $c->toArray(), $v['conditions']))),
            'target' => SqlValue::int($v['target']),
            'participation' => SqlValue::string($v['opt_in'] ? 'opt_in' : 'open', 16),
            'max_winners' => SqlValue::int($v['max_winners']),
            'start_at' => SqlValue::dateTime($v['start_date'] . ' 00:00:00'),
            'end_at' => SqlValue::dateTime($v['end_date'] . ' 23:59:59'),
            'reward_xp' => SqlValue::int($v['xp']),
            'reward_badge_id' => SqlValue::nullableInt($v['badge_id']),
            'reward_id' => SqlValue::nullableInt($v['gift_id']),
            'config_json' => SqlValue::nullableString($v['gift_instructions'] === null ? null : json_encode(['gift_instructions' => $v['gift_instructions']], JSON_UNESCAPED_UNICODE)),
            'eligibility_json' => SqlValue::string(json_encode(['audience' => $v['eligibility']])),
        ];
    }

    private static function normalise(array $r): array
    {
        $conditions = json_decode((string)($r['conditions_json'] ?? '[]'), true);
        $eligibility = json_decode((string)($r['eligibility_json'] ?? ''), true);
        return [
            'id' => (int)$r['id'],
            'title' => (string)$r['title'],
            'description' => (string)($r['description'] ?? ''),
            'icon' => (string)($r['icon'] ?? 'flag'),
            'type' => (string)$r['challenge_type'],
            'trigger' => (string)($r['trigger_event'] ?? ''),
            'conditions' => is_array($conditions) ? $conditions : [],
            'target' => max(1, (int)$r['target']),
            'opt_in' => (string)$r['participation'] === 'opt_in',
            'max_winners' => (int)($r['max_winners'] ?? 0),
            'start_at' => self::time($r['start_at']),
            'end_at' => self::time($r['end_at']),
            'reward_xp' => (int)$r['reward_xp'],
            'reward_badge_id' => $r['reward_badge_id'] === null ? null : (int)$r['reward_badge_id'],
            'reward_id' => ($r['reward_id'] ?? null) === null ? null : (int)$r['reward_id'],
            'gift_instructions' => (json_decode((string)($r['config_json'] ?? ''), true)['gift_instructions'] ?? null),
            'eligibility' => is_array($eligibility) && is_string($eligibility['audience'] ?? null) ? $eligibility['audience'] : 'all',
            'status' => (string)$r['status'],
            'ended_at' => self::time($r['ended_at']),
            'participants' => (int)($r['participant_count'] ?? 0),
            'completed' => (int)($r['completed_count'] ?? 0),
        ];
    }

    private static function participantRow(array $r): array
    {
        return [
            'id' => (int)$r['id'],
            'challenge_id' => (int)$r['challenge_id'],
            'user_id' => (int)$r['user_id'],
            'progress' => (int)$r['progress'],
            'joined_at' => self::time($r['joined_at'] ?? null),
            'last_progress_at' => self::time($r['last_progress_at'] ?? null),
            'completed_at' => self::time($r['completed_at'] ?? null),
            'winner_rank' => $r['winner_rank'] === null ? null : (int)$r['winner_rank'],
        ];
    }

    private static function time($value): ?string
    {
        return $value === null || $value === '' ? null : substr((string)$value, 0, 19);
    }
}
