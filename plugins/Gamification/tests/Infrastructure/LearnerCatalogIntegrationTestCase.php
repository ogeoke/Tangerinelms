<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Services\AchievementCatalogService;
use Plugin\Gamification\Services\AchievementService;
use Plugin\Gamification\Services\BadgeArtworkStorage;
use Plugin\Gamification\Services\BadgeCatalogService;
use Plugin\Gamification\Services\BadgeService;
use Plugin\Gamification\Services\LearnerCatalogService;
use Plugin\Gamification\Services\LevelCatalogService;
use Plugin\Gamification\Services\OverviewMetrics;
use Plugin\Gamification\Services\TerminologyService;

/**
 * What learners (Hub, Badges, Achievements) and the Overview see: real,
 * tenant-scoped data only - no invented progress, disabled items visible
 * only to learners who earned them, counts that match the stored grants.
 */
abstract class LearnerCatalogIntegrationTestCase extends CatalogIntegrationTestCase
{
    private function badgeCatalog(int $tenant): BadgeCatalogService
    {
        return new BadgeCatalogService(self::db($tenant), new BadgeArtworkStorage(sys_get_temp_dir(), $tenant, static fn() => true));
    }

    private function view(int $tenant): LearnerCatalogService
    {
        return new LearnerCatalogService(self::db($tenant), $this->badgeCatalog($tenant), '/files');
    }

    private function badge(int $tenant, string $name, array $o = []): int
    {
        return $this->badgeCatalog($tenant)->create($o + ['name' => $name, 'description' => $name . '.', 'icon' => 'award', 'category' => 'Learning', 'rarity' => 'Rare', 'criteria' => 'manual', 'xp_reward' => '0', 'max_obtainable' => '1', 'active' => '1'], null, self::ADMIN);
    }

    private function achievement(int $tenant, string $name, array $o = []): int
    {
        return (new AchievementCatalogService(self::db($tenant)))->create($o + ['name' => $name, 'description' => $name . '.', 'icon' => 'trophy', 'type' => 'course_completion', 'target' => '5', 'course_scope' => 'all', 'xp_reward' => '0', 'badge' => '', 'active' => '1'], self::ADMIN);
    }

    private function terms(int $tenant): TerminologyService
    {
        return TerminologyService::fromSettings(new \Plugin\Gamification\Services\SettingsService(self::db($tenant)));
    }

    public function testLevelAndBalanceComeFromTheLedgerProjection(): void
    {
        $tenant = self::freshTenant();
        (new LevelCatalogService(self::db($tenant)))->ensureDefaults();
        $user = self::learner($tenant);
        $fresh = $this->view($tenant)->level($user);
        $this->assertSame([0, 'Beginner', 'Explorer', 0], [$fresh['xp'], $fresh['level']['name'], $fresh['next']['name'], $fresh['percent']], 'a new learner starts at the 0 level');
        $this->award($tenant, $user, 1000);
        $p = $this->view($tenant)->level($user);
        $this->assertSame([1000, 2, 'Explorer', 'Achiever', 50, 500], [$p['xp'], $p['level']['number'], $p['level']['name'], $p['next']['name'], $p['percent'], $p['remaining']]);
    }

    public function testBadgeGalleryShowsRealGrantsAndHidesDisabledUnearnedBadges(): void
    {
        $tenant = self::freshTenant();
        $user = self::learner($tenant);
        $earned = $this->badge($tenant, 'Earned', ['max_obtainable' => '2']);
        $locked = $this->badge($tenant, 'Locked');
        $retiredEarned = $this->badge($tenant, 'Retired but earned');
        $retired = $this->badge($tenant, 'Retired');
        $g = new BadgeService(self::db($tenant));
        $g->grantAutomatic($user, $earned, 'rule', 'a:1', 'x');
        $g->grantAutomatic($user, $earned, 'rule', 'a:1', 'y');
        $g->grantAutomatic($user, $retiredEarned, 'rule', 'a:2');
        $this->badgeCatalog($tenant)->setActive($retiredEarned, false, self::ADMIN);
        $this->badgeCatalog($tenant)->setActive($retired, false, self::ADMIN);

        $gallery = $this->view($tenant)->badgeGallery($user, $this->terms($tenant));
        $byName = array_column($gallery['badges'], null, 'name');
        $this->assertSame(['Earned', 'Locked', 'Retired but earned'], array_values(array_intersect(['Earned', 'Locked', 'Retired but earned', 'Retired'], array_keys($byName))), 'a disabled badge shows only when earned');
        $this->assertSame([true, 2, true], [$byName['Earned']['earned'], $byName['Earned']['times'], $byName['Earned']['recent']]);
        $this->assertSame([false, null, null], [$byName['Locked']['earned'], $byName['Locked']['progress'], $byName['Locked']['earned_at']], 'locked: no invented progress');
        $this->assertSame(['all' => 3, 'earned' => 2, 'recent' => 2, 'locked' => 1], $gallery['counts']);
        $other = self::learner($tenant, 2);
        $this->assertSame(['all' => 2, 'earned' => 0, 'recent' => 0, 'locked' => 2], $this->view($tenant)->badgeGallery($other, $this->terms($tenant))['counts'], 'another learner sees only active badges, none earned');
        $counts = $this->view($tenant)->counts($user);
        $this->assertSame([2, 2], [$counts['badges'], $counts['badges_this_month']]);
        $this->assertSame(['Retired but earned', 'Earned'], array_column($this->view($tenant)->recentBadges($user, 4, $this->terms($tenant)), 'name'), 'most recent first');
    }

    public function testAchievementsPageShowsOnlyRecordedState(): void
    {
        $tenant = self::freshTenant();
        $user = self::learner($tenant);
        $open = $this->achievement($tenant, 'Open');
        $done = $this->achievement($tenant, 'Done');
        $retired = $this->achievement($tenant, 'Retired');
        (new AchievementService(self::db($tenant)))->unlockManual($user, $done, self::ADMIN, 'x');
        (new AchievementCatalogService(self::db($tenant)))->setActive($retired, false, self::ADMIN);
        $list = array_column($this->view($tenant)->achievements($user), null, 'name');
        $this->assertSame(['Done', 'Open'], array_keys($list));
        $this->assertSame([0, 'locked', null], [$list['Open']['current'], $list['Open']['state'], $list['Open']['unlocked_at']], 'no recorded progress: locked, nothing invented');
        $this->assertSame([5, 'earned'], [$list['Done']['current'], $list['Done']['state']]);
        $this->assertNotNull($list['Done']['unlocked_at']);
        $counts = $this->view($tenant)->counts($user);
        $this->assertSame([1, 1], [$counts['achievements'], $counts['achievements_this_month']]);
    }

    public function testLearnerViewsAreTenantScoped(): void
    {
        $mine = self::freshTenant();
        $theirs = self::freshTenant();
        $theirBadge = $this->badge($theirs, 'Theirs');
        (new BadgeService(self::db($theirs)))->grantAutomatic(self::learner($theirs), $theirBadge, 'rule', 'a:1');
        $this->badge($mine, 'Mine');
        $gallery = $this->view($mine)->badgeGallery(self::learner($mine), $this->terms($mine));
        $this->assertSame(['Mine'], array_column($gallery['badges'], 'name'));
        $this->assertSame(0, $this->view($mine)->counts(self::learner($theirs))['badges'], 'another tenant\'s learner has nothing here');
    }

    public function testOverviewCountsRealGrantsPerPeriodWithHonestTrends(): void
    {
        $tenant = self::freshTenant();
        $badge = $this->badge($tenant, 'Counted', ['max_obtainable' => '5']);
        $ach = $this->achievement($tenant, 'Counted');
        $g = new BadgeService(self::db($tenant));
        foreach (['a', 'b', 'c'] as $o) {
            $g->grantAutomatic(self::learner($tenant), $badge, 'rule', 'x:1', $o);
        }
        (new AchievementService(self::db($tenant)))->unlockManual(self::learner($tenant), $ach, self::ADMIN, 'x');
        // One older grant, 40 days ago, falls in the previous 30-day window.
        $old = $g->grantAutomatic(self::learner($tenant, 2), $badge, 'rule', 'x:1', 'old');
        self::db($tenant)->update('user_badges', ['awarded_at' => \Plugin\Gamification\Infrastructure\SqlValue::dateTime(new \DateTimeImmutable('-40 days'))], 'id = :id', ['id' => $old->grantId]);
        $kpis = (new OverviewMetrics(self::db($tenant)))->kpis();
        $this->assertSame(3, $kpis['badges_awarded']['values']['30d']);
        $this->assertSame(200, $kpis['badges_awarded']['trends']['30d'], '3 vs 1 in the previous 30 days');
        $this->assertSame(4, $kpis['badges_awarded']['values']['90d']);
        $this->assertNull($kpis['badges_awarded']['trends']['7d'], 'nothing in the previous week: no trend is invented');
        $this->assertSame(1, $kpis['achievements_unlocked']['values']['7d']);
        $this->assertNull($kpis['achievements_unlocked']['trends']['30d']);
        $other = (new OverviewMetrics(self::db(self::freshTenant())))->kpis();
        $this->assertSame(0, $other['badges_awarded']['values']['year'], 'other tenants count nothing of this');
    }
}
