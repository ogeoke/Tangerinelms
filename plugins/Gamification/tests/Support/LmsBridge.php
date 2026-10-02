<?php

namespace Plugin\Gamification\Tests\Support;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Integration\Forma\FormaEventBridge;
use Plugin\Gamification\Integration\LmsEventDispatcher;
use Plugin\Gamification\Services\RuleEngine;

/**
 * The production FormaEventBridge pipeline (real adapters, real
 * LmsEventDispatcher, real RuleEngine / RewardEngine / BadgeService) on a
 * test connection, with the request-level collaborators observable:
 * the tenant of the "request", the log, the shutdown hook, the reopen /
 * close of the connection.
 */
final class LmsBridge
{
    public FormaEventBridge $bridge;
    public LmsEventDispatcher $dispatcher;
    /** @var list<string> */
    public array $log = [];
    /** @var list<callable> */
    public array $shutdown = [];
    public int $reopened = 0;
    public int $closed = 0;
    /** @var list<array{0: string, 1: string}> [event name, Forma event] handed to RuleEngine */
    public array $handled = [];

    /**
     * @param callable|null $scope   the request's TenantScope resolver (default: $tenant)
     * @param callable|null $engines Db -> RuleEngine (default: the real one, UTC)
     * @param callable|null $reopen  default: reopens $base's driver if closed (Db::reopenIfClosed)
     * @param callable|null $clock   the application clock (default: now)
     */
    public function __construct(Db $base, ?int $tenant, ?callable $scope = null, ?callable $engines = null, ?callable $reopen = null, ?callable $clock = null)
    {
        $log = function (string $m): void {
            $this->log[] = $m;
        };
        $this->dispatcher = new LmsEventDispatcher(
            static fn(): Db => $base,
            function () use ($reopen): bool {
                $did = $reopen !== null ? (bool)$reopen() : false;
                $this->reopened += $did ? 1 : 0;
                return $did;
            },
            function (): void {
                $this->closed++;
            },
            $engines ?? static fn(Db $db): RuleEngine => new RuleEngine($db, null, new \DateTimeZone(date_default_timezone_get())),
            $log,
            function (callable $flush): void {
                $this->shutdown[] = $flush;
            }
        );
        $instances = [];
        $adapters = [];
        foreach (FormaEventBridge::ADAPTERS as $event => $classes) {
            foreach ($classes as $class) {
                $adapters[$event][] = $instances[$class] ??= new $class();
            }
        }
        // The Tiga twin of the certificate event is mapped by the adapter but not registered in Event.php.
        $adapters['core.tiga.certificate_issued'] = $adapters['lms.certificate_user.assigned'];
        $this->bridge = new FormaEventBridge($adapters, $this->dispatcher, $scope ?? static fn(): TenantScope => TenantScope::forTenant($tenant), $log, $clock);
    }

    /** Delivers a Forma event as Forma would (Events::trigger arguments). */
    public function deliver(string $formaEvent, array $args): self
    {
        $this->bridge->handle($formaEvent, self::decode($args));
        return $this;
    }

    /** Runs the shutdown hook(s) the dispatcher registered (end of request). */
    public function endRequest(): void
    {
        foreach ($this->shutdown as $flush) {
            $flush();
        }
    }

    /** @return list<string> "event:status" of every RuleEngine result, in order */
    public function outcomes(): array
    {
        return array_map(static fn($r) => $r->event . ':' . $r->status, $this->dispatcher->results);
    }

    /**
     * Payload values that are objects in Forma, from JSON-friendly markers
     * (used by the concurrency worker): {"__user": id, "2fa": bool} and
     * {"__test": id}.
     */
    public static function decode(array $args): array
    {
        foreach ($args as $k => $v) {
            if (is_array($v) && isset($v['__user'])) {
                $args[$k] = new FakeFormaUser((int)$v['__user'], !empty($v['2fa']), !empty($v['anonymous']));
            } elseif (is_array($v) && isset($v['__test'])) {
                $args[$k] = new FakeTestObject((int)$v['__test']);
            }
        }
        return $args;
    }
}

/** The parts of FormaLms\lib\FormaUser the login adapter reads. */
final class FakeFormaUser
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
        return (string)$this->id; // Forma returns idst as a string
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
