<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Rules\RuleFrequency;

/** Reward identity per frequency, on frozen times (never "now"). */
final class RuleFrequencyTest extends TestCase
{
    private static function completion(string $at, int $course = 55, string $occurrence = '', string $tz = 'UTC'): NormalizedEvent
    {
        return NormalizedEvent::create('course.completed', 42, new \DateTimeImmutable($at, new \DateTimeZone($tz)), ['course_id' => $course], $occurrence);
    }

    private static function id(string $code, NormalizedEvent $e, string $tz = 'UTC'): ?array
    {
        return RuleFrequency::identity($code, 7, $e, new \DateTimeZone($tz))[0];
    }

    public function testOnceIsPerRuleOnly(): void
    {
        $this->assertSame(['rule:7', ''], self::id('once', self::completion('2026-01-01 10:00')));
        $this->assertSame(self::id('once', self::completion('2026-01-01 10:00')), self::id('once', self::completion('2027-05-05 10:00', 99)));
    }

    public function testPerCourseAndPerSource(): void
    {
        $this->assertSame(['course:55', ''], self::id('once_per_course', self::completion('2026-01-01')));
        $this->assertNotSame(self::id('once_per_course', self::completion('2026-01-01')), self::id('once_per_course', self::completion('2026-01-01', 56)));
        $test = NormalizedEvent::create('test.passed', 42, new \DateTimeImmutable('2026-01-01'), ['test_id' => 4, 'score' => 90], 'attempt:1');
        $this->assertSame([null, 'the event has no course'], RuleFrequency::identity('once_per_course', 7, $test, new \DateTimeZone('UTC')));
        $this->assertSame(['test:4', ''], self::id('once_per_source', $test));
        $this->assertFalse(RuleFrequency::supports('once_per_course', 'user.login'));
        $this->assertTrue(RuleFrequency::supports('once_per_course', 'test.passed'));
    }

    public function testDailyUsesCalendarDaysInTheLmsTimezoneNotRolling24h(): void
    {
        $this->assertSame(['day', '2026-09-29'], self::id('once_per_day', self::completion('2026-09-29 00:00:00')));
        $this->assertSame(['day', '2026-09-29'], self::id('once_per_day', self::completion('2026-09-29 23:59:59')));
        $this->assertSame(['day', '2026-09-30'], self::id('once_per_day', self::completion('2026-09-30 00:00:00')), 'one second later is another day');
        // 23:30 UTC is already the next day in Rome (UTC+2 in September).
        $this->assertSame(['day', '2026-09-30'], self::id('once_per_day', self::completion('2026-09-29 23:30:00'), 'Europe/Rome'));
        $this->assertSame(['day', '2026-09-29'], self::id('once_per_day', self::completion('2026-09-29 21:59:59'), 'Europe/Rome'));
        // An event created in another timezone is converted, not reinterpreted.
        $this->assertSame(['day', '2026-09-28'], self::id('once_per_day', self::completion('2026-09-29 01:00:00', 55, '', 'Europe/Rome')));
    }

    public function testRepeatableIsPerOccurrence(): void
    {
        $this->assertSame(['course:55', 'single'], self::id('repeatable', self::completion('2026-01-01')));
        $this->assertSame(['course:55', 'completed:2026-02-01'], self::id('repeatable', self::completion('2026-02-01', 55, 'completed:2026-02-01')));
        $this->assertNull(RuleFrequency::identity('weekly', 7, self::completion('2026-01-01'), new \DateTimeZone('UTC'))[0], 'unknown frequency never rewards');
    }

    public function testLimitsPerFrequency(): void
    {
        $this->assertFalse(RuleFrequency::allowsMax('once'));
        $this->assertTrue(RuleFrequency::allowsMax('once_per_day'));
        $this->assertTrue(RuleFrequency::allowsCooldown('repeatable'));
        $this->assertFalse(RuleFrequency::allowsCooldown('once_per_day'));
    }
}
