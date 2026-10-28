<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Services\RewardOperationService;
use Plugin\Gamification\Services\RewardStatus;

/** The two reward status models (design §4): every pair not listed is refused. */
final class RewardStatusTest extends TestCase
{
    private const ALL = ['pending', 'approved', 'ready_for_collection', 'fulfilled', 'rejected', 'cancelled', 'awaiting_stock', 'qualified'];

    public function testRedemptionTransitionTable(): void
    {
        $allowed = [
            'pending>approved:admin', 'pending>cancelled:learner', 'pending>cancelled:admin', 'pending>rejected:admin',
            'approved>ready_for_collection:admin', 'approved>fulfilled:admin', 'approved>fulfilled:system', 'approved>rejected:admin', 'approved>cancelled:admin',
            'ready_for_collection>fulfilled:admin', 'ready_for_collection>rejected:admin', 'ready_for_collection>cancelled:admin',
        ];
        $seen = [];
        foreach (self::ALL as $from) {
            foreach (self::ALL as $to) {
                foreach (['learner', 'admin', 'system'] as $actor) {
                    if (RewardStatus::redemptionAllows($from, $to, $actor)) {
                        $seen[] = "$from>$to:$actor";
                    }
                }
            }
        }
        $this->assertEqualsCanonicalizing($allowed, $seen);
    }

    public function testGiftTransitionTable(): void
    {
        $allowed = [
            'awaiting_stock>qualified:system', 'awaiting_stock>qualified:admin', 'awaiting_stock>cancelled:admin',
            'qualified>ready_for_collection:admin', 'qualified>fulfilled:admin', 'qualified>cancelled:admin',
            'ready_for_collection>fulfilled:admin', 'ready_for_collection>cancelled:admin',
        ];
        $seen = [];
        foreach (self::ALL as $from) {
            foreach (self::ALL as $to) {
                foreach (['learner', 'admin', 'system'] as $actor) {
                    if (RewardStatus::giftAllows($from, $to, $actor)) {
                        $seen[] = "$from>$to:$actor";
                    }
                }
            }
        }
        $this->assertEqualsCanonicalizing($allowed, $seen);
    }

    public function testTerminalStatesAndHeldPoints(): void
    {
        foreach (['fulfilled', 'rejected', 'cancelled'] as $s) {
            $this->assertTrue(RewardStatus::redemptionTerminal($s));
            $this->assertSame([], RewardStatus::redemptionNext($s, 'admin'));
        }
        $this->assertSame(['pending', 'approved', 'ready_for_collection', 'fulfilled'], RewardStatus::REDEMPTION_COUNTED, 'fulfilled stays counted in xp_spent_total');
        $this->assertNotContains('fulfilled', RewardStatus::REDEMPTION_RELEASABLE, 'a fulfilled redemption can never be refunded');
        $this->assertSame(['cancelled'], array_values(array_intersect(RewardStatus::redemptionNext('pending', 'learner'), ['cancelled', 'approved'])), 'a learner may only cancel, and only while pending');
        $this->assertSame([], RewardStatus::redemptionNext('approved', 'learner'));
    }

    public function testEnrolmentRetrySchedule(): void
    {
        $this->assertSame([1, 2, 5, 10, 20, 30, 45], array_map([RewardOperationService::class, 'waitMinutes'], [1, 2, 3, 4, 5, 6, 7]));
        $this->assertLessThanOrEqual(RewardOperationService::WAIT_CAP_MINUTES, RewardOperationService::waitMinutes(99));
        $this->assertSame(8, RewardOperationService::MAX_ATTEMPTS);
        $this->assertSame(60, RewardOperationService::WAIT_CAP_MINUTES);
    }
}
