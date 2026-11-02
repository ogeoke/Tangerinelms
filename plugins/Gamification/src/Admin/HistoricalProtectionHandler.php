<?php

namespace Plugin\Gamification\Admin;

use Plugin\Gamification\Infrastructure\GuardException;
use Plugin\Gamification\Infrastructure\RequestGuard;
use Plugin\Gamification\Services\HistoricalProtectionService;

/**
 * The Settings page's "Protect existing rules and achievements" action:
 * RequestGuard (POST + signed in + manage + CSRF), an explicit
 * confirmation, then HistoricalProtectionService::optIn() for the request's
 * own scope (never one named by the request). Audited per item.
 */
final class HistoricalProtectionHandler
{
    private RequestGuard $guard;
    private HistoricalProtectionService $service;

    public function __construct(RequestGuard $guard, HistoricalProtectionService $service)
    {
        $this->guard = $guard;
        $this->service = $service;
    }

    /** @return array{0: int, 1: array} HTTP status and payload */
    public function handle(): array
    {
        try {
            $input = $this->guard->adminWrite();
            if (!$input->bool('confirm')) {
                throw new GuardException('Confirm that only activity completed from now on should earn or count for these rules and achievements.', GuardException::INVALID, ['confirm' => 'Required.']);
            }
            $kind = $input->has('kind') ? $input->enum('kind', HistoricalProtectionService::KINDS) : 'all';
            $done = $this->service->optIn($this->guard->actorId(), $kind);
            return [200, ['ok' => true, 'result' => $done,
                'message' => 'Historical completion protection is on for ' . $done['rules'] . ' rule' . ($done['rules'] === 1 ? '' : 's') . ' and ' . $done['achievements'] . ' achievement' . ($done['achievements'] === 1 ? '' : 's') . '.']];
        } catch (GuardException $e) {
            return [$e->status(), $e->toArray()];
        }
    }
}
