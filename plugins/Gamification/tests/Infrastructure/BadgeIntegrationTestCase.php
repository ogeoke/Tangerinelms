<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Catalog\CatalogException;
use Plugin\Gamification\Rewards\GrantResult;
use Plugin\Gamification\Services\BadgeArtworkStorage;
use Plugin\Gamification\Services\BadgeCatalogService;
use Plugin\Gamification\Services\BadgeService;
use Plugin\Gamification\Services\RewardEngine;

/**
 * Badge catalog (M5) and badge grants: validation, tenant isolation, safe
 * delete, artwork lifecycle, DB-backed grant uniqueness, max_obtainable,
 * XP through RewardEngine atomically with the grant, idempotency and
 * concurrency.
 */
abstract class BadgeIntegrationTestCase extends CatalogIntegrationTestCase
{
    private static string $files;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$files = sys_get_temp_dir() . '/gmf-badge-files-' . bin2hex(random_bytes(4));
        mkdir(self::$files, 0777, true);
    }

    public static function tearDownAfterClass(): void
    {
        exec('rm -rf ' . escapeshellarg(self::$files));
        parent::tearDownAfterClass();
    }

    private function catalog(?int $tenant): BadgeCatalogService
    {
        return new BadgeCatalogService(self::db($tenant), new BadgeArtworkStorage(self::$files, $tenant, static fn() => true));
    }

    private function grants(?int $tenant, ?RewardEngine $engine = null): BadgeService
    {
        return new BadgeService(self::db($tenant), $engine);
    }

    private function input(array $overrides = []): array
    {
        return $overrides + ['name' => 'Course Finisher', 'description' => 'Complete any course.', 'icon' => 'flag', 'category' => 'Learning', 'rarity' => 'Common', 'criteria' => 'manual', 'xp_reward' => '100', 'max_obtainable' => '1', 'active' => '1'];
    }

    private function png(): array
    {
        $im = imagecreatetruecolor(32, 32);
        $path = tempnam(sys_get_temp_dir(), 'gmfup');
        imagepng($im, $path);
        return ['name' => 'art.png', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => filesize($path)];
    }

    private function balance(int $tenant, int $user): int
    {
        return (int)self::db($tenant)->scalar('SELECT COALESCE(MAX(xp_total), 0) AS n FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $user]);
    }

    private function ledgerRows(int $tenant, int $user): int
    {
        return (int)self::db($tenant)->scalar('SELECT COUNT(*) AS n FROM {xp_ledger} WHERE {tenant} AND user_id = :u', ['u' => $user]);
    }

    private function grantRows(int $tenant, int $user, int $badge): int
    {
        return (int)self::db($tenant)->scalar('SELECT COUNT(*) AS n FROM {user_badges} WHERE {tenant} AND user_id = :u AND badge_id = :b', ['u' => $user, 'b' => $badge]);
    }

    // ------------------------------------------------------------------ catalog

    public function testCreateValidatesEveryField(): void
    {
        $s = $this->catalog(self::freshTenant());
        $bad = [
            'name' => ['name' => ''],
            'description' => ['description' => str_repeat('d', 256)],
            'icon' => ['icon' => 'x"><img src=x onerror=alert(1)>'],
            'category' => ['category' => 'Hacking'],
            'rarity' => ['rarity' => 'Mythic'],
            'criteria' => ['criteria' => 'rule:999999'],
            'xp_reward' => ['xp_reward' => '-5'],
            'max_obtainable' => ['max_obtainable' => '0'],
        ];
        foreach ($bad as $field => $override) {
            $this->assertArrayHasKey($field, $this->refused(fn() => $s->create($this->input($override), null, self::ADMIN))->fields(), $field);
        }
        $this->assertSame([], $s->catalog());
        $id = $s->create($this->input(), null, self::ADMIN);
        $badge = $s->find($id);
        $this->assertSame(['Course Finisher', 'Learning', 'Common', 100, 1, true, null, 0], [$badge['name'], $badge['category'], $badge['rarity'], $badge['xp_reward'], $badge['max_obtainable'], $badge['active'], $badge['criteria_rule_id'], $badge['earned_count']]);
        $this->assertSame('Awarded manually by an administrator', $s->criteriaText($badge));
    }

    public function testCriteriaCanOnlyLinkThisTenantsRules(): void
    {
        $mine = self::freshTenant();
        $theirs = self::freshTenant();
        $ruleMine = self::db($mine)->insert('rules', ['name' => 'Course completed', 'trigger_event' => 'course.completed']);
        $ruleTheirs = self::db($theirs)->insert('rules', ['name' => 'Theirs', 'trigger_event' => 'course.completed']);
        $s = $this->catalog($mine);
        $this->assertSame(['manual', 'rule:' . $ruleMine], array_column($s->criteriaOptions(), 'value'));
        $this->assertArrayHasKey('criteria', $this->refused(fn() => $s->create($this->input(['criteria' => 'rule:' . $ruleTheirs]), null, self::ADMIN))->fields());
        $id = $s->create($this->input(['criteria' => 'rule:' . $ruleMine]), null, self::ADMIN);
        $this->assertSame('Earned via "Course completed"', $s->criteriaText($s->find($id)));
    }

    public function testAnotherTenantsBadgeIsNotFound(): void
    {
        $theirs = self::freshTenant();
        $foreign = $this->catalog($theirs)->create($this->input(), null, self::ADMIN);
        $mine = $this->catalog(self::freshTenant());
        $this->refused(fn() => $mine->update($foreign, $this->input(['name' => 'Hacked']), null, false, self::ADMIN), CatalogException::NOT_FOUND);
        $this->refused(fn() => $mine->setActive($foreign, false, self::ADMIN), CatalogException::NOT_FOUND);
        $this->refused(fn() => $mine->delete($foreign, self::ADMIN), CatalogException::NOT_FOUND);
        $this->refused(fn() => $this->catalog(null)->delete($foreign, self::ADMIN), CatalogException::NOT_FOUND);
        $this->assertNull($mine->find($foreign));
        $this->assertSame('Course Finisher', $this->catalog($theirs)->find($foreign)['name']);
        $this->assertTrue($this->catalog($theirs)->find($foreign)['active']);
    }

    public function testEditAndToggleAreAudited(): void
    {
        $tenant = self::freshTenant();
        $s = $this->catalog($tenant);
        $id = $s->create($this->input(), null, self::ADMIN);
        $s->update($id, $this->input(['name' => 'Finisher', 'rarity' => 'Epic', 'max_obtainable' => '3']), null, false, self::ADMIN);
        $s->setActive($id, false, self::ADMIN);
        $b = $s->find($id);
        $this->assertSame(['Finisher', 'Epic', 3, false], [$b['name'], $b['rarity'], $b['max_obtainable'], $b['active']]);
        foreach (['badge.created', 'badge.updated', 'badge.disabled'] as $action) {
            $this->assertSame(1, $this->rows('audit_log', 'tenant_id = :t AND action = :a AND target_id = :id', ['t' => $tenant, 'a' => $action, 'id' => (string)$id]), $action);
        }
    }

    public function testDeleteOnlyUnusedBadges(): void
    {
        $tenant = self::freshTenant();
        $s = $this->catalog($tenant);
        $unused = $s->create($this->input(['name' => 'Unused']), $this->png(), self::ADMIN);
        $file = self::$files . $s->find($unused)['image_path'];
        $this->assertFileExists($file);
        $s->delete($unused, self::ADMIN);
        $this->assertNull($s->find($unused));
        $this->assertFileDoesNotExist($file, 'artwork removed with the badge');

        $awarded = $s->create($this->input(['name' => 'Awarded', 'xp_reward' => '0']), null, self::ADMIN);
        $this->grants($tenant)->grantAutomatic(self::learner($tenant), $awarded, 'rule', 'course:1');
        $e = $this->refused(fn() => $s->delete($awarded, self::ADMIN), CatalogException::CONFLICT);
        $this->assertStringContainsString('Disable it instead', $e->getMessage());
        $s->setActive($awarded, false, self::ADMIN);
        $this->assertSame(1, $this->grantRows($tenant, self::learner($tenant), $awarded), 'history kept');

        $linked = $s->create($this->input(['name' => 'Linked']), null, self::ADMIN);
        self::db($tenant)->insert('achievements', ['name' => 'Uses it', 'progress_type' => 'course_completion', 'badge_id' => $linked]);
        $this->assertStringContainsString('achievement', $this->refused(fn() => $s->delete($linked, self::ADMIN), CatalogException::CONFLICT)->getMessage());
    }

    public function testArtworkIsReplacedAndRemovedWithTheBadge(): void
    {
        $tenant = self::freshTenant();
        $s = $this->catalog($tenant);
        $id = $s->create($this->input(), $this->png(), self::ADMIN);
        $first = $s->find($id)['image_path'];
        $this->assertMatchesRegularExpression('#^/appLms/gamification/badges/t' . $tenant . '/badge-' . $id . '-[0-9a-f]{16}\.png$#', $first);
        $s->update($id, $this->input(), $this->png(), false, self::ADMIN);
        $second = $s->find($id)['image_path'];
        $this->assertNotSame($first, $second);
        $this->assertFileDoesNotExist(self::$files . $first, 'replaced file cleaned up');
        $this->assertFileExists(self::$files . $second);
        $s->update($id, $this->input(), null, false, self::ADMIN);
        $this->assertSame($second, $s->find($id)['image_path'], 'kept when not replaced');
        $s->update($id, $this->input(), null, true, self::ADMIN);
        $this->assertNull($s->find($id)['image_path']);
        $this->assertFileDoesNotExist(self::$files . $second);
    }

    public function testRefusedChangesLeaveNoArtworkBehind(): void
    {
        $tenant = self::freshTenant();
        $s = $this->catalog($tenant);
        $before = glob(self::$files . '/appLms/gamification/badges/*/badge-*') ?: [];
        $this->refused(fn() => $s->create($this->input(['name' => '']), $this->png(), self::ADMIN));
        $foreign = $this->catalog(self::freshTenant())->create($this->input(), null, self::ADMIN);
        $this->refused(fn() => $s->update($foreign, $this->input(), $this->png(), false, self::ADMIN), CatalogException::NOT_FOUND);
        $bad = $this->png();
        file_put_contents($bad['tmp_name'], '<?php echo 1;');
        $this->refused(fn() => $s->create($this->input(), $bad, self::ADMIN));
        $this->assertSame($before, glob(self::$files . '/appLms/gamification/badges/*/badge-*') ?: [], 'no file left behind');
        $this->assertSame([], $s->catalog(), 'no badge row either');
    }

    // ------------------------------------------------------------------ grants

    public function testAutomaticGrantAwardsXpOnceAndReplaysAreDuplicates(): void
    {
        $tenant = self::freshTenant();
        $badge = $this->catalog($tenant)->create($this->input(['xp_reward' => '250']), null, self::ADMIN);
        $user = self::learner($tenant);
        $g = $this->grants($tenant);
        $first = $g->grantAutomatic($user, $badge, 'rule', 'course:55');
        $this->assertSame([GrantResult::GRANTED, 1, 250], [$first->status, $first->sequence, $first->xpAwarded]);
        $this->assertNotNull($first->ledgerId);
        $again = $g->grantAutomatic($user, $badge, 'rule', 'course:55');
        $this->assertSame([GrantResult::DUPLICATE, $first->grantId, $first->ledgerId], [$again->status, $again->grantId, $again->ledgerId]);
        $this->assertSame(GrantResult::LIMIT, $g->grantAutomatic($user, $badge, 'rule', 'course:56')->status, 'max_obtainable 1');
        $this->assertSame([1, 1, 250], [$this->grantRows($tenant, $user, $badge), $this->ledgerRows($tenant, $user), $this->balance($tenant, $user)]);
        $this->assertSame(1, $this->rows('notifications', 'tenant_id = :t AND user_id = :u AND kind = :k', ['t' => $tenant, 'u' => $user, 'k' => 'badge']));
        $ledger = self::db($tenant)->selectOne('SELECT source_type, source_ref, entry_type FROM {xp_ledger} WHERE {tenant} AND id = :id', ['id' => $first->ledgerId]);
        $this->assertSame(['badge', 'badge:' . $badge, 'award'], [$ledger['source_type'], $ledger['source_ref'], $ledger['entry_type']]);
        $this->assertSame([$badge => ['badge_id' => $badge, 'times' => 1]], array_map(static fn($h) => ['badge_id' => $h['badge_id'], 'times' => $h['times']], $g->heldBy($user)));
    }

    /**
     * Badge XP goes through RewardEngine under a deterministic key
     * (badge.awarded / badge:<id> / grant:<n>), so the XP of one grant can
     * never be paid twice, even if the grant row check were bypassed.
     */
    public function testBadgeXpUsesTheDeterministicGrantKey(): void
    {
        $tenant = self::freshTenant();
        $badge = $this->catalog($tenant)->create($this->input(['xp_reward' => '30', 'max_obtainable' => '2']), null, self::ADMIN);
        $user = self::learner($tenant);
        $r = $this->grants($tenant)->grantAutomatic($user, $badge, 'rule', 'course:3', 'a');
        $expected = \Plugin\Gamification\Rewards\IdempotencyKey::forEvent('badge.awarded', $user, 'badge', 'badge:' . $badge, null, 'grant:1')->hash($tenant);
        $receipt = self::db($tenant)->selectOne('SELECT p.dedupe_hash FROM {xp_ledger} l JOIN {processed_events} p ON p.id = l.processed_event_id WHERE {tenant:l} AND l.id = :id', ['id' => $r->ledgerId]);
        $this->assertSame($expected, $receipt['dedupe_hash'] ?? null);
        // Paying the same grant's XP again is a duplicate in RewardEngine.
        $again = (new RewardEngine(self::db($tenant)))->award(\Plugin\Gamification\Rewards\RewardRequest::automaticAward($user, 30, \Plugin\Gamification\Rewards\IdempotencyKey::forEvent('badge.awarded', $user, 'badge', 'badge:' . $badge, null, 'grant:1')));
        $this->assertTrue($again->duplicate);
        $this->assertSame(30, $this->balance($tenant, $user));
    }

    public function testRepeatableBadgeUpToItsMaximum(): void
    {
        $tenant = self::freshTenant();
        $badge = $this->catalog($tenant)->create($this->input(['max_obtainable' => '3', 'xp_reward' => '10']), null, self::ADMIN);
        $user = self::learner($tenant);
        $g = $this->grants($tenant);
        $seqs = [];
        foreach (['2026-09-01', '2026-09-02', '2026-09-03', '2026-09-04'] as $day) {
            $r = $g->grantAutomatic($user, $badge, 'rule', 'streak:7', $day);
            $seqs[] = $r->status === GrantResult::GRANTED ? $r->sequence : $r->status;
        }
        $this->assertSame([1, 2, 3, GrantResult::LIMIT], $seqs);
        $this->assertSame([3, 30], [$this->grantRows($tenant, $user, $badge), $this->balance($tenant, $user)]);
    }

    /**
     * A revoke ends the current holding, not the grant's history: replaying the
     * revoked grant's event stays a duplicate, and max_obtainable counts the
     * revoked grant, so no new occurrence (or reward) takes its place.
     */
    public function testAutomaticGrantsCountRevokedGrantsAndReplaysStayDuplicates(): void
    {
        $tenant = self::freshTenant();
        $user = self::learner($tenant);
        $g = $this->grants($tenant);
        // max_obtainable = 1: event, revoke, the same event again, a new event.
        $once = $this->catalog($tenant)->create($this->input(['name' => 'Once', 'xp_reward' => '10']), null, self::ADMIN);
        $first = $g->grantAutomatic($user, $once, 'rule', 'course:1');
        $g->revokeManual($user, $once, self::ADMIN, 'Revoked');
        $replay = $g->grantAutomatic($user, $once, 'rule', 'course:1');
        $this->assertSame([GrantResult::DUPLICATE, $first->grantId, $first->ledgerId], [$replay->status, $replay->grantId, $replay->ledgerId], 'the same event after a revoke');
        $this->assertSame(GrantResult::LIMIT, $g->grantAutomatic($user, $once, 'rule', 'course:2')->status, 'a new event: the revoked grant still counts');
        $this->assertSame([1, 10], [$this->grantRows($tenant, $user, $once), $this->balance($tenant, $user)]);
        // max_obtainable = 3: occurrences a, b; revoke (b); c; d refused; a replayed.
        $thrice = $this->catalog($tenant)->create($this->input(['name' => 'Thrice', 'xp_reward' => '5', 'max_obtainable' => '3']), null, self::ADMIN);
        $status = fn(string $occurrence) => ($r = $g->grantAutomatic($user, $thrice, 'rule', 'streak:7', $occurrence))->status === GrantResult::GRANTED ? $r->sequence : $r->status;
        $this->assertSame([1, 2], [$status('a'), $status('b')]);
        $g->revokeManual($user, $thrice, self::ADMIN, 'Revoked');
        $this->assertSame([3, GrantResult::LIMIT, GrantResult::DUPLICATE], [$status('c'), $status('d'), $status('a')], 'two distinct occurrences after the revoke: one more within the historical maximum of 3');
        $rows = self::db($tenant)->select('SELECT grant_seq, revoked_at, ledger_id FROM {user_badges} WHERE {tenant} AND user_id = :u AND badge_id = :b ORDER BY grant_seq', ['u' => $user, 'b' => $thrice]);
        $this->assertSame([[1, false], [2, true], [3, false]], array_map(static fn($r) => [(int)$r['grant_seq'], $r['revoked_at'] !== null], $rows));
        $this->assertCount(3, array_unique(array_column($rows, 'ledger_id')), 'one reward per occurrence');
        $this->assertSame(10 + 15, $this->balance($tenant, $user));
        $this->assertSame(4, $this->ledgerRows($tenant, $user));
    }

    public function testZeroXpBadgeWritesNoLedgerAndDisabledBadgeIsNotGranted(): void
    {
        $tenant = self::freshTenant();
        $s = $this->catalog($tenant);
        $free = $s->create($this->input(['xp_reward' => '0']), null, self::ADMIN);
        $user = self::learner($tenant);
        $r = $this->grants($tenant)->grantAutomatic($user, $free, 'rule', 'course:1');
        $this->assertSame([GrantResult::GRANTED, null, 0], [$r->status, $r->ledgerId, $this->ledgerRows($tenant, $user)]);
        $off = $s->create($this->input(['name' => 'Off', 'active' => '0']), null, self::ADMIN);
        $this->assertSame(GrantResult::INACTIVE, $this->grants($tenant)->grantAutomatic($user, $off, 'rule', 'course:1')->status);
        $this->assertSame(0, $this->grantRows($tenant, $user, $off));
    }

    public function testManualGrantIsAuditedAndRefusesDisabledOrExhaustedBadges(): void
    {
        $tenant = self::freshTenant();
        $s = $this->catalog($tenant);
        $badge = $s->create($this->input(['xp_reward' => '50']), null, self::ADMIN);
        $user = self::learner($tenant);
        $g = $this->grants($tenant);
        $this->assertArrayHasKey('reason', $this->refused(fn() => $g->grantManual($user, $badge, self::ADMIN, '  '))->fields());
        $r = $g->grantManual($user, $badge, self::ADMIN, 'Mentored the new team', 'form-token-123');
        $this->assertTrue($r->granted());
        $this->assertSame(GrantResult::DUPLICATE, $g->grantManual($user, $badge, self::ADMIN, 'Mentored the new team', 'form-token-123')->status, 'double submit');
        $this->assertStringContainsString('maximum number of awards', $this->refused(fn() => $g->grantManual($user, $badge, self::ADMIN, 'Again'), CatalogException::CONFLICT)->getMessage());
        $audit = self::db($tenant)->selectOne('SELECT actor_user_id, subject_user_id, reason FROM {audit_log} WHERE {tenant} AND action = :a', ['a' => 'badge.granted']);
        $this->assertSame([self::ADMIN, $user, 'Mentored the new team'], [(int)$audit['actor_user_id'], (int)$audit['subject_user_id'], $audit['reason']]);
        $row = self::db($tenant)->selectOne('SELECT awarded_by, source_type FROM {user_badges} WHERE {tenant} AND id = :id', ['id' => $r->grantId]);
        $this->assertSame([self::ADMIN, 'manual'], [(int)$row['awarded_by'], $row['source_type']]);
        $s->setActive($badge, false, self::ADMIN);
        $this->assertStringContainsString('disabled', $this->refused(fn() => $g->grantManual(self::learner($tenant, 2), $badge, self::ADMIN, 'x'), CatalogException::CONFLICT)->getMessage());
        $this->assertSame(50, $this->balance($tenant, $user));
    }

    public function testGrantsCannotCrossTenants(): void
    {
        $mine = self::freshTenant();
        $theirs = self::freshTenant();
        $myBadge = $this->catalog($mine)->create($this->input(), null, self::ADMIN);
        $theirBadge = $this->catalog($theirs)->create($this->input(), null, self::ADMIN);
        $g = $this->grants($mine);
        $this->refused(fn() => $g->grantAutomatic(self::learner($mine), $theirBadge, 'rule', 'course:1'), CatalogException::NOT_FOUND);
        $this->refused(fn() => $g->grantAutomatic(self::learner($theirs), $myBadge, 'rule', 'course:1'), CatalogException::NOT_FOUND);
        $this->refused(fn() => $g->grantManual(1001, $myBadge, self::ADMIN, 'x'), CatalogException::NOT_FOUND);
        $this->refused(fn() => $this->grants(null)->grantManual(self::learner($mine), $theirBadge, self::ADMIN, 'x'), CatalogException::NOT_FOUND);
        $this->assertSame(0, $this->rows('user_badges', 'badge_id IN (:ids)', ['ids' => \Plugin\Gamification\Infrastructure\SqlValue::intList([$myBadge, $theirBadge])]));
        $this->assertSame(0, $this->rows('xp_ledger', 'tenant_id IN (:ids)', ['ids' => \Plugin\Gamification\Infrastructure\SqlValue::intList([$mine, $theirs])]));
    }

    public function testGrantAndItsXpRollBackTogether(): void
    {
        $tenant = self::freshTenant();
        $badge = $this->catalog($tenant)->create($this->input(['xp_reward' => '75']), null, self::ADMIN);
        $user = self::learner($tenant);
        $boom = new RewardEngine(self::db($tenant), static function (string $stage): void {
            if ($stage === 'notification') {
                throw new \RuntimeException('injected failure after the XP was written');
            }
        });
        try {
            $this->grants($tenant, $boom)->grantAutomatic($user, $badge, 'rule', 'course:9');
            $this->fail('the failure was swallowed');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('injected', $e->getMessage());
        }
        $this->assertSame([0, 0, 0], [$this->grantRows($tenant, $user, $badge), $this->ledgerRows($tenant, $user), $this->balance($tenant, $user)]);
        $this->assertTrue($this->grants($tenant)->grantAutomatic($user, $badge, 'rule', 'course:9')->granted(), 'the same grant succeeds afterwards');
        $this->assertSame([1, 75], [$this->grantRows($tenant, $user, $badge), $this->balance($tenant, $user)]);
    }

    public function testConcurrentReplaysOfOneGrantAwardOnce(): void
    {
        $tenant = self::freshTenant();
        $badge = $this->catalog($tenant)->create($this->input(['xp_reward' => '40']), null, self::ADMIN);
        $user = self::learner($tenant);
        $results = $this->runConcurrently($tenant, array_fill(0, 12, ['type' => 'badge', 'user' => $user, 'badge' => $badge, 'ref' => 'course:900']));
        $this->assertSame([], array_values(array_filter(array_map(fn($r) => $r['ok'] ? null : $r['error'], $results))), 'no worker failed');
        $this->assertSame(1, count(array_filter($results, fn($r) => $r['status'] === GrantResult::GRANTED)));
        $this->assertSame(11, count(array_filter($results, fn($r) => $r['status'] === GrantResult::DUPLICATE)));
        $this->assertSame([1, 1, 40], [$this->grantRows($tenant, $user, $badge), $this->ledgerRows($tenant, $user), $this->balance($tenant, $user)]);
    }

    public function testConcurrentDistinctGrantsStopAtTheMaximum(): void
    {
        $tenant = self::freshTenant();
        $badge = $this->catalog($tenant)->create($this->input(['xp_reward' => '5', 'max_obtainable' => '3']), null, self::ADMIN);
        $user = self::learner($tenant);
        $ops = [];
        for ($i = 0; $i < 10; $i++) {
            $ops[] = ['type' => 'badge', 'user' => $user, 'badge' => $badge, 'ref' => 'streak:1', 'occurrence' => 'day-' . $i];
        }
        $results = $this->runConcurrently($tenant, $ops);
        $this->assertSame([], array_values(array_filter(array_map(fn($r) => $r['ok'] ? null : $r['error'], $results))), 'no worker failed');
        $granted = array_filter($results, fn($r) => $r['status'] === GrantResult::GRANTED);
        $this->assertCount(3, $granted);
        $seqs = array_column($granted, 'sequence');
        sort($seqs);
        $this->assertSame([1, 2, 3], $seqs);
        $this->assertSame(7, count(array_filter($results, fn($r) => $r['status'] === GrantResult::LIMIT)));
        $this->assertSame([3, 3, 15], [$this->grantRows($tenant, $user, $badge), $this->ledgerRows($tenant, $user), $this->balance($tenant, $user)]);
    }
}
