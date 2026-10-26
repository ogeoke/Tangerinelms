<?php

namespace Plugin\Gamification\Rules;

use Plugin\Gamification\Events\EventRegistry;
use Plugin\Gamification\Events\NormalizedEvent;

/**
 * How often a rule may reward the same learner - enforced server-side by
 * the reward identity handed to RewardEngine (whose unique receipt makes a
 * repeat a duplicate, also under concurrency):
 *
 *   once             one reward per learner and rule, ever
 *   once_per_course  one per learner, rule and course (the event's course_id)
 *   once_per_source  one per learner, rule and item the event is about
 *                    (course, test, certificate, learning object...)
 *   once_per_day     one per learner, rule and calendar day of the event's
 *                    time in the LMS timezone (midnight to midnight, not a
 *                    rolling 24 hours)
 *   repeatable       one per distinct event occurrence
 *
 * Optional limits (checked under a row lock on the rule, so concurrent
 * events cannot overshoot): max_per_learner (lifetime count of this rule's
 * rewards for the learner; a reversed reward still counts) for every
 * frequency except "once"; cooldown_hours (minimum time between two of this
 * rule's rewards for the learner, measured on event times) for repeatable.
 */
final class RuleFrequency
{
    public const DEFINITIONS = [
        'once' => ['label' => 'Once per learner', 'icon' => 'user', 'color' => 'blue', 'max' => false, 'cooldown' => false],
        'once_per_course' => ['label' => 'Once per learner per course', 'icon' => 'book-open', 'color' => 'purple', 'max' => true, 'cooldown' => false],
        'once_per_source' => ['label' => 'Once per learner per item', 'icon' => 'layers', 'color' => 'amber', 'max' => true, 'cooldown' => false],
        'once_per_day' => ['label' => 'Once per day', 'icon' => 'calendar', 'color' => 'green', 'max' => true, 'cooldown' => false],
        'repeatable' => ['label' => 'Repeatable', 'icon' => 'repeat-2', 'color' => 'cyan', 'max' => true, 'cooldown' => true],
    ];

    public static function has(string $code): bool
    {
        return isset(self::DEFINITIONS[$code]);
    }

    public static function allowsMax(string $code): bool
    {
        return self::DEFINITIONS[$code]['max'] ?? false;
    }

    public static function allowsCooldown(string $code): bool
    {
        return self::DEFINITIONS[$code]['cooldown'] ?? false;
    }

    /** Whether the frequency can apply to an event at all ("per course" needs a course_id field). */
    public static function supports(string $code, string $event): bool
    {
        return $code !== 'once_per_course' || isset(EventRegistry::fields($event)['course_id']);
    }

    /**
     * The reward identity parts for this frequency: [sourceRef, occurrence]
     * of the IdempotencyKey (the key also carries the event name, learner,
     * rule and tenant), or null with a reason when the event cannot be
     * rewarded under it.
     *
     * @return array{0: ?array{0: string, 1: string}, 1: ?string}
     */
    public static function identity(string $code, int $ruleId, NormalizedEvent $e, \DateTimeZone $tz): array
    {
        switch ($code) {
            case 'once':
                return [['rule:' . $ruleId, ''], null];
            case 'once_per_course':
                return $e->courseId() === null ? [null, 'the event has no course'] : [['course:' . $e->courseId(), ''], null];
            case 'once_per_source':
                return [[$e->sourceRef(), ''], null];
            case 'once_per_day':
                return [['day', $e->occurredAt()->setTimezone($tz)->format('Y-m-d')], null];
            case 'repeatable':
                return [[$e->sourceRef(), $e->occurrence() === '' ? 'single' : $e->occurrence()], null];
        }
        return [null, 'unknown frequency'];
    }
}
