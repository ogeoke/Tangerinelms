<?php

namespace Plugin\Gamification\Integration;

use Plugin\Gamification\Events\Actor;
use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Repositories\OutboxRepository;
use Plugin\Gamification\Rules\RuleExecutionResult;
use Plugin\Gamification\Services\RuleEngine;

/**
 * Delivers event outbox rows to RuleEngine - the one processing path,
 * used inline by the request that raised an event (processIds) and by the
 * cron worker (run, tools/process-events.php).
 *
 *   claim (short transaction: lock + mark processing + lease, commit)
 *     -> per row, no lock held: rebuild the NormalizedEvent from the row,
 *        under the row's own TenantScope -> RuleEngine::handle()
 *     -> mark processed / retry later / failed (one short UPDATE, only
 *        while this claim still holds the row)
 *
 * At-least-once: a worker that dies after RuleEngine paid but before the
 * row was marked leaves it "processing"; when the lease expires another
 * claim runs it again and RuleEngine / RewardEngine idempotency turns the
 * second run into duplicates - one reward. The row's occurred_at is the
 * event time, so frequency windows ("once per day") do not move with
 * processing delays.
 *
 * Outcome per row:
 *   processed  RuleEngine handled it, no rule failed (rewarded, duplicate,
 *              no match, skipped, no rules)
 *   retry      RuleEngine threw or a rule failed (database trouble,
 *              deadlock...): pending again after BACKOFF; rules that
 *              already paid become duplicates on the next attempt
 *   failed     permanent - the row is not a valid event of its identity,
 *              or RuleEngine rejected it (learner not in the row's tenant,
 *              not a rule event) - or still failing after maxAttempts
 *
 * One row's failure never stops the others.
 */
final class OutboxProcessor
{
    public const LEASE_SECONDS = 300;
    public const MAX_ATTEMPTS = 8;
    /** Seconds before the next attempt, after attempt 1, 2, 3, 4, 5+. */
    public const BACKOFF = [60, 300, 900, 3600, 21600];
    public const BATCH = 25;

    private Db $db;
    private OutboxRepository $outbox;
    /** @var callable(Db): RuleEngine */
    private $engines;
    /** @var callable(string): void */
    private $log;
    /** @var callable(): \DateTimeImmutable */
    private $clock;
    /** @var callable(string, array): void test hook between the stages (claimed, handled); may throw to simulate a crash */
    private $stage;
    /** @var callable(Db): list<\Plugin\Gamification\Events\EventSubscriber> the plugin domains reacting to delivered events (challenges), per row tenant */
    private $subscribers;
    private int $leaseSeconds;
    private int $maxAttempts;

    /** @var list<RuleExecutionResult> results of this processor, in order (diagnostics and tests) */
    public array $results = [];

    /**
     * @param Db $db the connection; its scope is not used for processing (each row runs under its own tenant)
     * @param array{lease?: int, max_attempts?: int} $options
     * @param callable|null $subscribers Db (scoped to the row's tenant) -> EventSubscriber list
     */
    public function __construct(Db $db, callable $engines, callable $log, ?callable $clock = null, array $options = [], ?callable $stage = null, ?callable $subscribers = null)
    {
        $this->subscribers = $subscribers ?? static fn(Db $scoped): array => [];
        $this->db = $db;
        $this->outbox = new OutboxRepository($db);
        $this->engines = $engines;
        $this->log = $log;
        $this->clock = $clock ?? static fn(): \DateTimeImmutable => new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->stage = $stage ?? static function (): void {
        };
        $this->leaseSeconds = max(1, (int)($options['lease'] ?? self::LEASE_SECONDS));
        $this->maxAttempts = max(1, (int)($options['max_attempts'] ?? self::MAX_ATTEMPTS));
    }

    /**
     * Worker run: claims and processes due rows in batches until $limit rows
     * were claimed, $maxRuntime seconds have passed or nothing is due.
     *
     * @return array{claimed: int, processed: int, retried: int, failed: int, lost: int, seconds: float}
     */
    public function run(int $limit = 500, float $maxRuntime = 50.0, int $batch = self::BATCH, ?TenantScope $only = null): array
    {
        $started = microtime(true);
        $stats = self::stats();
        while ($stats['claimed'] < $limit && microtime(true) - $started < $maxRuntime) {
            $token = bin2hex(random_bytes(16));
            $rows = $this->outbox->claim(min($batch, $limit - $stats['claimed']), $token, ($this->clock)(), $this->leaseSeconds, null, $only);
            if ($rows === []) {
                break;
            }
            $stats['claimed'] += count($rows);
            foreach ($rows as $row) {
                $this->processClaimed($row, $token, $stats);
            }
        }
        $stats['seconds'] = round(microtime(true) - $started, 3);
        return $stats;
    }

    /**
     * Inline processing of rows the current request just queued (outside
     * any LMS transaction). Rows another worker holds are left to it.
     *
     * @param list<int> $ids
     * @return array{claimed: int, processed: int, retried: int, failed: int, lost: int, seconds: float}
     */
    public function processIds(array $ids): array
    {
        $started = microtime(true);
        $stats = self::stats();
        if ($ids !== []) {
            $token = bin2hex(random_bytes(16));
            $rows = $this->outbox->claim(count($ids), $token, ($this->clock)(), $this->leaseSeconds, array_values($ids));
            $stats['claimed'] = count($rows);
            foreach ($rows as $row) {
                $this->processClaimed($row, $token, $stats);
            }
        }
        $stats['seconds'] = round(microtime(true) - $started, 3);
        return $stats;
    }

    private function processClaimed(array $row, string $token, array &$stats): void
    {
        $id = (int)$row['id'];
        ($this->stage)('claimed', $row);
        try {
            [$scope, $event] = self::rebuild($row);
        } catch (\Throwable $e) {
            $this->settle($this->outbox->markFailed($id, $token, ($this->clock)(), 'Invalid event: ' . $e->getMessage()), 'failed', $id, $stats);
            return;
        }
        try {
            $result = ($this->engines)($this->db->withScope($scope))->handle($event, $row['raw_event'] === null ? null : (string)$row['raw_event']);
        } catch (\Throwable $e) {
            ($this->log)('Outbox event #' . $id . ' (' . $event->identity() . ') failed: ' . $e->getMessage());
            $this->later($row, $token, 'Processing failed: ' . $e->getMessage(), $stats);
            return;
        }
        $this->results[] = $result;
        ($this->stage)('handled', $row);
        if ($result->status === 'rejected') {
            $this->settle($this->outbox->markFailed($id, $token, ($this->clock)(), 'Rejected: ' . (string)$result->reason), 'failed', $id, $stats);
            return;
        }
        // The plugin domains (challenge progress, challenge rewards): idempotent, so a retry is safe.
        $queued = [];
        try {
            foreach (($this->subscribers)($this->db->withScope($scope)) as $subscriber) {
                $queued = array_merge($queued, $subscriber->onEvent($event));
            }
        } catch (\Throwable $e) {
            ($this->log)('Outbox event #' . $id . ' (' . $event->identity() . ') failed in a plugin domain: ' . $e->getMessage());
            $this->later($row, $token, 'Processing failed: ' . $e->getMessage(), $stats);
            return;
        }
        if ($result->withStatus(RuleExecutionResult::FAILED) !== []) {
            $this->later($row, $token, 'A rule could not be applied: ' . $result->summary(), $stats);
        } else {
            $this->settle($this->outbox->markProcessed($id, $token, ($this->clock)()), 'processed', $id, $stats);
        }
        if ($queued !== []) {
            // Events the domains raised (challenge.completed) are delivered right away; any left are the worker's.
            foreach ($this->processIds($queued) as $key => $value) {
                if ($key !== 'seconds') {
                    $stats[$key] += $value;
                }
            }
        }
    }

    /** Transient failure: back to pending after the backoff, or failed when out of attempts. */
    private function later(array $row, string $token, string $error, array &$stats): void
    {
        $id = (int)$row['id'];
        $attempts = (int)$row['attempts'];
        $now = ($this->clock)();
        if ($attempts >= $this->maxAttempts) {
            $this->settle($this->outbox->markFailed($id, $token, $now, 'Gave up after ' . $attempts . ' attempts. ' . $error), 'failed', $id, $stats);
            return;
        }
        $delay = self::BACKOFF[min($attempts, count(self::BACKOFF)) - 1] ?? self::BACKOFF[0];
        $this->settle($this->outbox->retryLater($id, $token, $now->modify('+' . $delay . ' seconds'), $error), 'retried', $id, $stats);
    }

    private function settle(bool $held, string $outcome, int $id, array &$stats): void
    {
        if ($held) {
            $stats[$outcome]++;
            return;
        }
        // The lease expired meanwhile and another claim owns the row: it decides.
        $stats['lost']++;
        ($this->log)('Outbox event #' . $id . ' was re-claimed by another worker before it could be marked ' . $outcome . '.');
    }

    /**
     * The row's TenantScope and NormalizedEvent, validated exactly as when
     * it was queued, and bound to its stored identity.
     *
     * @return array{0: TenantScope, 1: NormalizedEvent}
     * @throws \InvalidArgumentException|\Plugin\Gamification\Events\InvalidEventException
     */
    public static function rebuild(array $row): array
    {
        $tenant = $row['tenant_id'];
        if ($tenant !== null && !preg_match('/^[1-9][0-9]{0,9}$/', (string)$tenant)) {
            throw new \InvalidArgumentException('invalid tenant');
        }
        $scope = TenantScope::forTenant($tenant === null ? null : (int)$tenant);
        $fields = $row['fields_json'] === null || $row['fields_json'] === '' ? [] : json_decode((string)$row['fields_json'], true, 4);
        if (!is_array($fields)) {
            throw new \InvalidArgumentException('unreadable fields');
        }
        $at = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', substr((string)$row['occurred_at'], 0, 19), new \DateTimeZone('UTC'));
        if ($at === false || !preg_match('/^[1-9][0-9]{0,9}$/', (string)$row['user_id'])) {
            throw new \InvalidArgumentException('invalid learner or time');
        }
        $event = NormalizedEvent::create((string)$row['event_name'], (int)$row['user_id'], $at, $fields, (string)($row['occurrence'] ?? ''));
        if ($event->sourceRef() !== (string)$row['source_ref'] || !hash_equals((string)$row['dedupe_hash'], OutboxRepository::hash($scope, $event))) {
            throw new \InvalidArgumentException('the row does not match its identity');
        }
        // The original completion time it was queued with: unknown (null) for rows queued before it was recorded, and
        // whenever it could not be established - never the observation time in its place.
        $completed = null;
        if (isset($row['completed_at']) && $row['completed_at'] !== '') {
            $completed = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', substr((string)$row['completed_at'], 0, 19), new \DateTimeZone('UTC'));
            if ($completed === false) {
                throw new \InvalidArgumentException('invalid completion time');
            }
        }
        // The actor the row was queued with (unknown for rows queued before attribution existed).
        return [$scope, $event->withActor(Actor::fromStored($row['actor_kind'] ?? null, $row['actor_id'] ?? null))->withCompletedAt($completed)];
    }

    private static function stats(): array
    {
        return ['claimed' => 0, 'processed' => 0, 'retried' => 0, 'failed' => 0, 'lost' => 0, 'seconds' => 0.0];
    }
}
