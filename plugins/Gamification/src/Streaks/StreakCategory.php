<?php

namespace Plugin\Gamification\Streaks;

use Plugin\Gamification\Events\EventRegistry;

/**
 * The kinds of qualifying learning activity a streak day can record (Streak
 * Tracking, approved decisions 1.1 / 1.2 and the qualifying-event table).
 *
 * A day row (learning_gamification_streak_log) stores the kinds seen that
 * day as a bit set in `categories`, so one authoritative row per learner and
 * day serves every qualifying-activity mode: the mode's mask selects which
 * days count, and changing the mode is a rebuild from the same rows.
 *
 *   PROGRESS    lo.completed, course.completed
 *   ASSESSMENT  test.completed, quiz.completed (test.passed / quiz.passed
 *               always come with the completion of the same attempt, so they
 *               are not listed: one attempt is one assessment)
 *   LOGIN       user.login (Tangerine365's completed sign-in, second factor included)
 *
 * Never a streak category: poll.completed (named or anonymous - approved
 * decision 1.2), course.enrolled, certificate.earned, competency.earned,
 * challenge.completed, manual.adjustment.
 *
 * Whether a listed event may qualify for a given learner is decided before
 * this (actor attribution, Streak Tracking S2): an event this class maps is
 * eligible, not automatically learner-initiated.
 */
final class StreakCategory
{
    public const PROGRESS = 1;
    public const ASSESSMENT = 2;
    public const LOGIN = 4;

    /** Every category: the "any" mode. */
    public const ALL = self::PROGRESS | self::ASSESSMENT | self::LOGIN;

    /** event name => category */
    public const EVENTS = [
        'lo.completed' => self::PROGRESS,
        'course.completed' => self::PROGRESS,
        'test.completed' => self::ASSESSMENT,
        'quiz.completed' => self::ASSESSMENT,
        'user.login' => self::LOGIN,
    ];

    /** streak_qualifying_activity setting (SettingsSchema) => categories that count */
    public const MODES = [
        'course_progress' => self::PROGRESS,
        'quiz_attempt' => self::ASSESSMENT,
        'login' => self::LOGIN,
        'any' => self::ALL,
    ];

    public const LABELS = [
        self::PROGRESS => 'Course / learning object progress',
        self::ASSESSMENT => 'Quiz or test attempt',
        self::LOGIN => 'Login',
    ];

    /** The category an event records, or 0 when it never qualifies. */
    public static function forEvent(string $event): int
    {
        return self::EVENTS[$event] ?? 0;
    }

    public static function qualifies(string $event): bool
    {
        return self::forEvent($event) !== 0;
    }

    /** The categories that count in a qualifying-activity mode. */
    public static function maskFor(string $mode): int
    {
        if (!isset(self::MODES[$mode])) {
            throw new \InvalidArgumentException('Unknown streak qualifying activity: ' . $mode);
        }
        return self::MODES[$mode];
    }

    /** Only known category bits (a stored value is never trusted to be clean). */
    public static function clean(int $categories): int
    {
        return $categories & self::ALL;
    }

    /** Every event listed here is a registered event (never an invented name). */
    public static function events(): array
    {
        return array_keys(array_filter(self::EVENTS, static fn($c, $e) => EventRegistry::has($e), ARRAY_FILTER_USE_BOTH));
    }
}
