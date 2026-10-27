<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Admin\LeaderboardConfigHandler;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\RequestGuard;
use Plugin\Gamification\Rewards\IdempotencyKey;
use Plugin\Gamification\Rewards\RewardRequest;
use Plugin\Gamification\Services\LeaderboardService;
use Plugin\Gamification\Services\LevelCatalogService;
use Plugin\Gamification\Services\RewardEngine;
use Plugin\Gamification\Services\SettingsService;
use Plugin\Gamification\Services\TerminologyService;
use Plugin\Gamification\Tests\Support\FakeRequestContext;

/**
 * M7 leaderboards on a real server: the metric (balance all time, ledger
 * sum per period, manual adjustments and reversals included), competition
 * ranking with ties in a fixed order, global ranks across pages and
 * searches, the current learner (pinned row, Hub mini leaderboard of
 * exactly five), privacy (anonymize, no ids / usernames / e-mails),
 * visibility settings, eligibility, the admin configuration and standings,
 * tenant isolation (A, B, Enterprise) and reads racing reward writes.
 */
abstract class LeaderboardIntegrationTestCase extends M7IntegrationTestCase
{
    private static int $ref = 1;

    protected function setUp(): void
    {
        parent::setUp();
        SettingsService::flushCache();
    }

    private function service(?int $tenant, ?\DateTimeImmutable $now = null): LeaderboardService
    {
        return new LeaderboardService(self::db($tenant), new SettingsService(self::db($tenant)), new TerminologyService('XP', 'XP'), $now);
    }

    private function settings(?int $tenant, array $values): void
    {
        (new SettingsService(self::db($tenant)))->save($values, self::ADMIN);
        SettingsService::flushCache();
    }

    private function give(?int $tenant, int $user, int $amount): int
    {
        return (new RewardEngine(self::db($tenant)))->award(RewardRequest::automaticAward($user, $amount, IdempotencyKey::forEvent('course.completed', $user, 'rule', 'lb:' . self::$ref++, 1)))->transactionId;
    }

    /** Fresh tenant with learners 1..n named "First<i> Last<i>" holding the given balances (0 = never rewarded). */
    private function board(array $balances): array
    {
        $t = self::freshTenant();
        $users = [];
        foreach ($balances as $i => $xp) {
            $u = self::learner($t, $i + 1);
            self::learnerName($u, 'First' . ($i + 1), 'Last' . ($i + 1));
            if ($xp > 0) {
                $this->give($t, $u, $xp);
            }
            $users[] = $u;
        }
        return [$t, $users];
    }

    private static function pairs(array $rows): array
    {
        return array_map(static fn($r) => [$r['rank'], $r['name'], $r['xp']], $rows);
    }

    // ------------------------------------------------------------------ ranking

    public function testCompetitionRanksTiesAndFixedOrder(): void
    {
        [$t, $u] = $this->board([300, 500, 200, 300, 200, 200, 0]);
        $page = $this->service($t)->standings($u[3], ['period' => 'all']);
        $this->assertSame([
            [1, 'First2 Last2', 500], [2, 'First1 Last1', 300], [2, 'First4 Last4', 300],
            [4, 'First3 Last3', 200], [4, 'First5 Last5', 200], [4, 'First6 Last6', 200],
        ], self::pairs($page['rows']), 'equal XP share a rank; inside a tie the learner id decides the order');
        $this->assertSame(6, $page['total'], 'a learner with no XP is not ranked');
        $this->assertSame([false, false, true], array_column(array_slice($page['rows'], 0, 3), 'is_you'));
        $this->assertNull($page['pinned']);
        $hub = $this->service($t)->hub($u[6]);
        $this->assertSame([null, 6, null], [$hub['rank'], $hub['rankedTotal'], $hub['you']], 'unranked learner: no rank, no own row');
        $this->assertCount(5, $hub['leaders']);
    }

    public function testPagesAndSearchesKeepGlobalRanks(): void
    {
        [$t, $u] = $this->board([100, 90, 90, 90, 80, 70, 70, 60, 50]);
        $s = $this->service($t);
        $pages = [];
        for ($p = 1; $p <= 5; $p++) {
            $pages[] = array_map(static fn($r) => [$r['rank'], $r['xp']], $s->adminStandings(['page' => $p], 2)['standings']);
        }
        $this->assertSame([[[1, 100], [2, 90]], [[2, 90], [2, 90]], [[5, 80], [6, 70]], [[6, 70], [8, 60]], [[9, 50]]], $pages, 'a page starting inside a tie keeps the tie rank');
        $this->assertSame([5, 9], [$s->adminStandings(['page' => 99], 2)['page'], $s->adminStandings(['page' => 99], 2)['total']], 'a page past the end shows the last page');
        $found = $s->standings($u[0], ['period' => 'all', 'q' => 'first7']);
        $this->assertSame([[6, 'First7 Last7', 70]], self::pairs($found['rows']), 'search narrows rows, the rank stays global');
        $this->assertSame([[2, 'First3 Last3', 90]], self::pairs($s->standings($u[0], ['q' => 'FIRST3 last'])['rows']), 'first + last name, any case');
        $this->assertSame(0, $s->standings($u[0], ['q' => '%'])['total'], 'LIKE wildcards are literal');
        $this->assertSame(0, $s->standings($u[0], ['q' => '_'])['total']);
        $this->assertSame(0, $s->standings($u[0], ['q' => 'user' . $u[0]])['total'], 'the username is not searchable');
    }

    public function testCurrentLearnerIsPinnedOffPage(): void
    {
        // Tenant A learners 1200-1211: twelve ranked learners, two pages of ten.
        $s = $this->service(self::A);
        for ($i = 0; $i < 12; $i++) {
            self::learnerName(1200 + $i, 'Pin' . $i, 'Row');
            $this->give(self::A, 1200 + $i, 1000 - $i * 10);
        }
        $me = 1211;
        $page = $s->standings($me, ['period' => 'all', 'q' => 'pin']);
        $this->assertSame(12, $page['total']);
        $first = $s->standings($me, ['period' => 'all']);
        $mine = array_values(array_filter($first['rows'], static fn($r) => str_starts_with($r['name'], 'Pin')));
        $this->assertNotContains(true, array_column($first['rows'], 'is_you'));
        $this->assertNotNull($first['pinned'], 'the learner is shown below the page');
        $this->assertSame([true, 'Pin11 Row', 890], [$first['pinned']['is_you'], $first['pinned']['name'], $first['pinned']['xp']]);
        $this->assertSame($s->standings($me, ['period' => 'all', 'q' => 'pin11'])['rows'][0]['rank'], $first['pinned']['rank'], 'the pinned rank is the global rank');
        $this->assertNotEmpty($mine);
    }

    public function testHubMiniLeaderboardIsExactlyFiveIncludingTheLearner(): void
    {
        [$t, $u] = $this->board([900, 800, 700, 600, 500, 400, 300, 200, 100]);
        $hub = $this->service($t)->hub($u[7]);
        $this->assertSame([[1, 900], [2, 800], [3, 700], [4, 600]], array_map(static fn($r) => [$r['rank'], $r['xp']], $hub['leaders']));
        $this->assertSame([8, 200, true, true], [$hub['you']['rank'], $hub['you']['xp'], $hub['you']['pinned'], $hub['you']['is_you']]);
        $this->assertSame(8, $hub['rank']);
        $this->assertSame(9, $hub['rankedTotal']);
        $top = $this->service($t)->hub($u[2]);
        $this->assertCount(5, $top['leaders']);
        $this->assertSame([false, false, true, false, false], array_column($top['leaders'], 'is_you'));
        $this->assertFalse($top['you']['pinned']);
        // Ties: rank 4 shared by four learners, the viewer is the last of them (6th in order).
        [$t2, $v] = $this->board([900, 800, 700, 600, 600, 600, 600]);
        $tie = $this->service($t2)->hub($v[6]);
        $this->assertSame([[1, 900], [2, 800], [3, 700], [4, 600]], array_map(static fn($r) => [$r['rank'], $r['xp']], $tie['leaders']));
        $this->assertSame([4, true], [$tie['you']['rank'], $tie['you']['pinned']], 'never lost from the mini leaderboard');
    }

    // ------------------------------------------------------------------ metric

    public function testPeriodsManualAdjustmentsAndReversals(): void
    {
        [$t, $u] = $this->board([0, 0, 0]);
        $engine = new RewardEngine(self::db($t));
        $old = $this->give($t, $u[0], 1000);
        $this->give($t, $u[1], 400);
        $this->give($t, $u[2], 300);
        self::sql('UPDATE ' . Db::table('xp_ledger') . " SET created_at = '2020-01-15 10:00:00' WHERE id = $old");
        $s = $this->service($t);
        $this->assertSame([[1, 'First1 Last1', 1000], [2, 'First2 Last2', 400], [3, 'First3 Last3', 300]], self::pairs($s->standings($u[0], ['period' => 'all'])['rows']));
        $this->assertSame([[1, 'First2 Last2', 400], [2, 'First3 Last3', 300]], self::pairs($s->standings($u[0], ['period' => 'month'])['rows']), 'older XP is not in this month');
        $this->assertSame([[1, 'First2 Last2', 400], [2, 'First3 Last3', 300]], self::pairs($s->standings($u[0], ['period' => 'week'])['rows']));
        // A manual deduction moves the learner down at once, everywhere.
        $engine->deduct(RewardRequest::manualDeduction($u[1], 250, self::ADMIN, 'Correction'));
        $this->assertSame([[1, 'First1 Last1', 1000], [2, 'First3 Last3', 300], [3, 'First2 Last2', 150]], self::pairs($s->standings($u[0], ['period' => 'all'])['rows']));
        $this->assertSame([[1, 'First3 Last3', 300], [2, 'First2 Last2', 150]], self::pairs($s->standings($u[0], ['period' => 'month'])['rows']), 'the period sum includes the deduction');
        // A reversal this month of last period's award: the balance drops, the month goes negative (off the board).
        $engine->reverse($old, self::ADMIN, 'Awarded in error');
        $this->assertSame([[1, 'First3 Last3', 300], [2, 'First2 Last2', 150]], self::pairs($s->standings($u[0], ['period' => 'all'])['rows']));
        $this->assertSame([[1, 'First3 Last3', 300], [2, 'First2 Last2', 150]], self::pairs($s->standings($u[0], ['period' => 'month'])['rows']));
        $this->assertNull($s->hub($u[0])['rank'], 'a learner back at 0 is not ranked');
        // The board's metric is the balance the learner sees.
        foreach ($s->standings($u[0], ['period' => 'all'])['rows'] as $i => $row) {
            $this->assertSame((int)self::db($t)->scalar('SELECT COALESCE(SUM(applied_amount), 0) FROM {xp_ledger} WHERE {tenant} AND user_id = :u', ['u' => [$u[2], $u[1]][$i]]), $row['xp']);
        }
        // A pinned clock picks the calendar window: in 2020-01 only the old award counts.
        $jan = $this->service($t, new \DateTimeImmutable('2020-01-20 12:00:00'));
        $this->assertSame([[1, 'First1 Last1', 1000]], self::pairs($jan->standings($u[0], ['period' => 'month'])['rows']));
        $this->assertSame([], $jan->standings($u[0], ['period' => 'week'])['rows'], 'week of 2020-01-20 starts Monday the 20th');
    }

    /**
     * Month / week windows at their exact start, one second before, local
     * midnight and across the Europe/Rome DST change (2026-03-29 02:00 ->
     * 03:00). The ledger rows carry database-clock times (UTC here).
     */
    public function testPeriodWindowsAtBoundariesMidnightAndDst(): void
    {
        $zone = date_default_timezone_get();
        date_default_timezone_set('Europe/Rome');
        try {
            [$t, $u] = $this->board([0, 0, 0, 0, 0, 0, 0, 0]);
            $rows = [
                // learner => [XP, ledger created_at in UTC]
                0 => [801, '2026-02-28 23:00:00'], // = 2026-03-01 00:00 CET: exact month start
                1 => [802, '2026-02-28 22:59:59'], // one second before the month
                2 => [803, '2026-03-22 23:00:00'], // = Monday 2026-03-23 00:00 CET: exact week start
                3 => [804, '2026-03-22 22:59:59'], // one second before the week
                4 => [805, '2026-03-29 00:59:59'], // 01:59:59 CET, just before the DST change
                5 => [806, '2026-03-29 01:00:00'], // 03:00:00 CEST, just after it
                6 => [807, '2026-03-29 21:59:59'], // 23:59:59 CEST Sunday: last second of the week
                7 => [808, '2026-03-29 22:00:00'], // = Monday 2026-03-30 00:00 CEST: next week (still March)
            ];
            $this->ledgerAt($t, $u, $rows, 0);
            $now = new \DateTimeImmutable('2026-03-29 12:00:00', new \DateTimeZone('Europe/Rome'));
            $s = $this->service($t, $now);
            $ids = fn(string $period): array => array_map(static fn($r) => $r['xp'], $s->standings($u[0], ['period' => $period])['rows']);
            $this->assertSame([808, 807, 806, 805, 804, 803, 802, 801], $ids('all'));
            $this->assertSame([808, 807, 806, 805, 804, 803, 801], $ids('month'), 'month: from its exact start, not a second before');
            $this->assertSame([807, 806, 805, 803], $ids('week'), 'week: Monday 00:00 to the next Monday 00:00 across the DST change (167 h)');
            // The same instants on a database whose clock runs at UTC+05:00 (Forma without set_mysql_tz on a non-UTC server).
            if (self::$connection->kind === 'mysql') {
                [$t2, $v] = $this->board([0, 0, 0, 0, 0, 0, 0, 0]);
                self::sql("SET time_zone = '+05:00'");
                try {
                    $this->ledgerAt($t2, $v, $rows, 5 * 3600);
                    $s2 = $this->service($t2, $now);
                    $this->assertSame([808, 807, 806, 805, 804, 803, 801], array_map(static fn($r) => $r['xp'], $s2->standings($v[0], ['period' => 'month'])['rows']));
                    $this->assertSame([807, 806, 805, 803], array_map(static fn($r) => $r['xp'], $s2->standings($v[0], ['period' => 'week'])['rows']));
                } finally {
                    self::sql("SET time_zone = '+00:00'");
                }
            }
        } finally {
            date_default_timezone_set($zone);
        }
    }

    /** Awards each learner its XP, then dates the ledger row (UTC + $shift seconds, the database clock). */
    private function ledgerAt(int $t, array $users, array $rows, int $shift): void
    {
        foreach ($rows as $i => [$xp, $utc]) {
            $id = $this->give($t, $users[$i], $xp);
            $at = (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->modify('+' . $shift . ' seconds')->format('Y-m-d H:i:s');
            self::sql('UPDATE ' . Db::table('xp_ledger') . " SET created_at = '$at' WHERE id = $id");
        }
    }

    public function testTotalXpAwardedCountsAwardsOfThisTenantOnly(): void
    {
        $from = new \DateTimeImmutable('-1 hour');
        $to = new \DateTimeImmutable('+1 hour');
        $totals = [];
        foreach ([[self::A, 1300], [self::B, 2300], [null, 70]] as [$tenant, $user]) {
            $engine = new RewardEngine(self::db($tenant));
            $before = (new \Plugin\Gamification\Repositories\LeaderboardRepository(self::db($tenant)))->awardedBetween($from, $to);
            $award = $this->give($tenant, $user, 300);
            $engine->award(RewardRequest::manualAward($user, 50, self::ADMIN, 'Manual award'));
            $engine->deduct(RewardRequest::manualDeduction($user, 20, self::ADMIN, 'Correction'));
            $engine->reverse($award, self::ADMIN, 'Undo');
            $totals[$tenant ?? 0] = (new \Plugin\Gamification\Repositories\LeaderboardRepository(self::db($tenant)))->awardedBetween($from, $to) - $before;
        }
        $this->assertSame([self::A => 350, self::B => 350, 0 => 350], $totals, 'gross awards (automatic + manual); deductions and reversals are not awards');
        $repoA = new \Plugin\Gamification\Repositories\LeaderboardRepository(self::db(self::A));
        $aBefore = $repoA->awardedBetween($from, $to);
        $this->give(self::B, 2301, 99999); // another tenant's big award
        $this->assertSame($aBefore, $repoA->awardedBetween($from, $to), 'tenant A unchanged by tenant B');
        $kpi = (new \Plugin\Gamification\Services\OverviewMetrics(self::db(null)))->kpis()['total_xp_awarded'];
        $this->assertSame((new \Plugin\Gamification\Repositories\LeaderboardRepository(self::db(null)))->awardedBetween(...array_slice((new \Plugin\Gamification\Services\OverviewMetrics(self::db(null)))->windows()['30d'], 0, 2)), $kpi['values']['30d'], 'Enterprise KPI = its own awards');
        $this->assertLessThan(99999, $kpi['values']['30d'], 'Enterprise (tenant_id IS NULL) never sees tenant B');
        $this->assertSame(0, (new \Plugin\Gamification\Repositories\LeaderboardRepository(self::db(self::freshTenant())))->awardedBetween($from, $to), 'an empty tenant awarded nothing');
    }

    public function testLevelsComeFromTheProjectionAndBadgesAreCounted(): void
    {
        [$t, $u] = $this->board([0, 0]);
        (new LevelCatalogService(self::db($t)))->ensureDefaults();
        $ladder = (new LevelCatalogService(self::db($t)))->ladder();
        $this->give($t, $u[0], $ladder[2]['min_xp']);
        $this->give($t, $u[1], 1);
        $badge = $this->newBadge($t, 'Shown');
        (new \Plugin\Gamification\Services\BadgeService(self::db($t)))->grantAutomatic($u[0], $badge, 'rule', 'b:1');
        $rows = $this->service($t)->standings($u[0], ['period' => 'all'])['rows'];
        $this->assertSame([$ladder[2]['level_number'], 1, 0], [$rows[0]['level'], $rows[0]['badges'], $rows[0]['streak']]);
        $this->assertSame($ladder[0]['level_number'], $rows[1]['level']);
        $top = $this->service($t)->topLearners(5);
        $this->assertSame(['rank' => 1, 'name' => 'First1 Last1', 'initials' => 'FL', 'level' => ['number' => $ladder[2]['level_number'], 'name' => $ladder[2]['name']], 'xp' => $ladder[2]['min_xp']], $top[0]);
    }

    // ------------------------------------------------------------------ privacy, visibility, eligibility

    public function testPrivacyAnonymizeAndNoIdentifiers(): void
    {
        [$t, $u] = $this->board([300, 200, 100]);
        $this->settings($t, ['leaderboard_anonymize' => true]);
        $s = $this->service($t);
        $page = $s->standings($u[1], ['period' => 'all']);
        $this->assertSame(['F. L.', 'First2 Last2', 'F. L.'], array_column($page['rows'], 'name'), 'others anonymized, the viewer keeps their name');
        $json = json_encode([$page, $s->hub($u[1])]);
        foreach ($u as $id) {
            $this->assertStringNotContainsString('user' . $id, $json, 'no username or e-mail');
        }
        foreach (['First1', 'Last1', 'First3', 'Last3', 'First1 Last1', 'First3 Last3'] as $real) {
            $this->assertStringNotContainsString($real, $json, 'an anonymized DTO carries no other learner\'s real name');
        }
        foreach ($u as $id) {
            $this->assertStringNotContainsString('"' . $id . '"', $json);
            $this->assertStringNotContainsString(':' . $id . ',', $json, 'no internal learner id');
        }
        foreach (array_merge($page['rows'], $s->hub($u[1])['leaders']) as $row) {
            $this->assertSame([], array_intersect(array_keys($row), ['id', 'user_id', 'email', 'username', 'userid']), 'no identifiers in rows');
        }
        $this->assertSame(['F. L.', 'First2 Last2', 'F. L.'], array_column($s->hub($u[1])['leaders'], 'name'), 'the Hub is anonymized too');
        $this->assertSame(0, $s->standings($u[1], ['q' => 'First1'])['total'], 'an anonymized board cannot be searched by another learner\'s name');
        $this->assertSame([[2, 'First2 Last2', 200]], self::pairs($s->standings($u[1], ['q' => 'First2'])['rows']));
        $this->assertSame('First1 Last1', $s->adminStandings([], 10)['standings'][0]['name'], 'admins see names');
        $this->assertSame('F. L.', $s->adminStandings([], 10)['standings'][0]['anonymous']);
    }

    public function testVisibilitySettings(): void
    {
        [$t, $u] = $this->board([300, 200, 100]);
        $this->settings($t, ['leaderboard_visibility' => 'own_row']);
        $own = $this->service($t)->standings($u[2], ['period' => 'all']);
        $this->assertSame([[3, 'First3 Last3', 100]], self::pairs($own['rows']), 'only the learner\'s own row, with the real rank');
        $this->assertSame([1, null], [$own['total'], $own['pinned']]);
        $hub = $this->service($t)->hub($u[2]);
        $this->assertSame([3, [[3, 'First3 Last3', 100]]], [$hub['rank'], self::pairs($hub['leaders'])]);
        $this->assertFalse($hub['you']['pinned']);
        $this->settings($t, ['leaderboard_visibility' => 'admins']);
        $this->assertSame(['none', []], [$this->service($t)->standings($u[0], [])['visibility'], $this->service($t)->standings($u[0], [])['rows']]);
        $this->assertFalse($this->service($t)->hub($u[0])['rank']);
        $this->assertSame(3, $this->service($t)->adminStandings([], 10)['total'], 'admins still see the standings');
        $this->settings($t, ['leaderboard_visibility' => 'everyone', 'module_leaderboards' => false]);
        $this->assertSame([], $this->service($t)->standings($u[0], [])['rows']);
        $this->assertSame([false, []], [$this->service($t)->hub($u[0])['rank'], $this->service($t)->hub($u[0])['leaders']]);
        $this->settings($t, ['module_leaderboards' => true, 'leaderboard_default_period' => 'week']);
        $this->assertSame(['week', 'week'], [$this->service($t)->standings($u[0], [])['period'], $this->service($t)->standings($u[0], [])['defaultPeriod']]);
        $this->assertSame('all', $this->service($t)->standings($u[0], ['period' => 'all'])['period']);
        $this->assertSame('week', $this->service($t)->standings($u[0], ['period' => 'bogus'])['period']);
    }

    public function testOnlyActiveLearnersOfTheTenantAreRanked(): void
    {
        [$t, $u] = $this->board([500, 400, 300, 200]);
        self::sql('UPDATE core_user SET valid = 0 WHERE idst = ' . $u[0]);
        $s = $this->service($t);
        $this->assertSame([[1, 'First2 Last2', 400], [2, 'First3 Last3', 300], [3, 'First4 Last4', 200]], self::pairs($s->standings($u[1], ['period' => 'all'])['rows']), 'a suspended learner holds no rank');
        $this->assertNull($s->hub($u[0])['rank']);
        // A deleted user (no core_user row) disappears; the fixture row is restored afterwards.
        self::sql('DELETE FROM core_user WHERE idst = ' . $u[1]);
        try {
            $this->assertSame([[1, 'First3 Last3', 300], [2, 'First4 Last4', 200]], self::pairs($s->standings($u[2], ['period' => 'all'])['rows']));
            $this->assertSame(2, $s->hub($u[2])['rankedTotal']);
        } finally {
            self::sql('INSERT INTO core_user (idst, tenant_id) VALUES (' . $u[1] . ', ' . $t . ')');
        }
    }

    public function testTenantIsolationAcrossAandBandEnterprise(): void
    {
        foreach ([[self::A, 1100, 'Alpha'], [self::B, 2100, 'Bravo'], [null, 60, 'Echo']] as [$tenant, $user, $name]) {
            self::learnerName($user, $name, 'Learner');
            self::learnerName($user + 1, $name . 'Two', 'Learner');
            $this->give($tenant, $user, 700000);
            $this->give($tenant, $user + 1, 600000);
        }
        foreach ([[self::A, 1100, 'Alpha'], [self::B, 2100, 'Bravo'], [null, 60, 'Echo']] as [$tenant, $user, $name]) {
            $rows = $this->service($tenant)->standings($user, ['period' => 'all', 'q' => 'Learner'])['rows'];
            $this->assertSame([$name . ' Learner', $name . 'Two Learner'], array_column($rows, 'name'), 'only this tenant\'s learners');
            $this->assertSame([1, 2], array_column($rows, 'rank'));
            $this->assertNull($this->service($tenant)->hub($tenant === self::A ? 2100 : 1100)['you'], 'a learner of another tenant is never on this board');
        }
        self::learnerName(2199, 'Huge', 'Other');
        $this->give(self::B, 2199, 999999);
        foreach ([self::A, null] as $tenant) {
            $names = array_merge(array_column($this->service($tenant)->standings(1100, ['period' => 'all'])['rows'], 'name'), array_column($this->service($tenant)->topLearners(5), 'name'), array_column($this->service($tenant)->hub(1100)['leaders'], 'name'), array_column($this->service($tenant)->standings(1100, ['period' => 'month'])['rows'], 'name'));
            $this->assertNotContains('Huge Other', $names, 'another tenant\'s 999,999 XP learner is invisible');
        }
        $this->assertSame('Huge Other', $this->service(self::B)->topLearners(1)[0]['name']);
        $this->assertSame(1, $this->service(self::A)->hub(1100)['rank'] ?? null, 'the current learner\'s rank counts only this tenant');
        $this->assertSame(0, $this->rows('xp_ledger', 'tenant_id = 0'), 'Enterprise is NULL, never 0');
        $this->assertSame(2, $this->rows('user_state', 'tenant_id IS NULL AND user_id IN (60, 61)'));
    }

    // ------------------------------------------------------------------ admin

    public function testAdminConfigurationSavesTheRealSettings(): void
    {
        $t = self::freshTenant();
        $handle = function (array $body, array $ctxChanges = []) use ($t): array {
            $ctx = new FakeRequestContext();
            $ctx->body = $body;
            foreach ($ctxChanges as $k => $v) {
                $ctx->$k = $v;
            }
            SettingsService::flushCache();
            return (new LeaderboardConfigHandler(new RequestGuard($ctx), new SettingsService(self::db($t))))->handle();
        };
        $body = ['op' => 'config', 'enabled' => '0', 'show_department' => '0', 'anonymize' => '1', 'period' => 'month', 'scope' => 'global'];
        [$status, $payload] = $handle($body);
        $this->assertSame(200, $status, json_encode($payload));
        SettingsService::flushCache();
        $saved = (new SettingsService(self::db($t)))->all();
        $this->assertSame([false, false, true, 'month', 'global'], [$saved['module_leaderboards'], $saved['leaderboard_show_department'], $saved['leaderboard_anonymize'], $saved['leaderboard_default_period'], $saved['leaderboard_default_scope']]);
        $this->assertSame(422, $handle(['period' => 'quarter'] + $body)[0], 'only the real options');
        $this->assertSame(403, $handle($body, ['permissions' => ['view']])[0], 'manage permission required');
        $this->assertSame(419, $handle($body, ['submittedToken' => 'forged'])[0], 'CSRF checked');
        $this->assertSame(0, $this->rows('settings', 'tenant_id = :t AND setting_key = :k AND setting_value = :v', ['t' => self::B, 'k' => 'leaderboard_anonymize', 'v' => '1']), 'another tenant is untouched');
    }

    // ------------------------------------------------------------------ concurrency

    public function testRankingReadsStayConsistentWhileRewardsAreWritten(): void
    {
        [$t, $u] = $this->board([500, 400, 300, 200, 100]);
        $ops = [];
        foreach ($u as $i => $user) {
            $ops[] = ['type' => 'award', 'user' => $user, 'amount' => 50 * ($i + 1), 'ref' => 'race:' . $i];
        }
        $ops[] = ['type' => 'award', 'user' => $u[0], 'amount' => -300, 'ref' => 'race:d'];
        $ops[] = ['type' => 'rank', 'viewer' => $u[0], 'reads' => 15];
        $ops[] = ['type' => 'rank', 'viewer' => $u[4], 'reads' => 15];
        foreach ($this->runConcurrently($t, $ops) as $r) {
            $this->assertTrue($r['ok'], json_encode($r));
            foreach ($r['reads'] ?? [] as $read) {
                // Each read is one ranking: XP never increases down the board and ranks follow competition ranking.
                foreach ($read as $i => [$rank, $xp]) {
                    if ($i > 0) {
                        $this->assertLessThanOrEqual($read[$i - 1][1], $xp);
                        $this->assertSame($xp === $read[$i - 1][1] ? $read[$i - 1][0] : $i + 1, $rank, json_encode($read));
                    } else {
                        $this->assertSame(1, $rank);
                    }
                }
            }
        }
        $final = array_map(static fn($r) => $r['xp'], $this->service($t)->standings($u[0], ['period' => 'all'])['rows']);
        $balances = array_map(fn($user) => (int)self::db($t)->scalar('SELECT xp_total FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $user]), $u);
        rsort($balances);
        $this->assertSame($balances, $final, 'after the writes the board equals the balances');
        $this->assertSame([250, 500, 450, 400, 350], array_map(fn($user) => (int)self::db($t)->scalar('SELECT xp_total FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $user]), $u));
    }
}
