<?php

namespace Plugin\Gamification\Integration;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\LmsSourceRepository;
use Plugin\Gamification\Rules\RuleExecutionResult;
use Plugin\Gamification\Services\RuleEngine;

/**
 * Runs captured LMS events through adapter -> NormalizedEvent -> RuleEngine,
 * directly when that is safe and deferred when it is not.
 *
 * Direct (the normal case): the Forma event fired outside any database
 * transaction, after the LMS persisted what it reports - processed at
 * once, inside the Forma dispatch.
 *
 * Deferred: the LMS connection has a transaction open (several admin
 * enrolment paths wrap subscribeUserToCourse() in start_transaction /
 * commit). RuleEngine runs its own transactions and must never start, join
 * or commit one the LMS owns, and the LMS data may still roll back - so the
 * event waits in a request-local DeferredEventQueue. It is processed
 *   - at the next LMS event of the request that arrives outside a
 *     transaction (the queue is drained first, so order is kept), or
 *   - at the end of the request (a PHP shutdown function registered once,
 *     here). Boot::finalize() closes Forma's connection before PHP runs
 *     shutdown functions, so the connection is reopened through Forma's own
 *     driver (Db::reopenLmsConnection()) and closed again afterwards. If a
 *     transaction is still open at that point (the request died between
 *     start_transaction and commit) nothing is processed: the LMS data
 *     was never committed and the queued events are dropped and logged.
 *
 * Normalization reads the persisted state when the event is PROCESSED, so
 * a deferred event sees the committed data (and a rolled-back change yields
 * no event).
 *
 * Order: one FIFO for everything - an event is processed directly only
 * when nothing is queued before it.
 * Duplicates: none merged here. Within one request an identity RuleEngine
 * already handled is not handed to it again (trivially the same answer);
 * across requests RuleEngine / RewardEngine idempotency decides.
 * Failures: everything is caught and logged; nothing reaches the LMS action.
 * Best effort: the queue is in memory - see DeferredEventQueue.
 */
final class LmsEventDispatcher
{
    /** @var callable(): Db the request's Db (Forma's connection) */
    private $connect;
    /** @var callable(): bool reopens Forma's connection if closed; true when it did */
    private $reopen;
    /** @var callable(): void closes the reopened connection */
    private $close;
    /** @var callable(Db): RuleEngine */
    private $engines;
    /** @var callable(string): void */
    private $log;
    /** @var callable(callable): void */
    private $onShutdown;

    private DeferredEventQueue $queue;
    private bool $processing = false;
    private bool $shutdownArmed = false;
    /** deferred events of this request (logged once, then counted) */
    private int $deferred = 0;
    /** @var array<string, true> identities RuleEngine handled in this request */
    private array $handled = [];
    /** @var list<RuleExecutionResult> results of this request, in order (diagnostics and tests) */
    public array $results = [];

    public function __construct(callable $connect, callable $reopen, callable $close, callable $engines, callable $log, callable $onShutdown)
    {
        $this->connect = $connect;
        $this->reopen = $reopen;
        $this->close = $close;
        $this->engines = $engines;
        $this->log = $log;
        $this->onShutdown = $onShutdown;
        $this->queue = new DeferredEventQueue();
    }

    public function pending(): int
    {
        return $this->queue->count();
    }

    /** Never throws. */
    public function submit(PendingEvent $event): void
    {
        $this->queue->push($event);
        if ($this->processing) {
            return; // raised while processing: the running drain takes it next, in order
        }
        try {
            $db = ($this->connect)();
            if ($db->connectionInTransaction()) {
                $this->armShutdown();
                if ($this->deferred++ === 0) {
                    // once per request: a bulk operation defers thousands
                    ($this->log)('Deferred until the LMS transaction ends: ' . $event->describe());
                }
                return;
            }
            $this->drain($db);
        } catch (\Plugin\Gamification\Install\SchemaNotReadyException $e) {
            // Not installed / not up to date: nothing in this request can be processed.
            foreach ($this->queue->clear() as $skipped) {
                ($this->log)('Skipped, ' . $e->getMessage() . ' ' . $skipped->describe());
            }
        } catch (\Throwable $e) {
            $this->armShutdown();
            ($this->log)('LMS event not processed yet (' . $e->getMessage() . '): ' . $event->describe());
        }
    }

    /** End of request: process what is still queued. Never throws. */
    public function flushAtShutdown(): void
    {
        $this->processing = false; // a fatal error may have interrupted a drain
        if ($this->queue->isEmpty()) {
            return;
        }
        $reopened = false;
        try {
            $reopened = ($this->reopen)();
            $db = ($this->connect)();
            if ($db->connectionInTransaction()) {
                foreach ($this->queue->clear() as $dropped) {
                    ($this->log)('Dropped at end of request, the LMS transaction was never committed: ' . $dropped->describe());
                }
                return;
            }
            $count = $this->queue->count();
            $this->drain($db);
            if ($this->deferred > 1) {
                ($this->log)('Processed ' . $count . ' LMS events deferred during this request (' . $this->deferred . ' deferrals).');
            }
        } catch (\Throwable $e) {
            foreach ($this->queue->clear() as $dropped) {
                ($this->log)('Dropped at end of request (' . $e->getMessage() . '): ' . $dropped->describe());
            }
        } finally {
            if ($reopened) {
                try {
                    ($this->close)();
                } catch (\Throwable $e) {
                    ($this->log)('Could not close the reopened LMS connection: ' . $e->getMessage());
                }
            }
        }
    }

    private function drain(Db $db): void
    {
        $this->processing = true;
        try {
            while (($event = $this->queue->shift()) !== null) {
                $this->process($db, $event);
            }
        } finally {
            $this->processing = false;
        }
    }

    private function process(Db $db, PendingEvent $pending): void
    {
        try {
            $scoped = $db->withScope($pending->scope);
            $events = $pending->adapter->normalize($pending->capture, new LmsSourceRepository($scoped), $pending->observedAt);
        } catch (\Throwable $e) {
            ($this->log)('LMS event could not be normalized (' . $e->getMessage() . '): ' . $pending->describe());
            return;
        }
        foreach ($events as $event) {
            $key = ($pending->scope->tenantId() ?? 'enterprise') . '|' . $event->identity();
            if (isset($this->handled[$key])) {
                continue;
            }
            try {
                $this->results[] = ($this->engines)($scoped)->handle($event, $pending->formaEvent);
                $this->handled[$key] = true;
            } catch (\Throwable $e) {
                ($this->log)('Rule processing failed for ' . $event->identity() . ' (' . $e->getMessage() . ')');
            }
        }
    }

    private function armShutdown(): void
    {
        if (!$this->shutdownArmed) {
            $this->shutdownArmed = true;
            ($this->onShutdown)([$this, 'flushAtShutdown']);
        }
    }
}
