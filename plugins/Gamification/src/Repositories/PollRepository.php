<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;

/**
 * The tenant's polls (learning_gamification_polls), their options
 * (poll_options), responses (poll_responses: one per poll and learner -
 * unique) and the options chosen in a response (poll_response_options:
 * unique per response and option). Tenant-scoped by Db: an id from a
 * request resolves only here, so another tenant's poll, option or response
 * is "not found". Responses are history: never updated or deleted.
 *
 * Times (start_at, end_at, closed_at, archived_at, submitted_at) are
 * LMS-local wall time, like challenges and the Event Log.
 */
final class PollRepository
{
    private const COLUMNS = 'p.id, p.question, p.description, p.poll_type, p.max_selections, p.scale_min, p.scale_max, p.rating_low_label, p.rating_high_label,'
        . ' p.start_at, p.end_at, p.xp_reward, p.is_anonymous, p.show_results, p.status, p.closed_at, p.archived_at, p.created_at';
    private const COUNTS = ', (SELECT COUNT(*) FROM {poll_responses} r WHERE {tenant:r} AND r.poll_id = p.id) AS response_count';

    private Db $db;

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    /** Every poll of the tenant that is not archived, with its response count, newest first. */
    public function all(): array
    {
        return array_map([self::class, 'normalise'], $this->db->select('SELECT ' . self::COLUMNS . self::COUNTS . ' FROM {polls} p WHERE {tenant:p} AND p.archived_at IS NULL ORDER BY p.start_at DESC, p.id DESC'));
    }

    /** A poll of this tenant (archived included), or null. */
    public function find(int $id): ?array
    {
        $row = $this->db->selectOne('SELECT ' . self::COLUMNS . self::COUNTS . ' FROM {polls} p WHERE {tenant:p} AND p.id = :id', ['id' => $id]);
        return $row === null ? null : self::normalise($row);
    }

    /** Locks one poll row until the transaction ends: serialises its edits, closing and responses. */
    public function lock(int $id): ?array
    {
        $rows = $this->db->selectForUpdate('SELECT ' . self::COLUMNS . ', 0 AS response_count FROM {polls} p {lock} WHERE {tenant:p} AND p.id = :id', ['id' => $id]);
        return isset($rows[0]) ? self::normalise($rows[0]) : null;
    }

    public function insert(array $v, int $actorId): int
    {
        return $this->db->insert('polls', $this->columns($v) + ['status' => SqlValue::string('active'), 'created_by' => SqlValue::int($actorId)]);
    }

    public function update(int $id, array $v, int $actorId): void
    {
        $this->db->update('polls', $this->columns($v) + ['updated_at' => SqlValue::dateTime(new \DateTimeImmutable('now')), 'updated_by' => SqlValue::int($actorId)], 'id = :id', ['id' => $id]);
    }

    public function close(int $id, string $local, int $actorId): void
    {
        $this->db->update('polls', ['closed_at' => SqlValue::dateTime($local), 'closed_by' => SqlValue::int($actorId)], 'id = :id', ['id' => $id]);
    }

    /** Deleted with response history: kept (responses, events and rewards stay auditable), hidden everywhere. */
    public function archive(int $id, string $local, int $actorId): void
    {
        $this->db->update('polls', ['archived_at' => SqlValue::dateTime($local), 'archived_by' => SqlValue::int($actorId)], 'id = :id', ['id' => $id]);
    }

    /** Removes a poll that has NO responses, with its options. */
    public function delete(int $id): void
    {
        $this->db->execute('DELETE FROM {poll_options} WHERE {tenant} AND poll_id = :id', ['id' => $id]);
        $this->db->execute('DELETE FROM {polls} WHERE {tenant} AND id = :id AND NOT EXISTS (SELECT 1 FROM {poll_responses} r WHERE {tenant:r} AND r.poll_id = :id2)', ['id' => $id, 'id2' => $id]);
    }

    private function columns(array $v): array
    {
        $rating = $v['type'] === 'rating_scale';
        return [
            'question' => SqlValue::string($v['question'], 255),
            'description' => SqlValue::nullableString($v['description'] === '' ? null : $v['description'], 500),
            'poll_type' => SqlValue::string($v['type'], 24),
            'max_selections' => SqlValue::nullableInt($v['max_selections']),
            'scale_min' => SqlValue::nullableInt($rating ? $v['scale_min'] : null),
            'scale_max' => SqlValue::nullableInt($rating ? $v['scale_max'] : null),
            'rating_low_label' => SqlValue::nullableString($rating && $v['low_label'] !== '' ? $v['low_label'] : null, 64),
            'rating_high_label' => SqlValue::nullableString($rating && $v['high_label'] !== '' ? $v['high_label'] : null, 64),
            'start_at' => SqlValue::dateTime($v['start_date'] . ' 00:00:00'),
            'end_at' => SqlValue::dateTime($v['end_date'] . ' 23:59:59'),
            'xp_reward' => SqlValue::int($v['xp']),
            'is_anonymous' => SqlValue::bool($v['anonymous']),
            'show_results' => SqlValue::bool($v['show_results']),
        ];
    }

    // ------------------------------------------------------------------ options

    /** @return list<array{id: int, label: string, sort_order: int}> in display order */
    public function options(int $pollId): array
    {
        return $this->optionsOf([$pollId])[$pollId] ?? [];
    }

    /** @return array<int, list<array{id: int, label: string, sort_order: int}>> poll id => options */
    public function optionsOf(array $pollIds): array
    {
        $pollIds = array_values(array_unique(array_map('intval', $pollIds)));
        if ($pollIds === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->select('SELECT id, poll_id, label, sort_order FROM {poll_options} WHERE {tenant} AND poll_id IN (:ids) ORDER BY poll_id, sort_order, id', ['ids' => SqlValue::intList($pollIds)]) as $r) {
            $out[(int)$r['poll_id']][] = ['id' => (int)$r['id'], 'label' => (string)$r['label'], 'sort_order' => (int)$r['sort_order']];
        }
        return $out;
    }

    /** Replaces a poll's options (only while it has no responses). @param list<string> $labels */
    public function replaceOptions(int $pollId, array $labels): void
    {
        $this->db->execute('DELETE FROM {poll_options} WHERE {tenant} AND poll_id = :p', ['p' => $pollId]);
        foreach (array_values($labels) as $i => $label) {
            $this->db->insert('poll_options', ['poll_id' => SqlValue::int($pollId), 'label' => SqlValue::string($label, 255), 'sort_order' => SqlValue::int($i + 1)]);
        }
    }

    // ------------------------------------------------------------------ responses

    public function responseCount(int $pollId): int
    {
        return (int)$this->db->scalar('SELECT COUNT(*) AS n FROM {poll_responses} WHERE {tenant} AND poll_id = :p', ['p' => $pollId]);
    }

    /** @return array{id: int, rating: ?int, submitted_at: string, option_ids: list<int>}|null */
    public function responseOf(int $pollId, int $userId): ?array
    {
        return $this->responsesOf($userId, [$pollId])[$pollId] ?? null;
    }

    /** @return array{id: int, poll_id: int, user_id: int, rating: ?int, submitted_at: string}|null */
    public function response(int $responseId): ?array
    {
        $r = $this->db->selectOne('SELECT id, poll_id, user_id, rating, submitted_at FROM {poll_responses} WHERE {tenant} AND id = :id', ['id' => $responseId]);
        return $r === null ? null : ['id' => (int)$r['id'], 'poll_id' => (int)$r['poll_id'], 'user_id' => (int)$r['user_id'], 'rating' => $r['rating'] === null ? null : (int)$r['rating'], 'submitted_at' => substr((string)$r['submitted_at'], 0, 19)];
    }

    /**
     * The learner's responses, by poll (optionally only these polls).
     *
     * @return array<int, array{id: int, rating: ?int, submitted_at: string, option_ids: list<int>}>
     */
    public function responsesOf(int $userId, ?array $pollIds = null): array
    {
        $where = 'r.user_id = :u';
        $params = ['u' => $userId];
        if ($pollIds !== null) {
            if ($pollIds === []) {
                return [];
            }
            $where .= ' AND r.poll_id IN (:ids)';
            $params['ids'] = SqlValue::intList($pollIds);
        }
        $out = [];
        foreach ($this->db->select('SELECT r.id, r.poll_id, r.rating, r.submitted_at FROM {poll_responses} r WHERE {tenant:r} AND ' . $where, $params) as $r) {
            $out[(int)$r['poll_id']] = ['id' => (int)$r['id'], 'rating' => $r['rating'] === null ? null : (int)$r['rating'], 'submitted_at' => substr((string)$r['submitted_at'], 0, 19), 'option_ids' => []];
        }
        if ($out !== []) {
            $byResponse = array_column(array_map(static fn($pid, $r) => ['rid' => $r['id'], 'pid' => $pid], array_keys($out), $out), 'pid', 'rid');
            foreach ($this->db->select('SELECT response_id, option_id FROM {poll_response_options} WHERE {tenant} AND response_id IN (:ids) ORDER BY response_id, option_id', ['ids' => SqlValue::intList(array_keys($byResponse))]) as $c) {
                $out[$byResponse[(int)$c['response_id']]]['option_ids'][] = (int)$c['option_id'];
            }
        }
        return $out;
    }

    /** Stores a response and its chosen options. @param list<int> $optionIds @return int the response id */
    public function addResponse(int $pollId, int $userId, ?int $rating, array $optionIds, string $local): int
    {
        $id = $this->db->insert('poll_responses', ['poll_id' => SqlValue::int($pollId), 'user_id' => SqlValue::int($userId), 'rating' => SqlValue::nullableInt($rating), 'submitted_at' => SqlValue::dateTime($local)]);
        foreach ($optionIds as $optionId) {
            $this->db->insert('poll_response_options', ['response_id' => SqlValue::int($id), 'poll_id' => SqlValue::int($pollId), 'option_id' => SqlValue::int($optionId)]);
        }
        return $id;
    }

    // ------------------------------------------------------------------ aggregates (database-side)

    /** @return array<int, int> option id => respondents who chose it */
    public function optionCounts(int $pollId): array
    {
        $out = [];
        foreach ($this->db->select('SELECT option_id, COUNT(*) AS n FROM {poll_response_options} WHERE {tenant} AND poll_id = :p GROUP BY option_id', ['p' => $pollId]) as $r) {
            $out[(int)$r['option_id']] = (int)$r['n'];
        }
        return $out;
    }

    /** @return array<int, int> rating => responses */
    public function ratingCounts(int $pollId): array
    {
        $out = [];
        foreach ($this->db->select('SELECT rating, COUNT(*) AS n FROM {poll_responses} WHERE {tenant} AND poll_id = :p AND rating IS NOT NULL GROUP BY rating', ['p' => $pollId]) as $r) {
            $out[(int)$r['rating']] = (int)$r['n'];
        }
        return $out;
    }

    /** Responses submitted in [from, to) (LMS-local), for the Overview. */
    public function responsesBetween(\DateTimeImmutable $from, \DateTimeImmutable $to): int
    {
        return (int)$this->db->scalar('SELECT COUNT(*) AS n FROM {poll_responses} r JOIN {polls} p ON p.id = r.poll_id AND {tenant:p} WHERE {tenant:r} AND r.submitted_at >= :f AND r.submitted_at < :t', ['f' => SqlValue::dateTime($from), 't' => SqlValue::dateTime($to)]);
    }

    private static function normalise(array $r): array
    {
        $date = static fn($v): ?string => $v === null || $v === '' ? null : substr((string)$v, 0, 19);
        return [
            'id' => (int)$r['id'],
            'question' => (string)$r['question'],
            'description' => (string)($r['description'] ?? ''),
            'type' => (string)$r['poll_type'],
            'max_selections' => $r['max_selections'] === null ? null : (int)$r['max_selections'],
            'scale_min' => $r['scale_min'] === null ? null : (int)$r['scale_min'],
            'scale_max' => $r['scale_max'] === null ? null : (int)$r['scale_max'],
            'low_label' => (string)($r['rating_low_label'] ?? ''),
            'high_label' => (string)($r['rating_high_label'] ?? ''),
            'start_at' => $date($r['start_at']),
            'end_at' => $date($r['end_at']),
            'xp_reward' => (int)$r['xp_reward'],
            'anonymous' => (int)$r['is_anonymous'] !== 0,
            'show_results' => (int)$r['show_results'] !== 0,
            'status' => (string)$r['status'],
            'closed_at' => $date($r['closed_at']),
            'archived_at' => $date($r['archived_at']),
            'created_at' => $date($r['created_at']),
            'responses' => (int)($r['response_count'] ?? 0),
        ];
    }
}
