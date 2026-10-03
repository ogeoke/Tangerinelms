<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Events\EventRegistry;
use Plugin\Gamification\Events\InvalidEventException;
use Plugin\Gamification\Events\NormalizedEvent;

final class NormalizedEventTest extends TestCase
{
    private static function at(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-09-29 10:00:00', new \DateTimeZone('UTC'));
    }

    /** A valid event of every trigger type (the Phase 4 identity contract). */
    public static function validEvents(): array
    {
        return [
            'user.login' => ['user.login', [], 'session:20260929100000', 'login'],
            'course.enrolled' => ['course.enrolled', ['course_id' => 55], '', 'course:55'],
            'course.completed' => ['course.completed', ['course_id' => '55'], '', 'course:55'],
            'course.completed re-completion' => ['course.completed', ['course_id' => 55], 'completed:2026-09-29', 'course:55'],
            'lo.completed' => ['lo.completed', ['lo_id' => 9, 'course_id' => 55, 'lo_type' => 'scormorg'], '', 'lo:9'],
            'test.completed' => ['test.completed', ['test_id' => 44, 'score' => 61.5, 'attempt' => 2], 'attempt:812', 'test:44'],
            'test.passed' => ['test.passed', ['test_id' => 44, 'course_id' => 55, 'score' => '92'], 'attempt:813', 'test:44'],
            'certificate.earned' => ['certificate.earned', ['certificate_id' => 3, 'course_id' => 55], 'course:55', 'certificate:3'],
            'competency.earned' => ['competency.earned', ['competency_id' => 7], '', 'competency:7'],
            'poll.completed' => ['poll.completed', ['poll_id' => 2, 'poll_type' => 'single_choice'], 'response:17', 'poll:2'],
            'quiz.completed' => ['quiz.completed', ['quiz_id' => 5, 'score' => 40, 'attempt' => 1, 'perfect' => false, 'passed' => false], 'attempt:77', 'quiz:5'],
            'quiz.passed' => ['quiz.passed', ['quiz_id' => 5, 'score' => 100, 'attempt' => 3, 'perfect' => true], 'attempt:78', 'quiz:5'],
            'challenge.completed' => ['challenge.completed', ['challenge_id' => 12], '', 'challenge:12'],
        ];
    }

    #[DataProvider('validEvents')]
    public function testEveryTriggerEventBuildsWithAStableIdentity(string $name, array $fields, string $occurrence, string $sourceRef): void
    {
        $e = NormalizedEvent::create($name, 42, self::at(), $fields, $occurrence);
        $again = NormalizedEvent::create($name, 42, self::at()->modify('+1 hour'), $fields, $occurrence);
        $this->assertSame($sourceRef, $e->sourceRef());
        $this->assertSame($e->identity(), $again->identity(), 'identity does not depend on the delivery time');
        $this->assertSame(implode('|', [$name, 42, $sourceRef, $occurrence]), $e->identity());
        $this->assertNotSame($e->identity(), NormalizedEvent::create($name, 43, self::at(), $fields, $occurrence)->identity(), 'other learner');
    }

    public function testEveryTriggerEventInTheRegistryIsCovered(): void
    {
        $this->assertEqualsCanonicalizing(EventRegistry::triggerNames(), array_values(array_unique(array_column(self::validEvents(), 0))));
    }

    public function testFieldsAreNormalisedToTheirTypes(): void
    {
        $e = NormalizedEvent::create('test.passed', 42, self::at(), ['test_id' => '44', 'score' => '92', 'attempt' => '3'], 'attempt:1');
        $this->assertSame(44, $e->field('test_id'));
        $this->assertSame(92.0, $e->field('score'));
        $this->assertSame(3, $e->field('attempt'));
        $this->assertNull($e->field('course_id'));
        $this->assertFalse($e->has('course_id'));
        $this->assertNull($e->courseId());
    }

    public static function invalidEvents(): array
    {
        return [
            'unknown event' => ['course.hacked', ['course_id' => 1], ''],
            'manual.adjustment is not a rule event' => ['manual.adjustment', [], ''],
            'legacy mock event' => ['quiz.perfect', [], ''],
            'missing required field' => ['course.completed', [], ''],
            'unknown field' => ['course.completed', ['course_id' => 1, 'department' => 'Sales'], ''],
            'tenant supplied by caller' => ['course.completed', ['course_id' => 1, 'tenant_id' => 9], ''],
            'identifier 0' => ['course.completed', ['course_id' => 0], ''],
            'identifier "10abc"' => ['course.completed', ['course_id' => '10abc'], ''],
            'identifier float' => ['course.completed', ['course_id' => 1.5], ''],
            'identifier bool' => ['course.completed', ['course_id' => true], ''],
            'decimal "abc"' => ['test.passed', ['test_id' => 1, 'score' => 'abc'], 'attempt:1'],
            'decimal "1e3"' => ['test.passed', ['test_id' => 1, 'score' => '1e3'], 'attempt:1'],
            'decimal NaN' => ['test.passed', ['test_id' => 1, 'score' => NAN], 'attempt:1'],
            'decimal out of range' => ['test.passed', ['test_id' => 1, 'score' => 101], 'attempt:1'],
            'integer out of range' => ['test.passed', ['test_id' => 1, 'score' => 50, 'attempt' => 0], 'attempt:1'],
            'boolean as "1"' => ['quiz.passed', ['quiz_id' => 1, 'score' => 50, 'attempt' => 1, 'perfect' => '1'], 'attempt:1'],
            'boolean as 1' => ['quiz.passed', ['quiz_id' => 1, 'score' => 50, 'attempt' => 1, 'perfect' => 1], 'attempt:1'],
            'enum not listed' => ['lo.completed', ['lo_id' => 1, 'course_id' => 1, 'lo_type' => 'exe'], ''],
            'required occurrence missing' => ['test.passed', ['test_id' => 1, 'score' => 50], ''],
            'occurrence on a once-only event' => ['poll.completed', ['poll_id' => 1], 'again'],
            'occurrence with bad characters' => ['test.passed', ['test_id' => 1, 'score' => 50], "attempt'; DROP"],
            'occurrence too long' => ['test.passed', ['test_id' => 1, 'score' => 50], str_repeat('a', 121)],
        ];
    }

    #[DataProvider('invalidEvents')]
    public function testInvalidEventsAreRefused(string $name, array $fields, string $occurrence): void
    {
        $this->expectException(InvalidEventException::class);
        NormalizedEvent::create($name, 42, self::at(), $fields, $occurrence);
    }

    public function testLearnerIsRequired(): void
    {
        $this->expectException(InvalidEventException::class);
        NormalizedEvent::create('course.completed', 0, self::at(), ['course_id' => 1]);
    }
}
