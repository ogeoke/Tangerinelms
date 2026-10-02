<?php

namespace Plugin\Gamification\Integration;

use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Integration\Forma\FormaEventAdapter;

/**
 * One captured LMS event waiting to be processed: the adapter that maps it,
 * the Forma event name, the adapter's scalar capture, the TenantScope of
 * the request that raised it (resolved at dispatch time, never later from
 * whatever session is left at the end of the request) and the instant it
 * was raised (the occurrence time of its NormalizedEvents).
 */
final class PendingEvent
{
    public FormaEventAdapter $adapter;
    public string $formaEvent;
    /** @var array<string, int|string|null> */
    public array $capture;
    public TenantScope $scope;
    public \DateTimeImmutable $observedAt;

    public function __construct(FormaEventAdapter $adapter, string $formaEvent, array $capture, TenantScope $scope, \DateTimeImmutable $observedAt)
    {
        $this->adapter = $adapter;
        $this->formaEvent = $formaEvent;
        $this->capture = $capture;
        $this->scope = $scope;
        $this->observedAt = $observedAt;
    }

    public function describe(): string
    {
        return $this->formaEvent . ' ' . json_encode($this->capture);
    }
}
