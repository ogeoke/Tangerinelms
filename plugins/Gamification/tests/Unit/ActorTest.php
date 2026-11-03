<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Events\Actor;
use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Infrastructure\Tangerine365Actor;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Integration\OutboxProcessor;
use Plugin\Gamification\Repositories\OutboxRepository;

/**
 * Streak Tracking S2: actor attribution - who caused an event, as opposed
 * to the learner it is about.
 */
final class ActorTest extends TestCase
{
    private static function event(int $user = 42): NormalizedEvent
    {
        return NormalizedEvent::create('lo.completed', $user, new \DateTimeImmutable('2026-10-14 09:00:00', new \DateTimeZone('UTC')), ['course_id' => 5, 'lo_id' => 9], 'track:77');
    }

    public function testActorTypesAreRelativeToTheSubjectLearner(): void
    {
        $this->assertSame(Actor::LEARNER, Actor::user(42)->typeFor(42));
        $this->assertTrue(Actor::user(42)->isLearner(42));
        $this->assertSame(Actor::ADMINISTRATOR, Actor::user(7)->typeFor(42), 'another authenticated user acting on the learner');
        $this->assertFalse(Actor::user(7)->isLearner(42));
        $this->assertSame(Actor::SYSTEM, Actor::system()->typeFor(42));
        $this->assertFalse(Actor::system()->isLearner(42));
        $this->assertSame(Actor::UNKNOWN, Actor::unknown()->typeFor(42));
        $this->assertFalse(Actor::unknown()->isLearner(42));
        $this->assertFalse(Actor::user(42)->isLearner(0), 'no subject, no learner');
        $this->expectException(\InvalidArgumentException::class);
        Actor::user(0);
    }

    /** Stored values are never trusted upwards: anything not exactly valid is unknown. */
    public function testStoredActorsFailClosed(): void
    {
        $this->assertSame([Actor::USER, 42], [Actor::fromStored('user', 42)->kind(), Actor::fromStored('user', 42)->userId()]);
        $this->assertSame([Actor::USER, 42], [Actor::fromStored('user', '42')->kind(), Actor::fromStored('user', '42')->userId()], 'a driver may return a string');
        $this->assertSame(Actor::SYSTEM, Actor::fromStored('system', null)->kind());
        foreach ([[null, null], [null, 42], ['user', null], ['user', 0], ['user', -3], ['user', '1e3'], ['user', '42abc'], ['user', ' 42'], ['system', 42],
            ['learner', 42], ['admin', 7], ['USER', 42], ['', ''], ['unknown', null], [['user'], 42]] as [$kind, $id]) {
            $this->assertSame(Actor::UNKNOWN, Actor::fromStored($kind, $id)->kind(), json_encode([$kind, $id]));
        }
    }

    /** The actor is metadata: never part of the identity, so deduplication and rewards ignore it. */
    public function testTheActorNeverChangesTheEventIdentity(): void
    {
        $plain = self::event();
        $this->assertSame(Actor::UNKNOWN, $plain->actor()->kind(), 'unknown unless trusted code attached one');
        $byLearner = $plain->withActor(Actor::user(42));
        $byAdmin = $plain->withActor(Actor::user(7));
        $this->assertNotSame($plain, $byLearner, 'a copy');
        $this->assertSame(Actor::UNKNOWN, $plain->actor()->kind(), 'the original is unchanged (immutable)');
        $this->assertSame([$plain->identity(), $plain->identity()], [$byLearner->identity(), $byAdmin->identity()]);
        $this->assertSame($plain->logPayload(), $byAdmin->logPayload());
        $scope = TenantScope::forTenant(5);
        $this->assertSame(OutboxRepository::hash($scope, $plain), OutboxRepository::hash($scope, $byAdmin), 'the outbox dedupe hash ignores the actor');
    }

    /** A queued row carries its actor back; rows queued before attribution (NULL columns) are unknown. */
    public function testAnOutboxRowRestoresItsActor(): void
    {
        $event = self::event();
        $scope = TenantScope::forTenant(5);
        $row = ['tenant_id' => 5, 'dedupe_hash' => OutboxRepository::hash($scope, $event), 'event_name' => 'lo.completed', 'user_id' => 42, 'source_ref' => $event->sourceRef(),
            'occurrence' => 'track:77', 'fields_json' => json_encode($event->fields()), 'occurred_at' => '2026-10-14 09:00:00'];
        foreach ([[['actor_kind' => 'user', 'actor_id' => 42], Actor::LEARNER], [['actor_kind' => 'user', 'actor_id' => '7'], Actor::ADMINISTRATOR],
            [['actor_kind' => 'system', 'actor_id' => null], Actor::SYSTEM], [['actor_kind' => null, 'actor_id' => null], Actor::UNKNOWN], [[], Actor::UNKNOWN],
            [['actor_kind' => 'user', 'actor_id' => 'x'], Actor::UNKNOWN]] as [$columns, $type]) {
            [, $rebuilt] = OutboxProcessor::rebuild($row + $columns);
            $this->assertSame($type, $rebuilt->actor()->typeFor(42), json_encode($columns));
            $this->assertSame($event->identity(), $rebuilt->identity());
        }
    }

    /** The command line (imports, scheduled tasks, the event worker) is the system - never a learner. */
    public function testTheCommandLineIsTheSystem(): void
    {
        $this->assertSame('cli', PHP_SAPI);
        $this->assertSame(Actor::SYSTEM, Tangerine365Actor::current()->kind());
    }
}
