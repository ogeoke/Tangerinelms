<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Rewards\IdempotencyKey;
use Plugin\Gamification\Rewards\RewardRequest;
use Plugin\Gamification\Rewards\RewardResult;

final class RewardRequestTest extends TestCase
{
    public function testAutomaticRequestsCarryTheirKeyAndSign(): void
    {
        $key = IdempotencyKey::forEvent('course.completed', 42, 'rule', 'course:55', 7);
        $award = RewardRequest::automaticAward(42, 500, $key, 'Completed', 55, ['score' => 90]);
        $this->assertSame([500, 'award', 'rule', 'course:55', 7, 'course.completed', false], [$award->signedAmount(), $award->entryType(), $award->sourceType, $award->sourceRef, $award->ruleId, $award->eventName, $award->isManual()]);
        $deduction = RewardRequest::automaticDeduction(42, 20, IdempotencyKey::forEvent('rule.penalty', 42, 'rule', 'course:55', 7));
        $this->assertSame([-20, 'deduction'], [$deduction->signedAmount(), $deduction->entryType()]);
        $this->expectException(\InvalidArgumentException::class);
        RewardRequest::automaticAward(43, 10, $key); // key for learner 42
    }

    public function testManualRequestsNeedActorAndReason(): void
    {
        $r = RewardRequest::manualDeduction(42, 30, 9, '  Correction  ');
        $this->assertSame([-30, 'manual_deduction', 'manual', 9, 'Correction', null], [$r->signedAmount(), $r->entryType(), $r->sourceType, $r->actorId, $r->reason, $r->key]);
        $this->assertNotNull(RewardRequest::manualAward(42, 30, 9, 'x', 'form-12345678')->key);
    }

    public function testKeysAreDeterministicTenantBoundAndIgnoreDisplayText(): void
    {
        $a = IdempotencyKey::forEvent('course.completed', 42, 'rule', 'course:55', 7);
        $b = IdempotencyKey::forEvent('course.completed', 42, 'rule', 'course:55', 7);
        $this->assertSame($a->hash(5), $b->hash(5));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $a->hash(null));
        $this->assertNotSame($a->hash(5), $a->hash(6));
        $this->assertNotSame($a->hash(null), $a->hash(5));
        $variants = [
            IdempotencyKey::forEvent('course.completed', 43, 'rule', 'course:55', 7),
            IdempotencyKey::forEvent('course.completed', 42, 'rule', 'course:56', 7),
            IdempotencyKey::forEvent('course.completed', 42, 'rule', 'course:55', 8),
            IdempotencyKey::forEvent('course.completed', 42, 'rule', 'course:55', null),
            IdempotencyKey::forEvent('course.completed', 42, 'rule', 'course:55', 7, '2026-09-30'),
            IdempotencyKey::forEvent('course.completed', 42, 'challenge', 'course:55', 7),
            IdempotencyKey::forEvent('test.passed', 42, 'rule', 'course:55', 7),
        ];
        $hashes = array_map(fn($k) => $k->hash(5), $variants);
        $this->assertCount(count($hashes), array_unique($hashes));
        $this->assertNotContains($a->hash(5), $hashes);
        // Same text used by an automatic key and a manual submission never collide.
        $this->assertNotSame(IdempotencyKey::manualSubmission(42, 'course55x')->hash(5), $a->hash(5));
    }

    public function testInvalidKeysAndRequestsAreRejected(): void
    {
        $bad = [
            fn() => IdempotencyKey::forEvent('Course Completed', 1, 'rule', 'course:1'),
            fn() => IdempotencyKey::forEvent('course.completed', 1, 'hack', 'course:1'),
            fn() => IdempotencyKey::forEvent('course.completed', 1, 'manual', 'course:1'),
            fn() => IdempotencyKey::forEvent('course.completed', 0, 'rule', 'course:1'),
            fn() => IdempotencyKey::forEvent('course.completed', 1, 'rule', ''),
            fn() => IdempotencyKey::forEvent('course.completed', 1, 'rule', "course:1'; DROP"),
            fn() => IdempotencyKey::forEvent('course.completed', 1, 'rule', 'course:1', -3),
            fn() => IdempotencyKey::manualSubmission(1, 'short'),
            fn() => RewardRequest::manualAward(1, 5, 9, ''),
            fn() => RewardRequest::manualAward(-1, 5, 9, 'x'),
            fn() => RewardRequest::automaticAward(1, 5, IdempotencyKey::forEvent('course.completed', 1, 'rule', 'c:1'), str_repeat('d', 256)),
            fn() => RewardRequest::automaticAward(1, 5, IdempotencyKey::forEvent('course.completed', 1, 'rule', 'c:1'), null, null, ['blob' => str_repeat('x', 5000)]),
        ];
        foreach ($bad as $i => $make) {
            try {
                $make();
                $this->fail('accepted invalid input #' . $i);
            } catch (\InvalidArgumentException $e) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testResultReportsClampingAndLevelChange(): void
    {
        $r = new RewardResult(['userId' => 1, 'requestedAmount' => -250, 'appliedAmount' => -100, 'previousBalance' => 100, 'currentBalance' => 0, 'previousLevel' => 2, 'currentLevel' => 1]);
        $this->assertTrue($r->wasClamped());
        $this->assertTrue($r->levelChanged);
        $this->assertFalse($r->duplicate);
    }
}
