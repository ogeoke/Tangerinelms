<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Infrastructure\SqlValue;
use Plugin\Gamification\Reports\ReportCatalog;
use Plugin\Gamification\Repositories\DatabaseClock;
use Plugin\Gamification\Services\AchievementCatalogService;
use Plugin\Gamification\Services\LearnerAdministrationService;
use Plugin\Gamification\Services\LevelCatalogService;
use Plugin\Gamification\Services\TerminologyService;
use Plugin\Gamification\Support\GamificationReportExporter;
use Plugin\Gamification\Support\GamificationReports;

/**
 * M9B1 Reports on real data, one database engine per subclass: the four
 * real reports (Learner Summary, XP / Transactions, Badges & Achievements,
 * Leaderboard) - canonical figures, historical vs current semantics,
 * revocations, manual XP, ranks, dates in both clocks, tenant isolation
 * (Cloud tenants and Enterprise NULL), validation, the learner lookup,
 * exports (parity with the screen, membership snapshot, CSV / Excel safety)
 * and the preview markers of the four reports still on sample data.
 */
abstract class ReportIntegrationTestCase extends M7IntegrationTestCase
{
    private const TODAY = '2026-03-15';

    protected function setUp(): void
    {
        parent::setUp();
        (new \ReflectionProperty(TerminologyService::class, 'current'))->setValue(null, self::terms());
    }

    protected function tearDown(): void
    {
        TerminologyService::reset();
        parent::tearDown();
    }

    private static function terms(): TerminologyService
    {
        return new TerminologyService('XP', 'XP');
    }

    private function catalog(?int $tenant): ReportCatalog
    {
        return new ReportCatalog(self::db($tenant), self::terms());
    }

    /** Validated parameters (asserted valid) for $in, all-time by default. */
    private function params(?int $tenant, array $in): array
    {
        $p = GamificationReports::normalize($in + ['range' => 'custom', 'from' => '2000-01-01', 'to' => '2099-12-31'], $this->catalog($tenant), self::TODAY);
        $this->assertSame([], $p['errors'], 'valid parameters');
        return $p;
    }

    /** One page of a report. */
    private function report(?int $tenant, array $in): array
    {
        return GamificationReports::run($this->params($tenant, $in), $this->catalog($tenant));
    }

    /** Every row of a report, the way an export reads it. */
    private function exported(?int $tenant, array $in): array
    {
        $result = GamificationReports::run($this->params($tenant, $in), $this->catalog($tenant), true);
        return iterator_to_array((static fn() => yield from $result['rows'])(), false);
    }

    private static function col(array $rows, string $key): array
    {
        return array_map(static fn(array $r) => $r[$key], $rows);
    }

    private function admin(?int $tenant): LearnerAdministrationService
    {
        return new LearnerAdministrationService(self::db($tenant), self::terms());
    }

    private function newAchievement(?int $tenant, string $name, int $xp = 0): int
    {
        return (new AchievementCatalogService(self::db($tenant)))->create(['name' => $name, 'description' => 'Goal.', 'icon' => 'trophy', 'type' => 'xp_earned', 'target' => '1000000', 'xp_reward' => (string)$xp, 'badge' => '', 'active' => '1', 'assessment_scope' => 'gamification'], self::ADMIN);
    }

    /**
     * Ada (640: 600 + badge 15 + achievement 25, both revoked), Ben (300, a
     * badge and an achievement), Cy (no XP), Di (400, suspended), the admin
     * (no XP). Returns [ada, ben, cy, di, admin, badgeX, badgeY, goalG, goalH].
     */
    private function standardTenant(int $t): array
    {
        (new LevelCatalogService(self::db($t)))->ensureDefaults();
        [$ada, $ben, $cy, $di, $root] = [self::learner($t, 1), self::learner($t, 2), self::learner($t, 3), self::learner($t, 4), self::learner($t, 9)];
        foreach ([[$ada, 'Ada', 'Alpha'], [$ben, 'Ben', 'Beta'], [$cy, 'Cy', 'Zero'], [$di, 'Di', 'Suspended'], [$root, 'Root', 'Admin']] as [$u, $f, $l]) {
            self::learnerName($u, $f, $l);
        }
        $admin = $this->admin($t);
        $admin->awardXp($ada, 600, 'Mentoring', $root, null);
        $admin->awardXp($ben, 300, 'Helping', $root, null);
        $admin->awardXp($di, 400, 'Before suspension', $root, null);
        self::sql('UPDATE core_user SET valid = 0 WHERE idst = ' . $di);
        $x = $this->newBadge($t, 'Helper', 'Learning', 1, 15);
        $y = $this->newBadge($t, 'Starter', 'Learning', 1, 0);
        $g = $this->newAchievement($t, 'Goal G', 25);
        $h = $this->newAchievement($t, 'Goal H', 0);
        $admin->awardBadge($ada, $x, 'Earned', $root, null);
        $admin->revokeBadge($ada, $x, 'By mistake', $root);
        $admin->awardBadge($ben, $y, 'Earned', $root, null);
        $admin->awardAchievement($ada, $g, 'Earned', $root);
        $admin->revokeAchievement($ada, $g, 'By mistake', $root);
        $admin->awardAchievement($ben, $h, 'Earned', $root);
        return [$ada, $ben, $cy, $di, $root, $x, $y, $g, $h];
    }

    // ================================================================ Learner Summary / Leaderboard

    public function testLearnerSummaryCanonicalFigures(): void
    {
        $t = self::freshTenant();
        [$ada, $ben, $cy, $di, $root] = $this->standardTenant($t);
        $r = $this->report($t, ['report' => 'learner_summary']);
        $this->assertSame(9, $r['total'], 'every Tangerine365 user of the tenant (M8a directory rule), unnamed and zero-XP ones included');
        $rows = $this->exported($t, ['report' => 'learner_summary']);
        $by = array_column($rows, null, 'learner_id');
        $this->assertSame([$ada, $ben, $cy, $di], array_slice(self::col($rows, 'learner_id'), 0, 4), 'ranked first (by rank), then the unranked by id');
        $this->assertSame($root, end($rows)['learner_id']);
        $this->assertSame([1, 2, null, null, null], [$by[$ada]['rank'], $by[$ben]['rank'], $by[$cy]['rank'], $by[$di]['rank'], $by[$root]['rank']], 'zero-XP and suspended learners have no rank');
        $this->assertSame([640, 300, 0, 400, 0], [$by[$ada]['xp'], $by[$ben]['xp'], $by[$cy]['xp'], $by[$di]['xp'], $by[$root]['xp']], 'current balance (the badge and achievement XP were kept on revoke)');
        $this->assertSame([2, 1, 1, 1, 1], [$by[$ada]['level'], $by[$ben]['level'], $by[$cy]['level'], $by[$di]['level'], $by[$root]['level']], 'current level; no state row = the level of a 0 balance');
        $this->assertSame('Unnamed learner', $by[self::learner($t, 5)]['learner']);
        $this->assertSame([1, 1], [$by[$ada]['badges'], $by[$ben]['badges']], 'Badges earned: historical grants, the revoked one included');
        $this->assertSame([1, 1], [$by[$ada]['achievements'], $by[$ben]['achievements']], 'Achievements earned: historical unlocks, the revoked one included');
        $this->assertSame([0, 0], [$by[$ada]['streak'], $by[$ada]['longest_streak']], 'no qualifying activity: 0 (Streak Tracking S5)');
        $this->assertSame('Ada Alpha', $by[$ada]['learner']);
        // Sort, status, level and learner filters, search.
        $this->assertSame([$ada, $di, $ben], array_slice(self::col($this->report($t, ['report' => 'learner_summary', 'sort' => 'xp', 'dir' => 'desc'])['rows'], 'learner_id'), 0, 3));
        $this->assertSame([$di], self::col($this->report($t, ['report' => 'learner_summary', 'status' => 'Inactive'])['rows'], 'learner_id'));
        $explorer = (string)(new \Plugin\Gamification\Repositories\LevelRepository(self::db($t)))->activeLadder()[1]['id'];
        $this->assertSame([$ada], self::col($this->report($t, ['report' => 'learner_summary', 'level' => $explorer])['rows'], 'learner_id'));
        $this->assertSame([$ben], self::col($this->report($t, ['report' => 'learner_summary', 'learner' => (string)$ben])['rows'], 'learner_id'));
        $this->assertSame([$ben], self::col($this->report($t, ['report' => 'learner_summary', 'q' => 'beta'])['rows'], 'learner_id'));
        // Current XP is the balance: a deduction lowers it (lifetime earned XP would not).
        $this->admin($t)->deductXp($ben, 50, 'Correction', $root, null);
        $this->assertSame(250, $this->report($t, ['report' => 'learner_summary', 'learner' => (string)$ben])['rows'][0]['xp']);
    }

    public function testLeaderboardHeldBadgesPeriodsAndTies(): void
    {
        $t = self::freshTenant();
        [$ada, $ben, , $di] = $this->standardTenant($t);
        $r = $this->report($t, ['report' => 'leaderboard']);
        $this->assertSame([$ada, $ben], self::col($r['rows'], 'learner_id'), 'eligible board only: no suspended, no zero-XP learner');
        $this->assertSame([1, 2], self::col($r['rows'], 'rank'));
        $this->assertSame([640, 300], self::col($r['rows'], 'xp'));
        $this->assertSame([0, 1], self::col($r['rows'], 'badges'), 'Badges held: the revoked badge is not held');
        $this->assertSame(0, $r['rows'][0]['streak'], 'no qualifying activity (Streak Tracking S5)');
        // The same learner on Learner Summary keeps the historical count.
        $summary = array_column($this->report($t, ['report' => 'learner_summary'])['rows'], null, 'learner_id');
        $this->assertSame(1, $summary[$ada]['badges']);
        // Ties share a rank (1, 2, 2, 4); a search keeps the whole-board rank.
        $u5 = self::learner($t, 5);
        $u6 = self::learner($t, 6);
        self::learnerName($u5, 'Eve', 'Tie');
        self::learnerName($u6, 'Fay', 'Tie');
        $this->admin($t)->awardXp($u5, 300, 'Tie', self::learner($t, 9), null);
        $this->admin($t)->awardXp($u6, 100, 'Last', self::learner($t, 9), null);
        $board = $this->report($t, ['report' => 'leaderboard']);
        $this->assertSame([1, 2, 2, 4], self::col($board['rows'], 'rank'));
        $this->assertSame([2, 4], self::col($this->report($t, ['report' => 'leaderboard', 'q' => 'tie'])['rows'], 'rank'), 'search narrows without renumbering');
        $this->assertSame([4, 2, 2, 1], self::col($this->report($t, ['report' => 'leaderboard', 'sort' => 'rank', 'dir' => 'desc'])['rows'], 'rank'));
        // Period boards: net applied XP of the period (a deduction lowers it), not the balance.
        $this->admin($t)->deductXp($ada, 100, 'Correction', self::learner($t, 9), null);
        $month = array_column($this->report($t, ['report' => 'leaderboard', 'period' => 'month'])['rows'], 'xp', 'learner_id');
        $this->assertSame(540, $month[$ada], 'this month: 600 + 15 + 25 - 100 (all made now)');
        self::sql('UPDATE ' . \Plugin\Gamification\Infrastructure\Db::table('xp_ledger') . ' SET created_at = ' . self::lit('2000-01-01 00:00:00') . ' WHERE user_id = ' . $ben);
        $week = array_column($this->report($t, ['report' => 'leaderboard', 'period' => 'week'])['rows'], 'xp', 'learner_id');
        $this->assertArrayNotHasKey($ben, $week, 'XP earned before the period is not on the period board');
        $all = array_column($this->report($t, ['report' => 'leaderboard'])['rows'], 'xp', 'learner_id');
        $this->assertSame([540, 300], [$all[$ada], $all[$ben]], 'all time: the current balance');
    }

    // ================================================================ Badges & Achievements / Transactions

    public function testBadgesAndAchievementsKeepRevokedHistory(): void
    {
        $t = self::freshTenant();
        [$ada, $ben, , , , $x, , $g] = $this->standardTenant($t);
        $rows = $this->report($t, ['report' => 'badges_achievements', 'sort' => 'learner', 'dir' => 'asc'])['rows'];
        $this->assertCount(4, $rows);
        $ada = array_values(array_filter($rows, static fn($r) => $r['learner'] === 'Ada Alpha'));
        $this->assertSame([['Achievement', 'Goal G', 25, 'Revoked'], ['Badge', 'Helper', 15, 'Revoked']],
            array_map(static fn($r) => [$r['item_type'], $r['item'], $r['xp'], $r['status']], self::sortBy($ada, 'item_type')),
            'revoked awards stay listed with the XP actually paid');
        $ben = array_values(array_filter($rows, static fn($r) => $r['learner'] === 'Ben Beta'));
        $this->assertSame(['Earned', 'Earned'], self::col($ben, 'status'));
        $this->assertSame([null, null], self::col($ben, 'xp'), 'no XP paid, none shown (not the catalog value)');
        $this->assertSame('Common', self::sortBy($ben, 'item_type')[1]['rarity']);
        // A later change of the badge's configured reward does not rewrite history.
        self::sql('UPDATE ' . \Plugin\Gamification\Infrastructure\Db::table('badges') . ' SET xp_reward = 999 WHERE id = ' . $x);
        $this->assertSame([15], self::col($this->report($t, ['report' => 'badges_achievements', 'item' => 'badge:' . $x])['rows'], 'xp'));
        $this->assertCount(2, $this->report($t, ['report' => 'badges_achievements', 'item_type' => 'badge'])['rows']);
        $this->assertSame(['Goal G'], self::col($this->report($t, ['report' => 'badges_achievements', 'item' => 'achievement:' . $g])['rows'], 'item'));
        $this->assertSame(['Helper', 'Goal G'], self::col($this->report($t, ['report' => 'badges_achievements', 'q' => 'alpha', 'sort' => 'item', 'dir' => 'desc'])['rows'], 'item'));
        $this->assertSame(['Revoked', 'Revoked', 'Earned', 'Earned'], self::col($this->report($t, ['report' => 'badges_achievements', 'sort' => 'status', 'dir' => 'desc'])['rows'], 'status'));
    }

    public function testTransactionsReuseTheTransactionsStream(): void
    {
        $t = self::freshTenant();
        [$ada, $ben, , , $root] = $this->standardTenant($t);
        $this->admin($t)->deductXp($ben, 50, 'Correction', $root, null);
        $all = $this->report($t, ['report' => 'xp_transactions']);
        $refs = self::col($all['rows'], 'reference');
        $this->assertSame(10, $all['total'], '4 manual XP + 2 rewards (badge, achievement) + 2 badge grants + 2 unlocks');
        $this->assertSame([], array_filter($refs, static fn($r) => !preg_match('/^(TX|BDG|ACH)-\d+$/', $r)), 'M8a reference format');
        $manual = $this->report($t, ['report' => 'xp_transactions', 'event_type' => 'manual_adjustment', 'sort' => 'amount', 'dir' => 'asc']);
        $this->assertSame([-50, 300, 400, 600], self::col($manual['rows'], 'amount'), 'manual awards and deductions, signed applied XP');
        $this->assertSame(['Manual adjustment'], array_values(array_unique(self::col($manual['rows'], 'source'))));
        $revoked = $this->report($t, ['report' => 'xp_transactions', 'tx_status' => 'revoked']);
        $this->assertSame(['Revoked', 'Revoked'], self::col($revoked['rows'], 'tx_status'));
        $this->assertEqualsCanonicalizing(['Badge', 'Achievement'], self::col($revoked['rows'], 'reward_type'));
        $this->assertSame(['Badge reward'], self::col($this->report($t, ['report' => 'xp_transactions', 'event_type' => 'badge_reward'])['rows'], 'source'));
        $this->assertSame(2, $this->report($t, ['report' => 'xp_transactions', 'transaction_type' => 'achievement'])['total']);
        $this->assertSame([-50, 300], self::col($this->report($t, ['report' => 'xp_transactions', 'learner' => (string)$ben, 'transaction_type' => 'xp', 'sort' => 'amount', 'dir' => 'asc'])['rows'], 'amount'), 'Ben: his award and deduction only (his badge and achievement paid no XP)');
        $this->assertSame(0, $this->report($t, ['report' => 'xp_transactions', 'event_type' => 'progress'])['total'], 'all unlocks here were manual');
        // The same source / type / status combination the Transactions page itself would return.
        $this->assertSame(1, $this->report($t, ['report' => 'xp_transactions', 'event_type' => 'manual_award', 'transaction_type' => 'badge', 'tx_status' => 'revoked'])['total']);
    }

    // ================================================================ dates

    public function testDateRangesUseLmsLocalDaysInBothClocks(): void
    {
        $t = self::freshTenant();
        (new LevelCatalogService(self::db($t)))->ensureDefaults();
        $u = self::learner($t, 1);
        self::learnerName($u, 'Dana', 'Dates');
        $db = self::db($t);
        $challenge = $db->insert('challenges', ['title' => SqlValue::string('Run'), 'challenge_type' => SqlValue::string('activity'), 'status' => SqlValue::string('active')]);
        // LMS-local rows: the first second of the range, the last second, and one second either side.
        $edges = ['2026-02-28 23:59:59' => false, '2026-03-01 00:00:00' => true, '2026-03-31 23:59:59' => true, '2026-04-01 00:00:00' => false];
        $i = 0;
        foreach ($edges as $at => $in) {
            $i++;
            $user = self::learner($t, 1 + $i);
            $db->insert('challenge_participants', ['challenge_id' => SqlValue::int($challenge), 'user_id' => SqlValue::int($user), 'progress' => SqlValue::int(1),
                'joined_at' => SqlValue::dateTime(new \DateTimeImmutable($at)), 'completed_at' => SqlValue::dateTime(new \DateTimeImmutable($at))]);
            $quiz = $this->quiz($t, 'Quiz ' . $i);
            $this->attempt($t, $quiz, $user, 1, 90, true);
            self::sql('UPDATE ' . \Plugin\Gamification\Infrastructure\Db::table('quiz_attempts') . ' SET submitted_at = ' . self::lit($at) . ' WHERE user_id = ' . $user);
            $this->pollResponse($t, $user, 'Named ' . $i);
            self::sql('UPDATE ' . \Plugin\Gamification\Infrastructure\Db::table('poll_responses') . ' SET submitted_at = ' . self::lit($at) . ' WHERE user_id = ' . $user);
            $badge = $this->newBadge($t, 'Edge ' . $i);
            $this->admin($t)->awardBadge($user, $badge, 'Edge', self::learner($t, 9), null);
            self::sql('UPDATE ' . \Plugin\Gamification\Infrastructure\Db::table('user_badges') . ' SET awarded_at = ' . self::lit($at) . ' WHERE user_id = ' . $user);
            // A ledger row at the same LMS-local instant, stored on the database clock.
            $this->award($t, $user, 10 * $i);
            $dbAt = (new DatabaseClock($db))->toDatabase(new \DateTimeImmutable($at))->format('Y-m-d H:i:s');
            self::sql('UPDATE ' . \Plugin\Gamification\Infrastructure\Db::table('xp_ledger') . ' SET created_at = ' . self::lit($dbAt) . ' WHERE user_id = ' . $user);
        }
        $march = ['range' => 'custom', 'from' => '2026-03-01', 'to' => '2026-03-31'];
        $summary = array_column($this->report($t, ['report' => 'learner_summary'] + $march)['rows'], null, 'learner_id');
        $inside = [self::learner($t, 3), self::learner($t, 4)];
        foreach ([2, 3, 4, 5] as $n) {
            $user = self::learner($t, $n);
            $expected = in_array($user, $inside, true) ? 1 : 0;
            $this->assertSame([$expected, $expected, $expected], [$summary[$user]['challenges'], $summary[$user]['quizzes'], $summary[$user]['polls']], 'learner ' . $n);
        }
        $this->assertSame(4, $summary[self::learner($t, 2)]['badges'] + $summary[self::learner($t, 3)]['badges'] + $summary[self::learner($t, 4)]['badges'] + $summary[self::learner($t, 5)]['badges'], 'Badges earned are all-time');
        $this->assertEqualsCanonicalizing($inside, self::col($this->report($t, ['report' => 'badges_achievements'] + $march)['rows'], 'learner_id'));
        $tx = $this->report($t, ['report' => 'xp_transactions', 'transaction_type' => 'xp'] + $march);
        $this->assertEqualsCanonicalizing([20, 30], self::col($tx['rows'], 'amount'), 'database-clock rows filtered on the same LMS-local days');
        // Anonymous polls are never attributed to a learner.
        $anon = $db->insert('polls', ['question' => SqlValue::string('Anonymous'), 'status' => SqlValue::string('active'), 'is_anonymous' => SqlValue::int(1)]);
        $db->insert('poll_responses', ['poll_id' => SqlValue::int($anon), 'user_id' => SqlValue::int(self::learner($t, 3)), 'submitted_at' => SqlValue::dateTime(new \DateTimeImmutable('2026-03-10 10:00:00'))]);
        $this->assertSame(1, array_column($this->report($t, ['report' => 'learner_summary'] + $march)['rows'], 'polls', 'learner_id')[self::learner($t, 3)]);
    }

    // ================================================================ tenants

    public function testEveryReportIsTenantScopedIncludingEnterprise(): void
    {
        $a = self::freshTenant();
        $b = self::freshTenant();
        [$adaA, , , , , $badgeA] = $this->standardTenant($a);
        [$adaB, , , , , $badgeB] = $this->standardTenant($b);
        // Enterprise (tenant_id IS NULL): users 61..69.
        (new LevelCatalogService(self::db(null)))->ensureDefaults();
        self::learnerName(61, 'Ent', 'Learner');
        $this->admin(null)->awardXp(61, 70, 'Enterprise', 69, null);
        $ownLearners = static fn(array $ids, int $tenant): bool => $ids === array_values(array_filter($ids, static fn($id) => $id === null || intdiv((int)$id, 10) === $tenant));
        foreach (GamificationReports::definitions() as $report => $def) {
            if (!ReportCatalog::isReal($report)) {
                continue;
            }
            foreach ([$a, $b] as $tenant) {
                $this->assertTrue($ownLearners(self::col($this->exported($tenant, ['report' => $report]), 'learner_id'), $tenant), $report . ' / tenant ' . $tenant);
            }
            $enterprise = self::col($this->exported(null, ['report' => $report]), 'learner_id');
            $this->assertNotContains($adaA, $enterprise, $report . ' / Enterprise');
            $this->assertNotContains($adaB, $enterprise, $report . ' / Enterprise');
        }
        $this->assertContains(61, self::col($this->exported(null, ['report' => 'leaderboard']), 'learner_id'), 'Enterprise NULL works end to end');
        $this->assertSame([70], self::col($this->exported(null, ['report' => 'xp_transactions', 'learner' => '61']), 'amount'));
        // Rows ANOTHER tenant holds on the same learner id - tenant B rows on A's Ada, tenant A rows on Enterprise
        // learner 61 - are kept out by the tenant predicates alone: A's and Enterprise's reports do not change.
        // (A tenant's own rows on a learner it cannot see read "Unknown learner" - M8a - and are left out here.)
        $snapshot = fn(?int $tenant): array => array_map(fn(string $r) => json_encode(array_values(array_filter($this->exported($tenant, ['report' => $r]), static fn($row) => $row['learner_id'] !== null))), ReportCatalog::REAL);
        [$beforeA, $beforeE] = [$snapshot($a), $snapshot(null)];
        $goal = static fn(int $tenant): int => (int)self::db($tenant)->scalar('SELECT MIN(id) AS n FROM {achievements} WHERE {tenant}');
        $table = static fn(string $t): string => \Plugin\Gamification\Infrastructure\Db::table($t);
        foreach ([[$b, $adaA, $badgeB, $goal($b)], [$a, 61, $badgeA, $goal($a)]] as [$owner, $user, $badge, $achievement]) {
            $at = self::lit('2026-03-10 10:00:00');
            self::sql('INSERT INTO ' . $table('user_badges') . " (tenant_id, user_id, badge_id, awarded_at, source_type, grant_seq) VALUES ($owner, $user, $badge, $at, " . self::lit('manual') . ', 7)');
            self::sql('INSERT INTO ' . $table('user_achievements') . " (tenant_id, achievement_id, user_id, current_progress, unlocked_at) VALUES ($owner, $achievement, $user, 1, $at)");
            self::sql('INSERT INTO ' . $table('xp_ledger') . " (tenant_id, user_id, entry_type, amount, applied_amount, balance_after, source_type, created_at) VALUES ($owner, $user, "
                . self::lit('award') . ', 5000, 5000, 5000, ' . self::lit('rule') . ", $at)");
            self::sql('INSERT INTO ' . $table('user_state') . " (tenant_id, user_id, xp_total, xp_earned_total) VALUES ($owner, $user, 5000, 5000)");
        }
        // Even an inconsistent row - B's grant pointing at A's badge - stays out of A's reports (each table's own predicate).
        self::sql('INSERT INTO ' . $table('user_badges') . " (tenant_id, user_id, badge_id, awarded_at, source_type, grant_seq) VALUES ($b, $adaA, $badgeA, " . self::lit('2026-03-10 10:00:00') . ', ' . self::lit('manual') . ', 8)');
        // ...and tenant A's OWN rows pointing at tenant B's badge / achievement (every referenced object carries its own predicate).
        self::sql('INSERT INTO ' . $table('user_badges') . " (tenant_id, user_id, badge_id, awarded_at, source_type, grant_seq) VALUES ($a, $adaA, $badgeB, " . self::lit('2026-03-10 10:00:00') . ', ' . self::lit('manual') . ', 9)');
        self::sql('INSERT INTO ' . $table('user_achievements') . " (tenant_id, achievement_id, user_id, current_progress, unlocked_at) VALUES ($a, " . $goal($b) . ", $adaA, 1, " . self::lit('2026-03-10 10:00:00') . ')');
        $this->assertSame($beforeA, $snapshot($a), 'tenant A: another tenant\'s rows on its learner never count');
        $txA = $this->report($a, ['report' => 'xp_transactions']);
        $this->assertSame(count($this->exported($a, ['report' => 'xp_transactions'])), $txA['total'], 'the record count never includes a row pointing at another tenant\'s object');
        $this->assertSame($beforeE, $snapshot(null), 'Enterprise: a Cloud tenant\'s rows on its learner never count');
        // Tenant B sees its own rows, but not A's learner behind them (no name, no board place).
        $awardsB = array_values(array_filter($this->exported($b, ['report' => 'badges_achievements']), static fn($r) => $r['learner_id'] === null));
        $this->assertSame(['Unknown learner', 'Unknown learner'], self::col($awardsB, 'learner'));
        $this->assertNotContains($adaA, self::col($this->exported($b, ['report' => 'leaderboard']), 'learner_id'));
        // Another tenant's learner, level, badge or achievement is refused - never widened to "all".
        $levelB = (string)(new \Plugin\Gamification\Repositories\LevelRepository(self::db($b)))->activeLadder()[0]['id'];
        foreach ([['report' => 'learner_summary', 'learner' => (string)$adaB], ['report' => 'learner_summary', 'level' => $levelB],
                     ['report' => 'badges_achievements', 'item' => 'badge:' . $badgeB], ['report' => 'xp_transactions', 'learner' => '61']] as $in) {
            $p = GamificationReports::normalize($in, $this->catalog($a), self::TODAY);
            $this->assertNotSame([], $p['errors'], json_encode($in));
        }
        $this->assertSame([], GamificationReports::normalize(['report' => 'badges_achievements', 'item' => 'badge:' . $badgeA], $this->catalog($a), self::TODAY)['errors']);
    }

    // ================================================================ validation, security, lookup

    public function testParametersAreValidatedStrictly(): void
    {
        $t = self::freshTenant();
        $this->standardTenant($t);
        $c = $this->catalog($t);
        $errors = static fn(array $in): array => GamificationReports::normalize($in, $c, self::TODAY)['errors'];
        $this->assertNotSame([], $errors(['report' => 'learner_summary', 'range' => 'custom', 'from' => '2026-02-30', 'to' => '2026-03-31']), 'impossible date');
        $this->assertNotSame([], $errors(['report' => 'learner_summary', 'range' => 'custom', 'from' => '2026-03-01']), 'missing end');
        $this->assertNotSame([], $errors(['report' => 'learner_summary', 'range' => 'custom', 'from' => '03/01/2026', 'to' => '2026-03-31']), 'not Y-m-d');
        $this->assertNotSame([], $errors(['report' => 'learner_summary', 'range' => 'yesterday']), 'unknown preset');
        $this->assertNotSame([], $errors(['report' => 'tenant_dump']), 'unknown report');
        $this->assertNotSame([], $errors(['report' => 'xp_transactions', 'event_type' => 'skipped']), 'Skipped is not a transaction status / source');
        $this->assertNotSame([], $errors(['report' => 'xp_transactions', 'tx_status' => 'skipped']));
        $this->assertNotSame([], $errors(['report' => 'learner_summary', 'learner' => '1 OR 1=1']));
        $this->assertNotSame([], $errors(['report' => 'leaderboard', 'period' => 'last_year']));
        $ok = GamificationReports::normalize(['report' => 'learner_summary', 'range' => 'custom', 'from' => '2026-03-31', 'to' => '2026-03-01', 'sort' => 'u.idst; DROP', 'dir' => 'sideways', 'page' => '99999999', 'tenant_id' => '99'], $c, self::TODAY);
        $this->assertSame([[], '2026-03-01', '2026-03-31', 'rank', 'asc', 1000000], [$ok['errors'], $ok['from'], $ok['to'], $ok['sort'], $ok['dir'], $ok['page']], 'a reversed range is swapped; sort, direction and page are whitelisted / clamped');
        $this->assertSame(['today', '2026-03-15', '2026-03-15'], [($p = GamificationReports::normalize(['report' => 'learner_summary', 'range' => 'today'], $c, self::TODAY))['range'], $p['from'], $p['to']]);
        $r = GamificationReports::run($ok, $c);
        $this->assertSame([9, 1], [$r['total'], $r['page']], 'an oversized page clamps to the last');
        $this->expectException(\InvalidArgumentException::class);
        GamificationReports::run(GamificationReports::normalize(['report' => 'learner_summary', 'level' => '999999'], $c, self::TODAY), $c);
    }

    public function testSearchTreatsWildcardsLiterally(): void
    {
        $t = self::freshTenant();
        $this->standardTenant($t);
        foreach (['learner_summary', 'badges_achievements', 'xp_transactions', 'leaderboard'] as $report) {
            $this->assertSame(0, $this->report($t, ['report' => $report, 'q' => '%'])['total'], $report . ': "%" is not a wildcard');
            $this->assertSame(0, $this->report($t, ['report' => $report, 'q' => '_'])['total'], $report . ': "_" is not a wildcard');
        }
        self::learnerName(self::learner($t, 5), 'Per%cent', 'Under_score');
        $this->assertSame(1, $this->report($t, ['report' => 'learner_summary', 'q' => 'per%c'])['total']);
        $this->assertSame(1, $this->report($t, ['report' => 'learner_summary', 'q' => 'under_s'])['total']);
        $this->assertSame(0, $this->report($t, ['report' => 'learner_summary', 'q' => 'Ad_'])['total'], '"_" matches only an underscore');
    }

    public function testLearnerLookupIsBoundedAndSafe(): void
    {
        $t = self::freshTenant();
        $this->standardTenant($t);
        $other = self::freshTenant();
        self::learnerName(self::learner($other, 1), 'Ada', 'Elsewhere');
        self::learnerName(self::learner($t, 6), 'Anon', 'System');
        self::sql("UPDATE core_user SET userid = '/Anonymous' WHERE idst = " . self::learner($t, 6));
        $c = $this->catalog($t);
        $this->assertSame([], $c->learnerLookup('a'), 'at least 2 characters');
        $hits = $c->learnerLookup('ada');
        $this->assertSame([['id' => self::learner($t, 1), 'name' => 'Ada Alpha']], $hits, 'this tenant only; id and display name only');
        $this->assertSame([], $c->learnerLookup('anon'), '/Anonymous is never offered');
        $this->assertSame([], $c->learnerLookup('%%'), 'wildcards are literal');
        $byEmail = $c->learnerLookup('example.test');
        $this->assertNotSame([], $byEmail, 'the directory search matches e-mails');
        foreach ($byEmail as $hit) {
            $this->assertSame(['id', 'name'], array_keys($hit), 'no e-mail or username in a lookup result');
            $this->assertStringNotContainsString('@', $hit['name']);
        }
        foreach (range(1, 8) as $i) {
            self::learnerName(self::learner($other, $i), 'Many', 'Learner ' . $i);
        }
        $this->assertLessThanOrEqual(ReportCatalog::LOOKUP_LIMIT, count($this->catalog($other)->learnerLookup('many')));
        $this->assertNull($c->learnerName(self::learner($other, 1)), 'a foreign learner has no name here');
    }

    // ================================================================ exports

    public function testExportsMatchTheScreenAndAreSafe(): void
    {
        $t = self::freshTenant();
        [$ada] = $this->standardTenant($t);
        self::learnerName($ada, '=HYPERLINK("http://x")', "Comma, \"Quote\"\nLine");
        foreach (['learner_summary', 'xp_transactions', 'badges_achievements', 'leaderboard'] as $report) {
            $pages = [];
            for ($page = 1, $r = null; $r === null || $page <= $r['pages']; $page++) {
                $r = $this->report($t, ['report' => $report, 'page' => (string)$page]);
                $pages = array_merge($pages, $r['rows']);
            }
            $this->assertSame($pages, $this->exported($t, ['report' => $report]), $report . ': the export has exactly the screen\'s rows, in order');
        }
        $result = GamificationReports::run($this->params($t, ['report' => 'learner_summary']), $this->catalog($t), true);
        $out = fopen('php://memory', 'w+');
        GamificationReportExporter::csv($result, $out);
        rewind($out);
        $this->assertSame("\xEF\xBB\xBF", fread($out, 3));
        $header = fgetcsv($out, null, ',', '"', '');
        $this->assertSame(['Rank', 'Learner', 'Level', 'Current XP', 'Badges earned', 'Achievements earned', 'Challenges', 'Quizzes', 'Polls', 'Current streak (days)', 'Longest streak (days)'], $header);
        $first = fgetcsv($out, null, ',', '"', '');
        $this->assertSame("'=HYPERLINK(\"http://x\") Comma, \"Quote\"\nLine", $first[1], 'formula neutralised; comma, quote and newline survive quoting');
        $this->assertSame(['1', '640', '0', '0'], [$first[0], $first[3], $first[9], $first[10]], 'streaks export as plain numbers (S5)');
        $unranked = null;
        while (($line = fgetcsv($out, null, ',', '"', '')) !== false) {
            $unranked = $line;
        }
        $this->assertSame('', $unranked[0], 'an unranked learner exports no rank');
        foreach (["\tTab", "\rCr", '+1', '-1', '@x'] as $v) {
            $this->assertSame("'" . $v, GamificationReportExporter::safe($v));
        }
        // Excel: inline strings, stored exactly as shown - no apostrophe.
        $xlsx = GamificationReportExporter::xlsx(GamificationReports::run($this->params($t, ['report' => 'learner_summary']), $this->catalog($t), true), ['Report' => 'Learner Summary']);
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($xlsx));
        $sheet = (string)$zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        @unlink($xlsx);
        $this->assertStringContainsString('t="inlineStr"><is><t xml:space="preserve">=HYPERLINK(&quot;http://x&quot;)', $sheet);
        $this->assertStringNotContainsString("'=HYPERLINK", $sheet);
        $this->assertStringNotContainsString('Not tracked yet', $sheet, 'streaks are real (S5)');
        $this->assertSame(1, substr_count($sheet, '<autoFilter '));
    }

    public function testAnExportKeepsTheMembershipItStartedWith(): void
    {
        $t = self::freshTenant();
        [$ada] = $this->standardTenant($t);
        foreach (['learner_summary', 'xp_transactions', 'badges_achievements', 'leaderboard'] as $report) {
            $before = count($this->exported($t, ['report' => $report]));
            $rows = GamificationReports::run($this->params($t, ['report' => $report]), $this->catalog($t), true)['rows'];
            $n = 0;
            foreach ($rows as $row) {
                if ($n++ === 0) {
                    // Rows created while the export streams: a new learner on the board, a new transaction, a new grant.
                    $late = self::learner($t, 7);
                    $this->admin($t)->awardXp($late, 5000, 'Late', self::learner($t, 9), null);
                    $badge = $this->newBadge($t, 'Late badge ' . $report);
                    $this->admin($t)->awardBadge($ada, $badge, 'Late', self::learner($t, 9), null);
                }
            }
            $this->assertSame($before, $n, $report . ': rows created during the export are not added');
        }
    }

    /**
     * Anonymous poll privacy (final M9 decision): responses are anonymous,
     * reward transactions stay auditable. The XP ledger names who received
     * XP for answering; no report - screen, CSV or Excel - ever carries the
     * answer, and Learner Summary never attributes the participation.
     */
    public function testAnonymousPollRewardsStayAuditableButAnswersNeverAppear(): void
    {
        $t = self::freshTenant();
        (new LevelCatalogService(self::db($t)))->ensureDefaults();
        $u = self::learner($t, 1);
        self::learnerName($u, 'John', 'Doe');
        $db = self::db($t);
        $poll = $db->insert('polls', ['question' => SqlValue::string('Anonymous Employee Survey'), 'status' => SqlValue::string('active'), 'is_anonymous' => SqlValue::int(1)]);
        $option = $db->insert('poll_options', ['poll_id' => SqlValue::int($poll), 'label' => SqlValue::string('Strongly disagree')]);
        $response = $db->insert('poll_responses', ['poll_id' => SqlValue::int($poll), 'user_id' => SqlValue::int($u), 'rating' => SqlValue::int(2),
            'submitted_at' => SqlValue::dateTime(new \DateTimeImmutable('2026-03-10 10:00:00'))]);
        $db->insert('poll_response_options', ['response_id' => SqlValue::int($response), 'poll_id' => SqlValue::int($poll), 'option_id' => SqlValue::int($option)]);
        (new \Plugin\Gamification\Services\RewardEngine($db))->award(\Plugin\Gamification\Rewards\RewardRequest::automaticAward($u, 50,
            \Plugin\Gamification\Rewards\IdempotencyKey::forEvent('poll.completed', $u, 'poll', 'poll:' . $poll), 'Poll answered: Anonymous Employee Survey'));
        // The administrative ledger identifies who received the XP.
        $tx = $this->report($t, ['report' => 'xp_transactions', 'event_type' => 'poll']);
        $this->assertSame([['John Doe', 'Poll', 50]], array_map(static fn($r) => [$r['learner'], $r['source'], $r['amount']], $tx['rows']));
        // ...but the response never reaches a report: no answer, option or rating, on screen or in an export.
        foreach (ReportCatalog::REAL as $report) {
            $p = $this->params($t, ['report' => $report]);
            $outputs = [json_encode($this->report($t, ['report' => $report])['rows'])];
            $out = fopen('php://memory', 'w+');
            GamificationReportExporter::csv(GamificationReports::run($p, $this->catalog($t), true), $out);
            rewind($out);
            $outputs[] = stream_get_contents($out);
            $xlsx = GamificationReportExporter::xlsx(GamificationReports::run($p, $this->catalog($t), true), ['Report' => $report]);
            $zip = new \ZipArchive();
            $zip->open($xlsx);
            $outputs[] = (string)$zip->getFromName('xl/worksheets/sheet1.xml');
            $zip->close();
            @unlink($xlsx);
            foreach ($outputs as $o) {
                $this->assertStringNotContainsString('Strongly disagree', $o, $report);
                $this->assertStringNotContainsString('"rating"', $o, $report);
            }
        }
        // Learner Summary never attributes anonymous participation.
        $this->assertSame(0, $this->report($t, ['report' => 'learner_summary', 'learner' => (string)$u])['rows'][0]['polls']);
    }

    /**
     * Engagement "Courses" on a Tangerine365 without a course tenant column (the
     * real Enterprise schema): Tangerine365's own completions (status 2, completion
     * date in the range, database clock) of the tenant's learners, once per
     * course, whether or not Gamification rewarded them.
     */
    public function testEngagementCountsTangerine365CourseCompletionsWithoutACourseTenantColumn(): void
    {
        $t = self::freshTenant();
        [$a, $b] = [self::learner($t, 1), self::learner($t, 2)];
        $clock = new DatabaseClock(self::db($t));
        $db = static fn(string $local): string => self::lit($clock->toDatabase(new \DateTimeImmutable($local))->format('Y-m-d H:i:s'));
        foreach ([1, 2, 3] as $i) {
            self::sql('INSERT INTO learning_course (idCourse, name) VALUES (' . ($t * 10 + $i) . ', ' . self::lit('Course ' . $i) . ')');
        }
        $enrol = static fn(int $u, int $c, int $status, ?string $done) => self::sql('INSERT INTO learning_courseuser (idUser, idCourse, level, date_inscr, date_complete, status, waiting) VALUES ('
            . $u . ', ' . $c . ', 3, NULL, ' . ($done === null ? 'NULL' : $db($done)) . ', ' . $status . ', 0)');
        $enrol($a, $t * 10 + 1, 2, '2026-03-01 00:00:00');
        $enrol($a, $t * 10 + 2, 2, '2026-04-01 00:00:00');
        $enrol($a, $t * 10 + 3, 1, '2026-03-15 10:00:00'); // in progress again, with an old completion date: status decides
        $enrol($b, $t * 10 + 1, 2, '2026-03-31 23:59:59');
        $enrol($b, $t * 10 + 2, 2, null); // completed without a recorded date: cannot be placed in a range
        $rows = array_column($this->exported($t, ['report' => 'engagement', 'range' => 'custom', 'from' => '2026-03-01', 'to' => '2026-03-31']), 'courses', 'learner_id');
        $this->assertSame([1, 1], [$rows[$a], $rows[$b]]);
    }

    public function testEveryReportIsRealAndUnmarked(): void
    {
        $t = self::freshTenant();
        $this->standardTenant($t);
        $this->assertSame(array_keys(GamificationReports::definitions()), array_values(array_intersect(array_keys(GamificationReports::definitions()), ReportCatalog::REAL)), 'all eight reports are real (M9B2)');
        foreach (GamificationReports::definitions() as $report => $def) {
            $r = $this->report($t, ['report' => $report]);
            $this->assertArrayNotHasKey('preview', $def, $report);
            $this->assertArrayNotHasKey('preview', $r, $report);
            $this->assertArrayNotHasKey('Data', $r['filters_applied'], $report . ': no "Preview data" line');
            $this->assertStringNotContainsString('preview', GamificationReportExporter::filename($r, 'csv'), $report . ': no -preview-data file name');
            $this->assertNotContains('department', array_column($def['columns'], 0), $report);
            $this->assertNotContains('department', $def['filters'], $report);
        }
    }

    // ================================================================ helpers

    private static function lit(string $at): string
    {
        return "'" . $at . "'";
    }

    private static function sortBy(array $rows, string $key): array
    {
        usort($rows, static fn($a, $b) => strcmp((string)$a[$key], (string)$b[$key]));
        return $rows;
    }
}
