<?php

namespace Plugin\Gamification\Events;

/**
 * A plugin domain that reacts to delivered NormalizedEvents besides the rules
 * (Phase 5A: challenge progress, challenge rewards). Called only by
 * OutboxProcessor, for a row it holds, after RuleEngine, with a Db scoped to
 * the row's tenant. Must be idempotent: a row is delivered at least once.
 * Throwing makes the row retry (transient failure).
 */
interface EventSubscriber
{
    /**
     * @return list<int> event outbox rows this queued (e.g. challenge.completed), for the processor to deliver next
     */
    public function onEvent(NormalizedEvent $event): array;
}
