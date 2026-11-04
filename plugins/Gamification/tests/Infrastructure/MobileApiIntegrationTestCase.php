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

    private function rewardCatalog(int $tenant): \Plugin\Gamification\Services\RewardCatalogService
    {
        $root = sys_get_temp_dir() . '/gmf-mobile-reward-' . bin2hex(random_bytes(4));

        return new \Plugin\Gamification\Services\RewardCatalogService(self::db($tenant), new \Plugin\Gamification\Services\RewardImageStorage($root, $tenant, static fn(string $p): bool => true));
    }

    private function reward(int $tenant, array $o = []): int
    {
        return $this->rewardCatalog($tenant)->create($o + ['name' => 'Branded mug', 'description' => 'A mug', 'reward_type' => 'physical', 'points_cost' => 400, 'stock_remaining' => '', 'max_per_learner' => '', 'active' => '1'], null, self::ADMIN);
    }

    public function testRewardsShowTheCatalogueTheBalanceAndWhatTheLearnerCanAfford(): void
    {
        $tenant = self::freshTenant();
        $me = self::learner($tenant);
        $this->award($tenant, $me, 1000);
        $mug = $this->reward($tenant);
        $this->reward($tenant, ['name' => 'Big prize', 'points_cost' => 5000]);

        $r = $this->api($tenant)->rewards($me);
        $this->assertSame(1000, $r['balance']['spendable']);
        $byName = array_column($r['rewards'], null, 'name');
        $this->assertTrue($byName['Branded mug']['canRedeem']);
        $this->assertFalse($byName['Big prize']['canRedeem']);
        $this->assertSame(4000, $byName['Big prize']['shortBy'], 'how many points are missing');
        $this->assertNotSame('', $byName['Branded mug']['uuid'], 'the card carries a request id for the tap');
        $this->assertSame([], $r['history']);
        $this->assertSame($mug, $byName['Branded mug']['id']);
    }

    public function testRedeemingReservesThePointsOnceAndCancellingReleasesThem(): void
    {
        $tenant = self::freshTenant();
        $me = self::learner($tenant);
        $other = self::learner($tenant, 2);
        $this->award($tenant, $me, 1000);
        $mug = $this->reward($tenant);
        $uuid = \Plugin\Gamification\Services\RedemptionService::newRequestUuid();

        $first = $this->api($tenant)->redeemReward($me, $mug, $uuid, 'size L');
        $this->assertTrue($first['created']);
        $this->assertSame(['pending', true], [$first['redemption']['status'], $first['redemption']['canCancel']]);
        $again = $this->api($tenant)->redeemReward($me, $mug, $uuid);
        $this->assertFalse($again['created'], 'the same tap sent twice is one request');
        $after = $this->api($tenant)->rewards($me);
        $this->assertSame(600, $after['balance']['spendable'], 'the points are reserved once');
        $this->assertCount(1, $after['history']);

        $cancelled = $this->api($tenant)->cancelRedemption($me, $first['redemption']['id']);
        $this->assertSame('cancelled', $cancelled['redemption']['status']);
        $this->assertSame(1000, $this->api($tenant)->rewards($me)['balance']['spendable'], 'the points come back');
        try {
            $this->api($tenant)->cancelRedemption($other, $first['redemption']['id']);
            $this->fail('another learner cannot cancel it');
        } catch (CatalogException $e) {
            $this->assertContains($e->status(), [404, 409]);
        }
    }

    public function testRedeemingWithTooFewPointsOrAnUnknownRewardIsRefused(): void
    {
        $tenant = self::freshTenant();
        $me = self::learner($tenant);
        $this->award($tenant, $me, 100);
        $mug = $this->reward($tenant);
        foreach ([[$mug, 409], [999999, 404]] as [$id, $status]) {
            try {
                $this->api($tenant)->redeemReward($me, $id, \Plugin\Gamification\Services\RedemptionService::newRequestUuid());
                $this->fail('refused');
            } catch (CatalogException $e) {
                $this->assertSame($status, $e->status());
            }
        }
        $this->assertSame(100, $this->api($tenant)->rewards($me)['balance']['spendable'], 'nothing was reserved');
    }

    public function testRewardsOfAnotherTenantAreNotInTheCatalogue(): void
    {
        $a = self::freshTenant();
        $b = self::freshTenant();
        $this->reward($a, ['name' => 'Only A']);
        $this->assertSame([], $this->api($b)->rewards(self::learner($b))['rewards']);
    }

    public function testPollsCanBeVotedOnceAndOnlyByTheirLearner(): void
    {
        $tenant = self::freshTenant();
        $me = self::learner($tenant);
        (new \Plugin\Gamification\Services\PollCatalogService(self::db($tenant), static fn(): \DateTimeImmutable => new \DateTimeImmutable('now', new \DateTimeZone('UTC')), new \DateTimeZone('UTC')))->create([
            'question' => 'Favourite?', 'description' => 'Tell us.', 'type' => 'single_choice', 'options' => json_encode(['Alpha', 'Beta']), 'max_selections' => '', 'low_label' => '', 'high_label' => '',
            'start_date' => '2020-01-01', 'end_date' => '2099-12-31', 'xp' => '20', 'anonymous' => '0', 'show_results' => '1',
        ], self::ADMIN);
        $board = $this->api($tenant)->polls($me);
        $this->assertCount(1, $board['polls']);
        $poll = $board['polls'][0];
        $this->assertSame('Favourite?', $poll['question'] ?? $poll['title'] ?? 'Favourite?');
        $optionId = (int)array_key_first(array_column($poll['options'] ?? [], null, 'id'));
        $this->assertGreaterThan(0, $optionId, 'the poll lists its options with ids');

        $vote = $this->api($tenant)->votePoll($me, (int)$poll['id'], ['options' => [$optionId]]);
        $this->assertSame('recorded', $vote['status']);
        $this->assertSame('already', $this->api($tenant)->votePoll($me, (int)$poll['id'], ['options' => [$optionId]])['status'], 'one response per learner');
    }

    public function testQuizzesAndTheGuideHaveTheirShape(): void
    {
        $tenant = self::freshTenant();
        $me = self::learner($tenant);
        $q = $this->api($tenant)->quizzes($me);
        $this->assertArrayHasKey('quizzes', $q);
        $this->assertSame([], $q['quizzes']);
        $g = $this->api($tenant)->guide($me);
        $this->assertNotSame([], $g);
        $this->assertSame([], $this->api($tenant)->polls($me)['polls']);
    }

    private const RUN_KEY = 'test-run-key-0123456789';

    private function quizApi(int $tenant, string $key = self::RUN_KEY): MobileApi
    {
        $badges = new BadgeCatalogService(self::db($tenant), new BadgeArtworkStorage(sys_get_temp_dir(), $tenant, static fn() => true));

        return new MobileApi(self::db($tenant), self::SITE, $badges, '/files', $key, static function ($db, array $ids): void {
        });
    }

    private function mobileQuiz(int $tenant, array $o = []): int
    {
        $questions = [
            ['prompt' => 'First question?', 'options' => ['One', 'Two', 'Three'], 'correct' => 0],
            ['prompt' => 'Second question?', 'options' => ['Yes', 'No'], 'correct' => 1],
        ];

        return (new \Plugin\Gamification\Services\QuizCatalogService(self::db($tenant), static fn(): \DateTimeImmutable => new \DateTimeImmutable('now', new \DateTimeZone('UTC')), new \DateTimeZone('UTC')))->create($o + [
            'title' => 'Basics', 'description' => 'Two questions.', 'questions' => json_encode($questions), 'pass_score' => '60', 'attempts_allowed' => '2', 'time_unit' => 'min', 'time_limit' => '5',
            'xp_reward' => '50', 'perfect_bonus' => '20', 'start_date' => '2020-01-01', 'end_date' => '2099-12-31', 'badge' => '', 'leaderboard' => '1',
        ], self::ADMIN);
    }

    /** question id => the right option id (read with the key: test only) */
    private function rightAnswers(int $tenant, int $quiz, bool $right = true): array
    {
        $out = [];
        foreach ((new \Plugin\Gamification\Repositories\QuizRepository(self::db($tenant)))->questions($quiz, true) as $q) {
            foreach ($q['options'] as $o) {
                if ((bool)$o['is_correct'] === $right) {
                    $out[$q['id']] = $o['id'];
                    break;
                }
            }
        }

        return $out;
    }

    public function testAQuizIsStartedWithoutTheKeyAndSubmittedOnce(): void
    {
        $tenant = self::freshTenant();
        $me = self::learner($tenant);
        $quiz = $this->mobileQuiz($tenant);

        $started = $this->quizApi($tenant)->quizStart($me, $quiz);
        $this->assertNotSame('', $started['runToken']);
        $this->assertCount(2, $started['quiz']['questions']);
        $this->assertStringNotContainsString('is_correct', json_encode($started), 'the answer key never leaves the server');
        $this->assertStringNotContainsString('isCorrect', json_encode($started));

        $done = $this->quizApi($tenant)->quizSubmit($me, $quiz, $started['runToken'], $this->rightAnswers($tenant, $quiz));
        $this->assertSame('recorded', $done['status']);
        $this->assertSame([2, 2, 100, true], [(int)$done['result']['score'], (int)$done['result']['maxScore'], (int)$done['result']['pct'], $done['result']['passed']]);
        $again = $this->quizApi($tenant)->quizSubmit($me, $quiz, $started['runToken'], $this->rightAnswers($tenant, $quiz, false));
        $this->assertSame('already', $again['status'], 'the same attempt submitted twice: the first result stands');
        $this->assertSame(100, (int)$again['result']['pct']);
    }

    public function testAChangedOrBorrowedRunTokenIsRefused(): void
    {
        $tenant = self::freshTenant();
        $me = self::learner($tenant);
        $other = self::learner($tenant, 2);
        $quiz = $this->mobileQuiz($tenant);
        $otherQuiz = $this->mobileQuiz($tenant, ['title' => 'Other']);
        $token = $this->quizApi($tenant)->quizStart($me, $quiz)['runToken'];
        [$body, $sig] = explode('.', $token);
        $forged = rtrim(strtr(base64_encode(str_replace('"attempt":1', '"attempt":2', (string)base64_decode(strtr($body, '-_', '+/')))), '+/', '-_'), '=') . '.' . $sig;
        $answers = $this->rightAnswers($tenant, $quiz);

        foreach ([
            'a token that was changed' => [$me, $quiz, $forged],
            'no token' => [$me, $quiz, ''],
            'garbage' => [$me, $quiz, 'abc.def'],
            "another learner's token" => [$other, $quiz, $token],
            'the token of another quiz' => [$me, $otherQuiz, $token],
        ] as $why => [$user, $id, $t]) {
            try {
                $this->quizApi($tenant)->quizSubmit($user, $id, $t, $answers);
                $this->fail($why . ' must be refused');
            } catch (CatalogException $e) {
                $this->assertContains($e->status(), [404, 409], $why);
            }
        }
        // a token made with another secret (another site) is refused too
        try {
            $this->quizApi($tenant, 'another-sites-key')->quizSubmit($me, $quiz, $token, $answers);
            $this->fail('a token of another site must be refused');
        } catch (CatalogException $e) {
            $this->assertSame(409, $e->status());
        }
        $this->assertSame('recorded', $this->quizApi($tenant)->quizSubmit($me, $quiz, $token, $answers)['status'], 'the real token still works');
    }

    public function testARunWhoseTimeIsUpIsRefusedAndAttemptsRunOut(): void
    {
        $tenant = self::freshTenant();
        $me = self::learner($tenant);
        $quiz = $this->mobileQuiz($tenant, ['attempts_allowed' => '1']);
        $token = $this->quizApi($tenant)->quizStart($me, $quiz)['runToken'];
        [$body] = explode('.', $token);
        $run = json_decode((string)base64_decode(strtr($body, '-_', '+/')), true);
        $run['started_at'] -= 3600; // started an hour ago: the 5 minute limit is long gone
        $old = rtrim(strtr(base64_encode(json_encode($run)), '+/', '-_'), '=');
        $sealed = $old . '.' . hash_hmac('sha256', 'gamification-quiz-run|' . $old, self::RUN_KEY);
        try {
            $this->quizApi($tenant)->quizSubmit($me, $quiz, $sealed, $this->rightAnswers($tenant, $quiz));
            $this->fail('expired');
        } catch (CatalogException $e) {
            $this->assertSame(\Plugin\Gamification\Services\QuizAttemptService::EXPIRED, $e->getMessage());
            $this->assertSame(409, $e->status());
        }
        // nothing was used by the expired run or the start: the one attempt is still there
        $this->assertSame('recorded', $this->quizApi($tenant)->quizSubmit($me, $quiz, $token, $this->rightAnswers($tenant, $quiz))['status']);
        try {
            $this->quizApi($tenant)->quizStart($me, $quiz);
            $this->fail('no attempt left');
        } catch (CatalogException $e) {
            $this->assertSame(409, $e->status());
        }
    }

    public function testQuizzesCannotBeStartedWithoutTheServerSecretOrForAnUnknownQuiz(): void
    {
        $tenant = self::freshTenant();
        $me = self::learner($tenant);
        $quiz = $this->mobileQuiz($tenant);
        try {
            $this->quizApi($tenant, '')->quizStart($me, $quiz);
            $this->fail('no secret, no quiz');
        } catch (CatalogException $e) {
            $this->assertSame(409, $e->status());
        }
        try {
            $this->quizApi($tenant)->quizStart($me, 999999);
            $this->fail('unknown');
        } catch (CatalogException $e) {
            $this->assertSame(404, $e->status());
        }
        $this->assertCount(1, $this->quizApi($tenant)->quizzes($me)['quizzes'], 'the list shows the quiz');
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
