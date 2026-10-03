<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Infrastructure\Db;

/**
 * The plugin domains OutboxProcessor runs for every delivered event, after
 * the rules (one place, shared by the request path and the event worker):
 * challenge progress and completion, then a completed challenge's own
 * reward.
 */
final class EventSubscribers
{
    /** @return list<\Plugin\Gamification\Events\EventSubscriber> for a Db scoped to the event's tenant */
    public static function for(Db $scoped): array
    {
        return [new ChallengeEngine($scoped), new ChallengeRewardService($scoped)];
    }
}
