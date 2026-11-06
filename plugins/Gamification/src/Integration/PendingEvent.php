<?php

namespace Plugin\Gamification\Integration;

use Plugin\Gamification\Events\Actor;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Integration\Tangerine365\Tangerine365EventAdapter;

/**
 * One captured LMS event waiting to be processed: the adapter that maps it,
 * the Tangerine365 event name, the adapter's scalar capture, the TenantScope of
 * the request that raised it (resolved at dispatch time, never later from
 * whatever session is left at the end of the request) and the instant it
 * was raised (the occurrence time of its NormalizedEvents), and who raised
 * it (Actor, captured at the same moment from server state - unknown when
 * the caller supplies none).
 */
final class PendingEvent
{
    public Tangerine365EventAdapter $adapter;
    public string $tangerine365Event;
    /** @var array<string, int|string|null> */
    public array $capture;
    public TenantScope $scope;
    public \DateTimeImmutable $observedAt;
    public Actor $actor;

    public function __construct(Tangerine365EventAdapter $adapter, string $tangerine365Event, array $capture, TenantScope $scope, \DateTimeImmutable $observedAt, ?Actor $actor = null)
    {
        $this->adapter = $adapter;
        $this->tangerine365Event = $tangerine365Event;
        $this->capture = $capture;
        $this->scope = $scope;
        $this->observedAt = $observedAt;
        $this->actor = $actor ?? Actor::unknown();
    }

    public function describe(): string
    {
        return $this->tangerine365Event . ' ' . json_encode($this->capture);
    }
}
