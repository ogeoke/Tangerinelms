<?php

namespace Plugin\Gamification\Tests\Support;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Integration\Tangerine365\Tangerine365EventBridge;
use Plugin\Gamification\Integration\LmsEventDispatcher;
use Plugin\Gamification\Integration\OutboxProcessor;
use Plugin\Gamification\Services\RuleEngine;

/**
 * The production Tangerine365EventBridge pipeline (real adapters, real
 * LmsEventDispatcher, real event outbox and OutboxProcessor, real
 * RuleEngine / RewardEngine / BadgeService) on a test connection, with the
 * request-level collaborators observable: the tenant of the "request", the
 * log, the clocks. One LmsBridge = one LMS request.
 */
final class LmsBridge
{
    public Tangerine365EventBridge $bridge;
    public LmsEventDispatcher $dispatcher;
    /** @var list<string> */
    public array $log = [];

    private Db $base;
    /** @var callable(Db): RuleEngine */
    private $engines;
    /** @var callable|null */
    private $deliveryClock;
    /** @var callable(Db): list<\Plugin\Gamification\Events\EventSubscriber> the plugin domains (default: production's) */
    public $subscribers;

    /**
     * @param callable|null $scope         the request's TenantScope resolver (default: $tenant)
     * @param callable|null $engines       Db -> RuleEngine (default: the real one, PHP default timezone)
     * @param callable|null $clock         the application clock: when Tangerine365 raised the event (default: now)
     * @param callable|null $deliveryClock the outbox clock: queueing, leases, retries (default: now, UTC)
     * @param callable|null $actor         who raised the event, from server state (default: the production resolver - the system under the CLI)
     */
    public function __construct(Db $base, ?int $tenant, ?callable $scope = null, ?callable $engines = null, ?callable $clock = null, ?callable $deliveryClock = null, ?callable $actor = null)
    {
        $this->base = $base;
        $this->engines = $engines ?? static fn(Db $db): RuleEngine => new RuleEngine($db, null, new \DateTimeZone(date_default_timezone_get()));
        $this->deliveryClock = $deliveryClock;
        $this->subscribers = static fn(Db $scoped): array => \Plugin\Gamification\Services\EventSubscribers::for($scoped);
        $this->dispatcher = new LmsEventDispatcher(
            static fn(): Db => $base,
            fn(Db $db): OutboxProcessor => new OutboxProcessor($db, $this->engines, $this->logger(), $this->deliveryClock, [], null, $this->subscribers),
            $this->logger(),
            $deliveryClock
        );
        $instances = [];
        $adapters = [];
        foreach (Tangerine365EventBridge::ADAPTERS as $event => $classes) {
            foreach ($classes as $class) {
                $adapters[$event][] = $instances[$class] ??= new $class();
            }
        }
        // The Tiga twin of the certificate event is mapped by the adapter but not registered in Event.php.
        $adapters['core.tiga.certificate_issued'] = $adapters['lms.certificate_user.assigned'];
        $this->bridge = new Tangerine365EventBridge($adapters, $this->dispatcher, $scope ?? static fn(): TenantScope => TenantScope::forTenant($tenant), $this->logger(), $clock, $actor);
    }

    private function logger(): callable
    {
        return function (string $m): void {
            $this->log[] = $m;
        };
    }

    /** Delivers a Tangerine365 event as Tangerine365 would (Events::trigger arguments). */
    public function deliver(string $tangerine365Event, array $args): self
    {
        $this->bridge->handle($tangerine365Event, self::decode($args));
        return $this;
    }

    /**
     * The event worker (tools/process-events.php) on the same connection and
     * engines: its own clock, options and stage hook.
     */
    public function worker(?callable $clock = null, array $options = [], ?callable $stage = null): OutboxProcessor
    {
        return new OutboxProcessor($this->base, $this->engines, $this->logger(), $clock ?? $this->deliveryClock, $options, $stage, $this->subscribers);
    }

    /** @return list<string> "event:outcome" per normalized event, in order: RuleEngine status, or queued / already-queued */
    public function outcomes(): array
    {
        return $this->dispatcher->outcomes;
    }

    /**
     * Payload values that are objects in Tangerine365, from JSON-friendly markers
     * (used by the concurrency worker): {"__user": id, "2fa": bool} and
     * {"__test": id}.
     */
    public static function decode(array $args): array
    {
        foreach ($args as $k => $v) {
            if (is_array($v) && isset($v['__user'])) {
                $args[$k] = new FakeTangerine365User((int)$v['__user'], !empty($v['2fa']), !empty($v['anonymous']));
            } elseif (is_array($v) && isset($v['__test'])) {
                $args[$k] = new FakeTestObject((int)$v['__test']);
            }
        }
        return $args;
    }
}

/** The parts of Tangerine365\lib\Tangerine365User the login adapter reads. */
final class FakeTangerine365User
{
    private int $id;
    private bool $twoFactor;
    private bool $anonymous;

    public function __construct(int $id, bool $twoFactor = false, bool $anonymous = false)
    {
        $this->id = $id;
        $this->twoFactor = $twoFactor;
        $this->anonymous = $anonymous;
    }

    public function getIdSt()
    {
        return (string)$this->id; // Tangerine365 returns idst as a string
    }

    public function isAnonymous(): bool
    {
        return $this->anonymous;
    }

    public function required2FA(): bool
    {
        return $this->twoFactor;
    }
}

/** The part of Learning_Test (the test LO) the test adapter reads. */
final class FakeTestObject
{
    private int $id;

    public function __construct(int $id)
    {
        $this->id = $id;
    }

    public function getId()
    {
        return $this->id;
    }
}
