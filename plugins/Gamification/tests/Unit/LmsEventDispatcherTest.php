<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Install\SchemaNotReadyException;
use Plugin\Gamification\Integration\Forma\FormaEventAdapter;
use Plugin\Gamification\Integration\LmsEventDispatcher;
use Plugin\Gamification\Integration\PendingEvent;
use Plugin\Gamification\Repositories\LmsSourceRepository;

/**
 * LmsEventDispatcher failure handling without a database: a schema that is
 * not ready skips the request's events at once (one log line each, nothing
 * queued for the end of the request); any other failure keeps the event for
 * the end-of-request flush, which logs and drops what still cannot run.
 * Nothing ever throws.
 */
final class LmsEventDispatcherTest extends TestCase
{
    private function dispatcher(callable $connect, array &$log, array &$shutdown, ?callable $reopen = null): LmsEventDispatcher
    {
        return new LmsEventDispatcher(
            $connect,
            $reopen ?? static fn(): bool => false,
            static function (): void {
            },
            static function (): void {
                throw new \LogicException('no engine expected');
            },
            function (string $m) use (&$log): void {
                $log[] = $m;
            },
            function (callable $f) use (&$shutdown): void {
                $shutdown[] = $f;
            }
        );
    }

    private static function pending(): PendingEvent
    {
        $adapter = new class implements FormaEventAdapter {
            public function capture(string $formaEvent, array $args): array
            {
                return [];
            }

            public function normalize(array $capture, LmsSourceRepository $source, \DateTimeImmutable $observedAt): array
            {
                return [];
            }
        };
        return new PendingEvent($adapter, 'lms.course_user.created', ['user_id' => 5], TenantScope::forTenant(null), new \DateTimeImmutable());
    }

    public function testASchemaThatIsNotReadySkipsAtOnce(): void
    {
        [$log, $shutdown] = [[], []];
        $d = $this->dispatcher(static function () {
            throw new SchemaNotReadyException();
        }, $log, $shutdown);
        $d->submit(self::pending());
        $d->submit(self::pending());
        $this->assertSame([0, 0, 2], [$d->pending(), count($shutdown), count($log)]);
        $this->assertStringStartsWith('Skipped, ', $log[0]);
    }

    public function testOtherFailuresWaitForTheEndOfTheRequestAndAreDroppedIfStillFailing(): void
    {
        [$log, $shutdown] = [[], []];
        $d = $this->dispatcher(static function () {
            throw new \RuntimeException('connection lost');
        }, $log, $shutdown, static function (): bool {
            throw new \RuntimeException('cannot reopen');
        });
        $d->submit(self::pending());
        $d->submit(self::pending());
        $this->assertSame([2, 1], [$d->pending(), count($shutdown)], 'kept, one shutdown hook');
        $shutdown[0]();
        $this->assertSame(0, $d->pending());
        $this->assertCount(2, array_filter($log, static fn($m) => str_starts_with($m, 'Dropped at end of request (cannot reopen)')));
    }
}
