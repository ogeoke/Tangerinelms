<?php

namespace Plugin\Gamification\Integration\Forma;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Integration\LmsEventDispatcher;
use Plugin\Gamification\Integration\PendingEvent;
use Plugin\Gamification\Services\RuleEngine;

/**
 * The plugin's single entry point for Forma events (registered in
 * Event.php): Forma event -> adapter capture -> PendingEvent (with the
 * request's TenantScope) -> LmsEventDispatcher.
 *
 * receive() never throws: a Gamification failure is logged and never
 * breaks the LMS action that raised the event.
 */
final class FormaEventBridge
{
    /** Forma event => adapter. Poll / quiz / challenge events are not connected (Phase 4A). */
    public const ADAPTERS = [
        'core.user.logged_in' => LoginEventAdapter::class,
        'lms.course_user.created' => CourseEnrollmentEventAdapter::class,
        'lms.course_user.updated' => CourseCompletionEventAdapter::class,
        'lms.lo_user.created' => LearningObjectCompletionEventAdapter::class,
        'lms.lo_user.updated' => LearningObjectCompletionEventAdapter::class,
        'lms.test.complete' => TestCompletionEventAdapter::class,
        'lms.certificate_user.assigned' => CertificateEarnedEventAdapter::class,
        'core.competence_user.assigned' => CompetencyEarnedEventAdapter::class,
    ];

    /** Listener priority: after the LMS's own listeners (Forma core 0, default 100). */
    public const PRIORITY = -100;

    private static ?self $instance = null;

    /** @var array<string, FormaEventAdapter> */
    private array $adapters;
    private LmsEventDispatcher $dispatcher;
    /** @var callable(): TenantScope */
    private $scope;
    /** @var callable(string): void */
    private $log;

    /** @param array<string, FormaEventAdapter> $adapters Forma event => adapter */
    public function __construct(array $adapters, LmsEventDispatcher $dispatcher, callable $scope, callable $log)
    {
        $this->adapters = $adapters;
        $this->dispatcher = $dispatcher;
        $this->scope = $scope;
        $this->log = $log;
    }

    /** The bridge of this LMS request. */
    public static function instance(): self
    {
        if (self::$instance === null) {
            $log = static function (string $message): void {
                error_log('[Gamification] ' . $message);
            };
            $adapters = [];
            foreach (self::ADAPTERS as $event => $class) {
                $adapters[$event] = new $class();
            }
            self::$instance = new self(
                $adapters,
                new LmsEventDispatcher(
                    static fn(): Db => Db::current(),
                    static fn(): bool => Db::reopenLmsConnection(),
                    static function (): void {
                        Db::closeLmsConnection();
                    },
                    static fn(Db $db): RuleEngine => new RuleEngine($db),
                    $log,
                    static function (callable $flush): void {
                        register_shutdown_function($flush);
                    }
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
     * Listener body for every registered Forma event.
     *
     * @param object|array $event Symfony GenericEvent (Forma's Events::trigger) or its arguments
     */
    public static function receive(string $formaEvent, $event): void
    {
        try {
            $args = is_object($event) && method_exists($event, 'getArguments') ? $event->getArguments() : (is_array($event) ? $event : []);
            self::instance()->handle($formaEvent, $args);
        } catch (\Throwable $e) {
            error_log('[Gamification] LMS event ' . $formaEvent . ' ignored: ' . $e->getMessage());
        }
    }

    /** Never throws. */
    public function handle(string $formaEvent, array $args): void
    {
        $adapter = $this->adapters[$formaEvent] ?? null;
        if ($adapter === null) {
            return;
        }
        try {
            $captures = $adapter->capture($formaEvent, $args);
        } catch (\Throwable $e) {
            ($this->log)('LMS event ' . $formaEvent . ' could not be read: ' . $e->getMessage());
            return;
        }
        if ($captures === []) {
            return;
        }
        try {
            $scope = ($this->scope)();
        } catch (\Throwable $e) {
            ($this->log)('LMS event ' . $formaEvent . ' ignored, no trusted tenant for this request: ' . $e->getMessage());
            return;
        }
        foreach ($captures as $capture) {
            $this->dispatcher->submit(new PendingEvent($adapter, $formaEvent, $capture, $scope));
        }
    }

    public function dispatcher(): LmsEventDispatcher
    {
        return $this->dispatcher;
    }
}
