<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Infrastructure\SqlValue;
use Plugin\Gamification\Repositories\TransactionRepository;
use Plugin\Gamification\Rewards\IdempotencyKey;
use Plugin\Gamification\Rewards\RewardRequest;
use Plugin\Gamification\Services\AchievementCatalogService;
use Plugin\Gamification\Services\AchievementService;
use Plugin\Gamification\Services\ActivityService;
use Plugin\Gamification\Services\BadgeService;
use Plugin\Gamification\Services\LearnerDirectoryService;
use Plugin\Gamification\Services\LevelCatalogService;
use Plugin\Gamification\Services\RewardEngine;
use Plugin\Gamification\Services\TerminologyService;
use Plugin\Gamification\Services\TransactionService;
use Plugin\Gamification\Services\XpChartService;

/**
 * M8a read models on a real server: the Learners directory and profile,
 * the Transactions stream (filters, LMS-timezone date range across DST,
 * sorting, paging without a cap, Inspect, CSV export), the activity
 * history (learner page, Hub, Overview) and the Overview XP chart - all
 * from persisted data, tenant-isolated (A, B, Enterprise), with forged or
 * oversized request values neutralised and only committed data visible.
 */
abstract class ReadModelIntegrationTestCase extends M7IntegrationTestCase
{
    private static int $ref = 1;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        if (self::$connection) {
            self::$raw->exec('ALTER TABLE core_user ADD lastenter DATETIME NULL');
        }
    }

    protected function tearDown(): void
    {
        date_default_timezone_set('UTC');
        parent::tearDown();
    }

    private static function terms(): TerminologyService
    {
        return new TerminologyService('XP', 'XP');
    }

    private function directory(?int $t): LearnerDirectoryService
    {
        return new LearnerDirectoryService(self::db($t), self::terms(), $this->badgeCatalog($t));
    }

    private function transactions(?int $t): TransactionService
    {
        return new TransactionService(self::db($t), self::terms());
    }

    private function activity(?int $t): ActivityService
    {
        return new ActivityService(self::db($t), self::terms());
    }

    private function give(?int $t, int $user, int $amount, string $description = 'Rule: Course Completion', string $event = 'course.completed'): int
    {
        return (new RewardEngine(self::db($t)))->award(RewardRequest::automaticAward($user, $amount, IdempotencyKey::forEvent($event, $user, 'rule', 'rm:' . self::$ref++, 1), $description))->transactionId;
    }

    /** An award paid for a domain item (the ledger is append-only for the plugin: the fixture edits it with raw SQL). */
    private function sourced(?int $t, int $user, int $amount, string $source, string $ref, string $description): int
    {
        $id = $this->give($t, $user, $amount, $description);
        self::sql("UPDATE learning_gamification_xp_ledger SET source_type = '$source', source_ref = '$ref' WHERE id = $id");
        return $id;
    }

    /** Sets a fixture row's time (raw SQL: the ledger is append-only for the plugin). */
    private static function at(?int $t, string $table, int $id, string $column, string $value): void
    {
        self::sql('UPDATE learning_gamification_' . $table . ' SET ' . $column . " = '" . $value . "' WHERE id = " . $id . ' AND ' . ($t === null ? 'tenant_id IS NULL' : 'tenant_id = ' . $t));
    }

    private function newAchievement(?int $t, string $name, int $xp = 0): int
    {
        return (new AchievementCatalogService(self::db($t)))->create(['name' => $name, 'description' => 'Goal.', 'icon' => 'trophy', 'type' => 'xp_earned', 'target' => '100000', 'xp_reward' => (string)$xp, 'badge' => '', 'active' => '1', 'assessment_scope' => 'gamification'], self::ADMIN);
    }

    private function challenge(?int $t, string $title): int
    {
        return self::db($t)->insert('challenges', ['title' => SqlValue::string($title), 'challenge_type' => SqlValue::string('milestone'), 'target' => SqlValue::int(3), 'status' => SqlValue::string('active')]);
    }

    private static function ids(array $rows, string $key = 'id'): array
    {
        return array_column($rows, $key);
    }

    // ================================================================ Learners directory

    public function testDirectoryListsEveryEligibleLearnerIncludingZeroXpButNotTheSystemUser(): void
    {
        $t = self::freshTenant();
        foreach (range(1, 8) as $i) {
            self::learnerName(self::learner($t, $i), 'Name' . $i, 'Tenant');
        }
        self::sql("UPDATE core_user SET userid = '/Anonymous', firstname = NULL, lastname = NULL WHERE idst = " . self::learner($t, 9));
        $this->give($t, self::learner($t, 1), 120);
        $s = $this->directory($t);
        $page = $s->directory($s->normalize([]));
        $this->assertSame(8, $page['total'], 'zero-XP learners are listed; /Anonymous is not');
        $this->assertSame(array_map(fn($i) => self::learner($t, $i), range(1, 8)), self::ids($page['rows']));
        $this->assertSame([120, 0], [$page['rows'][0]['xp'], $page['rows'][1]['xp']]);
        $this->assertSame([false, 0, 0, null], [$page['rows'][0]['streak']['tracked'], $page['rows'][0]['streak']['current'], $page['rows'][0]['streak']['longest'], $page['rows'][0]['streak']['last_day']], 'no qualifying activity: no streak yet (Streak Tracking S5)');
        $this->assertSame('Never', $page['rows'][0]['last_active']);
        $this->assertNull($s->profile(self::learner($t, 9)), 'the system user has no profile');
    }

    public function testDirectoryTenantIsolationForTenantsAndEnterprise(): void
    {
        $a = $this->directory(self::A)->directory(['q' => '', 'level' => 0, 'page' => 1, 'id' => 0]);
        $b = $this->directory(self::B)->directory(['q' => '', 'level' => 0, 'page' => 1, 'id' => 0]);
        $e = $this->directory(null)->directory(['q' => '', 'level' => 0, 'page' => 1, 'id' => 0]);
        $this->assertSame([1000, 1000], [$a['total'], $b['total']]);
        $this->assertSame((int)self::$raw->scalar("SELECT COUNT(*) FROM core_user WHERE tenant_id IS NULL AND (userid IS NULL OR userid <> '/Anonymous')"), $e['total'], 'Enterprise = tenant_id IS NULL');
        foreach ($a['rows'] as $r) {
            $this->assertTrue($r['id'] >= 1000 && $r['id'] <= 1999);
        }
        foreach ($e['rows'] as $r) {
            $this->assertTrue($r['id'] >= 1 && $r['id'] <= 99);
        }
        // Profiles: another tenant's learner is "not found" in every direction.
        $this->assertNull($this->directory(self::A)->profile(2000));
        $this->assertNull($this->directory(self::B)->profile(1000));
        $this->assertNull($this->directory(null)->profile(1000));
        $this->assertNull($this->directory(self::A)->profile(5));
        $this->assertNull($this->directory(self::A)->profile(999999));
        $this->assertSame(1000, $this->directory(self::A)->profile(1000)['id']);
        $this->assertSame(5, $this->directory(null)->profile(5)['id']);
        // Counts: the summary counts only the tenant's learners.
        $this->assertSame('1,000', $this->directory(self::A)->summary()[0]['value']);
    }

    public function testStatusMapsCoreUserValid(): void
    {
        $t = self::freshTenant();
        [$on, $off] = [self::learner($t, 1), self::learner($t, 2)];
        self::learnerName($on, 'Active', 'One');
        self::learnerName($off, 'Suspended', 'Two');
        self::sql('UPDATE core_user SET valid = 0 WHERE idst = ' . $off);
        $s = $this->directory($t);
        $rows = array_column($s->directory($s->normalize([]))['rows'], null, 'id');
        $this->assertSame(['Active', true], [$rows[$on]['status'], $rows[$on]['active']]);
        $this->assertSame(['Inactive', false], [$rows[$off]['status'], $rows[$off]['active']], 'valid = 0 (Tangerine365 suspended) is Inactive');
        $this->assertSame('Inactive', $s->profile($off)['status']);
        self::sql("UPDATE core_user SET lastenter = '2026-09-30 08:15:00' WHERE idst = " . $on);
        $this->assertSame('Sep 30, 2026', $s->profile($on)['last_active']);
    }

    public function testDirectorySearchNameEmailUsernameWithLiteralWildcards(): void
    {
        $t = self::freshTenant();
        $u = array_map(fn($i) => self::learner($t, $i), range(1, 4));
        self::learnerName($u[0], 'Ann', '50% Off');
        self::learnerName($u[1], 'Bob_x', 'Smith');
        self::learnerName($u[2], 'Bobbyx', 'Smith');
        self::learnerName($u[3], 'Carla', 'Jones');
        $s = $this->directory($t);
        $find = fn(string $q): array => self::ids($s->directory($s->normalize(['q' => $q]))['rows']);
        $this->assertSame([$u[0]], $find('50%'));
        $this->assertSame([$u[1]], $find('b_x'), '_ is literal');
        $this->assertSame([], $find('%%'), '% is literal');
        $this->assertSame([$u[3]], $find('Carla Jones'), 'first + last');
        $this->assertSame([$u[3]], $find('user' . $u[3] . '@example'), 'e-mail');
        $this->assertSame([$u[3]], $find('user' . $u[3]), 'username');
        $this->assertSame([], $find("' OR 1=1 --"));
    }

    public function testLevelFilterInTheDatabaseIncludesZeroXpLearnersAtTheBaseLevel(): void
    {
        $t = self::freshTenant();
        (new LevelCatalogService(self::db($t)))->ensureDefaults();
        $u1 = self::learner($t, 1);
        $this->give($t, $u1, 600);
        $s = $this->directory($t);
        [$base, $second] = [$s->levels()[0]['id'], $s->levels()[1]['id']];
        $this->assertSame([$u1], self::ids($s->directory($s->normalize(['level' => $second]))['rows']));
        $baseRows = $s->directory($s->normalize(['level' => $base]));
        $this->assertSame(8, $baseRows['total'], 'learners with no state row are at the 0-balance level');
        $this->assertNotContains($u1, self::ids($baseRows['rows']));
        $this->assertSame(['number' => 2, 'name' => 'Explorer'], array_column($s->directory($s->normalize([]))['rows'], 'level_summary', 'id')[$u1]);
        $this->assertSame(0, $s->normalize(['level' => 999999])['level'], 'a level of another ladder is ignored');
        $this->assertSame('1.1', $s->summary()[3]['value'], 'average level: (2 + 8 x 1) / 9');
    }

    public function testDirectoryPagesInTheDatabaseAndClampsOversizedPages(): void
    {
        $s = $this->directory(self::A);
        $p1 = $s->directory($s->normalize(['page' => 1]));
        $p2 = $s->directory($s->normalize(['page' => '2']));
        $this->assertSame([10, 10, 100], [count($p1['rows']), count($p2['rows']), $p1['pages']]);
        $this->assertSame([], array_intersect(self::ids($p1['rows']), self::ids($p2['rows'])));
        $last = $s->directory($s->normalize(['page' => '99999999999999']));
        $this->assertSame([100, 991, 1000], [$last['page'], $last['from'], $last['to']]);
        $this->assertSame(1, $s->normalize(['page' => '-4'])['page']);
        $this->assertSame(1, $s->normalize(['page' => 'abc'])['page']);
    }

    public function testProfileComesFromPersistentData(): void
    {
        $t = self::freshTenant();
        (new LevelCatalogService(self::db($t)))->ensureDefaults();
        $u = self::learner($t, 1);
        self::learnerName($u, 'Pat', 'Profile');
        $badge = $this->newBadge($t, 'Profile Badge', 'Learning', 1, 25);
        (new BadgeService(self::db($t)))->grantManual($u, $badge, self::ADMIN, 'Well done');
        $ach = $this->newAchievement($t, 'Profile Goal');
        (new AchievementService(self::db($t)))->unlockManual($u, $ach, self::ADMIN, 'Earned');
        $this->give($t, $u, 500);
        $c = $this->challenge($t, 'Profile Challenge');
        self::db($t)->insert('challenge_participants', ['challenge_id' => SqlValue::int($c), 'user_id' => SqlValue::int($u), 'progress' => SqlValue::int(2), 'joined_at' => SqlValue::dateTime('2026-09-01 10:00:00')]);
        $quiz = $this->quiz($t, 'Profile Quiz');
        $this->attempt($t, $quiz, $u, 1, 50, false);
        $this->attempt($t, $quiz, $u, 2, 100, true);
        $p = $this->directory($t)->profile($u);
        $this->assertSame(['Pat Profile', 'PP', 525, 'Explorer'], [$p['name'], $p['initials'], $p['xp'], $p['level']['name']]);
        $this->assertSame([1, 'Profile Badge'], [$p['badges_earned'], $p['badges'][0]['name']]);
        $this->assertSame(1, $p['achievements_earned']);
        $this->assertSame([['title' => 'Profile Challenge', 'progress' => '2 / 3', 'status' => 'Joined', 'at' => '2026-09-01 10:00']], $p['challenges']);
        $this->assertSame(['Profile Quiz', 2, '100%', 'Passed'], [$p['quizzes'][0]['title'], $p['quizzes'][0]['attempts'], $p['quizzes'][0]['best'], $p['quizzes'][0]['status']]);
        $this->assertSame(4, $p['transactions_total'], 'two ledger rows + the badge grant + the unlock');
        $this->assertSame([false, 0], [$p['streak']['tracked'], $p['streak']['current']], 'no qualifying activity (Streak Tracking S5)');
    }

    // ================================================================ Transactions

    public function testTransactionsAreOneStreamOfPersistedRewardsWithTheirStatus(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        self::learnerName($u, 'Tess', 'Ledger');
        $award = $this->give($t, $u, 50);
        (new RewardEngine(self::db($t)))->reverse($award, self::ADMIN, 'Granted by mistake');
        $badge = $this->newBadge($t, 'Ledger Badge');
        $grant = (new BadgeService(self::db($t)))->grantManual($u, $badge, self::ADMIN, 'Manual');
        self::db($t)->execute('UPDATE {user_badges} SET revoked_at = :at, revoke_reason = :r WHERE {tenant} AND user_id = :u', ['at' => SqlValue::dateTime('2026-09-02 10:00:00'), 'r' => 'Revoked in test', 'u' => $u]);
        $ach = $this->newAchievement($t, 'Ledger Goal');
        (new AchievementService(self::db($t)))->unlockManual($u, $ach, self::ADMIN, 'Earned');
        $s = $this->transactions($t);
        $page = $s->page(TransactionService::normalize([]));
        $this->assertSame(4, $page['total']);
        $by = [];
        foreach ($page['rows'] as $r) {
            $by[$r['reward_type'] . '|' . $r['source']] = [$r['reward'], $r['status'], $r['learner']];
        }
        $this->assertSame(["+50 XP", 'Reversed', 'Tess Ledger'], $by['xp|Course Completed']);
        $this->assertSame(["\u{2212}50 XP", 'Granted', 'Tess Ledger'], $by['xp|Reversal']);
        $this->assertSame(['Badge: Ledger Badge', 'Revoked', 'Tess Ledger'], $by['badge|Manual award']);
        $this->assertSame(['Achievement: Ledger Goal', 'Granted', 'Tess Ledger'], $by['achievement|Manual award']);
        $this->assertNotContains('Skipped', array_column($page['rows'], 'status'), 'skipped rule outcomes are the Event Log\'s');
        foreach (['granted' => 2, 'reversed' => 1, 'revoked' => 1] as $status => $n) {
            $this->assertSame($n, $s->page(TransactionService::normalize(['status' => $status]))['total'], $status);
        }
        foreach (['xp' => 2, 'badge' => 1, 'achievement' => 1] as $type => $n) {
            $this->assertSame($n, $s->page(TransactionService::normalize(['type' => $type]))['total'], $type);
        }
        $this->assertSame(0, $this->transactions(self::freshTenant())->page(TransactionService::normalize([]))['total'], 'another tenant sees none of it');
    }

    public function testTransactionTenantIsolationInPagesInspectAndExport(): void
    {
        [$ua, $ub, $ue] = [1500, 2500, 50];
        $ida = $this->give(self::A, $ua, 11, 'Rule: Tenant A only');
        $idb = $this->give(self::B, $ub, 22, 'Rule: Tenant B only');
        $ide = $this->give(null, $ue, 33, 'Rule: Enterprise only');
        foreach ([[self::A, $ida, 'Rule: Tenant A only', [$idb, $ide]], [self::B, $idb, 'Rule: Tenant B only', [$ida, $ide]], [null, $ide, 'Rule: Enterprise only', [$ida, $idb]]] as [$t, $own, $mine, $foreign]) {
            $s = $this->transactions($t);
            $q = TransactionService::normalize(['q' => 'only']);
            $this->assertSame(['TX-' . $own], array_column($s->page($q)['rows'], 'id'));
            $this->assertSame($mine, array_column($s->inspect('xp:' . $own)['facts'], 1, 0)['Description']);
            foreach ($foreign as $id) {
                $this->assertNull($s->inspect('xp:' . $id), 'a foreign transaction reads as not found');
            }
            $out = fopen('php://memory', 'w+');
            $this->assertSame(1, $s->export($q, $out));
            rewind($out);
            $csv = stream_get_contents($out);
            $this->assertStringContainsString('TX-' . $own . ',', $csv);
            foreach ($foreign as $id) {
                $this->assertStringNotContainsString('TX-' . $id . ',', $csv, 'the export never crosses tenants');
            }
        }
    }

    public function testTransactionSearchCoversLearnerAndSourceWithLiteralWildcards(): void
    {
        $t = self::freshTenant();
        [$u1, $u2] = [self::learner($t, 1), self::learner($t, 2)];
        self::learnerName($u1, 'Wanda', 'Search');
        self::learnerName($u2, 'Other', 'Person');
        $this->give($t, $u1, 10, 'Rule: 100% Club');
        $this->give($t, $u2, 10, 'Rule: 1000 Club');
        $s = $this->transactions($t);
        $find = static fn(string $q): int => $s->page(TransactionService::normalize(['q' => $q]))['total'];
        $this->assertSame([1, 1, 2, 1, 0, 2], [$find('100%'), $find('Wanda Search'), $find('club'), $find('Person'), $find('_00%'), $find('Course Completed')]);
    }

    public function testDateRangeIsLmsLocalDaysAcrossDst(): void
    {
        date_default_timezone_set('Europe/London');
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        // The ledger is on the database clock (UTC in the test servers); London is GMT until 2026-03-29 01:00 UTC, then BST (+1).
        $r1 = $this->give($t, $u, 1);
        $r2 = $this->give($t, $u, 2);
        $r3 = $this->give($t, $u, 3);
        $r0 = $this->give($t, $u, 4);
        self::at($t, 'xp_ledger', $r0, 'created_at', '2026-03-28 00:00:00');  // exactly local midnight Mar 28 (GMT): the first instant of that day
        self::at($t, 'xp_ledger', $r1, 'created_at', '2026-03-28 23:30:00');  // local Mar 28 23:30 GMT
        self::at($t, 'xp_ledger', $r2, 'created_at', '2026-03-29 00:30:00');  // local Mar 29 00:30 GMT
        self::at($t, 'xp_ledger', $r3, 'created_at', '2026-03-29 23:30:00');  // local Mar 30 00:30 BST
        $badge = $this->newBadge($t, 'Local Badge');
        (new BadgeService(self::db($t)))->grantManual($u, $badge, self::ADMIN, 'x');
        self::db($t)->execute('UPDATE {user_badges} SET awarded_at = :at WHERE {tenant} AND user_id = :u', ['at' => SqlValue::dateTime('2026-03-29 23:59:59'), 'u' => $u]); // LMS-local
        $s = $this->transactions($t);
        $day = static fn(string $from, string $to): array => array_column($s->page(TransactionService::normalize(['from' => $from, 'to' => $to, 'sort' => 'oldest']))['rows'], 'id');
        $this->assertSame(['TX-' . $r2, 'BDG-' . self::db($t)->scalar('SELECT MAX(id) FROM {user_badges} WHERE {tenant}')], $day('2026-03-29', '2026-03-29'));
        $this->assertSame(['TX-' . $r0, 'TX-' . $r1], $day('2026-03-28', '2026-03-28'), 'midnight belongs to the day it starts');
        $this->assertSame([], $day('2026-03-27', '2026-03-27'));
        $this->assertSame(['TX-' . $r3], $day('2026-03-30', '2026-03-30'));
        $this->assertSame(5, count($day('2026-03-30', '2026-03-28')), 'from > to is swapped, not empty');
        $rows = array_column($s->page(TransactionService::normalize([]))['rows'], 'at', 'id');
        $this->assertSame(['2026-03-28 23:30', '2026-03-29 00:30', '2026-03-30 00:30'], [$rows['TX-' . $r1], $rows['TX-' . $r2], $rows['TX-' . $r3]], 'shown in LMS-local time');
    }

    public function testSortsAreWhitelistedAndOrderTheWholeSet(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        foreach ([30, 500, 7] as $n) {
            $this->give($t, $u, $n);
        }
        $s = $this->transactions($t);
        $amounts = static fn(string $sort): array => array_column($s->page(TransactionService::normalize(['sort' => $sort]))['rows'], 'amount');
        $this->assertSame([500, 30, 7], $amounts('highest'));
        $this->assertSame([7, 30, 500], $amounts('lowest'));
        foreach (['t.id; DROP TABLE x', 'newest DESC', "highest' --", '', null] as $bad) {
            $this->assertSame('newest', TransactionService::normalize(['sort' => $bad])['sort']);
        }
    }

    public function testPagingHasNoCapAndExportStreamsTheWholeFilteredSet(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        self::learnerName($u, '=cmd', '+Sum');
        $rows = [];
        for ($i = 1; $i <= 520; $i++) {
            $rows[] = "($t, $u, 'award', 1, 1, $i, 'rule', 'Rule: Bulk $i', '2026-01-01 00:00:00')";
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            self::sql('INSERT INTO learning_gamification_xp_ledger (tenant_id, user_id, entry_type, amount, applied_amount, balance_after, source_type, description, created_at) VALUES ' . implode(', ', $chunk));
        }
        $this->give($t, $u, 5, '=HYPERLINK("x")');
        $s = $this->transactions($t);
        $page = $s->page(TransactionService::normalize(['page' => 66]));
        $this->assertSame([521, 66, 66, 1], [$page['total'], $page['pages'], $page['page'], count($page['rows'])], 'no 500 cap: every row is reachable');
        $out = fopen('php://memory', 'w+');
        $this->assertSame(521, $s->export(TransactionService::normalize([]), $out));
        rewind($out);
        $lines = array_filter(explode("\n", stream_get_contents($out)));
        $this->assertCount(522, $lines, 'header + every row, across export chunks');
        $this->assertSame(521, count(array_unique(array_map(static fn($l) => explode(',', $l)[0], array_slice($lines, 1)))));
        $this->assertStringContainsString("'=cmd +Sum", $lines[1], 'formula-like learner names are neutralised');
        $this->assertSame(11, $s->export(TransactionService::normalize(['q' => 'Bulk 51']), fopen('php://memory', 'w+')), 'the export is the filtered set: Bulk 51, 510-519');
    }

    public function testTheExportMembershipSnapshotRecordsOrderAndStatusOnce(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $first = $this->give($t, $u, 1);
        $second = $this->give($t, $u, 2);
        self::at($t, 'xp_ledger', $first, 'created_at', '2026-01-01 10:00:00');
        self::at($t, 'xp_ledger', $second, 'created_at', '2026-01-02 10:00:00');
        $repo = new TransactionRepository(self::db($t));
        $snap = $repo->snapshot(['status' => 'granted'], 'oldest');
        $this->assertSame(2, TransactionRepository::snapshotSize($snap));
        $this->assertSame([['xp', $first, 'granted'], ['xp', $second, 'granted']], TransactionRepository::snapshotSlice($snap, 0, 10));
        $this->assertSame([['xp', $second, 'granted']], TransactionRepository::snapshotSlice($snap, 1, 10));
        // Later changes do not touch a snapshot already taken.
        (new RewardEngine(self::db($t)))->reverse($first, self::ADMIN, 'x');
        $this->assertSame([['xp', $first, 'granted'], ['xp', $second, 'granted']], TransactionRepository::snapshotSlice($snap, 0, 10));
        $this->assertSame([['xp', $first, 'reversed']], TransactionRepository::snapshotSlice($repo->snapshot(['status' => 'reversed'], 'oldest'), 0, 10));
        $this->assertSame('', $repo->snapshot(['type' => 'badge'], 'newest'), 'an empty set');
        $this->assertSame('', (new TransactionRepository(self::db(self::freshTenant())))->snapshot([], 'newest'), 'another tenant sees nothing');
    }

    /**
     * A status-filtered export streams over several chunks while another
     * process creates a transaction, reverses one, revokes a badge grant and
     * an achievement unlock (all in the export's tail) and adds another
     * tenant's row: the file is exactly the membership of its start.
     */
    public function testAnExportKeepsItsMembershipWhileTransactionsChange(): void
    {
        $t = self::freshTenant();
        [$u, $u2] = [self::learner($t, 1), self::learner($t, 2)];
        self::learnerName($u, 'Ellie', 'Export');
        $rows = [];
        for ($i = 0; $i < 1200; $i++) {
            $rows[] = "($t, " . ($i % 2 ? $u : $u2) . ", 'award', 1, 1, $i, 'rule', 'Rule: Row $i', '" . date('Y-m-d H:i:s', strtotime('2026-01-01 00:00:00') + $i * 60) . "')";
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            self::sql('INSERT INTO learning_gamification_xp_ledger (tenant_id, user_id, entry_type, amount, applied_amount, balance_after, source_type, description, created_at) VALUES ' . implode(', ', $chunk));
        }
        // The tail (newest, last in "oldest" order): a ledger row, a badge grant and an achievement unlock.
        $tailLedger = $this->give($t, $u, 50, 'Rule: Tail');
        self::at($t, 'xp_ledger', $tailLedger, 'created_at', '2027-01-01 00:00:00');
        $badge = $this->newBadge($t, 'Tail Badge');
        (new BadgeService(self::db($t)))->grantManual($u, $badge, self::ADMIN, 'x');
        $grant = (int)self::db($t)->scalar('SELECT MAX(id) AS n FROM {user_badges} WHERE {tenant}');
        self::at($t, 'user_badges', $grant, 'awarded_at', '2027-01-02 00:00:00');
        (new AchievementService(self::db($t)))->unlockManual($u, $this->newAchievement($t, 'Tail Goal'), self::ADMIN, 'x');
        $unlock = (int)self::db($t)->scalar('SELECT MAX(id) AS n FROM {user_achievements} WHERE {tenant}');
        self::at($t, 'user_achievements', $unlock, 'unlocked_at', '2027-01-03 00:00:00');
        $s = $this->transactions($t);
        $q = TransactionService::normalize(['status' => 'granted', 'sort' => 'oldest']);
        $expected = [];
        foreach ((new TransactionRepository(self::db($t)))->keys(['status' => 'granted'], 'oldest', 5000) as [$kind, $ref]) {
            $expected[] = ['xp' => 'TX-', 'badge' => 'BDG-', 'achievement' => 'ACH-'][$kind] . $ref;
        }
        $this->assertCount(1203, $expected);
        $this->assertSame(['TX-' . $tailLedger, 'BDG-' . $grant, 'ACH-' . $unlock], array_slice($expected, -3));

        // The other process acts after the first rows are written (the export is mid-stream: 1,203 rows = 3 chunks).
        ExportProbeStream::$after = 100;
        ExportProbeStream::$fired = false;
        ExportProbeStream::$action = function () use ($t, $u, $tailLedger, $grant, $unlock): void {
            $ops = [['op' => 'award', 'user' => $u], ['op' => 'reverse', 'ledger' => $tailLedger], ['op' => 'revokeBadge', 'grant' => $grant], ['op' => 'revokeAch', 'unlock' => $unlock], ['op' => 'foreign', 'tenant' => self::A, 'user' => 1001]];
            $cmd = [PHP_BINARY, dirname(__DIR__) . '/Support/export-worker.php', self::$connection->kind, self::$connection->name, (string)$t, json_encode($ops)];
            $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            ExportProbeStream::$worker = trim(stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]));
            proc_close($proc);
        };
        if (!in_array('gmfexport', stream_get_wrappers(), true)) {
            stream_wrapper_register('gmfexport', ExportProbeStream::class);
        }
        ExportProbeStream::$buffer = '';
        $out = fopen('gmfexport://csv', 'w');
        $n = $s->export($q, $out);
        fclose($out);
        $this->assertTrue(ExportProbeStream::$fired, 'the changes happened while the export streamed');
        $this->assertSame('done', ExportProbeStream::$worker);

        $lines = array_values(array_filter(explode("\n", ExportProbeStream::$buffer)));
        $refs = array_map(static fn($l) => explode(',', $l)[0], array_slice($lines, 1));
        $this->assertSame(1203, $n);
        $this->assertSame($expected, $refs, 'exactly the starting membership, in its order: nothing missing, repeated, added or moved');
        $this->assertSame([], array_values(array_filter(array_slice($lines, 1), static fn($l) => !str_contains($l, ',Granted,'))), 'each row keeps the status it had when the export started');
        $this->assertStringNotContainsString('Rule: Foreign', ExportProbeStream::$buffer, 'tenant isolation');
        // Afterwards the live set has moved on: three rows left "Granted", one new row (and its reversal row) joined.
        $this->assertSame(1203 - 3 + 2, $s->page($q)['total']);
    }

    public function testInspectDetailsAndMalformedKeys(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        self::learnerName($u, 'Ivy', 'Inspect');
        $award = $this->give($t, $u, 40);
        $reversal = (new RewardEngine(self::db($t)))->reverse($award, self::ADMIN, 'Wrong course')->transactionId;
        $deduction = (new RewardEngine(self::db($t)))->deduct(RewardRequest::manualDeduction($u, 100, self::ADMIN, 'Clawback'))->transactionId;
        $s = $this->transactions($t);
        $facts = static fn(array $d): array => array_column($d['facts'], 1, 0);
        $a = $facts($s->inspect('xp:' . $award));
        $this->assertSame(['Reversed', '+40 XP', 'Course Completed'], [$a['Status'], $a['Reward'], $a['Event']]);
        $this->assertStringStartsWith('TX-' . $reversal . ' · ', $a['Reversed by']);
        $this->assertStringContainsString('Wrong course', $a['Reversed by']);
        $r = $facts($s->inspect('xp:' . $reversal));
        $this->assertSame(['TX-' . $award, 'Wrong course', 'Reversal'], [$r['Reverses'], $r['Reason'], $r['Source']]);
        $d = $facts($s->inspect('xp:' . $deduction));
        $this->assertStringContainsString('applied', $d['Requested'], 'requested -100 on a 0 balance: applied 0');
        $this->assertSame('Clawback', $d['Reason']);
        $this->assertSame([], $s->inspect('xp:' . $award)['conditions'], 'no conditions are claimed without a persisted record');
        foreach (['xp:0', 'xp:abc', 'skipped:1', 'xp:' . $award . ' OR 1=1', 'xp:-1', '', 'badge:99999999', 'xp:99999999999999999999'] as $bad) {
            $this->assertNull($s->inspect($bad), $bad);
        }
    }

    public function testForgedAndOversizedRequestValuesAreNeutralised(): void
    {
        $q = TransactionService::normalize(['tenant' => 6002, 'tenant_id' => 'NULL', 'status' => 'skipped', 'type' => "xp' OR 1=1", 'page' => '99999999999', 'from' => '2026-02-30', 'to' => '2026-13-01', 'q' => str_repeat('a', 500)]);
        $this->assertSame(['', '', 1000000, '', '', 100], [$q['status'], $q['type'], $q['page'], $q['from'], $q['to'], mb_strlen($q['q'])]);
        $this->assertArrayNotHasKey('tenant', $q);
        // A forged tenant changes nothing: the page is the Db scope's.
        $t = self::freshTenant();
        $this->give($t, self::learner($t, 1), 9);
        $this->assertSame(1, $this->transactions($t)->page(TransactionService::normalize(['tenant' => self::A]))['total']);
        $l = $this->directory($t)->normalize(['q' => str_repeat('b', 300), 'page' => PHP_INT_MAX, 'level' => "1 OR 1=1", 'tenant' => self::A]);
        $this->assertSame([100, 1000000, 0], [mb_strlen($l['q']), $l['page'], $l['level']]);
    }

    // ================================================================ Activity

    public function testLearnerActivityIsTheLearnersOwnDeduplicatedHistory(): void
    {
        $t = self::freshTenant();
        [$u, $other] = [self::learner($t, 1), self::learner($t, 2)];
        $this->give($t, $u, 10, 'Rule: Login bonus', 'user.login');
        $badge = $this->newBadge($t, 'Activity Badge', 'Learning', 1, 20);
        (new BadgeService(self::db($t)))->grantManual($u, $badge, self::ADMIN, 'x');
        $ach = $this->newAchievement($t, 'Activity Goal', 30);
        (new AchievementService(self::db($t)))->unlockManual($u, $ach, self::ADMIN, 'x');
        $this->give($t, $other, 99, 'Rule: Someone else');
        $page = $this->activity($t)->page($u, []);
        $kinds = array_count_values(array_map(static fn($r) => explode('-', $r['id'])[0], $page['rows']));
        ksort($kinds);
        $this->assertSame(['achievement' => 1, 'badge' => 1, 'xp' => 1], $kinds);
        $this->assertSame(3, $page['total'], 'the badge and achievement XP are shown on their items, not again as XP rows');
        $byTitle = array_column($page['rows'], null, 'title');
        $this->assertSame('+20 XP', $byTitle['Badge earned']['xp_label']);
        $this->assertSame('+30 XP', $byTitle['Achievement unlocked']['xp_label']);
        $xp = array_values(array_filter($page['rows'], static fn($r) => str_starts_with($r['id'], 'xp-')))[0];
        $this->assertSame(['User Login', 'Rule: Login bonus', '+10 XP'], [$xp['title'], $xp['detail'], $xp['xp_label']]);
        $this->assertNotContains('Rule: Someone else', array_column($page['rows'], 'detail'), 'only the learner\'s own activity');
        $this->assertSame(count($page['rows']), count(array_unique(array_column($page['rows'], 'id'))), 'unique, deterministic ids');
        $this->assertSame(0, $this->activity(self::A)->page($u, [])['total'], 'another tenant\'s scope sees nothing of this learner');
    }

    public function testActivityCategoriesAreDecidedOnTheServer(): void
    {
        date_default_timezone_set('UTC');
        $t = self::freshTenant();
        (new LevelCatalogService(self::db($t)))->ensureDefaults();
        $u = self::learner($t, 1);
        $this->give($t, $u, 600);                                    // xp + level 2 notification
        $badge = $this->newBadge($t, 'Cat Badge');
        (new BadgeService(self::db($t)))->grantManual($u, $badge, self::ADMIN, 'x');
        self::db($t)->execute('UPDATE {user_badges} SET revoked_at = :at WHERE {tenant} AND user_id = :u', ['at' => SqlValue::dateTime('2030-01-01 00:00:00'), 'u' => $u]);
        $c = $this->challenge($t, 'Cat Challenge');
        $p = self::db($t)->insert('challenge_participants', ['challenge_id' => SqlValue::int($c), 'user_id' => SqlValue::int($u), 'progress' => SqlValue::int(3), 'joined_at' => SqlValue::dateTime('2026-09-01 09:00:00'), 'completed_at' => SqlValue::dateTime('2026-09-02 09:00:00')]);
        $this->sourced($t, $u, 70, 'challenge', 'challenge:' . $c, 'Challenge reward');
        $quiz = $this->quiz($t, 'Cat Quiz');
        $this->attempt($t, $quiz, $u, 1, 40, false);
        $this->attempt($t, $quiz, $u, 2, 90, true);
        $this->sourced($t, $u, 15, 'quiz', 'quiz:' . $quiz, 'Quiz passed: Cat Quiz');
        $this->pollResponse($t, $u, 'Cat poll');
        $s = $this->activity($t);
        $titles = static fn(string $f): array => array_column($s->page($u, ['filter' => $f])['rows'], 'title');
        $this->assertSame(['Badge revoked', 'Badge earned'], $titles('badges'));
        $this->assertSame(['Level up!'], $titles('levels'));
        $this->assertEqualsCanonicalizing(['Challenge completed', 'Joined a challenge'], $titles('challenges'));
        $this->assertEqualsCanonicalizing(['Quiz passed', 'Quiz completed'], $titles('quizzes'));
        $this->assertSame(['Poll answered'], $titles('polls'));
        $this->assertEqualsCanonicalizing(['Course Completed', 'Challenge completed', 'Quiz passed'], $titles('xp'), 'XP = items with XP');
        $this->assertSame('all', $s->page($u, ['filter' => 'tenant'])['filter'], 'an unknown filter is All');
        $level = $s->page($u, ['filter' => 'levels'])['rows'][0];
        $this->assertSame('You reached Level 2 — Explorer', $level['detail'], 'level-up from the persisted level_up record');
        $quizzes = array_column($s->page($u, ['filter' => 'quizzes'])['rows'], null, 'title');
        $this->assertSame(['Cat Quiz (90%)', '+15 XP'], [$quizzes['Quiz passed']['detail'], $quizzes['Quiz passed']['xp_label']]);
        $this->assertNull($quizzes['Quiz completed']['xp_label'], 'a failed attempt earned nothing');
        $challenge = array_column($s->page($u, ['filter' => 'challenges'])['rows'], null, 'title')['Challenge completed'];
        $this->assertSame('+70 XP', $challenge['xp_label']);
        $this->assertSame('challenge-' . $p, $challenge['id']);
    }

    /**
     * The canonical deduplication rule (M8a, for Reports / M8b to reuse):
     * XP paid FOR a quiz, poll, challenge, badge or achievement is shown on
     * that one item; a level-up is its own item (a consequence, no XP) next
     * to the item whose XP caused it; joining a challenge is its own item.
     * The XP shown across all items equals the ledger total - nothing is
     * counted twice or hidden.
     */
    public function testDeduplicationMatrix(): void
    {
        $t = self::freshTenant();
        (new LevelCatalogService(self::db($t)))->ensureDefaults();
        $u = self::learner($t, 1);
        $quiz = $this->quiz($t, 'Dedup Quiz');
        $this->attempt($t, $quiz, $u, 1, 100, true);
        $this->sourced($t, $u, 30, 'quiz', 'quiz:' . $quiz, 'Quiz passed: Dedup Quiz');
        $this->sourced($t, $u, 10, 'quiz', 'quiz:' . $quiz, 'Perfect score: Dedup Quiz');
        $db = self::db($t);
        $poll = $db->insert('polls', ['question' => SqlValue::string('Dedup poll?'), 'status' => SqlValue::string('active')]);
        $db->insert('poll_responses', ['poll_id' => SqlValue::int($poll), 'user_id' => SqlValue::int($u), 'submitted_at' => SqlValue::dateTime('2026-09-01 10:00:00')]);
        $this->sourced($t, $u, 5, 'poll', 'poll:' . $poll, 'Poll answered: Dedup poll?');
        $c = $this->challenge($t, 'Dedup Challenge');
        $db->insert('challenge_participants', ['challenge_id' => SqlValue::int($c), 'user_id' => SqlValue::int($u), 'progress' => SqlValue::int(3), 'joined_at' => SqlValue::dateTime('2026-09-01 09:00:00'), 'completed_at' => SqlValue::dateTime('2026-09-02 09:00:00')]);
        $this->sourced($t, $u, 70, 'challenge', 'challenge:' . $c, 'Challenge completed: Dedup Challenge');
        (new BadgeService($db))->grantManual($u, $this->newBadge($t, 'Dedup Badge', 'Learning', 1, 20), self::ADMIN, 'x');
        (new AchievementService($db))->unlockManual($u, $this->newAchievement($t, 'Dedup Goal', 15), self::ADMIN, 'x');
        $this->give($t, $u, 400, 'Rule: Big course'); // 550 in total: level 2 (500)
        $rows = $this->activity($t)->page($u, ['limit' => 100])['rows'];
        $byTitle = [];
        foreach ($rows as $r) {
            $byTitle[$r['title']][] = $r['xp_label'];
        }
        ksort($byTitle);
        $this->assertSame([
            'Achievement unlocked' => ['+15 XP'],          // achievement + XP: one item
            'Badge earned' => ['+20 XP'],                  // badge + XP: one item
            'Challenge completed' => ['+70 XP'],           // challenge + XP: one item
            'Course Completed' => ['+400 XP'],             // the rule reward that crossed the level
            'Joined a challenge' => [null],                // a distinct action
            'Level up!' => [null],                         // level-up: its own item, no XP (the XP is the reward's)
            'Poll answered' => ['+5 XP'],                  // poll + XP: one item
            'Quiz passed' => ['+40 XP'],                   // quiz + XP (pass + perfect bonus): one item
        ], $byTitle);
        $shown = array_sum(array_map(static fn($r) => (int)preg_replace('/[^0-9-]/', '', str_replace("\u{2212}", '-', (string)$r['xp_label'])), $rows));
        $this->assertSame((int)self::db($t)->scalar('SELECT SUM(applied_amount) AS n FROM {xp_ledger} WHERE {tenant} AND user_id = :u', ['u' => $u]), $shown, 'every ledger XP shown exactly once');
    }

    /**
     * Anonymous polls (plan §23, 5B): identity is hidden wherever admins
     * browse participation; the reward ledger keeps the learner (audit),
     * and the poll's answer is never part of any read model.
     */
    /**
     * Tenant isolation of the referenced objects (found in M9B2): an
     * activity row of one tenant pointing at ANOTHER tenant's badge,
     * achievement, challenge, quiz, poll or reward ledger entry - same
     * learner id, malformed or inconsistent history - never resolves that
     * tenant's metadata (name, title, question, XP). Each joined object
     * carries its own tenant predicate; the row's own scope is not enough.
     * Cloud tenant A <-> Cloud tenant B, and Enterprise (NULL) <-> tenant A.
     */
    public function testActivityNeverResolvesAnotherTenantsObjects(): void
    {
        $a = self::freshTenant();
        $b = self::freshTenant();
        $table = static fn(string $t): string => \Plugin\Gamification\Infrastructure\Db::table($t);
        $lit = static fn(string $v): string => "'" . $v . "'";
        // [rows owner, learner of the rows owner, definitions owner, secret label]
        foreach ([[$a, self::learner($a, 1), $b, 'BSECRET'], [$b, self::learner($b, 1), $a, 'ASECRET'], [null, 41, $a, 'TSECRET'], [$a, self::learner($a, 2), null, 'ESECRET']] as $n => [$owner, $user, $defs, $secret]) {
            $amount = 4321 + 1111 * $n;
            $badge = $this->newBadge($defs, $secret . ' badge');
            $goal = $this->newAchievement($defs, $secret . ' goal');
            $challenge = $this->challenge($defs, $secret . ' challenge');
            $quiz = self::db($defs)->insert('quizzes', ['title' => SqlValue::string($secret . ' quiz'), 'status' => SqlValue::string('active')]);
            $poll = self::db($defs)->insert('polls', ['question' => SqlValue::string($secret . ' poll'), 'status' => SqlValue::string('active')]);
            $ledger = self::db($defs)->insert('xp_ledger', ['user_id' => SqlValue::int($user), 'entry_type' => SqlValue::string('award'), 'amount' => SqlValue::int($amount),
                'applied_amount' => SqlValue::int($amount), 'balance_after' => SqlValue::int($amount), 'source_type' => SqlValue::string('rule'), 'description' => SqlValue::string($secret . ' ledger')]);
            $t = $owner === null ? 'NULL' : (string)$owner;
            $when = $lit('2026-09-15 10:00:00');
            self::sql('INSERT INTO ' . $table('user_badges') . " (tenant_id, user_id, badge_id, awarded_at, source_type, grant_seq, revoked_at, ledger_id) VALUES ($t, $user, $badge, $when, " . $lit('manual') . ", 1, $when, $ledger)");
            self::sql('INSERT INTO ' . $table('user_achievements') . " (tenant_id, achievement_id, user_id, current_progress, unlocked_at, revoked_at, ledger_id) VALUES ($t, $goal, $user, 1, $when, $when, $ledger)");
            self::sql('INSERT INTO ' . $table('challenge_participants') . " (tenant_id, challenge_id, user_id, progress, joined_at, completed_at) VALUES ($t, $challenge, $user, 1, $when, $when)");
            self::sql('INSERT INTO ' . $table('quiz_attempts') . " (tenant_id, quiz_id, user_id, attempt_number, status, started_at, submitted_at, score_pct, passed) VALUES ($t, $quiz, $user, 1, " . $lit('completed') . ", $when, $when, 90, 1)");
            self::sql('INSERT INTO ' . $table('poll_responses') . " (tenant_id, poll_id, user_id, submitted_at) VALUES ($t, $poll, $user, $when)");
            $outputs = [json_encode($this->activity($owner)->page($user, [])), json_encode($this->activity($owner)->recent(50)), json_encode($this->activity($owner)->forLearner($user, 50)),
                json_encode($this->transactions($owner)->page(TransactionService::normalize([])))];
            foreach ($outputs as $i => $out) {
                $this->assertStringNotContainsString($secret, $out, 'owner ' . ($owner ?? 'Enterprise') . ', output ' . $i . ': another tenant\'s object never resolves');
                $this->assertStringNotContainsString(number_format($amount), $out, 'another tenant\'s reward entry never resolves');
                $this->assertStringNotContainsString('"xp":' . $amount, $out);
            }
        }
    }

    public function testAnonymousPollPrivacyAcrossTheReadModels(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        self::learnerName($u, 'Hidden', 'Voter');
        $db = self::db($t);
        $poll = $db->insert('polls', ['question' => SqlValue::string('Rate us?'), 'status' => SqlValue::string('active'), 'is_anonymous' => SqlValue::int(1)]);
        $option = $db->insert('poll_options', ['poll_id' => SqlValue::int($poll), 'label' => SqlValue::string('SECRET-ANSWER')]);
        $response = $db->insert('poll_responses', ['poll_id' => SqlValue::int($poll), 'user_id' => SqlValue::int($u), 'rating' => SqlValue::int(4), 'submitted_at' => SqlValue::dateTime('2026-09-05 10:00:00')]);
        $db->insert('poll_response_options', ['response_id' => SqlValue::int($response), 'poll_id' => SqlValue::int($poll), 'option_id' => SqlValue::int($option)]);
        $ledger = $this->sourced($t, $u, 5, 'poll', 'poll:' . $poll, 'Poll answered: Rate us?');
        // Overview (admin browsing): masked.
        $overview = $this->activity($t)->recent(10);
        $this->assertSame(['Anonymous', '?', 'slate'], [$overview[0]['learner'], $overview[0]['initials'], $overview[0]['avatar_color']]);
        $this->assertStringNotContainsString('Hidden', json_encode($overview));
        $this->assertStringNotContainsString((string)$u, implode(' ', array_column($overview, 'id')), 'no user id in the item identity');
        // The learner's own Activity: their participation, never the answer.
        $own = json_encode($this->activity($t)->page($u, []));
        $this->assertStringContainsString('Rate us?', $own);
        // Nothing anywhere carries the answer.
        $s = $this->transactions($t);
        $out = fopen('php://memory', 'w+');
        $s->export(TransactionService::normalize([]), $out);
        rewind($out);
        foreach ([$own, json_encode($overview), json_encode($s->page(TransactionService::normalize([]))), json_encode($s->inspect('xp:' . $ledger)), stream_get_contents($out)] as $dto) {
            $this->assertStringNotContainsString('SECRET-ANSWER', $dto);
            $this->assertStringNotContainsString('"rating"', $dto);
        }
        // The reward ledger is the audit record (§23: admins can audit the response record): it keeps the learner.
        $this->assertSame('Hidden Voter', $s->inspect('xp:' . $ledger)['transaction']['learner']);
    }

    public function testInspectNeverClaimsConditionsWithoutAPersistedRecord(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $tx = $this->give($t, $u, 12);
        // An Event Log row for the same learner and event exists, but nothing links it to the ledger row: it is not used.
        self::db($t)->insert('event_log', ['event_name' => SqlValue::string('course.completed'), 'user_id' => SqlValue::int($u), 'result' => SqlValue::string('rewarded'), 'result_detail' => SqlValue::string('Conditions: score >= 80')]);
        (new BadgeService(self::db($t)))->grantManual($u, $this->newBadge($t, 'Inspect Badge'), self::ADMIN, 'x');
        (new AchievementService(self::db($t)))->unlockManual($u, $this->newAchievement($t, 'Inspect Goal'), self::ADMIN, 'x');
        $s = $this->transactions($t);
        foreach ($s->page(TransactionService::normalize([]))['rows'] as $row) {
            $d = $s->inspect($row['key']);
            $this->assertSame([], $d['conditions'], $row['key']);
            $this->assertStringNotContainsString('score >= 80', json_encode($d));
        }
        $this->assertNotNull($s->inspect('xp:' . $tx));
    }

    public function testStreamedSelectsAreTenantScopedToo(): void
    {
        $this->expectException(\Throwable::class);
        self::db(self::A)->selectEach('SELECT id FROM {xp_ledger}', [], static function (): void {
        });
    }

    public function testAnonymousPollIdentityStaysOutOfTheOverview(): void
    {
        $t = self::freshTenant();
        [$u1, $u2] = [self::learner($t, 1), self::learner($t, 2)];
        self::learnerName($u1, 'Secret', 'Voter');
        self::learnerName($u2, 'Open', 'Voter');
        $db = self::db($t);
        $anon = $db->insert('polls', ['question' => SqlValue::string('Anonymous poll?'), 'status' => SqlValue::string('active'), 'is_anonymous' => SqlValue::int(1)]);
        $open = $db->insert('polls', ['question' => SqlValue::string('Open poll?'), 'status' => SqlValue::string('active')]);
        $db->insert('poll_responses', ['poll_id' => SqlValue::int($anon), 'user_id' => SqlValue::int($u1), 'submitted_at' => SqlValue::dateTime('2026-09-03 10:00:00')]);
        $db->insert('poll_responses', ['poll_id' => SqlValue::int($open), 'user_id' => SqlValue::int($u2), 'submitted_at' => SqlValue::dateTime('2026-09-03 09:00:00')]);
        $recent = array_column($this->activity($t)->recent(5), null, 'context');
        $this->assertSame(['Anonymous', '?'], [$recent['Anonymous poll?']['learner'], $recent['Anonymous poll?']['initials']]);
        $this->assertSame('Open Voter', $recent['Open poll?']['learner']);
        $this->assertStringNotContainsString('Secret', json_encode($this->activity($t)->recent(5)));
        $this->assertSame('Anonymous poll?', $this->activity($t)->page($u1, [])['rows'][0]['detail'], 'the learner still sees their own response');
    }

    public function testRecentAndHubComeFromTheSameTenantScopedService(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        self::learnerName($u, 'Hub', 'Learner');
        $ids = [];
        foreach (range(1, 7) as $i) {
            $ids[] = $this->give($t, $u, $i, 'Rule: R' . $i);
            self::at($t, 'xp_ledger', end($ids), 'created_at', '2026-09-0' . $i . ' 10:00:00');
        }
        $this->give(self::B, 2700, 1, 'Rule: Elsewhere');
        $s = $this->activity($t);
        $hub = $s->forLearner($u, 5);
        $page = $s->page($u, []);
        $this->assertSame(array_slice(array_column($page['rows'], 'id'), 0, 5), array_column($hub, 'id'), 'the Hub shows the Activity page\'s latest items');
        $this->assertSame('xp-' . $ids[6], $hub[0]['id'], 'newest first');
        $recent = $s->recent(5);
        $this->assertSame(array_column($hub, 'id'), array_column($recent, 'id'));
        $this->assertNotContains('Rule: Elsewhere', array_column($recent, 'context'));
        $this->assertSame(['Hub Learner', '+7 XP', 'positive', '7 Sep 2026 10:00'], [$recent[0]['learner'], $recent[0]['result'], $recent[0]['result_tone'], $recent[0]['when']]);
    }

    public function testActivityPagingAndSearchRunInTheDatabase(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        foreach (range(1, 23) as $i) {
            $this->give($t, $u, 1, 'Rule: Item ' . $i);
        }
        $this->give($t, $u, 1, 'Rule: 5% bonus');
        $s = $this->activity($t);
        $p = $s->page($u, ['limit' => 10]);
        $this->assertSame([10, 24, 20], [count($p['rows']), $p['total'], $p['nextLimit']]);
        $this->assertSame([500, 10, 10], [$s->page($u, ['limit' => 99999])['limit'], $s->page($u, ['limit' => -5])['limit'], $s->page($u, ['limit' => 'x'])['limit']]);
        $this->assertSame(1, $s->page($u, ['q' => '5%'])['total'], '% is literal');
        $this->assertSame(0, $s->page($u, ['q' => '_tem'])['total'], '_ is literal');
        $this->assertSame(24, $s->page($u, ['q' => '%'])['allTotal']);
    }

    // ================================================================ Overview XP chart

    public function testXpChartBucketsAreGrossAwardsOfTheTenantInLocalDays(): void
    {
        date_default_timezone_set('Europe/London');
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $mon = $this->give($t, $u, 100);
        self::at($t, 'xp_ledger', $mon, 'created_at', '2026-03-16 10:00:00');
        $manual = (new RewardEngine(self::db($t)))->award(RewardRequest::manualAward($u, 50, self::ADMIN, 'Bonus'))->transactionId;
        self::at($t, 'xp_ledger', $manual, 'created_at', '2026-03-17 10:00:00');
        $deduct = (new RewardEngine(self::db($t)))->deduct(RewardRequest::manualDeduction($u, 30, self::ADMIN, 'Fix'))->transactionId;
        self::at($t, 'xp_ledger', $deduct, 'created_at', '2026-03-17 11:00:00');
        $rev = (new RewardEngine(self::db($t)))->reverse($mon, self::ADMIN, 'Oops')->transactionId;
        self::at($t, 'xp_ledger', $rev, 'created_at', '2026-03-17 12:00:00');
        $foreign = $this->give(self::A, 1001, 1000);
        self::at(self::A, 'xp_ledger', $foreign, 'created_at', '2026-03-16 10:00:00');
        $late = $this->give($t, $u, 7);
        self::at($t, 'xp_ledger', $late, 'created_at', '2026-03-29 23:30:00'); // local Mon Mar 30 00:30 BST
        $chart = (new XpChartService(self::db($t), self::terms(), new \DateTimeImmutable('2026-03-18 12:00:00')))->periods();
        $this->assertSame([100, 50, 0, 0, 0, 0, 0], array_column($chart['week']['points'], 'value'), 'gross awards; deductions and reversals are not subtracted; other tenants excluded');
        $this->assertSame(['Mon', '2026-03-16'], [$chart['week']['points'][0]['label'], $chart['week']['points'][0]['date']]);
        $this->assertSame(150, array_sum(array_column($chart['30_days']['points'], 'value')));
        $this->assertSame(150, array_sum(array_column($chart['month']['points'], 'value')));
        $this->assertSame(0, array_sum(array_column($chart['last_week']['points'], 'value')));
        $after = (new XpChartService(self::db($t), self::terms(), new \DateTimeImmutable('2026-04-01 12:00:00')))->periods();
        $this->assertSame(7, $after['week']['points'][0]['value'], 'Mar 29 23:30 UTC is Monday Mar 30 in London (BST)');
        $this->assertSame(0, $after['last_week']['points'][6]['value'], '... not Sunday Mar 29');
        $this->assertSame('XP awarded this week', $chart['week']['title']);
    }

    // ================================================================ Committed reads

    public function testReadsSeeOnlyCommittedData(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $this->give($t, $u, 5);
        $ready = tempnam(sys_get_temp_dir(), 'gmf-read');
        unlink($ready);
        $cmd = [PHP_BINARY, dirname(__DIR__) . '/Support/read-worker.php', self::$connection->kind, self::$connection->name, (string)$t, (string)$u, $ready];
        $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        for ($i = 0; $i < 300 && !file_exists($ready); $i++) {
            usleep(20000);
        }
        $this->assertFileExists($ready, 'the worker holds an uncommitted reward');
        $tx = $this->transactions($t)->page(TransactionService::normalize([]))['total'];
        $act = $this->activity($t)->page($u, [])['total'];
        $dir = $this->directory($t)->profile($u)['xp'];
        $out = stream_get_contents($pipes[1]);
        proc_close($proc);
        @unlink($ready);
        $this->assertSame('rolled back', trim($out));
        $this->assertSame([1, 1, 5], [$tx, $act, $dir], 'uncommitted rows are never read');
    }
}

/** A write-only stream that records the CSV and runs an action once, mid-export. */
final class ExportProbeStream
{
    public static string $buffer = '';
    public static int $after = 0;
    public static bool $fired = false;
    public static string $worker = '';
    /** @var callable|null */
    public static $action = null;
    public $context;

    public function stream_open(string $path, string $mode, int $options, ?string &$opened): bool
    {
        return true;
    }

    public function stream_write(string $data): int
    {
        self::$buffer .= $data;
        if (!self::$fired && substr_count(self::$buffer, "\n") > self::$after) {
            self::$fired = true;
            (self::$action)();
        }
        return strlen($data);
    }

    public function stream_close(): void
    {
    }
}
