<?php

namespace Plugin\Gamification\Streaks;

/**
 * The one streak algorithm (pure, no database): calendar days, runs of
 * consecutive days, and the qualifying day of an event. Streak challenges
 * (ChallengeTypes::currentRun / longestRun) use it too.
 *
 * Calendar days, not 24-hour intervals: dates are compared as dates (parsed
 * at midnight UTC, where every day has 24 hours), so a daylight-saving change
 * in the LMS timezone never merges or splits days.
 *
 * An event's day is its occurredAt instant (when the LMS raised it - never
 * the processing time, never a client clock) converted to the installation's
 * LMS timezone. Late, retried and out-of-order events therefore land on the
 * day they happened, and summarize() depends only on the SET of days, never
 * on their order or repetitions.
 */
final class StreakCalculator
{
    /** The calendar day (Y-m-d) of an instant in the LMS timezone. */
    public static function dayOf(\DateTimeImmutable $at, \DateTimeZone $lmsTimezone): string
    {
        return $at->setTimezone($lmsTimezone)->format('Y-m-d');
    }

    /** A strict Y-m-d (a database DATE may come back with a time part). */
    public static function date(string $value): string
    {
        $day = substr(trim($value), 0, 10);
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $day, new \DateTimeZone('UTC'));
        if ($parsed === false || $parsed->format('Y-m-d') !== $day) {
            throw new \InvalidArgumentException('Not a calendar date: ' . $value);
        }
        return $day;
    }

    public static function previousDay(string $day): string
    {
        return self::shift($day, -1);
    }

    public static function nextDay(string $day): string
    {
        return self::shift($day, 1);
    }

    /**
     * The streak of a set of qualifying days (any order, duplicates allowed):
     * last day, the run ending on it, and the longest run.
     *
     * @param iterable<string> $days
     */
    public static function summarize(iterable $days): StreakSummary
    {
        $runs = self::runs($days);
        if ($runs === []) {
            return StreakSummary::none();
        }
        $lastDay = array_key_last($runs);
        return new StreakSummary($lastDay, $runs[$lastDay], max($runs));
    }

    /**
     * Every run of consecutive days: last day of the run => its length, in
     * date order.
     *
     * @param iterable<string> $days
     * @return array<string, int>
     */
    public static function runs(iterable $days): array
    {
        $set = [];
        foreach ($days as $day) {
            $set[self::date((string)$day)] = true;
        }
        $sorted = array_keys($set);
        sort($sorted, SORT_STRING);
        $runs = [];
        $prev = null;
        $length = 0;
        foreach ($sorted as $day) {
            if ($prev !== null && self::nextDay($prev) === $day) {
                unset($runs[$prev]);
                $length++;
            } else {
                $length = 1;
            }
            $runs[$day] = $length;
            $prev = $day;
        }
        return $runs;
    }

    private static function shift(string $day, int $days): string
    {
        return \DateTimeImmutable::createFromFormat('!Y-m-d', self::date($day), new \DateTimeZone('UTC'))
            ->modify(sprintf('%+d day', $days))->format('Y-m-d');
    }
}
