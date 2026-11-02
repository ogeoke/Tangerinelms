<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Infrastructure\Db;

/**
 * The plugin domains OutboxProcessor runs for every delivered event, after
 * the rules (one place, shared by the request path and the event worker):
 * challenge progress and completion, a completed challenge's own reward,
 * the learner's qualifying streak day (Streak Tracking S2), a poll
 * response's participation reward (Phase 5B), a passed quiz's own reward
 * (Phase 5C) and, last so it sees all of those, the learner's achievement
 * progress and unlocks (M7).
 */
final class EventSubscribers
{
    /** @return list<\Plugin\Gamification\Events\EventSubscriber> for a Db scoped to the event's tenant */
    public static function for(Db $scoped): array
    {
        return [new ChallengeEngine($scoped), new StreakTracker($scoped), new ChallengeRewardService($scoped), new PollRewardService($scoped), new QuizRewardService($scoped), new AchievementEvaluator($scoped)];
    }
}
