<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Admin\AchievementPresenter;
use Plugin\Gamification\Catalog\CatalogException;
use Plugin\Gamification\Rewards\GrantResult;
use Plugin\Gamification\Services\AchievementCatalogService;
use Plugin\Gamification\Services\AchievementService;
use Plugin\Gamification\Services\BadgeArtworkStorage;
use Plugin\Gamification\Services\BadgeCatalogService;
use Plugin\Gamification\Services\LevelCatalogService;
use Plugin\Gamification\Services\RewardEngine;

/**
 * Achievement catalog (M5) and unlocks: validation (linked badges and
 * levels must be the tenant's own), stored scope shapes, safe delete,
 * unlock once per learner with XP + badge reward atomically, tenant
 * isolation and concurrency. No progress is computed or invented.
 */
abstract class AchievementIntegrationTestCase extends CatalogIntegrationTestCase
{
    private function catalog(?int $tenant): AchievementCatalogService
    {
        return new AchievementCatalogService(self::db($tenant));
    }

    private function badges(?int $tenant): BadgeCatalogService
    {
        return new BadgeCatalogService(self::db($tenant), new BadgeArtworkStorage(sys_get_temp_dir(), $tenant, static fn() => true));
    }

    private function unlocks(?int $tenant, ?RewardEngine $engine = null): AchievementService
    {
        return new AchievementService(self::db($tenant), $engine);
    }

    private function input(array $overrides = []): array
    {
        return $overrides + ['name' => 'Course Explorer', 'description' => 'Complete 10 courses.', 'icon' => 'compass', 'type' => 'course_completion', 'target' => '10', 'course_scope' => 'all', 'xp_reward' => '500', 'badge' => '', 'active' => '1'];
    }

    private function badge(int $tenant, array $overrides = []): int
    {
        return $this->badges($tenant)->create($overrides + ['name' => 'Explorer', 'description' => 'Explore.', 'icon' => 'compass', 'category' => 'Learning', 'rarity' => 'Rare', 'criteria' => 'manual', 'xp_reward' => '20', 'max_obtainable' => '1', 'active' => '1'], null, self::ADMIN);
    }

    private function balance(int $tenant, int $user): int
    {
        return (int)self::db($tenant)->scalar('SELECT COALESCE(MAX(xp_total), 0) AS n FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $user]);
    }

    // ------------------------------------------------------------------ catalog

    public function testValidationAndStoredScopes(): void
    {
        $tenant = self::freshTenant();
        (new LevelCatalogService(self::db($tenant)))->ensureDefaults();
        $s = $this->catalog($tenant);
        $bad = [
            'name' => ['name' => ''],
            'type' => ['type' => 'hack'],
            'target' => ['target' => '0'],
            'xp_reward' => ['xp_reward' => 'abc'],
            'course_scope' => ['course_scope' => 'specific'],     // course pickers arrive with evaluation
            'object_type' => ['type' => 'lo_completion', 'object_scope' => 'type', 'object_type' => 'Flash'],
            'min_score' => ['type' => 'quiz_passed', 'assessment_scope' => 'any', 'min_score' => '101'],
            'badge_category' => ['type' => 'badge_earned', 'badge_scope' => 'category', 'badge_category' => 'Nope'],
            'scope_badge' => ['type' => 'badge_earned', 'badge_scope' => 'specific', 'scope_badge' => '999999'],
            'level' => ['type' => 'level_reached', 'level' => '999999'],
            'badge' => ['badge' => '999999'],
        ];
        foreach ($bad as $field => $override) {
            $this->assertArrayHasKey($field, $this->refused(fn() => $s->create($this->input($override), self::ADMIN))->fields(), $field);
        }
        $badge = $this->badge($tenant);
        $level = (new LevelCatalogService(self::db($tenant)))->ladder()[2]['id'];
        $cases = [
            [['type' => 'lo_completion', 'object_scope' => 'type', 'object_type' => 'video'], ['object', 'type:video', []]],
            [['type' => 'quiz_passed', 'assessment_scope' => 'course_tests', 'min_score' => '90'], ['assessment', 'course_tests', ['min_score' => 90]]],
            [['type' => 'badge_earned', 'badge_scope' => 'specific', 'scope_badge' => (string)$badge], ['badge', 'badge:' . $badge, []]],
            [['type' => 'badge_earned', 'badge_scope' => 'category', 'badge_category' => 'Learning'], ['badge', 'category:Learning', []]],
            [['type' => 'level_reached', 'level' => (string)$level, 'target' => ''], ['level', 'level:' . $level, []]],
            [['type' => 'learning_streak', 'target' => '7'], [null, null, []]],
            [[], ['course', null, []]],
        ];
        $presenter = new AchievementPresenter($s, $this->badges($tenant), new LevelCatalogService(self::db($tenant)), '/files', 'XP');
        foreach ($cases as [$override, [$type, $ref, $config]]) {
            $id = $s->create($this->input($override), self::ADMIN);
            $a = $s->find($id);
            $this->assertSame([$type, $ref, $config], [$a['scope_type'], $a['scope_ref'], $a['config']], json_encode($override));
            // The editor config maps back to the same input.
            $again = $presenter->config($a);
            $this->assertSame($a['type'], $again['type']);
            $roundTrip = ['type' => $again['type'], 'target' => (string)$again['target'], 'level' => $again['level'], 'min_score' => (string)($again['min_score'] ?? '')];
            $kind = ['object' => 'object', 'assessment' => 'assessment', 'badge' => 'badge', 'course' => 'course'][$type] ?? null;
            if ($kind) {
                $roundTrip[$kind . '_scope'] = $again['scope'];
                $roundTrip += ['object_type' => $again['scope_value'], 'scope_badge' => $again['scope_value'], 'badge_category' => $again['scope_value']];
            }
            $s->update($id, $this->input($roundTrip), self::ADMIN);
            $b = $s->find($id);
            $this->assertSame([$a['scope_type'], $a['scope_ref'], $a['config'], $a['target']], [$b['scope_type'], $b['scope_ref'], $b['config'], $b['target']], 'edit round trip ' . json_encode($override));
        }
        $this->assertSame(10, $s->find($id)['target'], 'the default course target is stored');
    }

    public function testLinkedBadgeAndLevelMustBelongToTheTenant(): void
    {
        $mine = self::freshTenant();
        $theirs = self::freshTenant();
        (new LevelCatalogService(self::db($theirs)))->ensureDefaults();
        $theirBadge = $this->badge($theirs);
        $theirLevel = (new LevelCatalogService(self::db($theirs)))->ladder()[1]['id'];
        $s = $this->catalog($mine);
        $this->assertArrayHasKey('badge', $this->refused(fn() => $s->create($this->input(['badge' => (string)$theirBadge]), self::ADMIN))->fields());
        $this->assertArrayHasKey('scope_badge', $this->refused(fn() => $s->create($this->input(['type' => 'badge_earned', 'badge_scope' => 'specific', 'scope_badge' => (string)$theirBadge]), self::ADMIN))->fields());
        $this->assertArrayHasKey('level', $this->refused(fn() => $s->create($this->input(['type' => 'level_reached', 'level' => (string)$theirLevel]), self::ADMIN))->fields());
        $foreign = $this->catalog($theirs)->create($this->input(), self::ADMIN);
        $this->refused(fn() => $s->update($foreign, $this->input(['name' => 'Hacked']), self::ADMIN), CatalogException::NOT_FOUND);
        $this->refused(fn() => $s->setActive($foreign, false, self::ADMIN), CatalogException::NOT_FOUND);
        $this->refused(fn() => $s->delete($foreign, self::ADMIN), CatalogException::NOT_FOUND);
        $this->assertSame('Course Explorer', $this->catalog($theirs)->find($foreign)['name']);
    }

    public function testDeleteOnlyWithoutLearnerHistoryAndLevelTargetsProtectLevels(): void
    {
        $tenant = self::freshTenant();
        $levels = new LevelCatalogService(self::db($tenant));
        $levels->ensureDefaults();
        $s = $this->catalog($tenant);
        $master = $levels->ladder()[4]['id'];
        $reach = $s->create($this->input(['type' => 'level_reached', 'level' => (string)$master]), self::ADMIN);
        $this->refused(fn() => $levels->delete($master, self::ADMIN), CatalogException::CONFLICT);
        $unused = $s->create($this->input(['name' => 'Unused']), self::ADMIN);
        $s->delete($unused, self::ADMIN);
        $this->assertNull($s->find($unused));
        $this->unlocks($tenant)->unlockManual(self::learner($tenant), $reach, self::ADMIN, 'Recognised');
        $this->assertStringContainsString('Disable it instead', $this->refused(fn() => $s->delete($reach, self::ADMIN), CatalogException::CONFLICT)->getMessage());
        $s->setActive($reach, false, self::ADMIN);
        $this->assertSame(1, $this->rows('user_achievements', 'achievement_id = :a', ['a' => $reach]), 'history kept');
        $this->assertSame(1, $this->rows('audit_log', 'tenant_id = :t AND action = :a', ['t' => $tenant, 'a' => 'achievement.deleted']));
    }

    // ------------------------------------------------------------------ unlocks

    public function testUnlockPaysXpAndBadgeOnceAndIsAudited(): void
    {
        $tenant = self::freshTenant();
        $badge = $this->badge($tenant, ['xp_reward' => '20']);
        $id = $this->catalog($tenant)->create($this->input(['xp_reward' => '300', 'badge' => (string)$badge]), self::ADMIN);
        $user = self::learner($tenant);
        $u = $this->unlocks($tenant);
        $r = $u->unlockManual($user, $id, self::ADMIN, 'Completed the pilot programme');
        $this->assertSame([GrantResult::GRANTED, 300], [$r->status, $r->xpAwarded]);
        $this->assertSame(320, $this->balance($tenant, $user), 'achievement XP + badge XP');
        $this->assertSame(1, $this->rows('user_badges', 'user_id = :u AND badge_id = :b', ['u' => $user, 'b' => $badge]));
        $row = self::db($tenant)->selectOne('SELECT current_progress, unlocked_by, ledger_id FROM {user_achievements} WHERE {tenant} AND user_id = :u AND achievement_id = :a', ['u' => $user, 'a' => $id]);
        $this->assertSame([10, self::ADMIN, $r->ledgerId], [(int)$row['current_progress'], (int)$row['unlocked_by'], (int)$row['ledger_id']]);
        $this->assertStringContainsString('already unlocked', $this->refused(fn() => $u->unlockManual($user, $id, self::ADMIN, 'again'), CatalogException::CONFLICT)->getMessage());
        $this->assertSame(GrantResult::DUPLICATE, $u->unlockAutomatic($user, $id)->status);
        $this->assertSame(320, $this->balance($tenant, $user));
        $this->assertSame(1, $this->rows('audit_log', 'tenant_id = :t AND action = :a AND subject_user_id = :u', ['t' => $tenant, 'a' => 'achievement.unlocked', 'u' => $user]));
        $this->assertSame(1, $this->rows('notifications', 'tenant_id = :t AND user_id = :u AND kind = :k', ['t' => $tenant, 'u' => $user, 'k' => 'achievement']));
        $this->assertSame([$id => ['current_progress' => 10]], array_map(static fn($r) => ['current_progress' => $r['current_progress']], $u->stateFor($user)));
        $this->assertNotNull($u->stateFor($user)[$id]['unlocked_at']);
    }

    public function testDisabledAchievementAndOtherTenantsAreRefused(): void
    {
        $mine = self::freshTenant();
        $theirs = self::freshTenant();
        $off = $this->catalog($mine)->create($this->input(['active' => '0']), self::ADMIN);
        $theirAch = $this->catalog($theirs)->create($this->input(), self::ADMIN);
        $u = $this->unlocks($mine);
        $this->assertSame(GrantResult::INACTIVE, $u->unlockAutomatic(self::learner($mine), $off)->status);
        $this->refused(fn() => $u->unlockManual(self::learner($mine), $off, self::ADMIN, 'x'), CatalogException::CONFLICT);
        $this->refused(fn() => $u->unlockManual(self::learner($mine), $theirAch, self::ADMIN, 'x'), CatalogException::NOT_FOUND);
        $this->refused(fn() => $u->unlockManual(self::learner($theirs), $off, self::ADMIN, 'x'), CatalogException::NOT_FOUND);
        $this->assertArrayHasKey('reason', $this->refused(fn() => $u->unlockManual(self::learner($mine), $off, self::ADMIN, ''))->fields());
        $this->assertSame(0, $this->rows('user_achievements', 'tenant_id IN (:t)', ['t' => \Plugin\Gamification\Infrastructure\SqlValue::intList([$mine, $theirs])]));
    }

    public function testUnlockXpAndBadgeRollBackTogether(): void
    {
        $tenant = self::freshTenant();
        $badge = $this->badge($tenant, ['xp_reward' => '0']);
        $id = $this->catalog($tenant)->create($this->input(['xp_reward' => '100', 'badge' => (string)$badge]), self::ADMIN);
        $user = self::learner($tenant);
        $boom = new RewardEngine(self::db($tenant), static function (string $stage): void {
            if ($stage === 'notification') {
                throw new \RuntimeException('injected failure');
            }
        });
        try {
            $this->unlocks($tenant, $boom)->unlockManual($user, $id, self::ADMIN, 'x');
            $this->fail('failure swallowed');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('injected', $e->getMessage());
        }
        $this->assertSame(0, $this->rows('user_achievements', 'user_id = :u', ['u' => $user]));
        $this->assertSame(0, $this->rows('user_badges', 'user_id = :u', ['u' => $user]), 'badge granted in the same transaction rolled back');
        $this->assertSame(0, $this->balance($tenant, $user));
        $this->assertTrue($this->unlocks($tenant)->unlockManual($user, $id, self::ADMIN, 'x')->granted());
    }

    public function testConcurrentUnlocksHappenOnce(): void
    {
        $tenant = self::freshTenant();
        $badge = $this->badge($tenant, ['xp_reward' => '10']);
        $id = $this->catalog($tenant)->create($this->input(['xp_reward' => '60', 'badge' => (string)$badge]), self::ADMIN);
        $user = self::learner($tenant);
        $results = $this->runConcurrently($tenant, array_fill(0, 8, ['type' => 'achievement', 'user' => $user, 'achievement' => $id]));
        $ok = array_filter($results, fn($r) => $r['ok']);
        $this->assertCount(1, $ok, json_encode($results));
        foreach (array_filter($results, fn($r) => !$r['ok']) as $r) {
            $this->assertStringContainsString('already unlocked', $r['error']);
        }
        $this->assertSame(1, $this->rows('user_achievements', 'user_id = :u', ['u' => $user]));
        $this->assertSame(1, $this->rows('user_badges', 'user_id = :u', ['u' => $user]));
        $this->assertSame(70, $this->balance($tenant, $user));
    }
}
