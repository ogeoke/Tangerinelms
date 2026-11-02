<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Challenges\ChallengeTypes;
use Plugin\Gamification\Events\EventRegistry;
use Plugin\Gamification\Settings\SettingsSchema;
use Plugin\Gamification\Streaks\StreakCalculator;
use Plugin\Gamification\Streaks\StreakCategory;
use Plugin\Gamification\Streaks\StreakSummary;

/**
 * Streak Tracking S1: the approved streak definitions, pure (no database).
 */
final class StreakCalculatorTest extends TestCase
{
    private static function utc(string $at): \DateTimeImmutable
    {
        return new \DateTimeImmutable($at, new \DateTimeZone('UTC'));
    }

    public function testNoQualifyingDayIsUntrackedNotAVerifiedZero(): void
    {
        $s = StreakCalculator::summarize([]);
        $this->assertFalse($s->tracked());
        $this->assertNull($s->lastDay);
        $this->assertSame([0, 0], [$s->run, $s->longest]);
        $this->assertSame(0, $s->current('2026-10-14'));
        $this->assertFalse($s->atRisk('2026-10-14'));
        $this->assertTrue(StreakSummary::fromState(null)->equals(StreakSummary::none()));
        $this->assertFalse(StreakSummary::fromState(['last_activity_date' => null, 'current_streak' => 5, 'longest_streak' => 9])->tracked(), 'an uninitialised row is not a streak');
    }

    public function testFirstDayAndConsecutiveDays(): void
    {
        $one = StreakCalculator::summarize(['2026-10-14']);
        $this->assertSame(['2026-10-14', 1, 1], [$one->lastDay, $one->run, $one->longest]);
        $two = StreakCalculator::summarize(['2026-10-13', '2026-10-14']);
        $this->assertSame(['2026-10-14', 2, 2], [$two->lastDay, $two->run, $two->longest]);
    }

    public function testSeveralActivitiesOnOneDayAreOneDayAndOrderDoesNotMatter(): void
    {
        $days = ['2026-10-12', '2026-10-14', '2026-10-13', '2026-10-14', '2026-10-12 08:00:00', '2026-10-13'];
        $expected = StreakCalculator::summarize(['2026-10-12', '2026-10-13', '2026-10-14']);
        $this->assertSame([3, 3], [$expected->run, $expected->longest]);
        for ($i = 0; $i < 20; $i++) {
            shuffle($days);
            $this->assertTrue(StreakCalculator::summarize($days)->equals($expected), implode(',', $days));
        }
    }

    public function testAMissedDayBreaksTheRunButKeepsTheLongest(): void
    {
        $s = StreakCalculator::summarize(['2026-10-01', '2026-10-02', '2026-10-03', '2026-10-04', '2026-10-06', '2026-10-07']);
        $this->assertSame(['2026-10-07', 2, 4], [$s->lastDay, $s->run, $s->longest]);
        $this->assertSame(['2026-10-04' => 4, '2026-10-07' => 2], StreakCalculator::runs(['2026-10-07', '2026-10-01', '2026-10-03', '2026-10-02', '2026-10-04', '2026-10-06']));
    }

    public function testALateDayJoinsTwoRunsAndRaisesTheLongest(): void
    {
        $before = StreakCalculator::summarize(['2026-10-01', '2026-10-02', '2026-10-04', '2026-10-05', '2026-10-06']);
        $this->assertSame([3, 3], [$before->run, $before->longest]);
        $after = StreakCalculator::summarize(['2026-10-01', '2026-10-02', '2026-10-04', '2026-10-05', '2026-10-06', '2026-10-03']);
        $this->assertSame(['2026-10-06', 6, 6], [$after->lastDay, $after->run, $after->longest]);
        // An old late day before everything else never changes the current run's end.
        $older = StreakCalculator::summarize(['2026-09-20', '2026-10-05', '2026-10-06']);
        $this->assertSame(['2026-10-06', 2, 2], [$older->lastDay, $older->run, $older->longest]);
    }

    public function testEffectiveCurrentStreakTodayYesterdayAndExpired(): void
    {
        $s = StreakCalculator::summarize(['2026-10-11', '2026-10-12', '2026-10-13']);
        // Active today (qualified today).
        $this->assertSame(3, $s->current('2026-10-13'));
        $this->assertFalse($s->atRisk('2026-10-13'));
        // Yesterday, not yet today: still active under the grace rule, and at risk.
        $this->assertSame(3, $s->current('2026-10-14'));
        $this->assertTrue($s->atRisk('2026-10-14'));
        $this->assertTrue($s->active('2026-10-14'));
        // A full calendar day without activity: broken (0), the longest stays.
        $this->assertSame(0, $s->current('2026-10-15'));
        $this->assertFalse($s->atRisk('2026-10-15'));
        $this->assertSame(3, $s->longest);
        $this->assertSame(0, $s->current('2026-11-30'), 'several days without activity');
    }

    public function testCalendarBoundariesMonthYearAndLeapDay(): void
    {
        $this->assertSame(3, StreakCalculator::summarize(['2026-02-27', '2026-02-28', '2026-03-01'])->run, 'non-leap February');
        $this->assertSame(1, StreakCalculator::summarize(['2028-02-28', '2028-03-01'])->longest, '2028-02-29 exists: two separate days');
        $this->assertSame(3, StreakCalculator::summarize(['2028-02-28', '2028-02-29', '2028-03-01'])->run);
        $this->assertSame(3, StreakCalculator::summarize(['2026-12-30', '2026-12-31', '2027-01-01'])->run, 'year boundary');
        $this->assertSame('2026-12-31', StreakCalculator::previousDay('2027-01-01'));
        $this->assertSame('2028-02-29', StreakCalculator::nextDay('2028-02-28'));
    }

    /** The event's own instant in the LMS timezone decides the day - around midnight and at a UTC/LMS offset. */
    public function testTheQualifyingDayIsTheEventInstantInTheLmsTimezone(): void
    {
        $lagos = new \DateTimeZone('Africa/Lagos'); // UTC+1, no daylight saving
        $this->assertSame('2026-10-13', StreakCalculator::dayOf(self::utc('2026-10-13 22:59:30'), $lagos), '23:59:30 Lagos');
        $this->assertSame('2026-10-14', StreakCalculator::dayOf(self::utc('2026-10-13 23:00:00'), $lagos), '00:00 Lagos is the next day');
        $this->assertSame('2026-10-14', StreakCalculator::dayOf(self::utc('2026-10-13 23:30:00'), $lagos), '23:30 UTC is already 14 Oct in Lagos');
        // A different stored offset of the same instant gives the same day.
        $this->assertSame('2026-10-13', StreakCalculator::dayOf(new \DateTimeImmutable('2026-10-14 07:59:30', new \DateTimeZone('Asia/Tokyo')), $lagos));
    }

    /** Daylight-saving changes in another configured timezone never merge or split calendar days. */
    public function testDaylightSavingTransitionsKeepCalendarDays(): void
    {
        $ny = new \DateTimeZone('America/New_York'); // 2026-03-08 spring forward, 2026-11-01 fall back
        $this->assertSame('2026-03-07', StreakCalculator::dayOf(self::utc('2026-03-08 04:59:00'), $ny), '23:59 EST');
        $this->assertSame('2026-03-08', StreakCalculator::dayOf(self::utc('2026-03-08 05:00:00'), $ny), '00:00 EST');
        $this->assertSame('2026-03-08', StreakCalculator::dayOf(self::utc('2026-03-09 03:59:00'), $ny), '23:59 EDT: the 23-hour day');
        $this->assertSame('2026-03-09', StreakCalculator::dayOf(self::utc('2026-03-09 04:00:00'), $ny));
        $this->assertSame('2026-11-01', StreakCalculator::dayOf(self::utc('2026-11-02 04:59:00'), $ny), '23:59 EST: the 25-hour day');
        $this->assertSame(3, StreakCalculator::summarize(['2026-03-07', '2026-03-08', '2026-03-09'])->run, 'the short day still links its neighbours');
        $this->assertSame(3, StreakCalculator::summarize(['2026-10-31', '2026-11-01', '2026-11-02'])->run, 'the long day is one day');
        // Even with a DST zone as PHP's default, date arithmetic is date-only.
        $previous = date_default_timezone_get();
        date_default_timezone_set('America/New_York');
        try {
            $this->assertSame('2026-03-09', StreakCalculator::nextDay('2026-03-08'));
            $this->assertSame('2026-11-01', StreakCalculator::previousDay('2026-11-02'));
        } finally {
            date_default_timezone_set($previous);
        }
    }

    public function testInvalidDatesAreRefused(): void
    {
        foreach (['', '2026-13-01', '2026-02-30', 'yesterday', '14/10/2026'] as $bad) {
            try {
                StreakCalculator::date($bad);
                $this->fail("accepted '$bad'");
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('Not a calendar date', $e->getMessage());
            }
        }
        $this->assertSame('2026-10-14', StreakCalculator::date('2026-10-14 00:00:00.000'), 'a DATE read back with a time part');
    }

    public function testASummaryIsNeverInconsistent(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new StreakSummary('2026-10-14', 5, 3);
    }

    public function testACorruptStoredSummaryIsReadDefensively(): void
    {
        $s = StreakSummary::fromState(['last_activity_date' => '2026-10-14', 'current_streak' => 7, 'longest_streak' => 2]);
        $this->assertSame([7, 7], [$s->run, $s->longest]);
        $this->assertSame(0, StreakSummary::fromState(['last_activity_date' => '2026-10-14', 'current_streak' => -3, 'longest_streak' => 0])->run);
    }

    /** Streak challenges count runs with the same algorithm. */
    public function testChallengeRunsUseTheSameCalculator(): void
    {
        $dates = ['2026-10-01', '2026-10-02', '2026-10-03', '2026-10-05', 'not a date'];
        $this->assertSame(3, ChallengeTypes::longestRun($dates));
        $this->assertSame(1, ChallengeTypes::currentRun($dates));
        $s = StreakCalculator::summarize(array_slice($dates, 0, 4));
        $this->assertSame([$s->longest, $s->run], [ChallengeTypes::longestRun($dates), ChallengeTypes::currentRun($dates)]);
    }

    // ------------------------------------------------------------------ categories (approved qualifying events)

    public function testQualifyingEventsAreRegisteredAndMatchTheApprovedTable(): void
    {
        $this->assertSame(['lo.completed', 'course.completed', 'test.completed', 'quiz.completed', 'user.login'], StreakCategory::events(), 'every listed event is a registry event');
        $this->assertSame(array_keys(StreakCategory::EVENTS), StreakCategory::events());
        $this->assertSame(StreakCategory::PROGRESS, StreakCategory::forEvent('lo.completed'));
        $this->assertSame(StreakCategory::PROGRESS, StreakCategory::forEvent('course.completed'));
        $this->assertSame(StreakCategory::ASSESSMENT, StreakCategory::forEvent('test.completed'));
        $this->assertSame(StreakCategory::ASSESSMENT, StreakCategory::forEvent('quiz.completed'));
        $this->assertSame(StreakCategory::LOGIN, StreakCategory::forEvent('user.login'));
    }

    /** Polls (named or anonymous), passes (no double count), enrolments, certificates, competencies and reward-side events never qualify. */
    public function testEverythingElseNeverQualifies(): void
    {
        foreach (EventRegistry::names() as $event) {
            if (!in_array($event, ['lo.completed', 'course.completed', 'test.completed', 'quiz.completed', 'user.login'], true)) {
                $this->assertSame(0, StreakCategory::forEvent($event), $event);
                $this->assertFalse(StreakCategory::qualifies($event), $event);
            }
        }
        foreach (['poll.completed', 'test.passed', 'quiz.passed', 'course.enrolled', 'certificate.earned', 'competency.earned', 'challenge.completed', 'manual.adjustment', 'unknown.event', ''] as $event) {
            $this->assertSame(0, StreakCategory::forEvent($event), $event);
        }
    }

    public function testModesMatchTheQualifyingActivitySetting(): void
    {
        $this->assertEqualsCanonicalizing(SettingsSchema::options('streak_qualifying_activity'), array_keys(StreakCategory::MODES), 'one mask per setting option');
        $this->assertSame(StreakCategory::PROGRESS, StreakCategory::maskFor('course_progress'));
        $this->assertSame(StreakCategory::ASSESSMENT, StreakCategory::maskFor('quiz_attempt'));
        $this->assertSame(StreakCategory::LOGIN, StreakCategory::maskFor('login'));
        $this->assertSame(StreakCategory::PROGRESS | StreakCategory::ASSESSMENT | StreakCategory::LOGIN, StreakCategory::maskFor('any'));
        $this->assertSame(7, StreakCategory::ALL);
        $this->assertSame([1, 2, 4], [StreakCategory::PROGRESS, StreakCategory::ASSESSMENT, StreakCategory::LOGIN], 'distinct single bits (stored values: never renumber)');
        $this->assertSame(StreakCategory::LOGIN, StreakCategory::clean(StreakCategory::LOGIN | 64), 'unknown stored bits are ignored');
        $this->expectException(\InvalidArgumentException::class);
        StreakCategory::maskFor('poll');
    }
}
