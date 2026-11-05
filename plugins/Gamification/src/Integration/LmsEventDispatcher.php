<?php

namespace Plugin\Gamification\Integration;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\LmsSourceRepository;
use Plugin\Gamification\Repositories\OutboxRepository;

/**
 * Outbox-first delivery of captured LMS events (Phase 4C):
 *
 *   PendingEvent -> adapter normalize() (persisted LMS state, read on the
 *   LMS connection - inside the LMS transaction, if one is open, so it sees
 *   exactly what that transaction wrote) -> OutboxRepository::enqueue()
 *   on the SAME connection: one SELECT + one INSERT, committed or rolled
 *   back together with the LMS work that raised the event.
 *
 * Then:
 *   - no LMS transaction open (the normal case): this request processes
 *     its own new rows at once through OutboxProcessor (claim, RuleEngine,
 *     mark), so XP shows immediately - at most INLINE_LIMIT rows per
 *     request, so an import or bulk operation never runs thousands of rule
 *     evaluations inside the web request;
 *   - an LMS transaction open (bulk enrolment, enrolment rules, course
 *     paths): only queued. The cron worker (tools/process-events.php)
 *     processes them after the commit; a rollback leaves no row.
 * Rows not processed inline (budget spent, a failure, a crash) are the
 * worker's: nothing is held in memory and nothing runs at shutdown.
 *
 * Duplicates: an occurrence already in the outbox is not queued again
 * (unique identity); RuleEngine / RewardEngine stay the final authority.
 * Failures: everything is caught and logged; nothing reaches the LMS action.
 */
final class LmsEventDispatcher
{
    /** Rows a request processes itself; the rest wait for the worker. */
    public const INLINE_LIMIT = 25;

    /** @var callable(): Db the request's Db (Tangerine365's connection) */
    private $connect;
    /** @var callable(Db): OutboxProcessor */
    private $processor;
    /** @var callable(string): void */
    private $log;
    /** @var callable(): \DateTimeImmutable the delivery clock (outbox bookkeeping, UTC) */
    private $clock;

    private int $inline = 0;
    private int $queued = 0;
    /** @var list<string> "event:outcome" per normalized event, in order (diagnostics and tests) */
    public array $outcomes = [];
    /** @var list<\Plugin\Gamification\Rules\RuleExecutionResult> inline results of this request */
    public array $results = [];

    public function __construct(callable $connect, callable $processor, callable $log, ?callable $clock = null)
    {
        $this->connect = $connect;
        $this->processor = $processor;
        $this->log = $log;
        $this->clock = $clock ?? static fn(): \DateTimeImmutable => new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    /** Never throws. */
    public function submit(PendingEvent $pending): void
    {
        try {
            $db = ($this->connect)()->withScope($pending->scope);
            // Who raised the event (captured with it): metadata for the plugin domains, never part of the identity.
            $events = array_map(static fn($e) => $e->withActor($pending->actor), $pending->adapter->normalize($pending->capture, new LmsSourceRepository($db), $pending->observedAt));
        } catch (\Plugin\Gamification\Install\SchemaNotReadyException $e) {
            ($this->log)('Skipped, ' . $e->getMessage() . ' ' . $pending->describe());
            return;
        } catch (\Throwable $e) {
            ($this->log)('LMS event could not be normalized (' . $e->getMessage() . '): ' . $pending->describe());
            return;
        }
        if ($events === []) {
            return;
        }
        try {
            $inTransaction = $db->connectionInTransaction();
        } catch (\Throwable $e) {
            $inTransaction = true; // cannot tell: queue only, never process inside the LMS's work
        }
        $outbox = new OutboxRepository($db);
        $ids = [];
        foreach ($events as $event) {
            try {
                $id = $outbox->enqueue($event, $pending->tangerine365Event, ($this->clock)());
            } catch (\Throwable $e) {
                ($this->log)('LMS event could not be queued (' . $e->getMessage() . '): ' . $event->identity());
                continue;
            }
            if ($id === null) {
                $this->outcomes[] = $event->name() . ':already-queued';
            } elseif ($inTransaction || $this->inline >= self::INLINE_LIMIT) {
                $this->outcomes[] = $event->name() . ':queued';
                if ($this->queued++ === 0) {
                    ($this->log)('Queued for the event worker (' . ($inTransaction ? 'the LMS transaction is open' : 'inline limit reached') . '): ' . $event->identity());
                }
            } else {
                $this->inline++;
                $ids[] = $id;
            }
        }
        if ($ids === []) {
            return;
        }
        try {
            $processor = ($this->processor)($db);
            $before = count($processor->results);
            $processor->processIds($ids);
            foreach (array_slice($processor->results, $before) as $result) {
                $this->results[] = $result;
                $this->outcomes[] = $result->event . ':' . $result->status;
            }
        } catch (\Throwable $e) {
            ($this->log)('Queued LMS events left for the event worker (' . $e->getMessage() . '): ' . $pending->describe());
        }
    }

    /** Rows this request queued without processing them (left for the worker). */
    public function queued(): int
    {
        return $this->queued;
    }
}
