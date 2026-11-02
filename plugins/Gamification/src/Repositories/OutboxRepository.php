<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Events\Actor;
use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;
use Plugin\Gamification\Infrastructure\TenantScope;

/**
 * The event outbox (learning_gamification_event_outbox): durable delivery
 * of normalized LMS events to RuleEngine. Delivery state only - what the
 * rules did is RuleEngine's event_log, never written here.
 *
 * Row lifecycle (status):
 *   pending     waiting to be processed; claimable once available_at <= now
 *               (a retry waits for its backoff time there)
 *   processing  claimed by a worker (lock_token) and leased until
 *               available_at; claimable again when the lease has expired
 *               (the worker died)
 *   processed   RuleEngine handled it (whatever the rules decided)
 *   failed      terminal: permanently invalid, rejected, or out of
 *               attempts - kept until an administrator retries it
 *               (retryFailed) or the retention cleanup removes it
 *
 * Identity: dedupe_hash = sha256("gmf-outbox1|<tenant>|<event identity>"),
 * unique - the NormalizedEvent identity (name | learner | source |
 * occurrence) bound to the tenant ("enterprise" for tenant_id IS NULL, so
 * Enterprise duplicates collide exactly like a tenant's, on every engine).
 * test.completed and test.passed of one attempt share the occurrence but
 * not the name: two rows.
 *
 * All times are UTC. occurred_at is the instant the LMS raised the event
 * (NormalizedEvent::occurredAt), never the processing time.
 *
 * actor_kind / actor_id (Streak Tracking S2): who caused the event, as the
 * trusted code that raised it attached it (NormalizedEvent::actor()). Not in
 * the identity: a redelivery keeps the first row's actor. NULL is unknown -
 * also every row queued before attribution existed.
 *
 * enqueue() is tenant-scoped (the Db's TenantScope, captured when the LMS
 * event fired) and runs on the LMS connection inside whatever transaction
 * the LMS has open. Everything else is worker maintenance across tenants
 * (Db::*AcrossTenants on this maintenance table); the worker processes each
 * row under the tenant stored with it.
 */
final class OutboxRepository
{
    public const PENDING = 'pending';
    public const PROCESSING = 'processing';
    public const PROCESSED = 'processed';
    public const FAILED = 'failed';

    /** Largest stored fields payload (bytes of JSON). */
    public const MAX_FIELDS_JSON = 2000;

    private Db $db;

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    public static function hash(TenantScope $scope, NormalizedEvent $event): string
    {
        return hash('sha256', 'gmf-outbox1|' . ($scope->isEnterprise() ? 'enterprise' : 't' . $scope->tenantId()) . '|' . $event->identity());
    }

    /**
     * Queues one normalized event for this Db's tenant. Returns the row id,
     * or null when the same occurrence is already in the outbox (whatever
     * its status). One SELECT + one INSERT; no rule, reward or learner work.
     *
     * @throws \InvalidArgumentException when the event cannot be stored within bounds
     */
    public function enqueue(NormalizedEvent $event, ?string $rawEvent, \DateTimeImmutable $now): ?int
    {
        $fields = $event->fields();
        $json = $fields === [] ? null : json_encode($fields, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
        if ($json === false || ($json !== null && strlen($json) > self::MAX_FIELDS_JSON)) {
            throw new \InvalidArgumentException('The event fields do not fit the outbox payload limit.');
        }
        if ($rawEvent !== null && !preg_match('/^[a-z][a-z0-9_.]{0,127}$/', $rawEvent)) {
            $rawEvent = null;
        }
        $utc = self::utc($now);
        return $this->db->insertIfAbsent('event_outbox', [
            'dedupe_hash' => SqlValue::string(self::hash($this->db->scope(), $event), 64),
            'event_name' => SqlValue::string($event->name(), 64),
            'user_id' => SqlValue::int($event->userId()),
            'source_ref' => SqlValue::string($event->sourceRef(), 191),
            'occurrence' => SqlValue::nullableString($event->occurrence() === '' ? null : $event->occurrence(), 128),
            'raw_event' => SqlValue::nullableString($rawEvent, 128),
            'fields_json' => SqlValue::nullableString($json, self::MAX_FIELDS_JSON),
            'occurred_at' => SqlValue::dateTime(self::utc($event->occurredAt())),
            'status' => SqlValue::string(self::PENDING),
            'attempts' => SqlValue::int(0),
            'available_at' => SqlValue::dateTime($utc),
            'created_at' => SqlValue::dateTime($utc),
            // Who caused the event (Streak Tracking S2): metadata, not part of the identity; NULL = unknown.
            'actor_kind' => SqlValue::nullableString($event->actor()->kind() === Actor::UNKNOWN ? null : $event->actor()->kind(), 16),
            'actor_id' => SqlValue::nullableInt($event->actor()->userId()),
            // The trusted original completion time (historical completion protection); NULL = unknown.
            'completed_at' => SqlValue::nullableDateTime($event->completedAt() === null ? null : self::utc($event->completedAt())),
        ], 'dedupe_hash');
    }

    /**
     * Claims up to $limit due rows for $token: processing rows whose lease
     * has expired, then pending rows whose available_at has come, oldest
     * event first. One short transaction (locking SELECT that skips rows other
     * workers hold + UPDATE), then the rows are the caller's until
     * $leaseSeconds have passed. Each claim counts as an attempt.
     *
     * @param list<int>|null $ids only these rows (inline processing of a request's own events)
     * @param TenantScope|null $only only this tenant's rows (operator filter)
     * @return list<array<string, mixed>> the claimed rows
     */
    public function claim(int $limit, string $token, \DateTimeImmutable $now, int $leaseSeconds, ?array $ids = null, ?TenantScope $only = null): array
    {
        if ($limit < 1 || !preg_match('/^[0-9a-f]{32}$/', $token) || $leaseSeconds < 1 || ($ids !== null && $ids === [])) {
            throw new \InvalidArgumentException('Invalid claim.');
        }
        $utc = self::utc($now);
        $where = '';
        $params = ['now' => $utc];
        if ($ids !== null) {
            $where .= ' AND o.id IN (:ids)';
            $params['ids'] = SqlValue::intList($ids);
        }
        if ($only !== null) {
            $where .= $only->isEnterprise() ? ' AND o.tenant_id IS NULL' : ' AND o.tenant_id = :tenant';
            if (!$only->isEnterprise()) {
                $params['tenant'] = $only->tenantId();
            }
        }
        return $this->db->transaction(function (Db $db) use ($limit, $token, $utc, $leaseSeconds, $where, $params): array {
            // Expired leases first (a worker died), then due pending rows; each an equality on
            // status, so the (status, occurred_at) index yields the order and the scan stops at $limit.
            $ids = [];
            foreach ([self::PROCESSING, self::PENDING] as $status) {
                if (count($ids) >= $limit) {
                    break;
                }
                foreach ($db->lockAcrossTenants('SELECT o.id FROM {event_outbox} o {lock} WHERE o.status = :status AND o.available_at <= :now' . $where . ' ORDER BY o.occurred_at, o.id', ['status' => $status] + $params, $limit - count($ids)) as $r) {
                    $ids[] = (int)$r['id'];
                }
            }
            if ($ids === []) {
                return [];
            }
            $db->executeAcrossTenants(
                'UPDATE {event_outbox} SET status = :processing, lock_token = :token, available_at = :lease, attempts = attempts + 1, last_attempt_at = :now WHERE id IN (:ids)',
                ['processing' => self::PROCESSING, 'token' => SqlValue::string($token, 32), 'lease' => $utc->modify('+' . $leaseSeconds . ' seconds'), 'now' => $utc, 'ids' => SqlValue::intList($ids)]
            );
            return $db->selectAcrossTenants(
                'SELECT o.id, o.tenant_id, o.dedupe_hash, o.event_name, o.user_id, o.source_ref, o.occurrence, o.raw_event, o.fields_json, o.occurred_at, o.attempts, o.actor_kind, o.actor_id, o.completed_at'
                . ' FROM {event_outbox} o WHERE o.id IN (:ids) AND o.lock_token = :token ORDER BY o.occurred_at, o.id',
                ['ids' => SqlValue::intList($ids), 'token' => SqlValue::string($token, 32)]
            );
        });
    }

    /** The claimed row was handled. False when this worker no longer holds it (its lease expired and another worker claimed it). */
    public function markProcessed(int $id, string $token, \DateTimeImmutable $now): bool
    {
        return $this->finish($id, $token, ['status' => self::PROCESSED, 'processed_at' => self::utc($now), 'last_error' => null]);
    }

    /** Releases a claimed row for another attempt at $availableAt. */
    public function retryLater(int $id, string $token, \DateTimeImmutable $availableAt, string $error): bool
    {
        return $this->finish($id, $token, ['status' => self::PENDING, 'available_at' => self::utc($availableAt), 'last_error' => self::error($error)]);
    }

    /** Terminal failure: kept, never retried automatically. */
    public function markFailed(int $id, string $token, \DateTimeImmutable $now, string $error): bool
    {
        return $this->finish($id, $token, ['status' => self::FAILED, 'processed_at' => self::utc($now), 'last_error' => self::error($error)]);
    }

    /**
     * Administrator / operator retry of terminal failures: the SAME rows go
     * back to pending with a fresh attempt budget - same id, same event,
     * same identity (nothing is copied or re-created).
     */
    public function retryFailed(\DateTimeImmutable $now, ?int $id = null, ?TenantScope $only = null): int
    {
        $where = 'status = :failed';
        $params = ['failed' => self::FAILED, 'pending' => self::PENDING, 'now' => self::utc($now)];
        if ($id !== null) {
            $where .= ' AND id = :id';
            $params['id'] = $id;
        }
        if ($only !== null) {
            $where .= $only->isEnterprise() ? ' AND tenant_id IS NULL' : ' AND tenant_id = :tenant';
            if (!$only->isEnterprise()) {
                $params['tenant'] = $only->tenantId();
            }
        }
        return $this->db->executeAcrossTenants('UPDATE {event_outbox} SET status = :pending, attempts = 0, available_at = :now, lock_token = NULL, processed_at = NULL WHERE ' . $where, $params);
    }

    /**
     * Retention: deletes up to $batch rows that reached a terminal state
     * before the cutoff - processed rows before $processedBefore, failed
     * rows before $failedBefore (null keeps failed rows). Pending and
     * processing rows are never touched. Returns how many were deleted.
     */
    public function cleanup(\DateTimeImmutable $processedBefore, ?\DateTimeImmutable $failedBefore, int $batch = 1000): int
    {
        $deleted = 0;
        foreach ([self::PROCESSED => $processedBefore, self::FAILED => $failedBefore] as $status => $before) {
            if ($before === null || $deleted >= $batch) {
                continue;
            }
            $ids = array_map(static fn($r) => (int)$r['id'], $this->db->selectAcrossTenants(
                'SELECT o.id FROM {event_outbox} o WHERE o.status = :s AND o.processed_at < :before ORDER BY o.processed_at, o.id',
                ['s' => $status, 'before' => self::utc($before)],
                $batch - $deleted
            ));
            if ($ids !== []) {
                $deleted += $this->db->executeAcrossTenants('DELETE FROM {event_outbox} WHERE id IN (:ids) AND status = :s', ['ids' => SqlValue::intList($ids), 's' => $status]);
            }
        }
        return $deleted;
    }

    /**
     * Operational health: rows per status, the oldest pending event and the
     * oldest due one, expired leases.
     *
     * @return array{pending: int, processing: int, processed: int, failed: int, expired_leases: int, oldest_pending_at: ?string, oldest_due_at: ?string}
     */
    public function health(\DateTimeImmutable $now, ?TenantScope $only = null): array
    {
        $filter = '';
        $params = [];
        if ($only !== null) {
            $filter = $only->isEnterprise() ? ' AND o.tenant_id IS NULL' : ' AND o.tenant_id = :tenant';
            if (!$only->isEnterprise()) {
                $params['tenant'] = $only->tenantId();
            }
        }
        $out = [self::PENDING => 0, self::PROCESSING => 0, self::PROCESSED => 0, self::FAILED => 0];
        foreach ($this->db->selectAcrossTenants('SELECT o.status AS s, COUNT(*) AS n FROM {event_outbox} o WHERE o.id > 0' . $filter . ' GROUP BY o.status', $params) as $r) {
            $out[(string)$r['s']] = (int)$r['n'];
        }
        $utc = self::utc($now);
        $row = $this->db->selectAcrossTenants(
            'SELECT MIN(o.occurred_at) AS oldest FROM {event_outbox} o WHERE o.status = :s' . $filter,
            ['s' => self::PENDING] + $params
        )[0] ?? [];
        $due = $this->db->selectAcrossTenants(
            'SELECT MIN(o.occurred_at) AS oldest FROM {event_outbox} o WHERE o.status = :s AND o.available_at <= :now' . $filter,
            ['s' => self::PENDING, 'now' => $utc] + $params
        )[0] ?? [];
        $expired = $this->db->selectAcrossTenants(
            'SELECT COUNT(*) AS n FROM {event_outbox} o WHERE o.status = :s AND o.available_at <= :now' . $filter,
            ['s' => self::PROCESSING, 'now' => $utc] + $params
        )[0] ?? [];
        return $out + [
            'expired_leases' => (int)($expired['n'] ?? 0),
            'oldest_pending_at' => self::text($row['oldest'] ?? null),
            'oldest_due_at' => self::text($due['oldest'] ?? null),
        ];
    }

    /**
     * $only's rows for $names, counted by actor relative to the event's
     * learner (the streak backfill audit, read-only): learner / other
     * (another user or the system) / unknown.
     *
     * @param list<string> $names
     * @return array{learner: int, other: int, unknown: int}
     */
    public function actorCounts(array $names, TenantScope $only): array
    {
        $out = ['learner' => 0, 'other' => 0, 'unknown' => 0];
        if ($names === []) {
            return $out;
        }
        $relation = 'CASE WHEN actor_id IS NULL THEN 0 WHEN actor_id = user_id AND user_id > 0 THEN 1 WHEN actor_id > 0 THEN 2 ELSE 3 END';
        $params = ['names' => SqlValue::stringList(array_values($names), 64)];
        if (!$only->isEnterprise()) {
            $params['tenant'] = $only->tenantId();
        }
        $rows = $this->db->selectAcrossTenants(
            'SELECT actor_kind AS k, ' . $relation . ' AS rel, COUNT(*) AS n FROM {event_outbox} o WHERE ' . ($only->isEnterprise() ? 'o.tenant_id IS NULL' : 'o.tenant_id = :tenant')
            . ' AND event_name IN (:names) GROUP BY actor_kind, ' . $relation . ' ORDER BY actor_kind',
            $params
        );
        foreach ($rows as $row) {
            $kind = $row['k'] === null ? null : (string)$row['k'];
            $rel = (int)$row['rel'];
            if ($kind === Actor::USER && $rel === 1) {
                $type = 'learner';
            } elseif (($kind === Actor::USER && $rel === 2) || ($kind === Actor::SYSTEM && $rel === 0)) {
                $type = 'other';
            } else {
                $type = 'unknown';
            }
            $out[$type] += (int)$row['n'];
        }
        return $out;
    }

    /** One row by id (diagnostics and tests). */
    public function find(int $id): ?array
    {
        return $this->db->selectAcrossTenants('SELECT o.* FROM {event_outbox} o WHERE o.id = :id', ['id' => $id])[0] ?? null;
    }

    private function finish(int $id, string $token, array $set): bool
    {
        $assign = [];
        $params = ['id' => $id, 'token' => SqlValue::string($token, 32), 'processing' => self::PROCESSING];
        foreach ($set as $column => $value) {
            if ($value === null) {
                $assign[] = $column . ' = NULL';
                continue;
            }
            $assign[] = $column . ' = :v_' . $column;
            $params['v_' . $column] = $value;
        }
        $assign[] = 'lock_token = NULL';
        return $this->db->executeAcrossTenants(
            'UPDATE {event_outbox} SET ' . implode(', ', $assign) . ' WHERE id = :id AND lock_token = :token AND status = :processing',
            $params
        ) === 1;
    }

    private static function utc(\DateTimeImmutable $at): \DateTimeImmutable
    {
        return $at->setTimezone(new \DateTimeZone('UTC'));
    }

    /** Error text stored for operators: one line, bounded, no SQL. */
    private static function error(string $error): string
    {
        $error = trim((string)preg_replace('/\s+/', ' ', $error));
        if (stripos($error, 'Database query failed') === 0) {
            $error = 'Database error (see the PHP error log).';
        }
        return mb_substr($error === '' ? 'Unknown error.' : $error, 0, 500);
    }

    private static function text($value): ?string
    {
        return $value === null ? null : substr((string)$value, 0, 19);
    }
}
