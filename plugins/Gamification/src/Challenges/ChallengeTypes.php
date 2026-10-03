<?php

namespace Plugin\Gamification\Challenges;

use Plugin\Gamification\Events\EventRegistry;
use Plugin\Gamification\Events\NormalizedEvent;

/**
 * The challenge vocabulary (Phase 5A): the four types of the approved
 * Challenge Builder and the normalized events a challenge can count.
 *
 * Every type counts qualifying events of ONE trigger (plus optional
 * conditions, AND) inside the challenge window, from trusted server-side
 * events only (the event outbox), never from the browser:
 *
 *   first_to_complete  reach `target` distinct units; at most max_winners
 *                      learners complete it (max_winners >= 1), first come
 *   milestone          reach `target` distinct units (max_winners 0 =
 *                      everyone who reaches it, or the first N)
 *   score              a test or quiz trigger with a score condition:
 *                      reach `target` distinct tests / quizzes passing that
 *                      condition (the score is always the server's: Forma's
 *                      stored test score, or the scored quiz attempt)
 *   streak             `target` consecutive days (LMS timezone) with at
 *                      least one qualifying event
 *
 * A "unit" is the event's source (the course, learning object, test, quiz,
 * certificate, competency...): completing the same course twice counts
 * once. A sign-in has no source, so a sign-in counts per day.
 *
 * Completing a challenge is winning it: completions are ranked in order
 * and capped at max_winners when it is set.
 */
final class ChallengeTypes
{
    public const FIRST = 'first_to_complete';
    public const MILESTONE = 'milestone';
    public const SCORE = 'score';
    public const STREAK = 'streak';

    /** code => label, icon, tone, builder help, target label */
    public const TYPES = [
        self::FIRST => ['label' => 'First to Complete', 'icon' => 'trophy', 'tone' => 'amber', 'help' => 'Reward the first learners to complete the target activity.', 'target' => 'Required count'],
        self::STREAK => ['label' => 'Streak', 'icon' => 'flame', 'tone' => 'orange', 'help' => 'Reward learners who stay active for a run of consecutive days.', 'target' => 'Consecutive days'],
        self::MILESTONE => ['label' => 'Milestone', 'icon' => 'flag', 'tone' => 'blue', 'help' => 'Reward every learner who reaches the target during the challenge period.', 'target' => 'Required count'],
        self::SCORE => ['label' => 'Score', 'icon' => 'target', 'tone' => 'pink', 'help' => 'Reward learners who reach a target score on an assessment.', 'target' => 'Tests to pass'],
    ];

    /** Events a challenge can count: the connected LMS events, poll responses (Phase 5B) and quiz attempts (Phase 5C); never challenge.completed itself. */
    public const TRIGGERS = ['course.completed', 'course.enrolled', 'lo.completed', 'test.completed', 'test.passed', 'certificate.earned', 'competency.earned', 'user.login', 'poll.completed', 'quiz.completed', 'quiz.passed'];

    /** Triggers that carry a score (Score challenges): the server-scored quiz attempts count like course tests. */
    public const SCORE_TRIGGERS = ['test.completed', 'test.passed', 'quiz.completed', 'quiz.passed'];

    /** Operators a Score challenge's score condition may use (a minimum). */
    public const SCORE_OPERATORS = ['gte', 'gt', 'equals'];

    public const TARGET_MAX = 1000;

    /** What one unit of progress is called, per trigger (plural). */
    private const UNITS = [
        'course.completed' => 'courses', 'course.enrolled' => 'courses', 'lo.completed' => 'learning objects',
        'test.completed' => 'tests', 'test.passed' => 'tests', 'certificate.earned' => 'certificates',
        'competency.earned' => 'competencies', 'user.login' => 'days', 'poll.completed' => 'polls',
        'quiz.completed' => 'quizzes', 'quiz.passed' => 'quizzes',
    ];
    private const UNIT_SINGULAR = [
        'courses' => 'course', 'learning objects' => 'learning object', 'tests' => 'test', 'certificates' => 'certificate',
        'competencies' => 'competency', 'days' => 'day', 'polls' => 'poll', 'quizzes' => 'quiz',
    ];

    public static function has(string $type): bool
    {
        return isset(self::TYPES[$type]);
    }

    public static function label(string $type): string
    {
        return self::TYPES[$type]['label'] ?? $type;
    }

    public static function isTrigger(string $event): bool
    {
        return in_array($event, self::TRIGGERS, true) && EventRegistry::isTrigger($event);
    }

    /**
     * The progress unit an event counts as: the day for streaks and sign-ins,
     * the event's source otherwise.
     */
    public static function unitKey(string $type, NormalizedEvent $event, \DateTimeImmutable $local): string
    {
        if ($type === self::STREAK || $event->name() === 'user.login') {
            return 'day:' . $local->format('Y-m-d');
        }
        return $event->sourceRef();
    }

    /** "courses", "days", ... (singular for 1). */
    public static function unitNoun(string $type, string $trigger, int $count): string
    {
        $plural = $type === self::STREAK ? 'days' : (self::UNITS[$trigger] ?? 'activities');
        return $count === 1 ? (self::UNIT_SINGULAR[$plural] ?? $plural) : $plural;
    }

    /** "Complete 5 courses", "7 consecutive days of sign-ins", ... (admin Requirement column, learner goal). */
    public static function requirement(string $type, string $trigger, int $target): string
    {
        $event = EventRegistry::has($trigger) ? EventRegistry::definition($trigger) : null;
        $label = $event ? $event['label'] : $trigger;
        if ($type === self::STREAK) {
            return $target . ' consecutive ' . ($target === 1 ? 'day' : 'days') . ': ' . $label;
        }
        return $label . ' × ' . $target . ' ' . self::unitNoun($type, $trigger, $target);
    }

    /** Longest run of consecutive days in a sorted list of distinct 'Y-m-d' dates. */
    public static function longestRun(array $dates): int
    {
        return max([0, ...array_values(self::runs($dates))]);
    }

    /** The run of consecutive days that ends on the latest date. */
    public static function currentRun(array $dates): int
    {
        $runs = self::runs($dates);
        return $runs === [] ? 0 : (int)end($runs);
    }

    /** @return array<string, int> last date of each run => its length, in date order */
    private static function runs(array $dates): array
    {
        $dates = array_values(array_unique(array_map('strval', $dates)));
        sort($dates);
        $runs = [];
        $prev = null;
        $length = 0;
        $start = null;
        foreach ($dates as $date) {
            $day = \DateTimeImmutable::createFromFormat('!Y-m-d', substr($date, 0, 10));
            if ($day === false) {
                continue;
            }
            if ($prev !== null && $prev->modify('+1 day')->format('Y-m-d') === $day->format('Y-m-d')) {
                $length++;
                unset($runs[$start]);
            } else {
                $length = 1;
            }
            $start = $day->format('Y-m-d');
            $runs[$start] = $length;
            $prev = $day;
        }
        return $runs;
    }
}
