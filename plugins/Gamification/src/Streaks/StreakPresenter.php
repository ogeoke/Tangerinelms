<?php

namespace Plugin\Gamification\Streaks;

/**
 * Streak Tracking S4: what the learner Hub's streak tile and Seven-Day
 * Streak card display, from StreakService::learnerView() - pure formatting,
 * no I/O, no clock (the LMS-timezone "today" is already in the view).
 *
 *   tile     the effective current streak (an expired run shows 0, never as
 *            active); the note is the at-risk warning (last qualifying day
 *            yesterday, nothing yet today), the longest streak, or - for a
 *            learner without any qualifying day - how to start one in the
 *            tenant's qualifying-activity mode
 *   days     the last seven LMS calendar days, oldest first, today last:
 *            done, missed, or pending (today, nothing yet)
 */
final class StreakPresenter
{
    /** How a learner starts a streak, per qualifying-activity mode. */
    public const START = [
        'course_progress' => 'Complete a lesson or course to start one',
        'quiz_attempt' => 'Take a quiz or test to start one',
        'login' => 'Sign in on consecutive days to start one',
        'any' => 'Learn something today to start one',
    ];

    public const AT_RISK = 'At risk: learn today to keep it going';

    /**
     * @param array{tracked: bool, current: int, longest: int, at_risk: bool, last_day: ?string, week: list<array{date: string, state: string, today: bool}>} $view
     * @return array{tracked: bool, current: int, longest: int, at_risk: bool, value: string, note: string, days: list<array{label: string, name: string, date: string, state: string, today: bool}>}
     */
    public static function hub(array $view, string $mode): array
    {
        $current = max(0, (int)$view['current']);
        $longest = max(0, (int)$view['longest']);
        if (!$view['tracked']) {
            $note = self::START[$mode] ?? self::START['course_progress'];
        } elseif ($view['at_risk']) {
            $note = self::AT_RISK;
        } else {
            $note = 'Longest: ' . self::days($longest);
        }
        $days = [];
        foreach ($view['week'] as $day) {
            $date = new \DateTimeImmutable(StreakCalculator::date($day['date']), new \DateTimeZone('UTC'));
            $state = in_array($day['state'], ['done', 'missed', 'pending'], true) ? $day['state'] : 'missed';
            $days[] = ['label' => $date->format('D'), 'name' => $date->format('l'), 'date' => $day['date'], 'state' => $state, 'today' => (bool)$day['today']];
        }
        return [
            'tracked' => (bool)$view['tracked'], 'current' => $current, 'longest' => $longest, 'at_risk' => (bool)$view['at_risk'],
            'value' => self::days($current), 'note' => $note, 'days' => $days,
        ];
    }

    public static function days(int $n): string
    {
        return $n . ($n === 1 ? ' day' : ' days');
    }
}
