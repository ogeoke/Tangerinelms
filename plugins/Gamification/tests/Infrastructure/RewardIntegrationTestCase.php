<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Catalog\CatalogException;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;
use Plugin\Gamification\Repositories\RedemptionRepository;
use Plugin\Gamification\Repositories\RewardRepository;
use Plugin\Gamification\Events\EventRegistry;
use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Services\ChallengeCatalogService;
use Plugin\Gamification\Services\ChallengeRewardService;
use Plugin\Gamification\Services\BadgeArtworkStorage;
use Plugin\Gamification\Services\BadgeCatalogService;
use Plugin\Gamification\Services\GiftAwardService;
use Plugin\Gamification\Services\LearnerCatalogService;
use Plugin\Gamification\Services\LearnerRewardsService;
use Plugin\Gamification\Services\RewardImageResponder;
use Plugin\Gamification\Services\RuleCatalogService;
use Plugin\Gamification\Services\TerminologyService;
use Plugin\Gamification\Services\RedemptionService;
use Plugin\Gamification\Services\RewardCatalogService;
use Plugin\Gamification\Services\RewardImageStorage;
use Plugin\Gamification\Services\RewardOperationService;
use Plugin\Gamification\Services\RewardStatus;

/**
 * Reward catalogue, points redemption (separate spend records), the course
 * enrolment outbox and challenge gift awards on a real server through
 * Tangerine365's driver (docs/gamification-rewards-design.md).
 */
abstract class RewardIntegrationTestCase extends CatalogIntegrationTestCase
{
    private static int $seq = 0;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        if (!self::$connection) {
            return;
        }
        foreach (['firstname', 'lastname', 'userid', 'email'] as $column) {
            self::$raw->exec('ALTER TABLE core_user ADD ' . $column . ' VARCHAR(255) NULL');
        }
        self::$raw->exec('CREATE TABLE learning_course (idCourse INT NOT NULL PRIMARY KEY, name VARCHAR(255) NULL)');
        self::$raw->exec("INSERT INTO learning_course (idCourse, name) VALUES (42, 'Data Protection'), (55, 'Cybersecurity Essentials')");
    }

    private function catalog(?int $t): RewardCatalogService
    {
        return new RewardCatalogService(self::db($t), $this->images($t));
    }

    private ?string $imageRoot = null;

    private function images(?int $t): RewardImageStorage
    {
        $this->imageRoot ??= sys_get_temp_dir() . '/gmf-reward-' . bin2hex(random_bytes(4));
        return new RewardImageStorage($this->imageRoot, $t, static fn(string $p): bool => true);
    }

    protected function tearDown(): void
    {
        if ($this->imageRoot !== null) {
            exec('rm -rf ' . escapeshellarg($this->imageRoot));
            $this->imageRoot = null;
        }
        parent::tearDown();
    }

    private function png(int $shade = 120): array
    {
        $dir = sys_get_temp_dir() . '/gmf-upload-' . bin2hex(random_bytes(4));
        mkdir($dir, 0777, true);
        $im = imagecreatetruecolor(64, 64);
        imagefilledrectangle($im, 0, 0, 63, 63, imagecolorallocate($im, $shade, 80, 40));
        $file = $dir . '/up.png';
        imagepng($im, $file);
        return ['name' => 'gift.png', 'type' => 'image/png', 'tmp_name' => $file, 'error' => UPLOAD_ERR_OK, 'size' => filesize($file)];
    }

    private function redeem(?int $t, ?callable $enrol = null, ?callable $clock = null, ?callable $isEnrolled = null): RedemptionService
    {
        return new RedemptionService(self::db($t), $isEnrolled, $clock, $enrol);
    }

    private function input(array $o = []): array
    {
        return $o + ['name' => 'Branded mug', 'description' => 'A mug', 'reward_type' => 'physical', 'points_cost' => 400, 'stock_remaining' => '', 'max_per_learner' => '', 'active' => '1'];
    }

    private function reward(?int $t, array $o = []): int
    {
        return $this->catalog($t)->create($this->input($o), null, self::ADMIN);
    }

    private function row(?int $t, int $id): array
    {
        return (new RedemptionRepository(self::db($t)))->find($id);
    }

    private function stock(?int $t, int $rewardId)
    {
        return (new RewardRepository(self::db($t)))->find($rewardId)['stock_remaining'];
    }

    private function state(?int $t, int $user): array
    {
        return self::db($t)->selectOne('SELECT xp_total, xp_earned_total, xp_spent_total, level_id FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $user]);
    }

    private function uuid(): string
    {
        return RedemptionService::newRequestUuid();
    }

    private function events(?int $t, string $type, int $id): array
    {
        return array_map(static fn(array $e): string => (string)$e['from_status'] . '>' . (string)$e['to_status'], (new RewardRepository(self::db($t)))->events($type, $id));
    }

    private function funded(int $amount = 1000): array
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $this->award($t, $u, $amount);
        return [$t, $u];
    }

    // ------------------------------------------------------------ catalogue

    public function testCatalogValidatesAndArchivesNeverDeletes(): void
    {
        $t = self::freshTenant();
        $c = $this->catalog($t);
        $e = $this->refused(fn() => $c->create(['name' => '', 'reward_type' => 'nope', 'points_cost' => '0'], null, self::ADMIN));
        $this->assertEqualsCanonicalizing(['name', 'reward_type', 'points_cost'], array_keys($e->fields()));
        $this->refused(fn() => $c->create($this->input(['reward_type' => 'course', 'course_id' => '999999']), null, self::ADMIN));
        $id = $c->create($this->input(['points_cost' => '', 'challenge_only' => '1']), null, self::ADMIN);
        $this->assertNull($c->find($id)['points_cost'], 'a challenge-only reward has no points cost');
        $c->setActive($id, false, self::ADMIN);
        $this->assertSame(0, (int)$c->find($id)['is_active']);
        $c->archive($id, self::ADMIN);
        $this->assertSame([], array_filter($c->catalog(), static fn($r) => (int)$r['id'] === $id), 'archived rewards leave the catalogue');
        $this->assertNotNull($c->find($id), 'but the row stays for history');
        $this->assertSame(['created', 'inactive', 'archived'], array_map(static fn($e) => $e['to_status'], (new RewardRepository(self::db($t)))->events('reward', $id)));
    }

    public function testAnotherTenantsRewardIsNotFound(): void
    {
        [$a] = $this->funded();
        $b = self::freshTenant();
        $id = $this->reward($a);
        $this->assertNull($this->catalog($b)->find($id));
        $this->refused(fn() => $this->catalog($b)->setActive($id, false, self::ADMIN), CatalogException::NOT_FOUND);
    }

    // ----------------------------------------------------------- redemption

    public function testSubmitHoldsPointsWithoutTouchingTheXpBalanceLevelOrLedger(): void
    {
        [$t, $u] = $this->funded(1000);
        $reward = $this->reward($t, ['stock_remaining' => '2']);
        $before = $this->xpFingerprint($t);
        $stateBefore = $this->state($t, $u);
        $r = $this->redeem($t)->submit($u, $reward, $this->uuid());
        $this->assertTrue($r['created']);
        $this->assertSame('pending', $r['redemption']['status']);
        $s = $this->state($t, $u);
        $this->assertSame(400, (int)$s['xp_spent_total']);
        $this->assertSame([(int)$stateBefore['xp_total'], (int)$stateBefore['xp_earned_total'], $stateBefore['level_id']], [(int)$s['xp_total'], (int)$s['xp_earned_total'], $s['level_id']], 'xp_total, earned and level are untouched');
        $this->assertSame($before, $this->xpFingerprint($t), 'xp_ledger is untouched');
        $this->assertSame(600, $this->redeem($t)->balance($u)['spendable']);
        $this->assertSame(1, (int)$this->stock($t, $reward));
        $this->assertTrue($this->redeem($t)->reconcile($u)['ok']);
        $this->assertSame(['>pending'], $this->events($t, 'redemption', (int)$r['redemption']['id']));
    }

    public function testRefusals(): void
    {
        [$t, $u] = $this->funded(500);
        $svc = $this->redeem($t, null, static fn() => new \DateTimeImmutable('2026-06-15 12:00:00'));
        $cases = [
            'inactive' => [['active' => ''], 'not available'],
            'not started' => [['available_from' => '2026-07-01'], 'not available yet'],
            'ended' => [['available_until' => '2026-06-01'], 'no longer available'],
            'out of stock' => [['stock_remaining' => '0'], 'out of stock'],
            'too expensive' => [['points_cost' => '501'], 'You need 501 points; you currently have 500'],
        ];
        foreach ($cases as $label => [$o, $text]) {
            $id = $this->reward($t, $o);
            $e = $this->refused(fn() => $svc->submit($u, $id, $this->uuid()), CatalogException::CONFLICT);
            $this->assertStringContainsString($text, $e->getMessage(), $label);
        }
        $this->assertSame(0, (int)$this->state($t, $u)['xp_spent_total']);
        $this->assertSame(0, $this->rows('reward_redemptions', 'tenant_id = ' . $t));
        $challengeOnly = $this->reward($t, ['points_cost' => '', 'challenge_only' => '1']);
        $this->refused(fn() => $svc->submit($u, $challengeOnly, $this->uuid()), CatalogException::CONFLICT);
        $this->refused(fn() => $svc->submit($u, 999999, $this->uuid()), CatalogException::NOT_FOUND);
        $this->refused(fn() => $svc->submit($u, $challengeOnly, 'not-a-uuid'));
    }

    public function testPerLearnerLimitAndLevelEligibility(): void
    {
        [$t, $u] = $this->funded(5000);
        $limited = $this->reward($t, ['points_cost' => '100', 'max_per_learner' => '1']);
        $svc = $this->redeem($t);
        $first = $svc->submit($u, $limited, $this->uuid());
        $this->assertStringContainsString('limit', $this->refused(fn() => $svc->submit($u, $limited, $this->uuid()), CatalogException::CONFLICT)->getMessage());
        $svc->cancelOwn($u, (int)$first['redemption']['id']);
        $this->assertTrue($svc->submit($u, $limited, $this->uuid())['created'], 'a released request no longer counts against the limit');
        $db = self::db($t);
        $levelId = $db->insert('levels', ['level_number' => SqlValue::int(3), 'name' => SqlValue::string('Achiever'), 'min_xp' => SqlValue::int(1500)]);
        $gated = $this->reward($t, ['points_cost' => '50', 'min_level' => '3']);
        $this->assertStringContainsString('level', $this->refused(fn() => $svc->submit($u, $gated, $this->uuid()), CatalogException::CONFLICT)->getMessage());
        $db->execute('UPDATE {user_state} SET level_id = :l WHERE {tenant} AND user_id = :u', ['l' => $levelId, 'u' => $u]);
        $this->assertTrue($svc->submit($u, $gated, $this->uuid())['created']);
    }

    public function testTheSameRequestUuidChargesOnceAndAnotherLearnersUuidIsRefused(): void
    {
        [$t, $u] = $this->funded(1000);
        $reward = $this->reward($t);
        $svc = $this->redeem($t);
        $uuid = $this->uuid();
        $a = $svc->submit($u, $reward, $uuid);
        $b = $svc->submit($u, $reward, $uuid);
        $this->assertTrue($a['created']);
        $this->assertFalse($b['created']);
        $this->assertSame($a['redemption']['id'], $b['redemption']['id']);
        $this->assertSame(400, (int)$this->state($t, $u)['xp_spent_total'], 'charged once');
        $other = self::learner($t, 2);
        $this->award($t, $other, 1000);
        $this->refused(fn() => $svc->submit($other, $reward, $uuid), CatalogException::CONFLICT);
    }

    public function testAnotherTenantCannotSeeOrManageARedemption(): void
    {
        [$t, $u] = $this->funded(1000);
        $reward = $this->reward($t);
        $id = (int)$this->redeem($t)->submit($u, $reward, $this->uuid())['redemption']['id'];
        $b = self::freshTenant();
        $this->refused(fn() => $this->redeem($b)->approve($id, self::ADMIN), CatalogException::NOT_FOUND);
        $this->refused(fn() => $this->redeem($b)->reject($id, self::ADMIN, 'x'), CatalogException::NOT_FOUND);
        $this->refused(fn() => $this->redeem($b)->cancelOwn($u, $id), CatalogException::NOT_FOUND);
        $this->assertSame('pending', $this->row($t, $id)['status']);
    }

    public function testRepeatedCancelAndRejectChangeNothing(): void
    {
        [$t, $u] = $this->funded(1000);
        $reward = $this->reward($t, ['stock_remaining' => '3']);
        $svc = $this->redeem($t);
        $id = (int)$svc->submit($u, $reward, $this->uuid())['redemption']['id'];
        $svc->cancelOwn($u, $id);
        $this->assertSame([0, 3], [(int)$this->state($t, $u)['xp_spent_total'], (int)$this->stock($t, $reward)]);
        $this->refused(fn() => $svc->cancelOwn($u, $id), CatalogException::CONFLICT);
        $this->refused(fn() => $svc->reject($id, self::ADMIN, 'again'), CatalogException::CONFLICT);
        $this->assertSame([0, 3], [(int)$this->state($t, $u)['xp_spent_total'], (int)$this->stock($t, $reward)], 'no second release');
        $this->assertNotNull($this->row($t, $id)['refunded_at']);
        $this->assertTrue($svc->reconcile($u)['ok']);
    }

    public function testLearnerCanCancelOnlyWhilePendingAndOnlyOwnRequests(): void
    {
        [$t, $u] = $this->funded(1000);
        $reward = $this->reward($t);
        $svc = $this->redeem($t);
        $id = (int)$svc->submit($u, $reward, $this->uuid())['redemption']['id'];
        $this->refused(fn() => $svc->cancelOwn(self::learner($t, 2), $id), CatalogException::NOT_FOUND);
        $svc->approve($id, self::ADMIN);
        $this->refused(fn() => $svc->cancelOwn($u, $id), CatalogException::CONFLICT);
        $this->assertSame(400, (int)$this->state($t, $u)['xp_spent_total']);
    }

    public function testPhysicalWorkflowAndFulfilledPointsStayCounted(): void
    {
        [$t, $u] = $this->funded(1000);
        $reward = $this->reward($t);
        $svc = $this->redeem($t);
        $id = (int)$svc->submit($u, $reward, $this->uuid())['redemption']['id'];
        $this->refused(fn() => $svc->fulfil($id, self::ADMIN), CatalogException::CONFLICT); // pending cannot be fulfilled
        $svc->approve($id, self::ADMIN);
        $svc->markReady($id, self::ADMIN);
        $row = $svc->fulfil($id, self::ADMIN);
        $this->assertSame('fulfilled', $row['status']);
        $this->assertSame(400, (int)$this->state($t, $u)['xp_spent_total'], 'fulfilling does not release or reduce the spent total');
        $this->assertSame(['>pending', 'pending>approved', 'approved>ready_for_collection', 'ready_for_collection>fulfilled'], $this->events($t, 'redemption', $id));
        $this->refused(fn() => $svc->reject($id, self::ADMIN, 'too late'), CatalogException::CONFLICT);
        $this->refused(fn() => $svc->cancel($id, self::ADMIN, 'too late'), CatalogException::CONFLICT);
        $this->assertSame(400, (int)$this->state($t, $u)['xp_spent_total'], 'a fulfilled redemption can never be refunded');
        $this->assertTrue($svc->reconcile($u)['ok']);
        $this->assertSame(['spent' => 400, 'held' => 400], array_intersect_key($svc->reconcile($u), ['spent' => 1, 'held' => 1]));
    }

    public function testRejectAfterApprovalReleasesPointsAndStock(): void
    {
        [$t, $u] = $this->funded(1000);
        $reward = $this->reward($t, ['stock_remaining' => '1']);
        $svc = $this->redeem($t);
        $id = (int)$svc->submit($u, $reward, $this->uuid())['redemption']['id'];
        $svc->approve($id, self::ADMIN);
        $this->refused(fn() => $svc->reject($id, self::ADMIN, ''), CatalogException::INVALID);
        $row = $svc->reject($id, self::ADMIN, 'Out of the colour you chose');
        $this->assertSame('rejected', $row['status']);
        $this->assertSame([0, 1], [(int)$this->state($t, $u)['xp_spent_total'], (int)$this->stock($t, $reward)]);
        $this->assertSame(1000, $this->redeem($t)->balance($u)['spendable']);
        $this->assertTrue($svc->reconcile($u)['ok']);
    }

    public function testManualXpDeductionBelowTheSpentTotalBlocksNewRedemptions(): void
    {
        [$t, $u] = $this->funded(1000);
        $svc = $this->redeem($t);
        $id = (int)$svc->submit($u, $this->reward($t), $this->uuid())['redemption']['id'];
        $this->assertGreaterThan(0, $id);
        (new \Plugin\Gamification\Services\RewardEngine(self::db($t)))->deduct(\Plugin\Gamification\Rewards\RewardRequest::manualDeduction($u, 800, self::ADMIN, 'correction'));
        $this->assertSame(0, $svc->balance($u)['spendable']);
        $this->refused(fn() => $svc->submit($u, $this->reward($t, ['points_cost' => '1']), $this->uuid()), CatalogException::CONFLICT);
        $this->assertSame(400, (int)$this->state($t, $u)['xp_spent_total'], 'existing holds stand');
    }

    public function testConcurrentRequestsCannotOverspendOrOversell(): void
    {
        [$t, $u] = $this->funded(500);
        $other = self::learner($t, 2);
        $this->award($t, $other, 500);
        $third = self::learner($t, 3);
        $this->award($t, $third, 500);
        // Balance for one purchase only: three requests with different UUIDs.
        $reward = $this->reward($t);
        $res = $this->runRedemptions($t, [[$u, $reward], [$u, $reward], [$u, $reward]]);
        $this->assertSame(1, count(array_filter($res, static fn($r) => $r['ok'] && $r['created'])), json_encode($res));
        $this->assertLessThanOrEqual(500, (int)$this->state($t, $u)['xp_spent_total']);
        $this->assertTrue($this->redeem($t)->reconcile($u)['ok']);
        // One unit of stock, three different learners.
        $scarce = $this->reward($t, ['name' => 'Scarce', 'points_cost' => '10', 'stock_remaining' => '1']);
        $res = $this->runRedemptions($t, [[$u, $scarce], [$other, $scarce], [$third, $scarce]]);
        $this->assertSame(1, count(array_filter($res, static fn($r) => $r['ok'] && $r['created'])), json_encode($res));
        $this->assertSame(0, (int)$this->stock($t, $scarce));
        // The same UUID raced: one charge.
        $uuid = $this->uuid();
        $dupe = $this->reward($t, ['name' => 'Dupe', 'points_cost' => '10']);
        $before = (int)$this->state($t, $other)['xp_spent_total'];
        $res = $this->runRedemptions($t, [[$other, $dupe, $uuid], [$other, $dupe, $uuid]]);
        $this->assertSame(1, count(array_unique(array_column(array_filter($res, static fn($r) => $r['ok']), 'id'))), json_encode($res));
        $this->assertSame($before + 10, (int)$this->state($t, $other)['xp_spent_total'], 'charged once');
    }

    // -------------------------------------------------------------- courses

    public function testCourseRewardNeedsApprovalThenEnrolsExactlyOnceAfterCommit(): void
    {
        [$t, $u] = $this->funded(1000);
        $calls = [];
        $enrol = static function (int $user, int $course) use (&$calls): bool {
            $calls[] = [$user, $course];
            return true;
        };
        $reward = $this->reward($t, ['reward_type' => 'course', 'course_id' => '42']);
        $svc = $this->redeem($t, $enrol);
        $id = (int)$svc->submit($u, $reward, $this->uuid())['redemption']['id'];
        $this->assertSame([], $calls, 'nothing is enrolled before an admin approves');
        $svc->approve($id, self::ADMIN);
        $this->assertSame([[$u, 42]], $calls, 'enrolled after the approval committed');
        $row = $this->row($t, $id);
        $this->assertSame('fulfilled', $row['status']);
        $this->assertNotNull($row['enrolled_at']);
        $this->assertSame('skipped', (new RewardOperationService(self::db($t), $enrol))->attempt($id), 'a repeated attempt does nothing');
        $this->refused(fn() => $svc->approve($id, self::ADMIN), CatalogException::CONFLICT);
        $this->assertSame([[$u, 42]], $calls, 'enrolled exactly once');
        $this->assertSame(400, (int)$this->state($t, $u)['xp_spent_total'], 'points stay consumed');
        $this->assertSame(1, $this->rows('reward_operations', 'tenant_id = :t AND status = :s', ['t' => $t, 's' => 'done']));
    }

    public function testAutoApproveEnrolsStraightAway(): void
    {
        [$t, $u] = $this->funded(1000);
        $calls = 0;
        $reward = $this->reward($t, ['reward_type' => 'course', 'course_id' => '42', 'auto_approve' => '1']);
        $row = $this->redeem($t, static function () use (&$calls): bool {
            $calls++;
            return true;
        })->submit($u, $reward, $this->uuid())['redemption'];
        $this->assertSame(1, $calls);
        $this->assertSame('fulfilled', $this->row($t, (int)$row['id'])['status']);
    }

    public function testEnrolmentScheduleAndFailedState(): void
    {
        $this->assertSame([1, 2, 5, 10, 20, 30, 45, 45], array_map([RewardOperationService::class, 'waitMinutes'], [1, 2, 3, 4, 5, 6, 7, 8]));
        $this->assertSame(60, RewardOperationService::WAIT_CAP_MINUTES);
        $this->assertSame(8, RewardOperationService::MAX_ATTEMPTS);

        [$t, $u] = $this->funded(1000);
        $now = new \DateTimeImmutable('2026-06-15 12:00:00');
        $clock = static function () use (&$now): \DateTimeImmutable {
            return $now;
        };
        $fail = true;
        $calls = 0;
        $enrol = static function () use (&$fail, &$calls): bool {
            $calls++;
            if ($fail) {
                throw new \RuntimeException('LMS unavailable');
            }
            return true;
        };
        $reward = $this->reward($t, ['reward_type' => 'course', 'course_id' => '42']);
        $svc = $this->redeem($t, $enrol, $clock);
        $id = (int)$svc->submit($u, $reward, $this->uuid())['redemption']['id'];
        $svc->approve($id, self::ADMIN);
        $repo = new RedemptionRepository(self::db($t));
        $ops = new RewardOperationService(self::db($t), $enrol, $clock);
        $first = $repo->operationFor($id);
        $this->assertSame(['pending', 1, '2026-06-15 12:01:00'], [$first['status'], (int)$first['attempts'], substr((string)$first['available_at'], 0, 19)], 'attempt 1 ran inline; the next is 1 minute later');
        for ($n = 2; $n <= 8; $n++) {
            $now = $now->modify('+2 hours');
            $this->assertSame($n === 8 ? 'failed' : 'retry', $ops->attempt($id), 'attempt ' . $n);
        }
        $op = $repo->operationFor($id);
        $this->assertSame(['failed', 8], [$op['status'], (int)$op['attempts']]);
        $this->assertStringContainsString('LMS unavailable', (string)$op['last_error']);
        $this->assertSame(8, $calls);
        $this->assertSame('approved', $this->row($t, $id)['status'], 'points stay held and the redemption stays approved');
        $this->assertSame('skipped', $ops->attempt($id), 'a failed operation is no longer processed automatically');
        $this->assertCount(1, $repo->failedOperations(), 'visible to admins');
        $errors = array_filter((new RewardRepository(self::db($t)))->events('operation', (int)$op['id']), static fn($e) => str_contains((string)$e['note'], 'LMS unavailable'));
        $this->assertCount(8, $errors, 'every failed attempt is in the audit history with its error');
        // Reject is refused while the operation is anything but failed; a failed one is checked against the LMS first.
        $this->assertSame(0, $this->rows('reward_redemptions', 'id = ' . $id . ' AND refunded_at IS NOT NULL'));
        // Manual retry: one guarded restart, then success; a second click does nothing.
        $fail = false;
        $this->assertTrue($ops->retry($id, self::ADMIN));
        $this->assertFalse($ops->retry($id, self::ADMIN), 'a double click retries once');
        $this->assertSame(9, $calls, 'exactly one more LMS call');
        $this->assertSame('fulfilled', $this->row($t, $id)['status']);
        $this->assertSame(1, (int)$repo->operationFor($id)['manual_retries']);
        $this->assertSame(400, (int)$this->state($t, $u)['xp_spent_total'], 'no second deduction and no refund');
        $this->assertTrue($svc->reconcile($u)['ok']);
    }

    public function testRejectIsRefusedWhileEnrolmentIsPendingAndCompletesIfAlreadyEnrolledAfterFailure(): void
    {
        [$t, $u] = $this->funded(1000);
        $now = new \DateTimeImmutable('2026-06-15 12:00:00');
        $clock = static function () use (&$now): \DateTimeImmutable {
            return $now;
        };
        $enrolled = false;
        $enrol = static function (): bool {
            throw new \RuntimeException('boom');
        };
        $reward = $this->reward($t, ['reward_type' => 'course', 'course_id' => '42']);
        $svc = $this->redeem($t, $enrol, $clock, static function () use (&$enrolled): bool {
            return $enrolled;
        });
        $id = (int)$svc->submit($u, $reward, $this->uuid())['redemption']['id'];
        $svc->approve($id, self::ADMIN); // attempt 1 fails: operation pending
        $this->refused(fn() => $svc->reject($id, self::ADMIN, 'no'), CatalogException::CONFLICT);
        $this->assertSame(400, (int)$this->state($t, $u)['xp_spent_total']);
        $ops = new RewardOperationService(self::db($t), $enrol, $clock);
        for ($i = 0; $i < 7; $i++) {
            $now = $now->modify('+2 hours');
            $ops->attempt($id);
        }
        $this->assertSame('failed', (new RedemptionRepository(self::db($t)))->operationFor($id)['status']);
        $enrolled = true; // the LMS did enrol the learner after all
        $row = $svc->reject($id, self::ADMIN, 'no');
        $this->assertSame('fulfilled', $row['status'], 'completed instead of refunding');
        $this->assertSame(400, (int)$this->state($t, $u)['xp_spent_total']);
    }

    public function testRejectAfterAFailedEnrolmentThatNeverHappenedRefunds(): void
    {
        [$t, $u] = $this->funded(1000);
        $now = new \DateTimeImmutable('2026-06-15 12:00:00');
        $clock = static function () use (&$now): \DateTimeImmutable {
            return $now;
        };
        $enrol = static function (): bool {
            throw new \RuntimeException('boom');
        };
        $reward = $this->reward($t, ['reward_type' => 'course', 'course_id' => '42', 'stock_remaining' => '1']);
        $svc = $this->redeem($t, $enrol, $clock, static fn(): bool => false);
        $id = (int)$svc->submit($u, $reward, $this->uuid())['redemption']['id'];
        $svc->approve($id, self::ADMIN);
        $ops = new RewardOperationService(self::db($t), $enrol, $clock);
        for ($i = 0; $i < 7; $i++) {
            $now = $now->modify('+2 hours');
            $ops->attempt($id);
        }
        $this->assertSame('rejected', $svc->reject($id, self::ADMIN, 'Could not enrol')['status']);
        $this->assertSame([0, 1], [(int)$this->state($t, $u)['xp_spent_total'], (int)$this->stock($t, $reward)]);
    }

    // ---------------------------------------------------------------- gifts

    private function challengeWithGift(int $t, int $rewardId, string $title = 'Sprint'): int
    {
        return self::db($t)->insert('challenges', [
            'title' => SqlValue::string($title), 'challenge_type' => SqlValue::string('first_to_complete'), 'target' => SqlValue::int(1),
            'status' => SqlValue::string('active'), 'reward_id' => SqlValue::int($rewardId),
        ]);
    }

    public function testGiftAwardIsIdempotentTakesStockAndMovesNoPoints(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $this->award($t, $u, 100);
        $reward = $this->reward($t, ['points_cost' => '', 'challenge_only' => '1', 'stock_remaining' => '2']);
        $challenge = $this->challengeWithGift($t, $reward);
        $gifts = new GiftAwardService(self::db($t));
        $before = $this->xpFingerprint($t);
        $a = $gifts->award($challenge, $u, 1);
        $b = $gifts->award($challenge, $u, 1);
        $this->assertSame('qualified', $a['status']);
        $this->assertSame($a['id'], $b['id'], 'a redelivered completion makes no second award');
        $this->assertSame(1, (int)$this->stock($t, $reward));
        $this->assertSame($before, $this->xpFingerprint($t));
        $this->assertSame(0, (int)$this->state($t, $u)['xp_spent_total'], 'a challenge gift never charges points');
        $this->assertSame(['>qualified'], $this->events($t, 'gift_award', (int)$a['id']));
        $this->assertSame('Branded mug', $a['snap_name']);
        $this->assertSame('Sprint', $a['snap_challenge_title']);
        $this->assertNull($gifts->award($this->challengeWithoutGift($t), $u, 1), 'no gift configured');
    }

    private function challengeWithoutGift(int $t): int
    {
        return self::db($t)->insert('challenges', ['title' => SqlValue::string('Plain'), 'challenge_type' => SqlValue::string('first_to_complete'), 'target' => SqlValue::int(1), 'status' => SqlValue::string('active')]);
    }

    public function testNoStockKeepsTheRankAndAllocationFollowsWinnerOrderWithoutExceedingStock(): void
    {
        $t = self::freshTenant();
        $reward = $this->reward($t, ['points_cost' => '', 'challenge_only' => '1', 'stock_remaining' => '1']);
        $challenge = $this->challengeWithGift($t, $reward);
        $gifts = new GiftAwardService(self::db($t));
        $users = [self::learner($t, 1), self::learner($t, 2), self::learner($t, 3)];
        $awards = [];
        foreach ($users as $i => $u) {
            $awards[$i] = $gifts->award($challenge, $u, $i + 1);
            usleep(1100000); // distinct qualified_at seconds: completion order
        }
        $this->assertSame(['qualified', 'awaiting_stock', 'awaiting_stock'], array_map(static fn($a) => $a['status'], $awards));
        $this->assertSame(0, (int)$this->stock($t, $reward));
        $this->assertSame(0, $gifts->allocateWaiting($reward), 'no stock, no allocation');
        $repo = new RewardRepository(self::db($t));
        $repo->adjustStock($reward, 1);
        $this->assertSame(1, $gifts->allocateWaiting($reward), 'one unit, one award');
        $this->assertSame(0, $gifts->allocateWaiting($reward), 'rerun is a no-op');
        $statuses = array_map(static fn($i) => (new RedemptionRepository(self::db($t)))->award((int)$awards[$i]['id'])['status'], [0, 1, 2]);
        $this->assertSame(['qualified', 'qualified', 'awaiting_stock'], $statuses, 'rank 2 before rank 3');
        $this->assertSame(0, (int)$this->stock($t, $reward));
        // Cancelling the first returns its unit; the waiting rank 3 takes it.
        $gifts->cancel((int)$awards[0]['id'], self::ADMIN, 'Winner withdrew');
        $this->assertSame('qualified', (new RedemptionRepository(self::db($t)))->award((int)$awards[2]['id'])['status']);
        $this->assertSame(0, (int)$this->stock($t, $reward));
        $this->assertSame(['qualified>cancelled'], array_slice($this->events($t, 'gift_award', (int)$awards[0]['id']), 1));
    }

    public function testGiftFulfilmentWorkflow(): void
    {
        $t = self::freshTenant();
        $reward = $this->reward($t, ['points_cost' => '', 'challenge_only' => '1']);
        $gifts = new GiftAwardService(self::db($t));
        $a = $gifts->award($this->challengeWithGift($t, $reward), self::learner($t), 1);
        $this->assertSame('ready_for_collection', $gifts->markReady((int)$a['id'], self::ADMIN)['status']);
        $this->assertSame('fulfilled', $gifts->fulfil((int)$a['id'], self::ADMIN)['status']);
        $this->refused(fn() => $gifts->cancel((int)$a['id'], self::ADMIN, 'no'), CatalogException::CONFLICT);
        $this->refused(fn() => (new GiftAwardService(self::db(self::freshTenant())))->fulfil((int)$a['id'], self::ADMIN), CatalogException::NOT_FOUND);
    }

    public function testWorkersAllocateWaitingGiftsAcrossTenantsAndEveryDueEnrolment(): void
    {
        $t1 = self::freshTenant();
        $t2 = self::freshTenant();
        $setup = [];
        foreach ([$t1, $t2] as $t) {
            $reward = $this->reward($t, ['points_cost' => '', 'challenge_only' => '1', 'stock_remaining' => '0']);
            $a = (new GiftAwardService(self::db($t)))->award($this->challengeWithGift($t, $reward), self::learner($t), 1);
            (new RewardRepository(self::db($t)))->adjustStock($reward, 1);
            $setup[$t] = [$reward, (int)$a['id']];
        }
        $system = self::db(null);
        $this->assertGreaterThanOrEqual(2, GiftAwardService::allocateDue($system));
        foreach ($setup as $t => [$reward, $award]) {
            $this->assertSame('qualified', (new RedemptionRepository(self::db($t)))->award($award)['status']);
            $this->assertSame(0, (int)$this->stock($t, $reward));
        }
        $this->assertSame(0, GiftAwardService::allocateDue($system), 'nothing left to allocate');

        $calls = [];
        $enrol = static function (int $user, int $course) use (&$calls): bool {
            $calls[] = $user;
            return true;
        };
        [$tc, $uc] = $this->funded(1000);
        $rc = $this->reward($tc, ['reward_type' => 'course', 'course_id' => '42']);
        $failing = static function (): bool {
            throw new \RuntimeException('down');
        };
        $svc = $this->redeem($tc, $failing);
        $id = (int)$svc->submit($uc, $rc, $this->uuid())['redemption']['id'];
        $svc->approve($id, self::ADMIN);
        self::db($tc)->execute('UPDATE {reward_operations} SET available_at = :a WHERE {tenant} AND redemption_id = :r', ['a' => '2000-01-01 00:00:00', 'r' => $id]);
        $this->assertGreaterThanOrEqual(1, RewardOperationService::runDue($system, 50, $enrol));
        $this->assertSame(1, count(array_keys($calls, $uc, true)), 'this learner was enrolled exactly once (other tests\' due operations in the shared database may run too)');
        $this->assertSame('fulfilled', $this->row($tc, $id)['status']);
    }

    public function testConcurrentAllocationNeverExceedsStock(): void
    {
        $t = self::freshTenant();
        $reward = $this->reward($t, ['points_cost' => '', 'challenge_only' => '1', 'stock_remaining' => '0']);
        $challenge = $this->challengeWithGift($t, $reward);
        $gifts = new GiftAwardService(self::db($t));
        for ($i = 1; $i <= 6; $i++) {
            $gifts->award($challenge, self::learner($t, $i), $i);
        }
        (new RewardRepository(self::db($t)))->adjustStock($reward, 3);
        $res = $this->runConcurrently($t, array_fill(0, 3, ['type' => 'allocate', 'reward' => $reward]));
        $this->assertSame(3, array_sum(array_column($res, 'allocated')), json_encode($res));
        $this->assertSame(0, (int)$this->stock($t, $reward));
        $this->assertSame(3, $this->rows('challenge_gift_awards', 'tenant_id = :t AND status = :s', ['t' => $t, 's' => 'qualified']));
        $q = self::db($t)->select('SELECT winner_rank FROM {challenge_gift_awards} g WHERE {tenant:g} AND g.status = :s ORDER BY g.winner_rank', ['s' => 'qualified']);
        $this->assertSame([1, 2, 3], array_map(static fn($r) => (int)$r['winner_rank'], array_slice($q, 0, 3)), 'the first ranks hold the gifts');
    }

    // ----------------------------------------------- challenge gift (builder + completion)

    private function challengeCatalog(?int $t): ChallengeCatalogService
    {
        return new ChallengeCatalogService(self::db($t), static fn(): \DateTimeImmutable => new \DateTimeImmutable('2026-03-10 12:00:00', new \DateTimeZone('UTC')), new \DateTimeZone('UTC'));
    }

    private function challengeInput(array $o = []): array
    {
        return $o + [
            'type' => 'milestone', 'title' => 'Gift challenge ' . self::$seq++, 'icon' => 'flag', 'description' => 'Do the thing.', 'trigger' => 'course.completed',
            'conditions' => '[]', 'target' => '1', 'xp' => '100', 'badge' => '', 'max_winners' => '0', 'eligibility' => 'all', 'opt_in' => '0',
            'start_date' => '2026-03-01', 'end_date' => '2026-03-31',
        ];
    }

    private function complete(int $t, int $challenge, int $user, int $rank): void
    {
        self::db($t)->insert('challenge_participants', [
            'challenge_id' => SqlValue::int($challenge), 'user_id' => SqlValue::int($user), 'progress' => SqlValue::int(1),
            'completed_at' => SqlValue::dateTime('2026-03-10 11:00:00'), 'winner_rank' => SqlValue::int($rank),
        ]);
        $event = NormalizedEvent::create(EventRegistry::CHALLENGE_COMPLETED, $user, new \DateTimeImmutable('2026-03-10 11:00:00', new \DateTimeZone('UTC')), ['challenge_id' => $challenge]);
        $service = new ChallengeRewardService(self::db($t));
        $service->onEvent($event);
        $service->onEvent($event); // a redelivery
    }

    public function testChallengeBuilderLinksACatalogueGiftAndLocksItOnceLearnersParticipate(): void
    {
        $t = self::freshTenant();
        $reward = $this->reward($t, ['points_cost' => '', 'challenge_only' => '1']);
        $cat = $this->challengeCatalog($t);
        $id = $cat->create($this->challengeInput(['gift' => (string)$reward, 'gift_instructions' => 'Collect from reception.']), self::ADMIN);
        $c = $cat->find($id);
        $this->assertSame([$reward, 'Collect from reception.', 100], [$c['reward_id'], $c['gift_instructions'], $c['reward_xp']], 'points and a gift together; the existing reward fields are unchanged');
        $this->assertSame('gift', array_key_first($this->refused(fn() => $cat->create($this->challengeInput(['gift' => '999999']), self::ADMIN))->fields()));
        $archived = $this->reward($t);
        $this->catalog($t)->archive($archived, self::ADMIN);
        $this->refused(fn() => $cat->create($this->challengeInput(['gift' => (string)$archived]), self::ADMIN));
        $other = self::freshTenant();
        $this->refused(fn() => $this->challengeCatalog($other)->create($this->challengeInput(['gift' => (string)$reward]), self::ADMIN));
        $plain = $cat->create($this->challengeInput(), self::ADMIN);
        $this->assertNull($cat->find($plain)['reward_id'], 'a challenge without a gift is unchanged');
        $this->complete($t, $id, self::learner($t), 1);
        $e = $this->refused(fn() => $cat->update($id, $this->challengeInput(['title' => $c['title'], 'gift' => '']), self::ADMIN));
        $this->assertArrayHasKey('gift', $e->fields(), 'the gift is locked once learners take part');
    }

    public function testChallengeCompletionAwardsTheGiftOnceAndStillPaysPoints(): void
    {
        $t = self::freshTenant();
        $reward = $this->reward($t, ['points_cost' => '', 'challenge_only' => '1', 'stock_remaining' => '1']);
        $id = $this->challengeCatalog($t)->create($this->challengeInput(['gift' => (string)$reward, 'xp' => '150']), self::ADMIN);
        [$u1, $u2] = [self::learner($t, 1), self::learner($t, 2)];
        $this->complete($t, $id, $u1, 1);
        $this->complete($t, $id, $u2, 2);
        $awards = new RedemptionRepository(self::db($t));
        $this->assertSame('qualified', $awards->awardFor($id, $u1)['status']);
        $this->assertSame('awaiting_stock', $awards->awardFor($id, $u2)['status'], 'the second winner waits for stock');
        $this->assertSame(2, $this->rows('challenge_gift_awards', 'tenant_id = :t', ['t' => $t]), 'two completions, two awards, none duplicated by the redelivery');
        $this->assertSame(0, (int)$this->stock($t, $reward));
        $this->assertSame([150, 0], [(int)$this->state($t, $u1)['xp_total'], (int)$this->state($t, $u1)['xp_spent_total']], 'the points reward is unchanged and the gift is not points');
    }

    // ------------------------------------------------------- protected image route

    public function testProtectedImageRouteChecksTenantVisibilityAndSendsSafeHeaders(): void
    {
        if (!function_exists('imagepng')) {
            $this->markTestSkipped('GD is needed.');
        }
        [$t, $u] = $this->funded(1000);
        $svc = $this->catalog($t);
        $reward = $svc->create($this->input(['points_cost' => '100']), $this->png(), self::ADMIN);
        $path = $svc->find($reward)['image_path'];
        $this->assertStringStartsWith('/rewards/t' . $t . '/reward-', $path);
        $route = fn(?int $tenant, string $area, ?int $user, array $q, ?string $inm = null) => (new RewardImageResponder(self::db($tenant), $this->images($tenant)))->resolve($area, $user, $q, $inm);

        $ok = $route($t, 'lms', $u, ['reward' => (string)$reward]);
        $this->assertSame(200, $ok['status']);
        $this->assertSame($this->imageRoot . $path, $ok['file']);
        $h = $ok['headers'];
        $this->assertSame('image/png', $h['Content-Type']);
        $this->assertSame('nosniff', $h['X-Content-Type-Options']);
        $this->assertSame('inline; filename="reward.png"', $h['Content-Disposition']);
        $this->assertSame("default-src 'none'", $h['Content-Security-Policy']);
        $this->assertStringStartsWith('private,', $h['Cache-Control']);
        $this->assertStringNotContainsString('public', $h['Cache-Control']);
        $this->assertSame('Cookie', $h['Vary']);
        $this->assertStringNotContainsString('reward-', implode(' ', $h), 'no storage path in any header');
        $this->assertSame(304, $route($t, 'lms', $u, ['reward' => (string)$reward], $h['ETag'])['status']);

        // every failure is the same 404
        $notFound = ['reward' => (string)$reward];
        $this->assertSame(404, $route(self::freshTenant(), 'lms', 1, $notFound)['status'], 'another tenant');
        $this->assertSame(404, $route($t, 'lms', $u, ['reward' => '999999'])['status'], 'unknown id');
        $this->assertSame(404, $route($t, 'lms', $u, ['reward' => '../etc/passwd'])['status'], 'not an id');
        $this->assertSame(404, $route($t, 'lms', $u, [])['status']);
        $this->assertSame(['status' => 404, 'file' => null], array_intersect_key($route($t, 'lms', $u, ['reward' => '999999']), ['status' => 1, 'file' => 1]));

        // the owner keeps the snapshot after the reward is archived; others and learners of the live image do not
        $id = (int)$this->redeem($t)->submit($u, $reward, $this->uuid())['redemption']['id'];
        $this->catalog($t)->setActive($reward, false, self::ADMIN);
        $this->assertSame(404, $route($t, 'lms', $u, ['reward' => (string)$reward])['status'], 'a learner cannot load an inactive reward image');
        $this->assertSame(200, $route($t, 'adm', null, ['reward' => (string)$reward])['status'], 'admins see inactive rewards');
        $this->catalog($t)->archive($reward, self::ADMIN);
        $this->assertSame(404, $route($t, 'lms', $u, ['reward' => (string)$reward])['status']);
        $this->assertSame(200, $route($t, 'adm', null, ['reward' => (string)$reward])['status'], 'admins see archived rewards');
        $this->assertSame(200, $route($t, 'lms', $u, ['redemption' => (string)$id])['status'], 'the owner keeps their own snapshot');
        $this->assertSame(404, $route($t, 'lms', self::learner($t, 2), ['redemption' => (string)$id])['status'], 'another learner cannot');
        $this->assertSame(200, $route($t, 'adm', null, ['redemption' => (string)$id])['status']);
        $this->assertSame(404, $route(self::freshTenant(), 'adm', null, ['redemption' => (string)$id])['status']);

        // a challenge gift award's snapshot follows the same rule
        $gift = $svc->create($this->input(['points_cost' => '', 'challenge_only' => '1']), $this->png(200), self::ADMIN);
        $award = (new GiftAwardService(self::db($t)))->award($this->challengeWithGift($t, $gift), $u, 1);
        $this->assertSame(200, $route($t, 'lms', $u, ['award' => (string)$award['id']])['status']);
        $this->assertSame(404, $route($t, 'lms', self::learner($t, 2), ['award' => (string)$award['id']])['status']);
    }

    public function testReplacingOrRemovingAnImageKeepsFilesThatHistoryStillShows(): void
    {
        if (!function_exists('imagepng')) {
            $this->markTestSkipped('GD is needed.');
        }
        [$t, $u] = $this->funded(1000);
        $svc = $this->catalog($t);
        $id = $svc->create($this->input(['points_cost' => '100']), $this->png(10), self::ADMIN);
        $first = $svc->find($id)['image_path'];
        $this->redeem($t)->submit($u, $id, $this->uuid());
        $svc->update($id, $this->input(['points_cost' => '100']), $this->png(90), false, self::ADMIN);
        $second = $svc->find($id)['image_path'];
        $this->assertNotSame($first, $second);
        $this->assertFileExists($this->imageRoot . $first, 'a redemption still shows it');
        $this->assertFileExists($this->imageRoot . $second);
        $svc->update($id, $this->input(['points_cost' => '100']), null, true, self::ADMIN);
        $this->assertNull($svc->find($id)['image_path']);
        $this->assertFileDoesNotExist($this->imageRoot . $second, 'nothing references it any more');
        $this->assertFileExists($this->imageRoot . $first);
        $e = $this->refused(fn() => $svc->update($id, $this->input(), ['name' => 'x.png', 'type' => 'image/png', 'tmp_name' => __FILE__, 'error' => UPLOAD_ERR_OK, 'size' => 10], false, self::ADMIN));
        $this->assertArrayHasKey('image', $e->fields(), 'a non-image is refused on the image field');
    }

    // ---------------------------------------------------------- learner view models

    public function testLearnerCatalogueShowsBalanceReasonsAndNoChallengeOnlyRewards(): void
    {
        [$t, $u] = $this->funded(300);
        $this->reward($t, ['name' => 'Cheap', 'points_cost' => '100']);
        $this->reward($t, ['name' => 'Dear', 'points_cost' => '900']);
        $this->reward($t, ['name' => 'Hidden', 'points_cost' => '10', 'active' => '']);
        $this->reward($t, ['name' => 'Gift only', 'points_cost' => '', 'challenge_only' => '1']);
        $view = (new LearnerRewardsService(self::db($t), new TerminologyService('Point', 'Points')))->catalogue($u);
        $names = array_column($view['rewards'], 'name');
        $this->assertEqualsCanonicalizing(['Cheap', 'Dear'], $names, 'inactive and challenge-only rewards are not offered');
        $by = array_column($view['rewards'], null, 'name');
        $this->assertTrue($by['Cheap']['can_redeem']);
        $this->assertFalse($by['Dear']['can_redeem']);
        $this->assertSame(600, $by['Dear']['short_by']);
        $this->assertStringContainsString('You need 900 points; you currently have 300', $by['Dear']['reason']);
        $this->assertSame(300, $view['balance']['spendable']);
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $by['Cheap']['uuid']);
    }

    public function testGuideShowsOnlyActiveRulesManualBadgesAndTheRealLevels(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $this->award($t, $u, 600);
        $db = self::db($t);
        $rules = new RuleCatalogService($db);
        $active = $rules->create(['name' => 'Finish a course', 'event' => 'course.completed', 'conditions' => '[]', 'rewards' => json_encode([['type' => 'xp', 'amount' => '120']]), 'frequency' => 'once_per_course', 'max_per_learner' => '', 'cooldown_hours' => '0'], self::ADMIN);
        $off = $rules->create(['name' => 'Disabled bonus', 'event' => 'course.completed', 'conditions' => '[]', 'rewards' => json_encode([['type' => 'xp', 'amount' => '999']]), 'frequency' => 'once_per_course', 'max_per_learner' => '', 'cooldown_hours' => '0'], self::ADMIN);
        $rules->setActive($off, false, self::ADMIN);
        $db->insert('levels', ['level_number' => SqlValue::int(1), 'name' => SqlValue::string('Rookie'), 'min_xp' => SqlValue::int(0), 'is_active' => SqlValue::int(1)]);
        $db->insert('levels', ['level_number' => SqlValue::int(2), 'name' => SqlValue::string('Pro'), 'min_xp' => SqlValue::int(1000), 'is_active' => SqlValue::int(1)]);
        $badgeCatalog = new BadgeCatalogService($db, new BadgeArtworkStorage(sys_get_temp_dir(), $t, static fn() => true));
        $badgeCatalog->create(['name' => 'Hand picked', 'description' => 'Given by a manager', 'icon' => 'star', 'category' => 'Learning', 'rarity' => 'Rare', 'criteria' => 'manual', 'xp_reward' => '0', 'max_obtainable' => '1', 'active' => '1'], null, self::ADMIN);
        $terms = new TerminologyService('Point', 'Points');
        $guide = (new LearnerRewardsService($db, $terms))->guide($u, new LearnerCatalogService($db, $badgeCatalog, '/files'), $badgeCatalog, $rules);
        $this->assertSame(['Finish a course'], array_column($guide['points'], 'name'), 'a disabled rule is not an earning method');
        $this->assertSame(120, $guide['points'][0]['amount']);
        $this->assertSame(['Rookie', 'Pro'], array_column($guide['levels']['ladder'], 'name'), 'levels come from the configured ladder');
        $this->assertSame([0, 1000], array_column($guide['levels']['ladder'], 'min_xp'));
        $this->assertSame('Rookie', $guide['levels']['current']['name']);
        $this->assertSame('Pro', $guide['levels']['next']['name']);
        $this->assertSame(60, $guide['levels']['percent']);
        $manual = array_values(array_filter($guide['badges'], static fn($b) => $b['name'] === 'Hand picked'))[0];
        $this->assertTrue($manual['manual'], 'a manually awarded badge is labelled as such');
        $this->assertNull($manual['progress']);
        $this->assertSame(0, $guide['rewards']['redeemable']);
        $this->reward($t, ['points_cost' => '50']);
        $again = (new LearnerRewardsService($db, $terms))->guide($u, new LearnerCatalogService($db, $badgeCatalog, '/files'), $badgeCatalog, $rules);
        $this->assertSame(1, $again['rewards']['redeemable']);
    }

    // ------------------------------------------------------ admin lists + learner view models

    private function nameUser(int $user, string $first, string $last): void
    {
        self::$raw->exec("UPDATE core_user SET firstname = '" . $first . "', lastname = '" . $last . "', userid = '/" . strtolower($first) . "', email = '" . strtolower($first) . "@example.test' WHERE idst = " . $user);
    }

    public function testAdminListsFilterSortAndPageOnTheServerAndStayInTheTenant(): void
    {
        $t = self::freshTenant();
        $anna = self::learner($t, 1);
        $ben = self::learner($t, 2);
        foreach ([$anna, $ben] as $u) {
            $this->award($t, $u, 1000);
        }
        $this->nameUser($anna, 'Anna', 'Kowalski');
        $this->nameUser($ben, 'Ben', 'Okafor');
        $mug = $this->reward($t, ['name' => 'Branded mug', 'points_cost' => '100']);
        $voucher = $this->reward($t, ['name' => 'Gift voucher', 'description' => 'Online voucher', 'reward_type' => 'custom', 'points_cost' => '200']);
        $svc = $this->redeem($t);
        $a1 = (int)$svc->submit($anna, $mug, $this->uuid())['redemption']['id'];
        $b1 = (int)$svc->submit($ben, $voucher, $this->uuid())['redemption']['id'];
        $b2 = (int)$svc->submit($ben, $mug, $this->uuid())['redemption']['id'];
        $svc->approve($b1, self::ADMIN);
        $svc->reject($b2, self::ADMIN, 'Out of stock colour');
        $repo = new RedemptionRepository(self::db($t));
        $ids = static fn(array $rows): array => array_map(static fn($r) => (int)$r['id'], $rows);
        $this->assertSame(3, $repo->countRedemptions([]));
        $this->assertEqualsCanonicalizing([$a1], $ids($repo->adminRedemptions(['status' => 'pending'], true, 10, 0)));
        $this->assertSame(2, $repo->countRedemptions(['type' => 'physical']));
        $this->assertEqualsCanonicalizing([$b1], $ids($repo->adminRedemptions(['type' => 'custom'], true, 10, 0)));
        $this->assertEqualsCanonicalizing([$b1, $b2], $ids($repo->adminRedemptions(['q' => 'ben'], true, 10, 0)), 'learner name');
        $this->assertEqualsCanonicalizing([$b2], $ids($repo->adminRedemptions(['q' => 'ben mug'], true, 10, 0)), 'learner and reward words must both match');
        $this->assertEqualsCanonicalizing([$a1], $ids($repo->adminRedemptions(['q' => 'RD-' . str_pad((string)$a1, 5, '0', STR_PAD_LEFT)], true, 10, 0)), 'by reference');
        $this->assertSame([], $repo->adminRedemptions(['q' => "x' OR '1'='1"], true, 10, 0), 'search text is data, never SQL');
        $this->assertSame([], $repo->adminRedemptions(['q' => 'b%n'], true, 10, 0), 'wildcards are not special ("b%n" is not "ben")');
        $today = date('Y-m-d');
        $this->assertSame(3, $repo->countRedemptions(['from' => $today, 'to' => $today]));
        $this->assertSame(0, $repo->countRedemptions(['from' => '2000-01-01', 'to' => '2000-01-31']));
        $newest = $ids($repo->adminRedemptions([], true, 10, 0));
        $oldest = $ids($repo->adminRedemptions([], false, 10, 0));
        $this->assertSame(array_reverse($newest), $oldest, 'sort direction');
        $this->assertSame([$newest[2]], $ids($repo->adminRedemptions([], true, 2, 2)), 'second page');
        $row = $repo->adminRedemptions(['q' => 'anna'], true, 10, 0)[0];
        $this->assertSame(['Anna', 'Kowalski'], [$row['u_first'], $row['u_last']]);
        $other = new RedemptionRepository(self::db(self::freshTenant()));
        $this->assertSame([0, null], [$other->countRedemptions([]), $other->adminRedemption($a1)], 'another tenant sees nothing');
        $this->assertSame(['rejected', 1], [$repo->adminRedemption($b2)['status'], (int)($repo->adminRedemption($b2)['refunded_at'] !== null)]);
    }

    public function testLearnerSummarySeparatesReservedSpentAndReleasedPoints(): void
    {
        [$t, $u] = $this->funded(1000);
        $svc = $this->redeem($t);
        $reward = $this->reward($t, ['points_cost' => '100']);
        $fulfilled = (int)$svc->submit($u, $reward, $this->uuid())['redemption']['id'];
        $svc->approve($fulfilled, self::ADMIN);
        $svc->fulfil($fulfilled, self::ADMIN);
        $pending = (int)$svc->submit($u, $this->reward($t, ['name' => 'Second', 'points_cost' => '150']), $this->uuid())['redemption']['id'];
        $cancelled = (int)$svc->submit($u, $this->reward($t, ['name' => 'Third', 'points_cost' => '50']), $this->uuid())['redemption']['id'];
        $svc->cancelOwn($u, $cancelled);
        $view = new LearnerRewardsService(self::db($t), new TerminologyService('Point', 'Points'), $svc);
        $s = $view->summary($u);
        $this->assertSame([750, 150, 100, 1000], [$s['available'], $s['reserved'], $s['spent'], $s['earned']], 'available = xp_total - xp_spent_total; reserved = open requests; spent = fulfilled; cancelled points are in neither');
        $this->assertSame(1000, (int)$this->state($t, $u)['xp_total'], 'spending never changes xp_total');
        $history = array_column($view->history($u), null, 'id');
        $this->assertSame(['Spent', 'Reserved', 'Returned to you'], [$history[$fulfilled]['points_state'], $history[$pending]['points_state'], $history[$cancelled]['points_state']]);
        $this->assertSame([true, false, false], [$history[$pending]['can_cancel'], $history[$fulfilled]['can_cancel'], $history[$cancelled]['can_cancel']]);
        $this->assertSame(['Pending', 'Approved', 'Fulfilled'], array_column($history[$fulfilled]['timeline'], 'label'));
        $this->assertSame(['Pending', 'Cancelled'], array_column($history[$cancelled]['timeline'], 'label'));
        $this->assertSame($s['reserved'] + $s['spent'], (int)$this->state($t, $u)['xp_spent_total'], 'the cached total is reserved + spent');
        $this->assertTrue($svc->reconcile($u)['ok']);
    }

    public function testLearnerGiftViewExplainsAwaitingStockAndNeverTouchesPoints(): void
    {
        $t = self::freshTenant();
        $u1 = self::learner($t, 1);
        $u2 = self::learner($t, 2);
        $reward = $this->reward($t, ['points_cost' => '', 'challenge_only' => '1', 'stock_remaining' => '1']);
        $challenge = $this->challengeWithGift($t, $reward);
        $gifts = new GiftAwardService(self::db($t));
        $gifts->award($challenge, $u1, 1);
        $this->challengeWithGift($t, $reward, 'Second sprint');
        $second = self::db($t)->scalar('SELECT MAX(c.id) FROM {challenges} c WHERE {tenant:c}');
        $gifts->award((int)$second, $u2, 1);
        $view = new LearnerRewardsService(self::db($t), new TerminologyService('Point', 'Points'));
        $mine = $view->gifts($u2)[0];
        $this->assertSame(['awaiting_stock', "You've qualified for this gift and are waiting for stock."], [$mine['status'], $mine['status_help']]);
        $this->assertSame('Qualified', $view->gifts($u1)[0]['status_label']);
        $this->assertSame(0, $view->summary($u2)['reserved'] + $view->summary($u2)['spent'], 'a challenge gift is not a points purchase');
        $this->assertSame([], $view->gifts(self::learner($t, 3)), 'learners only see their own gifts');
    }

    /** @param list<array{0:int,1:int,2?:string}> $ops [user, reward, uuid?] */
    private function runRedemptions(int $t, array $ops): array
    {
        $start = sprintf('%.3f', microtime(true) + 2.0);
        $procs = [];
        foreach ($ops as $i => $op) {
            $cmd = [PHP_BINARY, dirname(__DIR__) . '/Support/redemption-worker.php', self::$connection->kind, self::$connection->name, (string)$t, $start, json_encode(['user' => $op[0], 'reward' => $op[1], 'uuid' => $op[2] ?? $this->uuid()])];
            $procs[$i] = [proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes), $pipes];
        }
        $results = [];
        foreach ($procs as $i => [$proc, $pipes]) {
            $out = stream_get_contents($pipes[1]);
            $err = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($proc);
            $decoded = json_decode(trim((string)$out), true);
            $results[$i] = is_array($decoded) ? $decoded : ['ok' => false, 'error' => trim($out . ' ' . $err)];
        }
        return $results;
    }
}
