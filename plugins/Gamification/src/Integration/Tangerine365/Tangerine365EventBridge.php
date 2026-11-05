<?php

namespace Plugin\Gamification\Integration\Tangerine365;

use Plugin\Gamification\Events\Actor;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\Tangerine365Actor;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Integration\LmsEventDispatcher;
use Plugin\Gamification\Integration\OutboxProcessor;
use Plugin\Gamification\Integration\PendingEvent;
use Plugin\Gamification\Services\RuleEngine;

/**
 * The plugin's single entry point for Tangerine365 events (registered in
 * Event.php): Tangerine365 event -> adapter capture -> PendingEvent (with the
 * request's TenantScope) -> LmsEventDispatcher (normalize -> event outbox
 * -> RuleEngine, inline or by the event worker).
 *
 * receive() never throws: a Gamification failure is logged and never
 * breaks the LMS action that raised the event.
 */
final class Tangerine365EventBridge
{
    /**
     * Tangerine365 event => adapter(s), in processing order. One adapter per domain,
     * reused by every Tangerine365 workflow that raises the same event; an event may
     * feed two domains (a test LO update is an LO completion and, when a
     * teacher's correction makes it pass, a test pass). Poll / quiz /
     * challenge events are not connected.
     */
    public const ADAPTERS = [
        'core.user.logged_in' => [LoginEventAdapter::class],
        'lms.course_user.created' => [CourseEnrollmentEventAdapter::class],
        'lms.course_user.approved' => [CourseEnrollmentEventAdapter::class],
        'lms.course_user.updated' => [CourseCompletionEventAdapter::class],
        'lms.lo_user.created' => [LearningObjectCompletionEventAdapter::class],
        'lms.lo_user.updated' => [LearningObjectCompletionEventAdapter::class, TestCompletionEventAdapter::class],
        'lms.test.complete' => [TestCompletionEventAdapter::class],
        'lms.certificate_user.assigned' => [CertificateEarnedEventAdapter::class],
        'core.competence_user.assigned' => [CompetencyEarnedEventAdapter::class],
    ];

    /** Listener priority: after the LMS's own listeners (Tangerine365 core 0, default 100). */
    public const PRIORITY = -100;

    private static ?self $instance = null;

    /** @var array<string, list<Tangerine365EventAdapter>> */
    private array $adapters;
    private LmsEventDispatcher $dispatcher;
    /** @var callable(): TenantScope */
    private $scope;
    /** @var callable(string): void */
    private $log;
    /** @var callable(): \DateTimeImmutable the application clock */
    private $clock;
    /** @var callable(): Actor who raised the event, from server state (Tangerine365Actor::current()) */
    private $actor;

    /** @param array<string, Tangerine365EventAdapter|list<Tangerine365EventAdapter>> $adapters Tangerine365 event => adapter(s) */
    public function __construct(array $adapters, LmsEventDispatcher $dispatcher, callable $scope, callable $log, ?callable $clock = null, ?callable $actor = null)
    {
        $this->adapters = array_map(static fn($a) => is_array($a) ? array_values($a) : [$a], $adapters);
        $this->dispatcher = $dispatcher;
        $this->scope = $scope;
        $this->log = $log;
        $this->clock = $clock ?? static fn(): \DateTimeImmutable => new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->actor = $actor ?? [Tangerine365Actor::class, 'current'];
    }

    /** The bridge of this LMS request. */
    public static function instance(): self
    {
        if (self::$instance === null) {
            $log = static function (string $message): void {
                error_log('[Gamification] ' . $message);
            };
            $instances = [];
            $adapters = [];
            foreach (self::ADAPTERS as $event => $classes) {
                foreach ($classes as $class) {
                    $adapters[$event][] = $instances[$class] ??= new $class();
                }
            }
            self::$instance = new self(
                $adapters,
                new LmsEventDispatcher(
                    static fn(): Db => Db::current(),
                    static fn(Db $db): OutboxProcessor => new OutboxProcessor($db, static fn(Db $scoped): RuleEngine => new RuleEngine($scoped), $log, null, [], null, [\Plugin\Gamification\Services\EventSubscribers::class, 'for']),
                    $log
                ),
                static fn(): TenantScope => TenantScope::current(),
                $log
            );
        }
        return self::$instance;
    }

    /** Test / diagnostic hook: the bridge receive() uses (null = the production one, rebuilt). */
    public static function useInstance(?self $bridge): void
    {
        self::$instance = $bridge;
    }

    /**
     * Listener body for every registered Tangerine365 event.
     *
     * @param object|array $event Symfony GenericEvent (Tangerine365's Events::trigger) or its arguments
     */
    public static function receive(string $tangerine365Event, $event): void
    {
        try {
            $args = is_object($event) && method_exists($event, 'getArguments') ? $event->getArguments() : (is_array($event) ? $event : []);
            self::instance()->handle($tangerine365Event, $args);
        } catch (\Throwable $e) {
            error_log('[Gamification] LMS event ' . $tangerine365Event . ' ignored: ' . $e->getMessage());
        }
    }

    /** Never throws. */
    public function handle(string $tangerine365Event, array $args): void
    {
        $adapters = $this->adapters[$tangerine365Event] ?? [];
        if ($adapters === []) {
            return;
        }
        $observedAt = ($this->clock)(); // when Tangerine365 raised the event: the occurrence time
        $scope = null;
        $actor = null;
        foreach ($adapters as $adapter) {
            try {
                $captures = $adapter->capture($tangerine365Event, $args);
            } catch (\Throwable $e) {
                ($this->log)('LMS event ' . $tangerine365Event . ' could not be read: ' . $e->getMessage());
                continue;
            }
            if ($captures === []) {
                continue;
            }
            if ($scope === null) {
                try {
                    $scope = ($this->scope)();
                } catch (\Throwable $e) {
                    ($this->log)('LMS event ' . $tangerine365Event . ' ignored, no trusted tenant for this request: ' . $e->getMessage());
                    return;
                }
                // Who raised it, from the same request's server state (never the request input); unknown when unreadable.
                try {
                    $actor = ($this->actor)();
                } catch (\Throwable $e) {
                    $actor = Actor::unknown();
                }
            }
            foreach ($captures as $capture) {
                $this->dispatcher->submit(new PendingEvent($adapter, $tangerine365Event, $capture, $scope, $observedAt, $actor));
            }
        }
    }

    public function dispatcher(): LmsEventDispatcher
    {
        return $this->dispatcher;
    }
}
