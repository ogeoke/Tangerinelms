<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Repositories\XpLedgerRepository;
use Plugin\Gamification\Rewards\IdempotencyKey;
use Plugin\Gamification\Rewards\RewardException;
use Plugin\Gamification\Rewards\RewardRequest;
use Plugin\Gamification\Services\LevelService;
use Plugin\Gamification\Services\RewardEngine;
use Plugin\Gamification\Tests\Support\FormaDriverDatabase;
use Plugin\Gamification\Tests\Support\SqlFile;
use Plugin\Gamification\Tests\Support\TestConnection;

/**
 * RewardEngine on a real server through Forma's driver.
 *
 * Fixtures (core_user): Enterprise users 1-99 (tenant_id NULL), Tenant A
 * (5001) users 1000-1999, Tenant B (5002) users 2000-2999. Tenant A's
 * ladder is 0 / 1,000 / 2,500; Tenant B has no levels; Enterprise has the
 * M1 seed ladder. Every test uses its own learners.
 */
abstract class RewardEngineIntegrationTestCase extends TestCase
{
    protected const A = 5001;
    protected const B = 5002;

    private static ?TestConnection $connection = null;
    private static FormaDriverDatabase $raw;

    abstract protected static function open(): ?TestConnection;

    abstract protected static function label(): string;

    public static function setUpBeforeClass(): void
    {
        self::$connection = static::open();
        if (!self::$connection) {
            return;
        }
        self::$raw = new FormaDriverDatabase(self::$connection);
        foreach (SqlFile::statements(self::$connection->kind, 'install') as $sql) {
            if (($error = self::$raw->exec($sql)) !== null) {
                throw new \RuntimeException('Schema install failed: ' . $error);
            }
        }
        self::$raw->exec('CREATE TABLE core_user (idst INT NOT NULL PRIMARY KEY, tenant_id INT NULL)');
        $rows = [];
        foreach ([[1, 99, 'NULL'], [1000, 1999, (string)self::A], [2000, 2999, (string)self::B]] as [$from, $to, $tenant]) {
            for ($id = $from; $id <= $to; $id++) {
                $rows[] = "($id, $tenant)";
            }
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            self::$raw->exec('INSERT INTO core_user (idst, tenant_id) VALUES ' . implode(', ', $chunk));
        }
        $a = self::scopedDb(self::A);
        foreach ([[1, 'Starter', 0], [2, 'Explorer', 1000], [3, 'Expert', 2500]] as [$n, $name, $xp]) {
            $a->insert('levels', ['level_number' => $n, 'name' => $name, 'min_xp' => $xp]);
        }
    }

    public static function tearDownAfterClass(): void
    {
        self::$connection?->drop();
        self::$connection = null;
    }

    protected function setUp(): void
    {
        if (!self::$connection) {
            $this->markTestSkipped(static::label() . ' is not configured (see tests/README.md).');
        }
    }

    private static function scopedDb(?int $tenant): Db
    {
        return new Db(self::$connection->driver, Db::driverOf(self::$connection->driver), TenantScope::forTenant($tenant));
    }

    private function engine(?int $tenant, ?callable $checkpoint = null): RewardEngine
    {
        return new RewardEngine(self::scopedDb($tenant), $checkpoint);
    }

    private function key(int $user, string $ref = 'course:55', ?int $rule = 7, string $occurrence = '', string $event = 'course.completed'): IdempotencyKey
    {
        return IdempotencyKey::forEvent($event, $user, 'rule', $ref, $rule, $occurrence);
    }

    private function award(?int $tenant, int $user, int $amount, ?IdempotencyKey $key = null)
    {
        return $this->engine($tenant)->award(RewardRequest::automaticAward($user, $amount, $key ?? $this->key($user, 'ref:' . bin2hex(random_bytes(6)))));
    }

    private function balance(?int $tenant, int $user): int
    {
        return (int)self::scopedDb($tenant)->scalar('SELECT xp_total FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $user]);
    }

    private function rows(string $table, string $where = '1 = 1', array $params = []): int
    {
        return (int)self::scopedDb(null)->selectAcrossTenants('SELECT COUNT(*) AS n FROM {' . $table . '} WHERE ' . $where, $params)[0]['n'];
    }

    private function assertLedgerMatchesBalance(?int $tenant, int $user): void
    {
        $this->assertSame((new XpLedgerRepository(self::scopedDb($tenant)))->appliedTotal($user), $this->balance($tenant, $user), 'SUM(applied_amount) = balance');
        $this->assertGreaterThanOrEqual(0, $this->balance($tenant, $user));
    }

    // ------------------------------------------------------------------ awards and deductions

    public function testAwardsAddUp(): void
    {
        $r = $this->award(self::A, 1001, 500);
        $this->assertSame([0, 500, 500, 500], [$r->previousBalance, $r->currentBalance, $r->requestedAmount, $r->appliedAmount]);
        $this->assertFalse($r->duplicate);
        $r = $this->award(self::A, 1001, 250);
        $this->assertSame([500, 750], [$r->previousBalance, $r->currentBalance]);
        $r = $this->award(self::A, 1001, RewardRequest::MAX_AMOUNT);
        $this->assertSame(750 + RewardRequest::MAX_AMOUNT, $r->currentBalance);
        $this->assertLedgerMatchesBalance(self::A, 1001);
    }

    public function testZeroNegativeAndOversizedAmountsAreRejectedBeforeAnyWrite(): void
    {
        foreach ([0, -5, RewardRequest::MAX_AMOUNT + 1] as $amount) {
            try {
                RewardRequest::automaticAward(1002, $amount, $this->key(1002));
                $this->fail('accepted amount ' . $amount);
            } catch (\InvalidArgumentException $e) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(0, $this->rows('xp_ledger', 'user_id = :u', ['u' => 1002]));
    }

    public function testDeductionsClampAtZeroAndRecordTheAppliedAmount(): void
    {
        $this->award(self::A, 1003, 750);
        $e = $this->engine(self::A);
        $r = $e->deduct(RewardRequest::manualDeduction(1003, 250, 9, 'correction'));
        $this->assertSame([750, 500, -250, -250], [$r->previousBalance, $r->currentBalance, $r->requestedAmount, $r->appliedAmount]);
        $e->deduct(RewardRequest::manualDeduction(1003, 400, 9, 'correction'));
        $r = $e->deduct(RewardRequest::manualDeduction(1003, 250, 9, 'too much'));
        $this->assertSame([100, 0, -250, -100], [$r->previousBalance, $r->currentBalance, $r->requestedAmount, $r->appliedAmount]);
        $this->assertTrue($r->wasClamped());
        $r = $e->deduct(RewardRequest::manualDeduction(1003, 50, 9, 'already empty'));
        $this->assertSame([0, 0, -50, 0], [$r->previousBalance, $r->currentBalance, $r->requestedAmount, $r->appliedAmount]);
        $entry = self::scopedDb(self::A)->selectOne('SELECT amount, applied_amount, balance_after FROM {xp_ledger} WHERE {tenant} AND id = :id', ['id' => $r->transactionId]);
        $this->assertSame([-50, 0, 0], [(int)$entry['amount'], (int)$entry['applied_amount'], (int)$entry['balance_after']]);
        $this->assertLedgerMatchesBalance(self::A, 1003);
    }

    public function testLedgerEntriesCarrySourceMetadataAndTenant(): void
    {
        $r = $this->engine(self::A)->award(RewardRequest::automaticAward(1004, 120, $this->key(1004, 'course:77', 12), 'Completed Safety 101', 77, ['score' => 95]));
        $row = self::scopedDb(null)->selectAcrossTenants('SELECT * FROM {xp_ledger} WHERE id = :id', ['id' => $r->transactionId])[0];
        $this->assertSame(self::A, (int)$row['tenant_id']);
        $this->assertSame(['award', 'xp', 'granted', 'rule', 'course:77', 12, 'course.completed', 77], [$row['entry_type'], $row['reward_type'], $row['status'], $row['source_type'], $row['source_ref'], (int)$row['rule_id'], $row['event_name'], (int)$row['course_id']]);
        $this->assertSame(['score' => 95], json_decode($row['context_json'], true));
        $this->assertNotNull($row['processed_event_id']);
        $this->assertSame(1, $this->rows('processed_events', 'id = :id AND tenant_id = :t', ['id' => (int)$row['processed_event_id'], 't' => self::A]));

        $enterprise = $this->award(null, 5, 10);
        $this->assertNull(self::scopedDb(null)->selectAcrossTenants('SELECT tenant_id FROM {xp_ledger} WHERE id = :id', ['id' => $enterprise->transactionId])[0]['tenant_id'], 'Enterprise rows are NULL, never 0');
    }

    public function testTheLedgerCannotBeUpdatedOrDeletedThroughDb(): void
    {
        $r = $this->award(self::A, 1005, 100);
        $db = self::scopedDb(self::A);
        foreach ([
            fn() => $db->update('xp_ledger', ['amount' => 1], 'id = :id', ['id' => $r->transactionId]),
            fn() => $db->execute('UPDATE {xp_ledger} SET amount = :a WHERE {tenant} AND id = :id', ['a' => 1, 'id' => $r->transactionId]),
            fn() => $db->execute('DELETE FROM {xp_ledger} WHERE {tenant} AND id = :id', ['id' => $r->transactionId]),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('ledger mutation accepted');
            } catch (\LogicException $e) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(100, (int)$db->scalar('SELECT amount FROM {xp_ledger} WHERE {tenant} AND id = :id', ['id' => $r->transactionId]));
    }

    // ------------------------------------------------------------------ levels

    public function testLevelBoundaries(): void
    {
        $levels = new LevelService(self::scopedDb(self::A));
        foreach ([0 => 1, 999 => 1, 1000 => 2, 2499 => 2, 2500 => 3, 1000000 => 3] as $xp => $level) {
            $this->assertSame($level, $levels->levelFor($xp)['level_number'], "$xp XP");
        }
        $this->assertSame(['percent' => 33, 'remaining' => 1000], array_intersect_key($levels->progress(1500), ['percent' => 1, 'remaining' => 1]));
        $this->assertSame(100, $levels->progress(9999)['percent']);
        $this->assertNull((new LevelService(self::scopedDb(self::B)))->levelFor(5000), 'no ladder: no level');
    }

    public function testLevelChangesUpMultipleAndDown(): void
    {
        $r = $this->award(self::A, 1010, 999);
        $this->assertSame([1, 1, false], [$r->previousLevel, $r->currentLevel, $r->levelChanged]);
        $r = $this->award(self::A, 1010, 1);
        $this->assertSame([1, 2, true], [$r->previousLevel, $r->currentLevel, $r->levelChanged], 'exact threshold');
        $r = $this->award(self::A, 1011, 3000);
        $this->assertSame([1, 3, true], [$r->previousLevel, $r->currentLevel, $r->levelChanged], 'multiple levels at once');
        $r = $this->engine(self::A)->deduct(RewardRequest::manualDeduction(1011, 600, 9, 'correction'));
        $this->assertSame([3, 2, true], [$r->previousLevel, $r->currentLevel, $r->levelChanged], 'levels follow the balance down');
        $stored = self::scopedDb(self::A)->selectOne('SELECT s.level_id, l.level_number FROM {user_state} s JOIN {levels} l ON l.id = s.level_id WHERE {tenant:s} AND s.user_id = :u', ['u' => 1011]);
        $this->assertSame(2, (int)$stored['level_number']);
        $r = $this->award(self::B, 2001, 5000);
        $this->assertSame([null, null, false], [$r->previousLevel, $r->currentLevel, $r->levelChanged]);
    }

    public function testCelebrationOutbox(): void
    {
        $r = $this->award(self::A, 1012, 1200);
        $rows = self::scopedDb(self::A)->select('SELECT kind, payload_json, ledger_id FROM {notifications} WHERE {tenant} AND user_id = :u ORDER BY id', ['u' => 1012]);
        $this->assertSame(['xp', 'level_up'], array_column($rows, 'kind'));
        $this->assertSame(['amount' => 1200, 'balance' => 1200], json_decode($rows[0]['payload_json'], true));
        $this->assertSame($r->transactionId, (int)$rows[1]['ledger_id']);
        $this->engine(self::A)->deduct(RewardRequest::manualDeduction(1012, 100, 9, 'x'));
        $this->assertSame(2, $this->rows('notifications', 'user_id = :u', ['u' => 1012]), 'no celebration for a deduction');
    }

    // ------------------------------------------------------------------ idempotency

    public function testTheSameOccurrenceIsRewardedOnce(): void
    {
        $key = $this->key(1020);
        $first = $this->award(self::A, 1020, 300, $key);
        $second = $this->award(self::A, 1020, 300, $key);
        $this->assertTrue($second->duplicate);
        $this->assertSame($first->transactionId, $second->transactionId);
        $this->assertSame(300, $second->currentBalance);
        $this->assertSame(1, $this->rows('xp_ledger', 'user_id = :u', ['u' => 1020]));
        $this->assertSame(300, $this->balance(self::A, 1020));
    }

    public function testDistinctIdentitiesAreDistinctRewards(): void
    {
        $this->award(self::A, 1021, 10, $this->key(1021, 'course:55', 7));
        $this->award(self::A, 1022, 10, $this->key(1022, 'course:55', 7));          // another learner
        $this->award(self::A, 1021, 10, $this->key(1021, 'course:55', 8));          // another rule
        $this->award(self::A, 1021, 10, $this->key(1021, 'course:56', 7));          // another source
        $this->award(self::A, 1021, 10, $this->key(1021, 'course:55', 7, '2026-09-30')); // another occurrence
        $this->award(self::A, 1021, 10, $this->key(1021, 'course:55', 7, '', 'test.passed')); // another event
        $this->assertSame(50, $this->balance(self::A, 1021));
        $this->assertSame(1, $this->rows('xp_ledger', 'user_id = :u', ['u' => 1022]));
    }

    public function testTheSameKeyIsIndependentPerTenant(): void
    {
        $key = IdempotencyKey::forEvent('course.completed', 1030, 'rule', 'course:55', 7);
        $this->assertNotSame($key->hash(self::A), $key->hash(self::B));
        $this->assertNotSame($key->hash(self::A), $key->hash(null));
        $this->award(self::A, 1030, 10, $key);
        $this->assertSame(1, $this->rows('processed_events', 'dedupe_hash = :h AND tenant_id = :t', ['h' => $key->hash(self::A), 't' => self::A]));
        $this->assertSame(0, $this->rows('processed_events', 'dedupe_hash = :h', ['h' => $key->hash(self::B)]));
    }

    public function testManualAdjustmentsAreNeverMergedUnlessTheSameFormIsResubmitted(): void
    {
        $e = $this->engine(self::A);
        $one = $e->award(RewardRequest::manualAward(1031, 50, 9, 'Workshop host'));
        $two = $e->award(RewardRequest::manualAward(1031, 50, 9, 'Workshop host'));
        $this->assertNotSame($one->transactionId, $two->transactionId);
        $this->assertSame(100, $this->balance(self::A, 1031));
        $token = 'form-' . bin2hex(random_bytes(6));
        $three = $e->award(RewardRequest::manualAward(1031, 50, 9, 'Workshop host', $token));
        $again = $e->award(RewardRequest::manualAward(1031, 50, 9, 'Workshop host', $token));
        $this->assertTrue($again->duplicate);
        $this->assertSame($three->transactionId, $again->transactionId);
        $this->assertSame(150, $this->balance(self::A, 1031));
    }

    // ------------------------------------------------------------------ manual adjustments and audit

    public function testManualAdjustmentsAreDistinguishableAndAudited(): void
    {
        $r = $this->engine(self::A)->award(RewardRequest::manualAward(1040, 75, 33, 'Mentoring'));
        $row = self::scopedDb(self::A)->selectOne('SELECT entry_type, source_type, created_by, reason, processed_event_id FROM {xp_ledger} WHERE {tenant} AND id = :id', ['id' => $r->transactionId]);
        $this->assertSame(['manual_award', 'manual', 33, 'Mentoring'], [$row['entry_type'], $row['source_type'], (int)$row['created_by'], $row['reason']]);
        $this->assertNull($row['processed_event_id']);
        $audit = self::scopedDb(self::A)->selectOne('SELECT * FROM {audit_log} WHERE {tenant} AND target_type = :t AND target_id = :id', ['t' => 'xp_ledger', 'id' => (string)$r->transactionId]);
        $this->assertSame(['xp.manual_award', 33, 1040, 'Mentoring'], [$audit['action'], (int)$audit['actor_user_id'], (int)$audit['subject_user_id'], $audit['reason']]);
        $this->assertSame(['requested' => 75, 'applied' => 75, 'balance' => 75, 'ledger_id' => $r->transactionId], json_decode($audit['after_json'], true));
        $this->assertSame(self::A, (int)$audit['tenant_id']);
        $this->award(self::A, 1040, 10);
        $this->assertSame(1, $this->rows('audit_log', 'subject_user_id = :u', ['u' => 1040]), 'automatic rewards are not duplicated into the audit log');
        foreach ([fn() => RewardRequest::manualAward(1040, 5, 33, '  '), fn() => RewardRequest::manualAward(1040, 5, 0, 'x'), fn() => RewardRequest::manualAward(1040, 5, 33, str_repeat('r', 501))] as $bad) {
            try {
                $bad();
                $this->fail('invalid manual request accepted');
            } catch (\InvalidArgumentException $e) {
                $this->addToAssertionCount(1);
            }
        }
    }

    // ------------------------------------------------------------------ reversals

    public function testReversingAnAwardAndADeduction(): void
    {
        $e = $this->engine(self::A);
        $award = $this->award(self::A, 1050, 500);
        $original = self::scopedDb(self::A)->selectOne('SELECT * FROM {xp_ledger} WHERE {tenant} AND id = :id', ['id' => $award->transactionId]);
        $rev = $e->reverse($award->transactionId, 9, 'Awarded in error');
        $this->assertSame([true, $award->transactionId, -500, -500, 0], [$rev->reversal, $rev->reversalOf, $rev->requestedAmount, $rev->appliedAmount, $rev->currentBalance]);
        $this->assertSame($original, self::scopedDb(self::A)->selectOne('SELECT * FROM {xp_ledger} WHERE {tenant} AND id = :id', ['id' => $award->transactionId]), 'original untouched');
        $link = self::scopedDb(self::A)->selectOne('SELECT entry_type, reversal_of_id FROM {xp_ledger} WHERE {tenant} AND id = :id', ['id' => $rev->transactionId]);
        $this->assertSame(['reversal', $award->transactionId], [$link['entry_type'], (int)$link['reversal_of_id']]);
        $this->assertSame(1, $this->rows('audit_log', 'action = :a AND target_id = :id', ['a' => 'xp.reversal', 'id' => (string)$rev->transactionId]));

        $this->award(self::A, 1050, 300);
        $deduction = $e->deduct(RewardRequest::manualDeduction(1050, 100, 9, 'x'));
        $back = $e->reverse($deduction->transactionId, 9, 'Deducted in error');
        $this->assertSame([100, 100, 300], [$back->requestedAmount, $back->appliedAmount, $back->currentBalance]);
        $this->assertLedgerMatchesBalance(self::A, 1050);
    }

    public function testReversalRespectsTheNonNegativeBalance(): void
    {
        $e = $this->engine(self::A);
        $award = $this->award(self::A, 1051, 500);
        $e->deduct(RewardRequest::manualDeduction(1051, 400, 9, 'spent'));
        $rev = $e->reverse($award->transactionId, 9, 'Awarded in error');
        $this->assertSame([-500, -100, 0], [$rev->requestedAmount, $rev->appliedAmount, $rev->currentBalance]);
        $this->assertLedgerMatchesBalance(self::A, 1051);
    }

    public function testReversalRecalculatesTheLevel(): void
    {
        $award = $this->award(self::A, 1052, 2600);
        $this->assertSame(3, $award->currentLevel);
        $rev = $this->engine(self::A)->reverse($award->transactionId, 9, 'x');
        $this->assertSame([3, 1, true], [$rev->previousLevel, $rev->currentLevel, $rev->levelChanged]);
    }

    public function testASecondReversalReturnsTheFirstAndReversalsCannotBeReversed(): void
    {
        $e = $this->engine(self::A);
        $award = $this->award(self::A, 1053, 200);
        $first = $e->reverse($award->transactionId, 9, 'x');
        $second = $e->reverse($award->transactionId, 9, 'x again');
        $this->assertTrue($second->duplicate);
        $this->assertSame($first->transactionId, $second->transactionId);
        $this->assertSame(0, $this->balance(self::A, 1053));
        $this->expectException(RewardException::class);
        $e->reverse($first->transactionId, 9, 'reverse the reversal');
    }

    public function testUnknownAndOtherTenantTransactionsCannotBeReversed(): void
    {
        $award = $this->award(self::A, 1054, 200);
        foreach ([[self::B, $award->transactionId], [null, $award->transactionId], [self::A, 999999999]] as [$tenant, $id]) {
            try {
                $this->engine($tenant)->reverse($id, 9, 'x');
                $this->fail('reversal accepted');
            } catch (RewardException $e) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(200, $this->balance(self::A, 1054));
        $this->assertSame(0, $this->rows('xp_ledger', 'reversal_of_id = :id', ['id' => $award->transactionId]));
    }

    // ------------------------------------------------------------------ tenant isolation

    public function testATenantCannotRewardAnotherTenantsLearner(): void
    {
        foreach ([[self::A, 2010], [self::B, 1060], [null, 1060], [self::A, 20]] as [$tenant, $user]) {
            try {
                $this->award($tenant, $user, 100);
                $this->fail("tenant $tenant rewarded user $user");
            } catch (RewardException $e) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(0, $this->rows('xp_ledger', 'user_id IN (:u)', ['u' => SqlValue::intList([2010, 1060, 20])]));
        $this->assertSame(0, $this->rows('user_state', 'user_id IN (:u)', ['u' => SqlValue::intList([2010, 1060, 20])]));
    }

    public function testCloudNeverTouchesEnterpriseState(): void
    {
        $e = $this->award(null, 30, 100);
        $this->award(self::A, 1061, 100);
        $this->assertSame(100, $this->balance(null, 30));
        $this->assertNull(self::scopedDb(null)->selectAcrossTenants('SELECT tenant_id FROM {user_state} WHERE user_id = :u', ['u' => 30])[0]['tenant_id']);
        $this->assertSame(0, (int)self::scopedDb(self::A)->scalar('SELECT COUNT(*) FROM {xp_ledger} WHERE {tenant} AND id = :id', ['id' => $e->transactionId]));
    }

    // ------------------------------------------------------------------ failures roll everything back

    public function testAFailureAtAnyStageRollsBackTheWholeMutation(): void
    {
        $user = 1070;
        $this->award(self::A, $user, 100); // existing balance and state row
        foreach (['locked', 'receipt', 'ledger', 'level', 'balance', 'notification'] as $stage) {
            $before = [$this->balance(self::A, $user), $this->rows('xp_ledger', 'user_id = :u', ['u' => $user]), $this->rows('processed_events', 'user_id = :u', ['u' => $user]), $this->rows('notifications', 'user_id = :u', ['u' => $user])];
            $key = $this->key($user, 'fail:' . $stage);
            $engine = $this->engine(self::A, function (string $at) use ($stage) {
                if ($at === $stage) {
                    throw new \RuntimeException('injected failure at ' . $stage);
                }
            });
            try {
                $engine->award(RewardRequest::automaticAward($user, 50, $key));
                $this->fail('no failure at ' . $stage);
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString($stage, $e->getMessage());
            }
            $after = [$this->balance(self::A, $user), $this->rows('xp_ledger', 'user_id = :u', ['u' => $user]), $this->rows('processed_events', 'user_id = :u', ['u' => $user]), $this->rows('notifications', 'user_id = :u', ['u' => $user])];
            $this->assertSame($before, $after, 'nothing left behind after a failure at ' . $stage);
            $retry = $this->award(self::A, $user, 50, $key);
            $this->assertFalse($retry->duplicate, 'the receipt was rolled back too, so a retry works (' . $stage . ')');
        }
        $this->assertLedgerMatchesBalance(self::A, $user);
    }

    public function testAnAuditFailureRollsBackAManualAdjustment(): void
    {
        $engine = $this->engine(self::A, function (string $at) {
            if ($at === 'audit') {
                throw new \RuntimeException('audit down');
            }
        });
        try {
            $engine->award(RewardRequest::manualAward(1071, 80, 9, 'x'));
            $this->fail('audit failure ignored');
        } catch (\RuntimeException $e) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(0, $this->balance(self::A, 1071));
        $this->assertSame(0, $this->rows('xp_ledger', 'user_id = :u', ['u' => 1071]));
        $this->assertSame(0, $this->rows('audit_log', 'subject_user_id = :u', ['u' => 1071]));
    }

    public function testAFailureInsideACallersTransactionRollsBackTheCaller(): void
    {
        $db = self::scopedDb(self::A);
        try {
            $db->transaction(function (Db $tx) {
                $tx->insert('audit_log', ['action' => 'caller.work', 'target_type' => 'x']);
                (new RewardEngine($tx, function (string $at) {
                    if ($at === 'balance') {
                        throw new \RuntimeException('boom');
                    }
                }))->award(RewardRequest::automaticAward(1072, 10, $this->key(1072)));
            });
        } catch (\RuntimeException $e) {
        }
        $this->assertSame(0, $this->rows('audit_log', 'action = :a', ['a' => 'caller.work']));
        $this->assertSame(0, $this->rows('xp_ledger', 'user_id = :u', ['u' => 1072]));
    }

    // ------------------------------------------------------------------ concurrency (separate processes)

    /** @return array<int, array> worker results */
    private function runConcurrently(?int $tenant, array $operations): array
    {
        $start = sprintf('%.3f', microtime(true) + 2.0);
        $procs = [];
        foreach ($operations as $i => $op) {
            $cmd = [PHP_BINARY, dirname(__DIR__) . '/Support/reward-worker.php', self::$connection->kind, self::$connection->name, $tenant === null ? 'enterprise' : (string)$tenant, $start, json_encode($op)];
            $procs[$i] = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            $procs[$i] = [$procs[$i], $pipes];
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

    public function testConcurrentRequestsForTheSameOccurrenceRewardOnce(): void
    {
        $user = 1080;
        $op = ['type' => 'award', 'user' => $user, 'amount' => 40, 'key' => ['event' => 'course.completed', 'ref' => 'course:900', 'rule' => 3]];
        $results = $this->runConcurrently(self::A, array_fill(0, 20, $op));
        $this->assertSame([], array_values(array_filter(array_map(fn($r) => $r['ok'] ? null : $r['error'], $results))), 'no worker failed');
        $this->assertSame(1, count(array_filter($results, fn($r) => !$r['duplicate'])), 'exactly one original');
        $this->assertCount(1, array_unique(array_column($results, 'transactionId')), 'duplicates report the original transaction');
        $this->assertSame(1, $this->rows('xp_ledger', 'user_id = :u', ['u' => $user]));
        $this->assertSame(40, $this->balance(self::A, $user));
    }

    public function testConcurrentDistinctRewardsAllApply(): void
    {
        $user = 1081;
        $ops = [];
        for ($i = 1; $i <= 20; $i++) {
            $ops[] = ['type' => 'award', 'user' => $user, 'amount' => $i, 'key' => ['event' => 'lo.completed', 'ref' => 'lo:' . $i, 'rule' => 4]];
        }
        $results = $this->runConcurrently(self::A, $ops);
        $this->assertSame([], array_values(array_filter(array_map(fn($r) => $r['ok'] ? null : $r['error'], $results))));
        $this->assertSame(20, $this->rows('xp_ledger', 'user_id = :u', ['u' => $user]));
        $this->assertSame(210, $this->balance(self::A, $user));
        $this->assertLedgerMatchesBalance(self::A, $user);
    }

    public function testConcurrentDeductionsNeverGoNegative(): void
    {
        $user = 1082;
        $this->award(self::A, $user, 100);
        $results = $this->runConcurrently(self::A, array_fill(0, 10, ['type' => 'deduct', 'user' => $user, 'amount' => 30]));
        $this->assertSame([], array_values(array_filter(array_map(fn($r) => $r['ok'] ? null : $r['error'], $results))));
        $this->assertSame(0, $this->balance(self::A, $user));
        $this->assertSame(-100, array_sum(array_column($results, 'appliedAmount')), 'exactly the available 100 was deducted in total');
        $this->assertLedgerMatchesBalance(self::A, $user);
    }
}
