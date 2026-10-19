<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;
use Plugin\Gamification\Rules\RuleExecutionResult;

/**
 * Append-only processing log (learning_gamification_event_log): one row
 * per NormalizedEvent handled by RuleEngine - the event, learner, source,
 * rules matched, outcome and a short per-rule summary. The foundation for
 * the admin Event Log. Payloads are the event's typed fields only (bounded).
 */
final class EventLogRepository
{
    private const PAYLOAD_MAX = 2000;

    private Db $db;

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    public function record(NormalizedEvent $e, RuleExecutionResult $r, \DateTimeZone $tz, ?string $rawEvent = null): int
    {
        $payload = json_encode($e->logPayload(), JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
        if ($payload === false || strlen($payload) > self::PAYLOAD_MAX) {
            $payload = json_encode(['source' => $e->sourceRef(), 'truncated' => true]);
        }
        return $this->db->insert('event_log', [
            'event_name' => SqlValue::string($e->name(), 64),
            'raw_event' => SqlValue::nullableString($rawEvent, 128),
            'user_id' => SqlValue::int($e->userId()),
            'source_type' => SqlValue::string($e->sourceType(), 32),
            'source_ref' => SqlValue::string($e->sourceRef(), 191),
            'course_id' => SqlValue::nullableInt($e->courseId()),
            'payload_json' => SqlValue::string($payload),
            'rules_matched' => SqlValue::int($r->rulesMatched),
            'result' => SqlValue::string($r->status, 24),
            'result_detail' => SqlValue::string(mb_substr($r->summary(), 0, 500), 500),
            'occurred_at' => SqlValue::dateTime($e->occurredAt()->setTimezone($tz)),
        ]);
    }

    /**
     * The tenant's most recent entries, newest first (the admin Event Log).
     *
     * @return array<int, array<string, mixed>>
     */
    public function recent(int $limit): array
    {
        return $this->db->select(
            'SELECT id, event_name, raw_event, user_id, source_ref, course_id, payload_json, rules_matched, result, result_detail, occurred_at'
            . ' FROM {event_log} WHERE {tenant} ORDER BY occurred_at DESC, id DESC',
            [],
            max(1, $limit)
        );
    }

    /**
     * The tenant's entries for $names, counted by result (the streak
     * backfill audit, read-only).
     *
     * @param list<string> $names
     * @return array<string, int> result => entries
     */
    public function countsByResult(array $names): array
    {
        if ($names === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->select('SELECT result AS r, COUNT(*) AS n FROM {event_log} WHERE {tenant} AND event_name IN (:names) GROUP BY result ORDER BY result', ['names' => SqlValue::stringList(array_values($names), 64)]) as $row) {
            $out[(string)$row['r']] = (int)$row['n'];
        }
        return $out;
    }

    public function find(int $id): ?array
    {
        return $this->db->selectOne('SELECT * FROM {event_log} WHERE {tenant} AND id = :id', ['id' => $id]);
    }
}
