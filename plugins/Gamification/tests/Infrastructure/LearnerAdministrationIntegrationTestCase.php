<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Admin\LearnerActionHandler;
use Plugin\Gamification\Infrastructure\RequestGuard;
use Plugin\Gamification\Infrastructure\SqlValue;
use Plugin\Gamification\Services\AchievementCatalogService;
use Plugin\Gamification\Services\AchievementEvaluator;
use Plugin\Gamification\Services\ActivityService;
use Plugin\Gamification\Services\LeaderboardService;
use Plugin\Gamification\Services\LearnerAdministrationService;
use Plugin\Gamification\Services\LearnerDirectoryService;
use Plugin\Gamification\Services\LevelCatalogService;
use Plugin\Gamification\Services\OverviewMetrics;
use Plugin\Gamification\Services\SettingsService;
use Plugin\Gamification\Services\TerminologyService;
use Plugin\Gamification\Services\TransactionService;
use Plugin\Gamification\Tests\Support\FakeRequestContext;

/**
 * M8b administrative operations end to end (LearnerActionHandler +
 * RequestGuard + LearnerAdministrationService + the domain services + a real
 * database): permissions, POST / CSRF, forged fields, validation, tenant
 * targeting (A, B, Enterprise), the six operations and their effects on
 * balance, level, achievements, leaderboard, Transactions, Inspect, CSV,
 * Activity and Overview; idempotency and concurrency in separate processes.
 */
abstract class LearnerAdministrationIntegrationTestCase extends M7IntegrationTestCase
{
    /** The acting admin: a user of the same tenant (learner 9 of a fresh tenant; Enterprise user 7). */
    private static function admin(?int $tenant): int
    {
        return $tenant === null ? 7 : ($tenant === self::A ? 1999 : ($tenant === self::B ? 2999 : $tenant * 10 + 9));
    }

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        if (self::$connection) {
            self::$raw->exec('ALTER TABLE core_user ADD lastenter DATETIME NULL');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        SettingsService::flushCache();
    }

    private static function terms(): TerminologyService
    {
        return new TerminologyService('XP', 'XP');
    }

    /** Sends one operation through the real handler as an admin of $tenant. */
    private function send(?int $tenant, array $body, ?callable $mutate = null): array
    {
        $ctx = new FakeRequestContext();
        $ctx->userId = self::admin($tenant);
        $ctx->body = $body + ['reason' => 'Test reason'];
        if ($mutate) {
            $mutate($ctx);
        }
        $db = self::db($tenant);
        $handler = new LearnerActionHandler(new RequestGuard($ctx), new LearnerAdministrationService($db, self::terms()), new LearnerDirectoryService($db, self::terms(), $this->badgeCatalog($tenant)));
        return $handler->handle();
    }

    private function balance(?int $tenant, int $user): int
    {
        return (int)self::db($tenant)->scalar('SELECT COALESCE(MAX(xp_total), 0) AS n FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $user]);
    }

    private function rowCount(string $table, string $where, array $params = []): int
    {
        return (int)self::db(null)->selectAcrossTenants('SELECT COUNT(*) AS n FROM {' . $table . '} WHERE ' . $where, $params)[0]['n'];
    }

    private function newAchievement(?int $t, string $name, array $over = []): int
    {
        return (new AchievementCatalogService(self::db($t)))->create($over + ['name' => $name, 'description' => 'Goal.', 'icon' => 'trophy', 'type' => 'xp_earned', 'target' => '100000', 'xp_reward' => '0', 'badge' => '', 'active' => '1', 'assessment_scope' => 'gamification'], self::ADMIN);
    }

    // ================================================================ guard, permissions, forged fields

    public function testRequestsWithoutTheRightsAreRefusedBeforeAnyWrite(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $ok = ['op' => 'award_xp', 'user' => (string)$u, 'amount' => '10'];
        $cases = [
            'signed out' => [fn($c) => $c->authenticated = false, 401],
            'read-only admin (view, no manage)' => [fn($c) => $c->permissions = ['view'], 403],
            'learner (no permission)' => [fn($c) => $c->permissions = [], 403],
            'GET' => [fn($c) => $c->method = 'GET', 405],
            'no CSRF token' => [fn($c) => $c->submittedToken = null, 419],
            'wrong CSRF token' => [fn($c) => $c->submittedToken = 'forged', 419],
        ];
        foreach ($cases as $name => [$mutate, $status]) {
            [$got, $payload] = $this->send($t, $ok, $mutate);
            $this->assertSame([$status, false], [$got, $payload['ok']], $name);
        }
        foreach (['tenant_id' => '6002', 'tenant' => '6002', 'actor_id' => '1', 'created_by' => '1'] as $field => $value) {
            [$got] = $this->send($t, $ok + [$field => $value]);
            $this->assertSame(422, $got, 'forged ' . $field);
        }
        // An unexpected operation is refused even when every other field is valid.
        [$got] = $this->send($t, ['op' => 'reverse_everything', 'user' => (string)$u, 'target' => '1', 'amount' => '10']);
        $this->assertSame(422, $got, 'an unexpected operation');
        $this->assertSame(0, $this->rowCount('xp_ledger', 'tenant_id = :t', ['t' => $t]), 'nothing was written');
        $this->assertSame(0, $this->rowCount('audit_log', 'tenant_id = :t', ['t' => $t]));
        [$got, $payload] = $this->send($t, $ok + ['admin' => '1', 'admin_id' => '1']);
        $this->assertSame([200, true], [$got, $payload['ok']], 'the same request with the rights succeeds');
        $this->assertSame([self::admin($t), self::admin($t)], [
            (int)self::db($t)->scalar('SELECT created_by AS n FROM {xp_ledger} WHERE {tenant} AND user_id = :u', ['u' => $u]),
            (int)self::db($t)->scalar('SELECT actor_user_id AS n FROM {audit_log} WHERE {tenant} AND subject_user_id = :u', ['u' => $u]),
        ], 'the actor is the signed-in admin, whatever the request says');
    }

    public function testRequestValuesAreValidated(): void
    {
        $t = self::freshTenant();
        $u = (string)self::learner($t, 1);
        foreach (['0', '-5', '1000001', 'abc', '1.5', '', ' 1e3'] as $amount) {
            // Refused as an amount error (the reason is valid), so the form shows it next to the amount.
            [$got, $payload] = $this->send($t, ['op' => 'award_xp', 'user' => $u, 'amount' => $amount]);
            $this->assertSame([422, ['amount']], [$got, array_keys($payload['fields'] ?? [])], 'amount "' . $amount . '"');
            [$got, $payload] = $this->send($t, ['op' => 'deduct_xp', 'user' => $u, 'amount' => $amount]);
            $this->assertSame([422, ['amount']], [$got, array_keys($payload['fields'] ?? [])], 'deduction "' . $amount . '"');
        }
        [$got] = $this->send($t, ['op' => 'award_xp', 'user' => $u, 'amount' => '5', 'reason' => '']);
        $this->assertSame(422, $got, 'reason required');
        [$got] = $this->send($t, ['op' => 'award_xp', 'user' => $u, 'amount' => '5', 'reason' => str_repeat('r', 501)]);
        $this->assertSame(422, $got, 'reason too long');
        [$got] = $this->send($t, ['op' => 'award_xp', 'user' => $u, 'amount' => '5', 'token' => 'bad token!']);
        $this->assertSame(422, $got, 'malformed submission token');
        [$got] = $this->send($t, ['op' => 'award_badge', 'user' => $u, 'target' => 'x']);
        $this->assertSame(422, $got);
        $this->assertSame(0, $this->rowCount('xp_ledger', 'tenant_id = :t', ['t' => $t]));
        [$got, $payload] = $this->send($t, ['op' => 'award_xp', 'user' => $u, 'amount' => '1000000']);
        $this->assertSame([200, 1000000], [$got, $payload['profile']['xp']], 'the upper bound itself is accepted');
    }

    public function testTargetsMustBeEligibleLearnersOfTheTrustedTenant(): void
    {
        $fresh = self::freshTenant();
        self::sql("UPDATE core_user SET userid = '/Anonymous' WHERE idst = " . self::learner($fresh, 9));
        $before = $this->rowCount('xp_ledger', 'id > 0');
        foreach ([[self::A, 2000, 'tenant B learner from a tenant A admin'], [self::B, 1000, 'tenant A learner from a tenant B admin'], [self::A, 50, 'Enterprise learner from a tenant A admin'],
                     [null, 1000, 'tenant A learner from the Enterprise admin'], [self::A, 999999, 'unknown learner'], [$fresh, self::learner($fresh, 9), '/Anonymous']] as [$t, $u, $name]) {
            foreach ([['op' => 'award_xp', 'amount' => '10'], ['op' => 'deduct_xp', 'amount' => '10'], ['op' => 'award_badge', 'target' => '1'], ['op' => 'revoke_badge', 'target' => '1'], ['op' => 'award_achievement', 'target' => '1'], ['op' => 'revoke_achievement', 'target' => '1']] as $body) {
                [$got] = $this->send($t, $body + ['user' => (string)$u]);
                $this->assertSame(404, $got, $name . ': ' . $body['op']);
            }
        }
        $this->assertSame($before, $this->rowCount('xp_ledger', 'id > 0'), 'no write anywhere');
        // Enterprise admin + Enterprise (tenant_id IS NULL) learner works; so does a suspended learner.
        [$got] = $this->send(null, ['op' => 'award_xp', 'user' => '51', 'amount' => '3']);
        $this->assertSame(200, $got);
        $this->assertSame(1, $this->rowCount('xp_ledger', 'tenant_id IS NULL AND user_id = 51 AND entry_type = :e', ['e' => 'manual_award']));
        self::sql('UPDATE core_user SET valid = 0 WHERE idst = ' . self::learner($fresh, 2));
        [$got] = $this->send($fresh, ['op' => 'award_xp', 'user' => (string)self::learner($fresh, 2), 'amount' => '3']);
        $this->assertSame(200, $got, 'suspended learners are eligible (as for RewardEngine)');
    }

    public function testForeignCatalogItemsAreNotFound(): void
    {
        $t = self::freshTenant();
        $u = (string)self::learner($t, 1);
        $foreignBadge = $this->newBadge(self::B, 'Foreign badge');
        $foreignAch = $this->newAchievement(self::B, 'Foreign goal');
        foreach ([['award_badge', $foreignBadge], ['revoke_badge', $foreignBadge], ['award_achievement', $foreignAch], ['revoke_achievement', $foreignAch]] as [$op, $id]) {
            [$got] = $this->send($t, ['op' => $op, 'user' => $u, 'target' => (string)$id]);
            $this->assertSame(404, $got, $op);
        }
        $this->assertSame(0, $this->rowCount('user_badges', 'tenant_id = :t', ['t' => $t]));
    }

    // ================================================================ XP

    public function testAwardXpIsALedgerEntryWithAuditLevelAndReadModels(): void
    {
        $t = self::freshTenant();
        (new LevelCatalogService(self::db($t)))->ensureDefaults();
        [$u, $other] = [self::learner($t, 1), self::learner($t, 2)];
        self::learnerName($u, 'Ada', 'Award');
        self::learnerName($other, 'Ben', 'Before');
        self::learnerName(self::admin($t), 'Root', 'Admin');
        $this->award($t, $other, 300);
        [$got, $payload] = $this->send($t, ['op' => 'award_xp', 'user' => (string)$u, 'amount' => '600', 'reason' => 'Mentoring the cohort']);
        $this->assertSame([200, '+600 XP awarded to Ada Award'], [$got, $payload['message']]);
        $this->assertSame([600, 'Explorer'], [$payload['profile']['xp'], $payload['profile']['level']['name']], 'the answer carries the refreshed profile');
        $ledger = self::db($t)->selectOne('SELECT id, entry_type, source_type, amount, applied_amount, created_by, reason FROM {xp_ledger} WHERE {tenant} AND user_id = :u', ['u' => $u]);
        $this->assertSame(['manual_award', 'manual', 600, 600, self::admin($t), 'Mentoring the cohort'], [$ledger['entry_type'], $ledger['source_type'], (int)$ledger['amount'], (int)$ledger['applied_amount'], (int)$ledger['created_by'], $ledger['reason']]);
        $audit = self::db($t)->selectOne('SELECT action, actor_user_id, subject_user_id, reason, before_json, after_json FROM {audit_log} WHERE {tenant} AND subject_user_id = :u', ['u' => $u]);
        $this->assertSame(['xp.manual_award', self::admin($t), $u, 'Mentoring the cohort'], [$audit['action'], (int)$audit['actor_user_id'], (int)$audit['subject_user_id'], $audit['reason']]);
        $this->assertSame(['balance' => 0], json_decode($audit['before_json'], true));
        $this->assertSame(600, json_decode($audit['after_json'], true)['balance']);
        // Level-up persisted the usual way (notification row), visible in Activity.
        $activity = (new ActivityService(self::db($t), self::terms()))->page($u, []);
        $titles = array_column($activity['rows'], 'title');
        $this->assertContains('Level up!', $titles);
        $this->assertContains('XP awarded', $titles);
        $this->assertStringNotContainsString('Mentoring the cohort', json_encode($activity), 'the admin reason stays out of the learner Activity');
        $this->assertStringNotContainsString('Root', json_encode($activity), 'no admin identity in the learner Activity');
        // Leaderboard: Ada (600) is now above Ben (300).
        $board = (new LeaderboardService(self::db($t), new SettingsService(self::db($t)), self::terms()))->standings($other, ['period' => 'all']);
        $this->assertSame(['Ada Award', 'Ben Before'], array_slice(array_column($board['rows'], 'name'), 0, 2));
        // Transactions / Inspect / CSV.
        $tx = new TransactionService(self::db($t), self::terms());
        $row = $tx->page(TransactionService::normalize(['q' => 'Ada']))['rows'][0];
        $this->assertSame(['+600 XP', 'Manual adjustment', 'Granted'], [$row['reward'], $row['source'], $row['status']]);
        $facts = array_column($tx->inspect($row['key'])['facts'], 1, 0);
        $this->assertSame(['Root Admin', 'Mentoring the cohort'], [$facts['Recorded by'], $facts['Reason']]);
        $out = fopen('php://memory', 'w+');
        $tx->export(TransactionService::normalize([]), $out);
        rewind($out);
        $this->assertStringContainsString(',"Manual adjustment",', stream_get_contents($out));
        // Overview: gross award semantics include manual awards.
        $this->assertSame(900, (new OverviewMetrics(self::db($t)))->kpis()['total_xp_awarded']['values']['30d']);
    }

    public function testDeductionStopsAtZeroAndLevelsFollowTheBalanceDown(): void
    {
        $t = self::freshTenant();
        (new LevelCatalogService(self::db($t)))->ensureDefaults();
        [$u, $other] = [self::learner($t, 1), self::learner($t, 2)];
        self::learnerName($u, 'Dee', 'Deducted');
        self::learnerName($other, 'Kim', 'Kept');
        $this->award($t, $u, 520);
        $this->award($t, $other, 450);
        [$got, $payload] = $this->send($t, ['op' => 'deduct_xp', 'user' => (string)$u, 'amount' => '100']);
        $this->assertSame([200, 420, 'Beginner'], [$got, $payload['profile']['xp'], $payload['profile']['level']['name']], 'levels follow the balance down');
        // The all-time leaderboard ranks on the balance: the deduction moves Dee below Kim.
        $board = (new LeaderboardService(self::db($t), new SettingsService(self::db($t)), self::terms()))->standings($other, ['period' => 'all']);
        $this->assertSame([['Kim Kept', 450], ['Dee Deducted', 420]], array_map(static fn(array $r): array => [$r['name'], $r['xp']], array_slice($board['rows'], 0, 2)));
        [$got, $payload] = $this->send($t, ['op' => 'deduct_xp', 'user' => (string)$u, 'amount' => '1000']);
        $this->assertSame(200, $got);
        $this->assertStringContainsString('−420 XP deducted', $payload['message']);
        $this->assertStringContainsString('(requested 1,000 XP; the balance cannot go below 0)', $payload['message']);
        $this->assertSame(0, $this->balance($t, $u), 'never negative');
        $row = self::db($t)->selectOne('SELECT amount, applied_amount, balance_after FROM {xp_ledger} WHERE {tenant} AND user_id = :u AND entry_type = :e AND amount = :a', ['u' => $u, 'e' => 'manual_deduction', 'a' => -1000]);
        $this->assertSame([-1000, -420, 0], [(int)$row['amount'], (int)$row['applied_amount'], (int)$row['balance_after']]);
        $this->assertSame(520, (int)self::db($t)->scalar('SELECT xp_earned_total FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $u]), 'a deduction does not lower the lifetime earned total');
        $this->assertSame(970, (new OverviewMetrics(self::db($t)))->kpis()['total_xp_awarded']['values']['30d'], 'deductions are not subtracted from gross awards (520 + 450)');
        $csv = fopen('php://memory', 'w+');
        (new TransactionService(self::db($t), self::terms()))->export(TransactionService::normalize([]), $csv);
        rewind($csv);
        $this->assertSame(2, substr_count(stream_get_contents($csv), ',"Manual adjustment",'), 'both deductions exported');
    }

    public function testManualXpChangesAreEvaluatedForAchievements(): void
    {
        $t = self::freshTenant();
        (new LevelCatalogService(self::db($t)))->ensureDefaults();
        $u = self::learner($t, 1);
        $earned = $this->newAchievement($t, 'Earn 150', ['target' => '150']);
        $far = $this->newAchievement($t, 'Earn 1000', ['target' => '1000']);
        $level2 = (new \Plugin\Gamification\Repositories\LevelRepository(self::db($t)))->activeLadder()[1]['id'];
        $level = $this->newAchievement($t, 'Reach level 2', ['type' => 'level_reached', 'target' => '1', 'level' => (string)$level2]);
        $this->send($t, ['op' => 'award_xp', 'user' => (string)$u, 'amount' => '600']);
        $rows = self::db($t)->select('SELECT achievement_id, current_progress, unlocked_at FROM {user_achievements} WHERE {tenant} AND user_id = :u', ['u' => $u]);
        $by = array_column($rows, null, 'achievement_id');
        $this->assertNotNull($by[$earned]['unlocked_at'], 'XP earned: unlocked by the manual award');
        $this->assertNotNull($by[$level]['unlocked_at'], 'Level reached: unlocked by the manual award');
        $this->assertSame(600, (int)$by[$far]['current_progress'], 'unearned progress reflects the new authoritative value');
        // A deduction does not un-earn (M7: unlocks are historical).
        $this->send($t, ['op' => 'deduct_xp', 'user' => (string)$u, 'amount' => '600']);
        $this->assertSame(2, (int)self::db($t)->scalar('SELECT COUNT(*) AS n FROM {user_achievements} WHERE {tenant} AND user_id = :u AND unlocked_at IS NOT NULL', ['u' => $u]));
    }

    public function testAResubmittedXpFormIsRecordedOnce(): void
    {
        $t = self::freshTenant();
        $u = (string)self::learner($t, 1);
        $body = ['op' => 'award_xp', 'user' => $u, 'amount' => '25', 'token' => 'form-0123456789'];
        $this->send($t, $body);
        [$got, $payload] = $this->send($t, $body);
        $this->assertSame(200, $got);
        $this->assertStringStartsWith('Already recorded:', $payload['message']);
        $this->assertSame(1, $this->rowCount('xp_ledger', 'tenant_id = :t AND entry_type = :e', ['t' => $t, 'e' => 'manual_award']));
        $this->assertSame(1, $this->rowCount('audit_log', 'tenant_id = :t', ['t' => $t]));
        $this->send($t, ['token' => 'form-other-123456'] + $body);
        $this->assertSame(50, $this->balance($t, (int)$u), 'a new form (token) is a new adjustment');
    }

    // ================================================================ badges

    public function testBadgeAwardAndRevoke(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        self::learnerName($u, 'Bea', 'Badge');
        $badge = $this->newBadge($t, 'Helper', 'Learning', 1, 15);
        $body = ['op' => 'award_badge', 'user' => (string)$u, 'target' => (string)$badge, 'token' => 'badge-form-0001', 'reason' => 'Helped a colleague'];
        [$got, $payload] = $this->send($t, $body);
        $this->assertSame([200, 'Badge awarded to Bea Badge (+15 XP)'], [$got, $payload['message']]);
        [$got, $payload] = $this->send($t, $body);
        $this->assertSame([200, 'This badge award was already recorded for Bea Badge'], [$got, $payload['message']], 'a resubmitted form');
        [$got, $payload] = $this->send($t, ['token' => 'badge-form-0002'] + $body);
        $this->assertSame(409, $got, 'a non-repeatable badge is held once');
        $this->assertSame(1, $this->rowCount('user_badges', 'tenant_id = :t', ['t' => $t]));
        $this->assertSame(15, $this->balance($t, $u));
        $this->assertSame(1, $this->rowCount('audit_log', 'tenant_id = :t AND action = :a', ['t' => $t, 'a' => 'badge.granted']));
        // Revoke: history kept, XP kept, audited, refused a second time.
        [$got, $payload] = $this->send($t, ['op' => 'revoke_badge', 'user' => (string)$u, 'target' => (string)$badge, 'reason' => 'Awarded by mistake']);
        $this->assertSame([200, 'Badge revoked from Bea Badge'], [$got, $payload['message']]);
        $this->assertSame(0, $payload['profile']['badges_earned']);
        $grant = self::db($t)->selectOne('SELECT revoked_at, revoked_by, revoke_reason FROM {user_badges} WHERE {tenant} AND user_id = :u', ['u' => $u]);
        $this->assertNotNull($grant['revoked_at']);
        $this->assertSame([self::admin($t), 'Awarded by mistake'], [(int)$grant['revoked_by'], $grant['revoke_reason']]);
        $this->assertSame(1, $this->rowCount('user_badges', 'tenant_id = :t', ['t' => $t]), 'the grant row stays');
        $this->assertSame(15, $this->balance($t, $u), 'the badge XP is not taken back');
        $this->assertSame(1, $this->rowCount('audit_log', 'tenant_id = :t AND action = :a', ['t' => $t, 'a' => 'badge.revoked']));
        [$got] = $this->send($t, ['op' => 'revoke_badge', 'user' => (string)$u, 'target' => (string)$badge]);
        $this->assertSame(409, $got, 'already revoked');
        // Read models.
        $tx = new TransactionService(self::db($t), self::terms());
        $row = $tx->page(TransactionService::normalize(['type' => 'badge']))['rows'][0];
        $this->assertSame(['Badge: Helper', 'Manual award', 'Revoked'], [$row['reward'], $row['source'], $row['status']]);
        $facts = array_column($tx->inspect($row['key'])['facts'], 1, 0);
        $this->assertSame('Awarded by mistake', $facts['Revoke reason']);
        $this->assertArrayHasKey('Revoked', $facts);
        $titles = array_column((new ActivityService(self::db($t), self::terms()))->page($u, ['filter' => 'badges'])['rows'], 'title');
        $this->assertSame(['Badge revoked', 'Badge earned'], $titles);
        $gallery = $this->badgeCatalog($t);
        $this->assertFalse((new \Plugin\Gamification\Services\LearnerCatalogService(self::db($t), $gallery, ''))->badgeGallery($u, self::terms())['badges'][0]['earned'], 'the learner Badges page no longer shows it earned');
        // max_obtainable counts historical grants: the revoked grant still counts, so a
        // max-1 badge is not awarded again (no grant, no XP, no audit, no Activity item).
        [$got, $payload] = $this->send($t, ['op' => 'award_badge', 'user' => (string)$u, 'target' => (string)$badge, 'token' => 'badge-form-0003']);
        $this->assertSame(409, $got, 'revoke + re-award is not a second reward');
        $this->assertStringContainsString('maximum number of awards', $payload['error']);
        [$got, $payload] = $this->send($t, $body);
        $this->assertSame([200, 'This badge award was already recorded for Bea Badge'], [$got, $payload['message']], 'the original form replayed after the revoke stays the original grant');
        $this->assertSame(1, $this->rowCount('user_badges', 'tenant_id = :t', ['t' => $t]));
        $this->assertSame(15, $this->balance($t, $u), 'the badge XP is paid once');
        $this->assertSame(1, $this->rowCount('xp_ledger', 'tenant_id = :t AND user_id = :u AND source_type = :s', ['t' => $t, 'u' => $u, 's' => 'badge']));
        $this->assertSame(1, $this->rowCount('audit_log', 'tenant_id = :t AND action = :a', ['t' => $t, 'a' => 'badge.granted']));
        $this->assertSame(['Badge revoked', 'Badge earned'], array_column((new ActivityService(self::db($t), self::terms()))->page($u, ['filter' => 'badges'])['rows'], 'title'), 'the revoke stays visible; nothing new');
    }

    /** max_obtainable = 2: grant #1, revoke #1, grant #2 (a second legitimate reward), grant #3 refused. */
    public function testARepeatableBadgeCountsRevokedAwardsTowardsItsMaximum(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $badge = $this->newBadge($t, 'Twice', 'Learning', 2, 10);
        $award = fn(string $token) => $this->send($t, ['op' => 'award_badge', 'user' => (string)$u, 'target' => (string)$badge, 'token' => $token]);
        $this->assertSame(200, $award('twice-form-01')[0]);
        $this->assertSame(200, $this->send($t, ['op' => 'revoke_badge', 'user' => (string)$u, 'target' => (string)$badge])[0]);
        $this->assertSame(200, $award('twice-form-02')[0], 'the second historical grant');
        [$got, $payload] = $award('twice-form-03');
        $this->assertSame(409, $got, 'a third grant exceeds the historical maximum of 2');
        $this->assertStringContainsString('maximum number of awards', $payload['error']);
        $rows = self::db($t)->select('SELECT grant_seq, revoked_at, ledger_id FROM {user_badges} WHERE {tenant} AND user_id = :u ORDER BY grant_seq', ['u' => $u]);
        $this->assertSame([1, 2], array_map(static fn($r) => (int)$r['grant_seq'], $rows));
        $this->assertSame([true, false], array_map(static fn($r) => $r['revoked_at'] !== null, $rows));
        $this->assertNotSame($rows[0]['ledger_id'], $rows[1]['ledger_id'], 'one reward per grant occurrence');
        $this->assertSame(20, $this->balance($t, $u), 'two legitimate occurrences, two rewards');
        $this->assertSame(2, $this->rowCount('audit_log', 'tenant_id = :t AND action = :a', ['t' => $t, 'a' => 'badge.granted']));
        $titles = array_count_values(array_column((new ActivityService(self::db($t), self::terms()))->page($u, ['filter' => 'badges'])['rows'], 'title'));
        $this->assertSame([2, 1], [$titles['Badge earned'] ?? 0, $titles['Badge revoked'] ?? 0], 'earned, revoked, earned again: the history stays');
        $statuses = array_count_values(array_column((new TransactionService(self::db($t), self::terms()))->page(TransactionService::normalize(['type' => 'badge']))['rows'], 'status'));
        $this->assertSame([1, 1], [$statuses['Granted'] ?? 0, $statuses['Revoked'] ?? 0]);
        $card = (new \Plugin\Gamification\Services\LearnerCatalogService(self::db($t), $this->badgeCatalog($t), ''))->badgeGallery($u, self::terms())['badges'][0];
        $this->assertSame([true, 1], [$card['earned'], $card['times']], 'the learner Badges page shows the current grant: held once');
    }

    /** A revoke racing re-awards never reopens a slot: max 1 stays one grant; max 2 gets exactly one more. */
    public function testConcurrentReawardsAroundARevokeRespectTheHistoricalMaximum(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $once = $this->newBadge($t, 'Once', 'Learning', 1, 10);
        $twice = $this->newBadge($t, 'Twice', 'Learning', 2, 10);
        $this->send($t, ['op' => 'award_badge', 'user' => (string)$u, 'target' => (string)$once]);
        $this->send($t, ['op' => 'award_badge', 'user' => (string)$u, 'target' => (string)$twice]);
        $this->send($t, ['op' => 'revoke_badge', 'user' => (string)$u, 'target' => (string)$twice]);
        $ops = [['op' => 'revoke_badge', 'args' => ['user' => $u, 'target' => $once]]];
        foreach (range(1, 5) as $i) {
            $ops[] = ['op' => 'award_badge', 'args' => ['user' => $u, 'target' => $once, 'token' => 'once-race-' . $i]];
            $ops[] = ['op' => 'award_badge', 'args' => ['user' => $u, 'target' => $twice, 'token' => 'twice-race-' . $i]];
        }
        $results = $this->concurrently($t, $ops);
        $this->assertSame([], array_values(array_filter(array_map(static fn($r) => $r['ok'] || $r['status'] === 409 ? null : $r['error'], $results))), 'only controlled refusals');
        $this->assertTrue($results[0]['ok'], 'the revoke itself succeeds');
        $onceAwards = array_values(array_filter(array_slice($results, 1), static fn($r, $i) => $i % 2 === 0, ARRAY_FILTER_USE_BOTH));
        $twiceAwards = array_values(array_filter(array_slice($results, 1), static fn($r, $i) => $i % 2 === 1, ARRAY_FILTER_USE_BOTH));
        $this->assertSame(0, count(array_filter($onceAwards, static fn($r) => $r['ok'])), 'max 1: no award, before or after the revoke');
        $this->assertSame(1, count(array_filter($twiceAwards, static fn($r) => $r['ok'])), 'max 2 (one revoked): exactly one more grant');
        $count = fn(int $b) => (int)self::db($t)->scalar('SELECT COUNT(*) AS n FROM {user_badges} WHERE {tenant} AND user_id = :u AND badge_id = :b', ['u' => $u, 'b' => $b]);
        $this->assertSame([1, 2], [$count($once), $count($twice)]);
        $this->assertSame(30, $this->balance($t, $u), 'once 10 + twice 2 x 10');
    }

    /** Historical counts are tenant-scoped: another tenant's grant rows never use up this tenant's maximum. */
    public function testHistoricalGrantCountsAreTenantScoped(): void
    {
        $t = self::freshTenant();
        $other = self::freshTenant();
        $u = self::learner($t, 1);
        $badge = $this->newBadge($t, 'Mine', 'Learning', 1, 10);
        // Foreign rows for the same (badge, learner) ids, as if written under another tenant.
        foreach ([7, 8] as $seq) {
            self::sql('INSERT INTO ' . \Plugin\Gamification\Infrastructure\Db::table('user_badges') . " (tenant_id, user_id, badge_id, awarded_at, source_type, grant_seq, revoked_at) VALUES ($other, $u, $badge, '2026-01-01 00:00:00', 'manual', $seq, '2026-01-02 00:00:00')");
        }
        [$got] = $this->send($t, ['op' => 'award_badge', 'user' => (string)$u, 'target' => (string)$badge]);
        $this->assertSame(200, $got, 'foreign rows do not count towards this tenant\'s maximum');
        $this->assertSame(1, (int)self::db($t)->scalar('SELECT MAX(grant_seq) AS n FROM {user_badges} WHERE {tenant} AND user_id = :u AND badge_id = :b', ['u' => $u, 'b' => $badge]), 'and do not shift its grant numbers');
        [$got] = $this->send($other, ['op' => 'award_badge', 'user' => (string)$u, 'target' => (string)$badge]);
        $this->assertSame(404, $got, 'and the badge stays unreachable from the other tenant');
        $this->assertSame(10, $this->balance($t, $u));
    }

    public function testADisabledBadgeIsNotAwarded(): void
    {
        $t = self::freshTenant();
        $badge = $this->newBadge($t, 'Off');
        self::sql('UPDATE learning_gamification_badges SET is_active = 0 WHERE id = ' . $badge);
        [$got] = $this->send($t, ['op' => 'award_badge', 'user' => (string)self::learner($t, 1), 'target' => (string)$badge]);
        $this->assertSame(409, $got);
    }

    // ================================================================ achievements

    public function testAchievementAwardAndRevoke(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        self::learnerName($u, 'Ana', 'Unlock');
        $badge = $this->newBadge($t, 'Goal badge');
        $ach = $this->newAchievement($t, 'Hand-picked', ['xp_reward' => '25', 'badge' => (string)$badge]);
        [$got, $payload] = $this->send($t, ['op' => 'award_achievement', 'user' => (string)$u, 'target' => (string)$ach, 'reason' => 'Outstanding project']);
        $this->assertSame([200, 'Achievement awarded to Ana Unlock (+25 XP)'], [$got, $payload['message']]);
        [$got, $payload] = $this->send($t, ['op' => 'award_achievement', 'user' => (string)$u, 'target' => (string)$ach]);
        $this->assertSame(409, $got, 'already earned: a controlled result');
        $this->assertStringContainsString('already unlocked', $payload['error']);
        $this->assertSame(1, $this->rowCount('user_achievements', 'tenant_id = :t AND unlocked_at IS NOT NULL', ['t' => $t]));
        $this->assertSame(25, $this->balance($t, $u), 'the reward was paid once');
        $this->assertSame(1, $this->rowCount('user_badges', 'tenant_id = :t', ['t' => $t]), 'its badge was granted once');
        // Revoke: history kept, rewards kept, never re-earned.
        [$got, $payload] = $this->send($t, ['op' => 'revoke_achievement', 'user' => (string)$u, 'target' => (string)$ach, 'reason' => 'Duplicate entry']);
        $this->assertSame([200, 'Achievement revoked from Ana Unlock'], [$got, $payload['message']]);
        $row = self::db($t)->selectOne('SELECT unlocked_at, revoked_at, revoked_by, revoke_reason FROM {user_achievements} WHERE {tenant} AND user_id = :u', ['u' => $u]);
        $this->assertNotNull($row['unlocked_at']);
        $this->assertNotNull($row['revoked_at']);
        $this->assertSame([self::admin($t), 'Duplicate entry'], [(int)$row['revoked_by'], $row['revoke_reason']]);
        $this->assertSame([25, 1], [$this->balance($t, $u), $this->rowCount('user_badges', 'tenant_id = :t AND revoked_at IS NULL', ['t' => $t])], 'XP and badge kept');
        $this->assertSame(1, $this->rowCount('audit_log', 'tenant_id = :t AND action = :a', ['t' => $t, 'a' => 'achievement.revoked']));
        [$got] = $this->send($t, ['op' => 'revoke_achievement', 'user' => (string)$u, 'target' => (string)$ach]);
        $this->assertSame(409, $got, 'already revoked');
        [$got, $payload] = $this->send($t, ['op' => 'award_achievement', 'user' => (string)$u, 'target' => (string)$ach]);
        $this->assertSame(409, $got);
        $this->assertStringContainsString('was revoked', $payload['error']);
        (new AchievementEvaluator(self::db($t)))->evaluate($u, new \DateTimeImmutable('now'));
        $this->assertNotNull(self::db($t)->scalar('SELECT revoked_at FROM {user_achievements} WHERE {tenant} AND user_id = :u', ['u' => $u]), 'not re-earned automatically');
        $titles = array_column((new ActivityService(self::db($t), self::terms()))->page($u, ['filter' => 'achievements'])['rows'], 'title');
        $this->assertSame(['Achievement revoked', 'Achievement unlocked'], $titles);
        $card = array_column((new \Plugin\Gamification\Services\LearnerCatalogService(self::db($t), $this->badgeCatalog($t), ''))->achievements($u), null, 'id')[$ach];
        $this->assertSame(['locked', 0, null], [$card['state'], $card['current'], $card['unlocked_at']], 'the learner sees a revoked achievement locked, without progress');
        $row = (new TransactionService(self::db($t), self::terms()))->page(TransactionService::normalize(['type' => 'achievement']))['rows'][0];
        $this->assertSame(['Manual award', 'Revoked'], [$row['source'], $row['status']]);
        [$got] = $this->send($t, ['op' => 'revoke_achievement', 'user' => (string)$u, 'target' => (string)$this->newAchievement($t, 'Never unlocked')]);
        $this->assertSame(409, $got, 'not unlocked: nothing to revoke');
    }

    // ================================================================ concurrency (separate processes)

    /** @return list<array> worker results */
    private function concurrently(?int $tenant, array $operations): array
    {
        $start = sprintf('%.3f', microtime(true) + 2.0);
        $procs = [];
        foreach ($operations as $i => $op) {
            $cmd = [PHP_BINARY, dirname(__DIR__) . '/Support/admin-worker.php', self::$connection->kind, self::$connection->name, $tenant === null ? 'enterprise' : (string)$tenant, $start, json_encode($op)];
            $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            $procs[$i] = [$proc, $pipes];
        }
        $results = [];
        foreach ($procs as $i => [$proc, $pipes]) {
            $out = stream_get_contents($pipes[1]);
            $err = stream_get_contents($pipes[2]);
            proc_close($proc);
            $decoded = json_decode(trim((string)$out), true);
            $results[$i] = is_array($decoded) ? $decoded : ['ok' => false, 'status' => 0, 'error' => trim($out . ' ' . $err)];
        }
        return $results;
    }

    public function testConcurrentManualXpAdjustmentsAllApplyWithoutLostUpdates(): void
    {
        $t = self::freshTenant();
        (new LevelCatalogService(self::db($t)))->ensureDefaults();
        $u = self::learner($t, 1);
        $earn = $this->newAchievement($t, 'Earn 500', ['target' => '500']);
        $this->award($t, $u, 300); // enough that no deduction reaches the floor, whatever the order
        $ops = [];
        foreach (range(1, 8) as $i) {
            $ops[] = ['op' => 'award_xp', 'args' => ['user' => $u, 'amount' => 100]];
        }
        foreach (range(1, 4) as $i) {
            $ops[] = ['op' => 'deduct_xp', 'args' => ['user' => $u, 'amount' => 50]];
        }
        $results = $this->concurrently($t, $ops);
        $this->assertSame([], array_values(array_filter(array_map(static fn($r) => $r['ok'] ? null : $r['error'], $results))));
        $this->assertSame(300 + 800 - 200, $this->balance($t, $u), 'no lost update');
        $this->assertSame(12, $this->rowCount('xp_ledger', 'tenant_id = :t AND entry_type IN (:types)', ['t' => $t, 'types' => SqlValue::stringList(['manual_award', 'manual_deduction'])]));
        $this->assertSame(900, (int)self::db($t)->scalar('SELECT SUM(applied_amount) AS n FROM {xp_ledger} WHERE {tenant} AND user_id = :u', ['u' => $u]), 'ledger sum = balance');
        $this->assertSame('Explorer', (new LearnerDirectoryService(self::db($t), self::terms(), $this->badgeCatalog($t)))->profile($u)['level']['name']);
        $this->assertNotNull(self::db($t)->scalar('SELECT unlocked_at FROM {user_achievements} WHERE {tenant} AND user_id = :u AND achievement_id = :a', ['u' => $u, 'a' => $earn]), 'evaluated once the lifetime total passed 500');
        $this->assertSame(1, $this->rowCount('user_achievements', 'tenant_id = :t AND achievement_id = :a', ['t' => $t, 'a' => $earn]));
        $this->assertSame(12, $this->rowCount('audit_log', 'tenant_id = :t AND subject_user_id = :u', ['t' => $t, 'u' => $u]));
        $board = (new LeaderboardService(self::db($t), new SettingsService(self::db($t)), self::terms()))->standings($u, ['period' => 'all']);
        $this->assertSame(900, $board['rows'][0]['xp']);
    }

    public function testConcurrentIdenticalSubmissionsRecordOneAdjustment(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $results = $this->concurrently($t, array_fill(0, 8, ['op' => 'award_xp', 'args' => ['user' => $u, 'amount' => 40, 'token' => 'double-click-0001']]));
        $this->assertSame([], array_values(array_filter(array_map(static fn($r) => $r['ok'] ? null : $r['error'], $results))), 'no raw error');
        $this->assertSame(40, $this->balance($t, $u));
        $this->assertSame(1, $this->rowCount('xp_ledger', 'tenant_id = :t', ['t' => $t]));
        $this->assertSame(1, $this->rowCount('audit_log', 'tenant_id = :t', ['t' => $t]));
    }

    public function testConcurrentBadgeAwardsGrantOnce(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $badge = $this->newBadge($t, 'Race badge', 'Learning', 1, 10);
        // Distinct forms (no shared token) and a double-clicked form.
        $ops = [];
        foreach (range(1, 6) as $i) {
            $ops[] = ['op' => 'award_badge', 'args' => ['user' => $u, 'target' => $badge, 'token' => 'race-form-000' . $i]];
        }
        foreach (range(1, 3) as $i) {
            $ops[] = ['op' => 'award_badge', 'args' => ['user' => $u, 'target' => $badge, 'token' => 'race-form-0001']];
        }
        $results = $this->concurrently($t, $ops);
        $granted = array_filter($results, static fn($r) => $r['ok'] && str_starts_with($r['message'], 'Badge awarded'));
        $this->assertCount(1, $granted, 'one award');
        foreach ($results as $r) {
            $this->assertTrue($r['ok'] || $r['status'] === 409, 'others: duplicate or a controlled 409 - ' . json_encode($r));
        }
        $this->assertSame(1, $this->rowCount('user_badges', 'tenant_id = :t AND revoked_at IS NULL', ['t' => $t]));
        $this->assertSame(10, $this->balance($t, $u), 'one reward');
    }

    public function testConcurrentAchievementAwardsUnlockOnce(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $ach = $this->newAchievement($t, 'Race goal', ['xp_reward' => '30']);
        $results = $this->concurrently($t, array_fill(0, 8, ['op' => 'award_achievement', 'args' => ['user' => $u, 'target' => $ach]]));
        $this->assertCount(1, array_filter($results, static fn($r) => $r['ok']));
        foreach ($results as $r) {
            $this->assertTrue($r['ok'] || $r['status'] === 409, json_encode($r));
        }
        $this->assertSame(1, $this->rowCount('user_achievements', 'tenant_id = :t AND unlocked_at IS NOT NULL', ['t' => $t]));
        $this->assertSame(30, $this->balance($t, $u), 'one reward');
        $this->assertSame(1, $this->rowCount('audit_log', 'tenant_id = :t AND action = :a', ['t' => $t, 'a' => 'achievement.unlocked']));
    }

    public function testConcurrentRevokesRevokeOnce(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $badge = $this->newBadge($t, 'Revoke race');
        $ach = $this->newAchievement($t, 'Revoke race goal');
        $this->send($t, ['op' => 'award_badge', 'user' => (string)$u, 'target' => (string)$badge]);
        $this->send($t, ['op' => 'award_achievement', 'user' => (string)$u, 'target' => (string)$ach]);
        $results = $this->concurrently($t, array_merge(
            array_fill(0, 4, ['op' => 'revoke_badge', 'args' => ['user' => $u, 'target' => $badge]]),
            array_fill(0, 4, ['op' => 'revoke_achievement', 'args' => ['user' => $u, 'target' => $ach]])
        ));
        $this->assertSame(2, count(array_filter($results, static fn($r) => $r['ok'])));
        foreach ($results as $r) {
            $this->assertTrue($r['ok'] || $r['status'] === 409, json_encode($r));
        }
        $this->assertSame(1, $this->rowCount('audit_log', 'tenant_id = :t AND action = :a', ['t' => $t, 'a' => 'badge.revoked']));
        $this->assertSame(1, $this->rowCount('audit_log', 'tenant_id = :t AND action = :a', ['t' => $t, 'a' => 'achievement.revoked']));
    }
}
