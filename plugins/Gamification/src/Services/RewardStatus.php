<?php

namespace Plugin\Gamification\Services;

/**
 * The two reward status models (design: Docs/gamification-rewards-design.md §4).
 * Pure rules, no database: the services check every change against these
 * tables and then apply it with a guarded UPDATE, so an illegal or repeated
 * transition changes nothing.
 */
final class RewardStatus
{
    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const READY = 'ready_for_collection';
    public const FULFILLED = 'fulfilled';
    public const REJECTED = 'rejected';
    public const CANCELLED = 'cancelled';
    public const AWAITING_STOCK = 'awaiting_stock';
    public const QUALIFIED = 'qualified';

    /** Redemption statuses whose points are reserved or consumed (counted in xp_spent_total). Fulfilled stays in. */
    public const REDEMPTION_COUNTED = [self::PENDING, self::APPROVED, self::READY, self::FULFILLED];
    /** Redemption statuses a release (reject / cancel) may leave. */
    public const REDEMPTION_RELEASABLE = [self::PENDING, self::APPROVED, self::READY];

    /** from => [to => allowed actors (learner|admin|system)] */
    private const REDEMPTION = [
        self::PENDING => [self::APPROVED => ['admin'], self::CANCELLED => ['learner', 'admin'], self::REJECTED => ['admin']],
        self::APPROVED => [self::READY => ['admin'], self::FULFILLED => ['admin', 'system'], self::REJECTED => ['admin'], self::CANCELLED => ['admin']],
        self::READY => [self::FULFILLED => ['admin'], self::REJECTED => ['admin'], self::CANCELLED => ['admin']],
    ];

    private const GIFT = [
        self::AWAITING_STOCK => [self::QUALIFIED => ['system', 'admin'], self::CANCELLED => ['admin']],
        self::QUALIFIED => [self::READY => ['admin'], self::FULFILLED => ['admin'], self::CANCELLED => ['admin']],
        self::READY => [self::FULFILLED => ['admin'], self::CANCELLED => ['admin']],
    ];

    public static function redemptionAllows(string $from, string $to, string $actor): bool
    {
        return in_array($actor, self::REDEMPTION[$from][$to] ?? [], true);
    }

    public static function giftAllows(string $from, string $to, string $actor): bool
    {
        return in_array($actor, self::GIFT[$from][$to] ?? [], true);
    }

    /** @return list<string> the statuses a redemption may move to next for this actor */
    public static function redemptionNext(string $from, string $actor): array
    {
        return array_keys(array_filter(self::REDEMPTION[$from] ?? [], static fn(array $a): bool => in_array($actor, $a, true)));
    }

    /** @return list<string> */
    public static function giftNext(string $from, string $actor): array
    {
        return array_keys(array_filter(self::GIFT[$from] ?? [], static fn(array $a): bool => in_array($actor, $a, true)));
    }

    public static function redemptionTerminal(string $status): bool
    {
        return !isset(self::REDEMPTION[$status]);
    }

    public static function label(string $status): string
    {
        return [
            self::PENDING => 'Pending', self::APPROVED => 'Approved', self::READY => 'Ready for collection', self::FULFILLED => 'Fulfilled',
            self::REJECTED => 'Rejected', self::CANCELLED => 'Cancelled', self::AWAITING_STOCK => 'Qualified, waiting for stock', self::QUALIFIED => 'Qualified',
        ][$status] ?? $status;
    }
}
