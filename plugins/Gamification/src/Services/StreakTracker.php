<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Events\EventSubscriber;
use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Streaks\StreakCalculator;
use Plugin\Gamification\Streaks\StreakCategory;

/**
 * Streak Tracking S2: records the learner's qualifying learning days from
 * the trusted events the event outbox delivers (EventSubscribers) - never
 * from the browser.
 *
 * An event is recorded when ALL hold:
 *   - it is an approved streak event (StreakCategory: lo.completed,
 *     course.completed, test.completed, quiz.completed, user.login) - never
 *     a Poll, a pass (it always comes with its completion), an enrolment,
 *     certificate, competency, challenge or manual adjustment;
 *   - the learner caused it (Actor::isLearner): an administrator's,
 *     another user's, the system's (imports, scheduled tasks, CLI) or an
 *     unknown actor's event is not learning activity - fail closed;
 *   - the learner belongs to the event's tenant (RuleEngine already refused
 *     the event otherwise; StreakService checks again before writing).
 *
 * Every approved category is recorded, whatever the qualifying-activity
 * mode and whether the Streaks module is on or off (approved decision 1.3):
 * the mode only selects which recorded categories the summary counts, and
 * the module toggle only controls visibility and rewards.
 *
 * The day is the event's own instant (when the LMS raised it) in the
 * installation's LMS timezone - a late, retried or out-of-order delivery
 * lands on the day it happened. Idempotent: redelivery changes nothing.
 * Queues nothing and awards nothing.
 */
final class StreakTracker implements EventSubscriber
{
    private Db $db;
    private StreakService $streaks;
    private \DateTimeZone $timezone;

    public function __construct(Db $db, ?\DateTimeZone $timezone = null)
    {
        $this->db = $db;
        $this->streaks = new StreakService($db);
        $this->timezone = $timezone ?? new \DateTimeZone(date_default_timezone_get());
    }

    public function onEvent(NormalizedEvent $event): array
    {
        if (!StreakCategory::qualifies($event->name()) || !$event->actor()->isLearner($event->userId())) {
            return [];
        }
        $this->streaks->recordDay(
            $event->userId(),
            StreakCalculator::dayOf($event->occurredAt(), $this->timezone),
            $event->name(),
            $this->mask()
        );
        return [];
    }

    /** The categories the summary counts: the tenant's qualifying-activity mode (course progress when unreadable). */
    private function mask(): int
    {
        try {
            return StreakCategory::maskFor((string)(new SettingsService($this->db))->get('streak_qualifying_activity'));
        } catch (\InvalidArgumentException $e) {
            return StreakCategory::maskFor('course_progress');
        }
    }
}
