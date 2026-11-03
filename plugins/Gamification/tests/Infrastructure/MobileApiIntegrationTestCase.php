<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Catalog\CatalogException;
use Plugin\Gamification\Integration\MobileApi;
use Plugin\Gamification\Services\BadgeArtworkStorage;
use Plugin\Gamification\Services\BadgeCatalogService;
use Plugin\Gamification\Services\BadgeService;
use Plugin\Gamification\Services\ChallengeCatalogService;
use Plugin\Gamification\Services\LevelCatalogService;

/**
 * What the mobile app gets (MobileApi): the learner's own figures from the same services as the LMS screens, in the camelCase shape the app reads,
 * with absolute image addresses, only the signed-in learner's data, and the challenge join rules of the web page.
 */
abstract class MobileApiIntegrationTestCase extends M7IntegrationTestCase
{
    private const SITE = 'https://lms.test';

    private function api(int $tenant): MobileApi
    {
        $badges = new BadgeCatalogService(self::db($tenant), new BadgeArtworkStorage(sys_get_temp_dir(), $tenant, static fn() => true));

        return new MobileApi(self::db($tenant), self::SITE, $badges, '/files');
    }

    private function nameLearner(int $user, string $first, string $last): void
    {
        self::sql("UPDATE core_user SET firstname = '$first', lastname = '$last' WHERE idst = $user");
    }

    private function badge(int $tenant, string $name, array $o = []): int
    {
        return (new BadgeCatalogService(self::db($tenant), new BadgeArtworkStorage(sys_get_temp_dir(), $tenant, static fn() => true)))
            ->create($o + ['name' => $name, 'description' => $name . '.', 'icon' => 'award', 'category' => 'Learning', 'rarity' => 'Rare', 'criteria' => 'manual', 'xp_reward' => '0', 'max_obtainable' => '1', 'active' => '1'], null, self::ADMIN);
    }

    public function testOverviewHasTheLearnersOwnLevelXpAndCounters(): void
    {
        $tenant = self::freshTenant();
        (new LevelCatalogService(self::db($tenant)))->ensureDefaults();
        $me = self::learner($tenant);
        $other = self::learner($tenant, 2);
        $this->nameLearner($me, 'Ada', 'Obi');
        $this->nameLearner($other, 'Bola', 'Eze');
        $this->award($tenant, $me, 1000);
        $this->award($tenant, $other, 4000);
        $badge = $this->badge($tenant, 'First step');
        (new BadgeService(self::db($tenant)))->grantAutomatic($me, $badge, 'rule', 'a:1');

        $o = $this->api($tenant)->overview($me);
        $this->assertSame(1000, $o['xp']);
        $this->assertSame([2, 'Explorer'], [$o['level']['number'], $o['level']['name']]);
        $this->assertSame('Achiever', $o['nextLevel']['name']);
        $this->assertSame([50, 500], [$o['levelProgress'], $o['xpToNextLevel']]);
        $this->assertSame(1, $o['badgeCount']);
        $this->assertSame('First step', $o['recentBadges'][0]['name']);
        $this->assertTrue($o['recentBadges'][0]['earned']);
        $this->assertSame(2, $o['rank'], 'ranked below the learner with more XP');
        $this->assertTrue($o['rankVisible']);
        $this->assertSame(2, $o['rankedTotal']);
        $this->assertArrayHasKey('xpPlural', $o['terminology']);
        $this->assertSame($o['xp'], $this->api($tenant)->overview($me)['xp'], 'reading changes nothing');
        // keys the app depends on
        foreach (['xp', 'level', 'nextLevel', 'levelProgress', 'xpToNextLevel', 'badgeCount', 'recentBadges', 'rank', 'streak', 'featuredChallenge', 'resumeChallenge', 'recentActivity'] as $key) {
            $this->assertArrayHasKey($key, $o);
        }
    }

    public function testANewLearnerStartsAtTheFirstLevelWithNothingInvented(): void
    {
        $tenant = self::freshTenant();
        $me = self::learner($tenant);
        $o = $this->api($tenant)->overview($me);
        $this->assertSame([0, 'Beginner', 0, 0], [$o['xp'], $o['level']['name'], $o['badgeCount'], $o['levelProgress']]);
        $this->assertNull($o['rank'], 'not ranked before the first XP');
        $this->assertSame([], $o['recentBadges']);
    }

    public function testBadgesAreEarnedOrLockedForThisLearnerOnly(): void
    {
        $tenant = self::freshTenant();
        $me = self::learner($tenant);
        $other = self::learner($tenant, 2);
        $held = $this->badge($tenant, 'Held');
        $this->badge($tenant, 'Not yet');
        (new BadgeService(self::db($tenant)))->grantAutomatic($me, $held, 'rule', 'a:1');

        $mine = $this->api($tenant)->badges($me);
        $byName = array_column($mine['badges'], null, 'name');
        $this->assertTrue($byName['Held']['earned']);
        $this->assertFalse($byName['Not yet']['earned']);
        $this->assertNull($byName['Not yet']['earnedAt']);
        $this->assertSame(['all' => 2, 'earned' => 1, 'recent' => 1, 'locked' => 1], $mine['counts']);
        $theirs = array_column($this->api($tenant)->badges($other)['badges'], null, 'name');
        $this->assertFalse($theirs['Held']['earned'], 'another learner has not earned it');
    }

    public function testTheAppGetsAbsoluteImageAddresses(): void
    {
        $tenant = self::freshTenant();
        $me = self::learner($tenant);
        $with = $this->badge($tenant, 'Pictured');
        // a picture the way the admin screen stores it: <files>/appLms/gamification/badges/t<tenant>/badge-<id>-<16 hex>.png
        $relative = BadgeArtworkStorage::DIRECTORY . '/t' . $tenant . '/badge-' . $with . '-0123456789abcdef.png';
        $file = rtrim(str_replace('\\', '/', sys_get_temp_dir()), '/') . $relative;
        @mkdir(dirname($file), 0777, true);
        file_put_contents($file, 'png');
        self::sql("UPDATE learning_gamification_badges SET image_path = '$relative' WHERE id = $with");
        try {
            $badge = array_column($this->api($tenant)->badges($me)['badges'], null, 'name')['Pictured'];
            $this->assertSame(self::SITE . '/files' . $relative, $badge['image'], 'an absolute address the app can load as it is');
        } finally {
            @unlink($file);
        }
    }

    public function testAchievementsHaveStateAndProgress(): void
    {
        $tenant = self::freshTenant();
        $me = self::learner($tenant);
        (new \Plugin\Gamification\Services\AchievementCatalogService(self::db($tenant)))->create(
            ['name' => 'Five courses', 'description' => 'Finish five.', 'icon' => 'trophy', 'type' => 'course_completion', 'target' => '5', 'course_scope' => 'all', 'xp_reward' => '0', 'badge' => '', 'active' => '1'],
            self::ADMIN
        );
        $a = $this->api($tenant)->achievements($me);
        $this->assertSame(1, $a['total']);
        $this->assertSame(0, $a['earned']);
        $this->assertSame(['Five courses', 5, 0, 'locked'], [$a['achievements'][0]['name'], $a['achievements'][0]['target'], $a['achievements'][0]['current'], $a['achievements'][0]['state']]);
    }

    public function testChallengesAreJoinedOnlyByTheSignedInLearnerAndOnlyOnce(): void
    {
        $tenant = self::freshTenant();
        $me = self::learner($tenant);
        $other = self::learner($tenant, 2);
        $id = (new ChallengeCatalogService(self::db($tenant), static fn(): \DateTimeImmutable => new \DateTimeImmutable('now', new \DateTimeZone('UTC')), new \DateTimeZone('UTC')))->create([
            'type' => 'milestone', 'title' => 'Learn now', 'icon' => 'flag', 'description' => 'Do the thing.', 'trigger' => 'course.completed', 'conditions' => '[]', 'target' => '1',
            'xp' => '100', 'badge' => '', 'max_winners' => '0', 'eligibility' => 'all', 'opt_in' => '1', 'start_date' => '2020-01-01', 'end_date' => '2099-12-31',
        ], self::ADMIN);

        $before = $this->api($tenant)->challengeBoard($me);
        $this->assertCount(1, $before['active']);
        $this->assertSame('join', $before['active'][0]['action']);
        $card = $this->api($tenant)->joinChallenge($me, $id);
        $this->assertSame($id, $card['id']);
        $this->assertSame('progress', $this->api($tenant)->challengeBoard($me)['active'][0]['action']);
        $this->assertSame('progress', $this->api($tenant)->joinChallenge($me, $id)['action'], 'joining twice is the same participation');
        $this->assertSame('join', $this->api($tenant)->challengeBoard($other)['active'][0]['action'], 'the other learner has not joined');
    }

    public function testJoiningAChallengeThatDoesNotExistIsA404(): void
    {
        $tenant = self::freshTenant();
        try {
            $this->api($tenant)->joinChallenge(self::learner($tenant), 999999);
            $this->fail('a challenge that does not exist cannot be joined');
        } catch (CatalogException $e) {
            $this->assertSame(404, $e->status());
        }
    }

    public function testAChallengeOfAnotherTenantIsNotVisibleOrJoinable(): void
    {
        $a = self::freshTenant();
        $b = self::freshTenant();
        $id = (new ChallengeCatalogService(self::db($a), static fn(): \DateTimeImmutable => new \DateTimeImmutable('now', new \DateTimeZone('UTC')), new \DateTimeZone('UTC')))->create([
            'type' => 'milestone', 'title' => 'Only A', 'icon' => 'flag', 'description' => 'x', 'trigger' => 'course.completed', 'conditions' => '[]', 'target' => '1',
            'xp' => '10', 'badge' => '', 'max_winners' => '0', 'eligibility' => 'all', 'opt_in' => '1', 'start_date' => '2020-01-01', 'end_date' => '2099-12-31',
        ], self::ADMIN);
        $this->assertSame([], $this->api($b)->challengeBoard(self::learner($b))['active']);
        try {
            $this->api($b)->joinChallenge(self::learner($b), $id);
            $this->fail('another tenant cannot join it');
        } catch (CatalogException $e) {
            $this->assertSame(404, $e->status());
        }
    }

    public function testStandingsRankTheLearnersAndMarkTheCaller(): void
    {
        $tenant = self::freshTenant();
        (new LevelCatalogService(self::db($tenant)))->ensureDefaults();
        $me = self::learner($tenant);
        $other = self::learner($tenant, 2);
        $this->nameLearner($me, 'Ada', 'Obi');
        $this->nameLearner($other, 'Bola', 'Eze');
        $this->award($tenant, $me, 500);
        $this->award($tenant, $other, 900);

        $s = $this->api($tenant)->standings($me);
        $this->assertSame(2, $s['total']);
        $this->assertSame(['Bola Eze', 1, false], [$s['rows'][0]['name'], $s['rows'][0]['rank'], $s['rows'][0]['isYou']]);
        $this->assertSame(['Ada Obi', 2, true], [$s['rows'][1]['name'], $s['rows'][1]['rank'], $s['rows'][1]['isYou']]);
        $this->assertSame([1, 1], [$s['page'], $s['pages']]);
        $this->assertCount(1, $this->api($tenant)->standings($me, '', 'Ada')['rows'], 'the name search narrows the board');
        foreach (['xp', 'xpLabel', 'level', 'badgeCount', 'initials'] as $key) {
            $this->assertArrayHasKey($key, $s['rows'][0]);
        }
    }

    public function testActivityListsOnlyTheLearnersOwnItems(): void
    {
        $tenant = self::freshTenant();
        $me = self::learner($tenant);
        $other = self::learner($tenant, 2);
        $this->award($tenant, $me, 120);
        $this->award($tenant, $other, 300);
        $mine = $this->api($tenant)->activity($me);
        $this->assertSame(1, $mine['total']);
        $this->assertSame('all', $mine['filter']);
        $this->assertSame(1, $this->api($tenant)->activity($other)['total']);
        $this->assertSame('all', $this->api($tenant)->activity($me, 'not-a-filter')['filter'], 'an unknown filter falls back');
    }

    public function testNotificationsAreDeliveredOnceAndOnlyToTheirLearner(): void
    {
        $tenant = self::freshTenant();
        $me = self::learner($tenant);
        $first = $this->api($tenant)->notifications($me);
        $second = $this->api($tenant)->notifications($me);
        $this->assertIsArray($first['notifications']);
        $this->assertSame([], $second['notifications'], 'what was delivered is not delivered again');
    }
}
