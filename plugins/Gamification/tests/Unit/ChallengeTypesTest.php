<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Challenges\ChallengeState;
use Plugin\Gamification\Challenges\ChallengeTypes;
use Plugin\Gamification\Events\EventRegistry;
use Plugin\Gamification\Events\NormalizedEvent;

/**
 * The challenge vocabulary and state rules (Phase 5A): types, the events a
 * challenge counts, progress units, consecutive-day runs and the derived
 * state at the window boundaries.
 */
final class ChallengeTypesTest extends TestCase
{
    public function testOnlyTheBuilderTypesExist(): void
    {
        $this->assertSame(['first_to_complete', 'streak', 'milestone', 'score'], array_keys(ChallengeTypes::TYPES));
        $this->assertFalse(ChallengeTypes::has('team'));
    }

    public function testChallengesCountConnectedRegistryTriggersOnly(): void
    {
        foreach (ChallengeTypes::TRIGGERS as $event) {
            $this->assertTrue(EventRegistry::isTrigger($event), $event);
            $this->assertTrue(ChallengeTypes::isTrigger($event), $event);
        }
        $this->assertFalse(ChallengeTypes::isTrigger(EventRegistry::CHALLENGE_COMPLETED), 'a challenge never counts challenge completions');
        $this->assertTrue(ChallengeTypes::isTrigger('poll.completed'), 'poll responses are real since Phase 5B');
        $this->assertTrue(ChallengeTypes::isTrigger('quiz.completed'), 'scored quiz attempts are real since Phase 5C');
        $this->assertTrue(ChallengeTypes::isTrigger('quiz.passed'));
        $this->assertContains('quiz.completed', ChallengeTypes::SCORE_TRIGGERS, 'Score challenges count server-scored quizzes');
        $this->assertContains('quiz.passed', ChallengeTypes::SCORE_TRIGGERS);
        $this->assertFalse(ChallengeTypes::isTrigger('manual.adjustment'));
        $this->assertSame([], array_diff(ChallengeTypes::SCORE_TRIGGERS, ChallengeTypes::TRIGGERS));
        foreach (ChallengeTypes::SCORE_TRIGGERS as $event) {
            $this->assertArrayHasKey('score', EventRegistry::conditionFields($event), "$event carries a score");
        }
    }

    public function testAUnitIsTheSourceOrTheLocalDay(): void
    {
        $at = new \DateTimeImmutable('2026-03-29 01:30:00', new \DateTimeZone('UTC'));
        $local = $at->setTimezone(new \DateTimeZone('Europe/Rome'));
        $course = NormalizedEvent::create('course.completed', 7, $at, ['course_id' => 12]);
        $this->assertSame($course->sourceRef(), ChallengeTypes::unitKey(ChallengeTypes::MILESTONE, $course, $local));
        $this->assertSame('day:2026-03-29', ChallengeTypes::unitKey(ChallengeTypes::STREAK, $course, $local));
        $other = NormalizedEvent::create('course.completed', 7, $at, ['course_id' => 13]);
        $this->assertNotSame(ChallengeTypes::unitKey(ChallengeTypes::MILESTONE, $course, $local), ChallengeTypes::unitKey(ChallengeTypes::MILESTONE, $other, $local));
    }

    public function testConsecutiveDayRuns(): void
    {
        $this->assertSame(0, ChallengeTypes::longestRun([]));
        $this->assertSame(0, ChallengeTypes::currentRun([]));
        $dates = ['2026-03-01', '2026-03-02', '2026-03-03', '2026-03-05', '2026-03-06'];
        $this->assertSame(3, ChallengeTypes::longestRun($dates));
        $this->assertSame(2, ChallengeTypes::currentRun($dates));
        // Order, duplicates, month ends and the DST night do not matter: days are calendar dates.
        $this->assertSame(4, ChallengeTypes::longestRun(['2026-03-29', '2026-03-28', '2026-03-30', '2026-03-28', '2026-03-31']));
        $this->assertSame(3, ChallengeTypes::longestRun(['2026-02-27', '2026-02-28', '2026-03-01']));
        $this->assertSame(3, ChallengeTypes::longestRun(['2026-10-24', '2026-10-25', '2026-10-26']));
        $this->assertSame(1, ChallengeTypes::longestRun(['2026-03-01', '2026-03-03']));
    }

    public function testRequirementWording(): void
    {
        $this->assertSame('Course Completed × 5 courses', ChallengeTypes::requirement(ChallengeTypes::MILESTONE, 'course.completed', 5));
        $this->assertSame('Course Completed × 1 course', ChallengeTypes::requirement(ChallengeTypes::FIRST, 'course.completed', 1));
        $this->assertStringStartsWith('7 consecutive days: ', ChallengeTypes::requirement(ChallengeTypes::STREAK, 'user.login', 7));
        $this->assertSame('day', ChallengeTypes::unitNoun(ChallengeTypes::STREAK, 'course.completed', 1));
    }

    private static function challenge(array $overrides = []): array
    {
        return $overrides + ['status' => 'active', 'ended_at' => null, 'start_at' => '2026-03-01 00:00:00', 'end_at' => '2026-03-31 23:59:59', 'max_winners' => 0, 'completed' => 0];
    }

    public function testStateAtTheWindowBoundaries(): void
    {
        $c = self::challenge();
        $this->assertSame(ChallengeState::SCHEDULED, ChallengeState::of($c, '2026-02-28 23:59:59'), 'before the start');
        $this->assertSame(ChallengeState::ACTIVE, ChallengeState::of($c, '2026-03-01 00:00:00'), 'exactly the start');
        $this->assertSame(ChallengeState::ACTIVE, ChallengeState::of($c, '2026-03-31 23:59:59'), 'exactly the end');
        $this->assertSame(ChallengeState::ENDED, ChallengeState::of($c, '2026-04-01 00:00:00'), 'after the end');
        $this->assertSame(ChallengeState::DISABLED, ChallengeState::of(self::challenge(['status' => 'disabled']), '2026-03-10 10:00:00'));
        $this->assertSame(ChallengeState::ENDED, ChallengeState::of(self::challenge(['ended_at' => '2026-03-09 12:00:00']), '2026-03-10 10:00:00'));
        $this->assertSame(ChallengeState::CLOSED, ChallengeState::of(self::challenge(['max_winners' => 2]), '2026-03-10 10:00:00', 2));
        $this->assertSame(ChallengeState::ACTIVE, ChallengeState::of(self::challenge(['max_winners' => 2]), '2026-03-10 10:00:00', 1));
        $this->assertSame(ChallengeState::ACTIVE, ChallengeState::of(self::challenge(['max_winners' => 0]), '2026-03-10 10:00:00', 500), '0 = unlimited');
    }

    public function testEventTimesAreReadInTheLmsTimezoneAcrossDst(): void
    {
        $rome = new \DateTimeZone('Europe/Rome');
        // 2026-03-29: clocks go 02:00 -> 03:00 in Rome. 00:59 UTC is 01:59 CET, 01:00 UTC is 03:00 CEST.
        $this->assertSame('2026-03-29 01:59:00', ChallengeState::local(new \DateTimeImmutable('2026-03-29 00:59:00', new \DateTimeZone('UTC')), $rome));
        $this->assertSame('2026-03-29 03:00:00', ChallengeState::local(new \DateTimeImmutable('2026-03-29 01:00:00', new \DateTimeZone('UTC')), $rome));
        // The last second of a window ending on the DST day is still inside it; the next local day is not.
        $c = self::challenge(['end_at' => '2026-03-29 23:59:59']);
        $this->assertSame(ChallengeState::ACTIVE, ChallengeState::of($c, ChallengeState::local(new \DateTimeImmutable('2026-03-29 21:59:59', new \DateTimeZone('UTC')), $rome)));
        $this->assertSame(ChallengeState::ENDED, ChallengeState::of($c, ChallengeState::local(new \DateTimeImmutable('2026-03-29 22:00:00', new \DateTimeZone('UTC')), $rome)));
    }
}
