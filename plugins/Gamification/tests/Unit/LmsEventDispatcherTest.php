<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Install\SchemaNotReadyException;
use Plugin\Gamification\Integration\Tangerine365\Tangerine365EventAdapter;
use Plugin\Gamification\Integration\LmsEventDispatcher;
use Plugin\Gamification\Integration\OutboxProcessor;
use Plugin\Gamification\Integration\PendingEvent;
use Plugin\Gamification\Repositories\LmsSourceRepository;

/**
 * LmsEventDispatcher failure handling without a database: a schema that is
 * not ready skips the event (one log line, nothing queued), a lost
 * connection is logged; nothing is kept in memory and nothing ever throws.
 * And OutboxProcessor::rebuild(): only a row that is still the event of its
 * stored identity is executable.
 */
final class LmsEventDispatcherTest extends TestCase
{
    private function dispatcher(callable $connect, array &$log): LmsEventDispatcher
    {
        return new LmsEventDispatcher(
            $connect,
            static function (): void {
                throw new \LogicException('no processing expected');
            },
            function (string $m) use (&$log): void {
                $log[] = $m;
            }
        );
    }

    private static function pending(): PendingEvent
    {
        $adapter = new class implements Tangerine365EventAdapter {
            public function capture(string $tangerine365Event, array $args): array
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
        $log = [];
        $d = $this->dispatcher(static function () {
            throw new SchemaNotReadyException();
        }, $log);
        $d->submit(self::pending());
        $d->submit(self::pending());
        $this->assertSame([[], 0, 2], [$d->outcomes, $d->queued(), count($log)]);
        $this->assertStringStartsWith('Skipped, ', $log[0]);
    }

    public function testOtherFailuresAreLoggedAndNeverThrow(): void
    {
        $log = [];
        $d = $this->dispatcher(static function () {
            throw new \RuntimeException('connection lost');
        }, $log);
        $d->submit(self::pending());
        $this->assertSame([], $d->outcomes);
        $this->assertStringContainsString('connection lost', $log[0]);
    }

    public function testOnlyARowThatStillMatchesItsIdentityIsRebuilt(): void
    {
        $at = new \DateTimeImmutable('2026-10-01 10:00:00', new \DateTimeZone('UTC'));
        $event = \Plugin\Gamification\Events\NormalizedEvent::create('course.completed', 71, $at, ['course_id' => 55], 'completed:20261001100000');
        $row = [
            'id' => 1, 'tenant_id' => '7', 'event_name' => 'course.completed', 'user_id' => '71', 'source_ref' => 'course:55',
            'occurrence' => 'completed:20261001100000', 'raw_event' => 'lms.course_user.updated', 'fields_json' => '{"course_id":55}',
            'occurred_at' => '2026-10-01 10:00:00.000', 'attempts' => 1,
            'dedupe_hash' => \Plugin\Gamification\Repositories\OutboxRepository::hash(TenantScope::forTenant(7), $event),
        ];
        [$scope, $rebuilt] = OutboxProcessor::rebuild($row);
        $this->assertSame([7, $event->identity(), '2026-10-01T10:00:00+00:00'], [$scope->tenantId(), $rebuilt->identity(), $rebuilt->occurredAt()->format(DATE_ATOM)]);
        foreach ([
            'another tenant' => ['tenant_id' => '8'],
            'Enterprise' => ['tenant_id' => null],
            'another learner' => ['user_id' => '72'],
            'another event' => ['event_name' => 'course.enrolled'],
            'another course' => ['fields_json' => '{"course_id":56}'],
            'another occurrence' => ['occurrence' => 'completed:x'],
            'unknown field' => ['fields_json' => '{"course_id":55,"xp":1000}'],
            'not JSON' => ['fields_json' => '{'],
            'tenant 0' => ['tenant_id' => '0'],
            'bad time' => ['occurred_at' => 'yesterday'],
        ] as $why => $change) {
            try {
                OutboxProcessor::rebuild($change + $row);
                $this->fail($why . ' must be refused');
            } catch (\InvalidArgumentException | \Plugin\Gamification\Events\InvalidEventException $expected) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
