<?php

namespace Plugin\Gamification\Integration;

/**
 * Request-local, in-memory FIFO of PendingEvents. Insertion order is kept;
 * nothing is merged or dropped here (duplicate protection is the
 * occurrence identity in RuleEngine / RewardEngine).
 *
 * NOT durable: what is still queued when the PHP process dies (killed,
 * crashed before shutdown functions run) is lost. A persistent outbox
 * would be needed for guaranteed delivery - see Docs/gamification-plan.md.
 */
final class DeferredEventQueue
{
    /** @var list<PendingEvent> */
    private array $items = [];

    public function push(PendingEvent $event): void
    {
        $this->items[] = $event;
    }

    public function shift(): ?PendingEvent
    {
        return array_shift($this->items);
    }

    public function count(): int
    {
        return count($this->items);
    }

    public function isEmpty(): bool
    {
        return $this->items === [];
    }

    /** @return list<PendingEvent> the dropped events */
    public function clear(): array
    {
        $items = $this->items;
        $this->items = [];
        return $items;
    }
}
