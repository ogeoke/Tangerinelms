<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Events\EventSubscriber;
use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Integration\OutboxProcessor;
use Plugin\Gamification\Repositories\AchievementSourceRepository;
use Plugin\Gamification\Repositories\OutboxRepository;
use Plugin\Gamification\Services\AchievementCatalogService;
use Plugin\Gamification\Services\AchievementEvaluator;
use Plugin\Gamification\Services\AchievementService;
use Plugin\Gamification\Services\BadgeService;
use Plugin\Gamification\Services\EventSubscribers;
use Plugin\Gamification\Services\LearnerCatalogService;
use Plugin\Gamification\Services\LevelCatalogService;
use Plugin\Gamification\Services\RuleEngine;

/**
 * M7 achievement runtime on a real server: trusted counts per type (Tangerine365
 * LMS tables, server-scored quiz attempts, poll responses, held badges,
 * the reward projection), progress recording, unlock once (replay, retry,
 * concurrency), trusted earned time, chained unlocks, historical
 * revocation, card states and tenant isolation (A, B, Enterprise).
 */
abstract class AchievementRuntimeIntegrationTestCase extends M7IntegrationTestCase
{
    private static int $seq = 100;

    private static function id(): int
    {
        return self::$seq++;
    }

    private function ach(?int $tenant, string $type, int $target, array $extra = []): int
    {
        return (new AchievementCatalogService(self::db($tenant)))->create($extra + [
            'name' => $type . ' ' . self::id(), 'description' => 'Goal.', 'icon' => 'trophy', 'type' => $type, 'target' => (string)$target,
            'xp_reward' => '0', 'badge' => '', 'active' => '1',
        ], self::ADMIN);
    }

    private function evaluator(?int $tenant): AchievementEvaluator
    {
        return new AchievementEvaluator(self::db($tenant));
    }

    private static function at(string $utc = '2026-02-03 10:00:00'): \DateTimeImmutable
    {
        return new \DateTimeImmutable($utc, new \DateTimeZone('UTC'));
    }

    private function row(?int $tenant, int $achievement, int $user): ?array
    {
        return self::db($tenant)->selectOne('SELECT current_progress, unlocked_at, ledger_id FROM {user_achievements} WHERE {tenant} AND achievement_id = :a AND user_id = :u', ['a' => $achievement, 'u' => $user]);
    }

    private function source(?int $tenant, int $user, string $type, ?string $ref = null, array $config = []): ?int
    {
        return (new AchievementSourceRepository(self::db($tenant)))->count($user, ['type' => $type, 'scope_ref' => $ref, 'config' => $config]);
    }

    private function cards(?int $tenant, int $user): array
    {
        return array_column((new LearnerCatalogService(self::db($tenant), $this->badgeCatalog($tenant), ''))->achievements($user), null, 'id');
    }

    private function ledgerRows(?int $tenant, int $user, string $ref): int
    {
        return (int)self::db($tenant)->scalar('SELECT COUNT(*) AS n FROM {xp_ledger} WHERE {tenant} AND user_id = :u AND source_ref = :r', ['u' => $user, 'r' => $ref]);
    }

    // ------------------------------------------------------------------ trusted sources per type

    public function testCountsComeFromTrustedSourcesOnly(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        // course_completion: only status 2 enrolments count.
        foreach ([[1, 2], [2, 2], [3, 1]] as [$c, $status]) {
            $course = self::id();
            self::sql("INSERT INTO learning_course (idCourse, name) VALUES ($course, 'C$c')");
            self::sql("INSERT INTO learning_courseuser (idUser, idCourse, level, status, waiting) VALUES ($u, $course, 3, $status, 0)");
        }
        $this->assertSame(2, $this->source($t, $u, 'course_completion'));
        // lo_completion: completed / passed rows in a course; object type scope.
        foreach ([['scormorg', 'passed'], ['item', 'completed'], ['htmlpage', 'completed'], ['video', 'attempted'], ['test', 'failed']] as [$type, $status]) {
            $org = self::id();
            self::sql("INSERT INTO learning_organization (idOrg, idCourse, objectType) VALUES ($org, 9, '$type')");
            self::sql("INSERT INTO learning_commontrack (idReference, idUser, idTrack, objectType, status) VALUES ($org, $u, " . self::id() . ", '$type', '$status')");
        }
        $this->assertSame(3, $this->source($t, $u, 'lo_completion'));
        $this->assertSame(1, $this->source($t, $u, 'lo_completion', 'type:scorm'));
        $this->assertSame(2, $this->source($t, $u, 'lo_completion', 'type:document'), 'document = file + HTML page');
        $this->assertSame(0, $this->source($t, $u, 'lo_completion', 'type:video'), 'attempted is not completed');
        // quiz_passed (gamification): distinct quizzes with a server-scored pass; min_score on score_pct.
        [$q1, $q2, $q3] = [$this->quiz($t), $this->quiz($t), $this->quiz($t)];
        $this->attempt($t, $q1, $u, 1, 70, true);
        $this->attempt($t, $q1, $u, 2, 100, true);
        $this->attempt($t, $q2, $u, 1, 90, true);
        $this->attempt($t, $q3, $u, 1, 40, false);
        $this->assertSame(2, $this->source($t, $u, 'quiz_passed', 'gamification'));
        $this->assertSame(2, $this->source($t, $u, 'quiz_passed', 'gamification', ['min_score' => 90]));
        $this->assertSame(1, $this->source($t, $u, 'quiz_passed', 'gamification', ['min_score' => 95]));
        // perfect_quiz: distinct quizzes with a 100% attempt (a retake of the same quiz does not add one).
        $this->attempt($t, $q1, $u, 3, 100, true);
        $this->assertSame(1, $this->source($t, $u, 'perfect_quiz'));
        // quiz_passed (course tests): Tangerine365's rule - 'passed', or 'valid' with score + bonus >= required.
        foreach ([[1, 60, 'valid', 55, 5], [1, 60, 'valid', 50, 5], [0, 10, 'passed', 3, 0], [1, 60, 'not_passed', 90, 0]] as [$pointType, $required, $status, $score, $bonus]) {
            $test = self::id();
            self::sql("INSERT INTO learning_test (idTest, point_type, point_required) VALUES ($test, $pointType, $required)");
            self::sql("INSERT INTO learning_testtrack (idTrack, idUser, idReference, idTest, number_of_attempt, score, bonus_score, score_status) VALUES (" . self::id() . ", $u, 0, $test, 1, $score, $bonus, '$status')");
        }
        $this->assertSame(2, $this->source($t, $u, 'quiz_passed', 'course_tests'));
        $this->assertSame(1, $this->source($t, $u, 'quiz_passed', 'course_tests', ['min_score' => 60]), 'min score: percentage tests only');
        $this->assertSame(4, $this->source($t, $u, 'quiz_passed', 'any'));
        // certificates: course + aggregated assignments.
        self::sql("INSERT INTO learning_certificate_assign (id_certificate, id_course, id_user) VALUES (1, 1, $u)");
        self::sql("INSERT INTO learning_aggregated_cert_assign (idUser, idCertificate, idAssociation) VALUES ($u, 2, 3)");
        $this->assertSame(2, $this->source($t, $u, 'certificate_earned'));
        // poll_answered: stored responses.
        $this->pollResponse($t, $u);
        $this->pollResponse($t, $u);
        $this->assertSame(2, $this->source($t, $u, 'poll_answered'));
        // learning_streak (Streak Tracking S6): the longest run of recorded qualifying days - none here.
        $this->assertSame(0, $this->source($t, $u, 'learning_streak'));
        // No trusted source: never evaluated.
        $this->assertNull($this->source($t, $u, 'learning_hours'));
        // Another learner's data never counts.
        $other = self::learner($t, 2);
        $this->assertSame([0, 0, 0, 0], [$this->source($t, $other, 'course_completion'), $this->source($t, $other, 'lo_completion'), $this->source($t, $other, 'quiz_passed', 'any'), $this->source($t, $other, 'poll_answered')]);
    }

    public function testBadgeLevelAndXpCounts(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        (new LevelCatalogService(self::db($t)))->ensureDefaults();
        $ladder = (new LevelCatalogService(self::db($t)))->ladder();
        $repeat = $this->newBadge($t, 'Repeat', 'Learning', 3);
        $once = $this->newBadge($t, 'Once', 'Engagement');
        $badges = new BadgeService(self::db($t));
        $badges->grantAutomatic($u, $repeat, 'rule', 'r:1');
        $badges->grantAutomatic($u, $repeat, 'rule', 'r:2');
        $badges->grantAutomatic($u, $once, 'rule', 'o:1');
        $this->assertSame(2, $this->source($t, $u, 'badge_earned'), 'distinct badges');
        $this->assertSame(2, $this->source($t, $u, 'badge_earned', 'badge:' . $repeat), 'one badge: its grants');
        $this->assertSame(1, $this->source($t, $u, 'badge_earned', 'category:Engagement'));
        self::sql('UPDATE ' . Db::table('user_badges') . " SET revoked_at = '2026-01-01 00:00:00' WHERE badge_id = $once AND user_id = $u");
        $this->assertSame(1, $this->source($t, $u, 'badge_earned'), 'a revoked grant does not count');
        // xp_earned: lifetime earned; level_reached: LevelService on the balance.
        $second = $ladder[1];
        $this->assertSame(0, $this->source($t, $u, 'level_reached', 'level:' . $second['id']));
        $this->award($t, $u, $second['min_xp']);
        $this->assertSame(1, $this->source($t, $u, 'level_reached', 'level:' . $second['id']));
        $this->assertSame(0, $this->source($t, $u, 'level_reached', 'level:' . $ladder[2]['id']));
        $this->assertSame($second['min_xp'], $this->source($t, $u, 'xp_earned'));
    }

    // ------------------------------------------------------------------ evaluation

    public function testProgressIsRecordedAndUnlockHappensOnceAtEventTime(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $badge = $this->newBadge($t, 'Finisher');
        $a = $this->ach($t, 'poll_answered', 3, ['xp_reward' => '40', 'badge' => (string)$badge]);
        $locked = $this->ach($t, 'poll_answered', 10);
        $this->assertSame('locked', $this->cards($t, $u)[$a]['state']);
        $this->pollResponse($t, $u);
        $this->evaluator($t)->evaluate($u, self::at());
        $this->assertSame([1, null], [(int)$this->row($t, $a, $u)['current_progress'], $this->row($t, $a, $u)['unlocked_at']]);
        $card = $this->cards($t, $u)[$a];
        $this->assertSame(['in_progress', 1, 3], [$card['state'], $card['current'], $card['target']], 'server-decided card state');
        // A page view never evaluates: data reaching the target is not "earned" until a trusted run.
        $this->pollResponse($t, $u);
        $this->pollResponse($t, $u);
        $this->assertSame('in_progress', $this->cards($t, $u)[$a]['state']);
        $this->assertSame([$a], $this->evaluator($t)->evaluate($u, self::at('2026-02-03 10:00:07')));
        $row = $this->row($t, $a, $u);
        $local = self::at('2026-02-03 10:00:07')->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
        $this->assertSame($local, substr((string)$row['unlocked_at'], 0, 19), 'earned time = the trusted event time');
        $this->assertSame([3, 'earned'], [$this->cards($t, $u)[$a]['current'], $this->cards($t, $u)[$a]['state']]);
        $this->assertSame([3, 'in_progress'], [$this->cards($t, $u)[$locked]['current'], $this->cards($t, $u)[$locked]['state']]);
        // Replays pay nothing more: one ledger row, one badge grant, one unlock.
        for ($i = 0; $i < 3; $i++) {
            $this->assertSame([], $this->evaluator($t)->evaluate($u, self::at('2026-02-04 09:00:00')));
        }
        $this->assertSame(1, $this->ledgerRows($t, $u, 'achievement:' . $a));
        $this->assertSame(1, $this->rows('user_badges', 'badge_id = :b AND user_id = :u', ['b' => $badge, 'u' => $u]));
        $this->assertSame($local, substr((string)$this->row($t, $a, $u)['unlocked_at'], 0, 19), 'a replay never moves the earned time');
        $this->assertSame(1, (new LearnerCatalogService(self::db($t), $this->badgeCatalog($t), ''))->counts($u)['achievements'], 'Hub counter from the same rows');
    }

    public function testUnsupportedDisabledAndOtherLearnersAreNeverUnlocked(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $streak = $this->ach($t, 'learning_streak', 1);
        $hours = $this->ach($t, 'learning_hours', 1);
        $disabled = $this->ach($t, 'poll_answered', 1, ['active' => '0']);
        $this->pollResponse($t, $u);
        $this->assertSame([], $this->evaluator($t)->evaluate($u, self::at()));
        $this->assertNull($this->row($t, $streak, $u));
        $this->assertNull($this->row($t, $hours, $u));
        $this->assertNull($this->row($t, $disabled, $u));
        $cards = $this->cards($t, $u);
        $this->assertSame(['locked', true], [$cards[$streak]['state'], $cards[$streak]['tracked']], 'a streak achievement is tracked (S6) but no day was recorded: locked');
        $this->assertSame(['locked', false], [$cards[$hours]['state'], $cards[$hours]['tracked']]);
        $this->assertArrayNotHasKey($disabled, $cards, 'a disabled achievement nobody earned is hidden');
        // A learner of another tenant / an unknown learner: nothing is written.
        $foreign = self::learner(self::freshTenant());
        $this->assertSame([], $this->evaluator($t)->evaluate($foreign, self::at()));
        $this->assertSame([], $this->evaluator($t)->evaluate(999999, self::at()));
        $this->assertSame(0, $this->rows('user_achievements', 'user_id IN (:a, :b)', ['a' => $foreign, 'b' => 999999]));
    }

    public function testChainedUnlocksTerminateAndRewardOnce(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $badge = $this->newBadge($t, 'Voter');
        $first = $this->ach($t, 'poll_answered', 1, ['badge' => (string)$badge, 'xp_reward' => '10']);
        $second = $this->ach($t, 'badge_earned', 1, ['badge_scope' => 'specific', 'scope_badge' => (string)$badge, 'xp_reward' => '15']);
        $third = $this->ach($t, 'xp_earned', 25, ['xp_reward' => '5']);
        $fourth = $this->ach($t, 'xp_earned', 31);
        $this->pollResponse($t, $u);
        $unlocked = $this->evaluator($t)->evaluate($u, self::at());
        sort($unlocked);
        $this->assertSame([$first, $second, $third], $unlocked, 'badge -> badge_earned -> xp_earned, then stops');
        $this->assertSame(30, (int)self::db($t)->scalar('SELECT xp_total FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $u]));
        $this->assertNull($this->row($t, $fourth, $u)['unlocked_at']);
        $this->assertSame(30, (int)$this->row($t, $fourth, $u)['current_progress']);
        $this->assertSame([], $this->evaluator($t)->evaluate($u, self::at()));
        $this->assertSame([1, 1, 1], [$this->ledgerRows($t, $u, 'achievement:' . $first), $this->ledgerRows($t, $u, 'achievement:' . $second), $this->ledgerRows($t, $u, 'achievement:' . $third)]);
    }

    public function testRevocationIsHistoricalAndRevokedUnlocksAreNotReEarned(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $badge = $this->newBadge($t, 'Held');
        $a = $this->ach($t, 'badge_earned', 1);
        (new BadgeService(self::db($t)))->grantAutomatic($u, $badge, 'rule', 'h:1');
        $this->assertSame([$a], $this->evaluator($t)->evaluate($u, self::at()));
        self::sql('UPDATE ' . Db::table('user_badges') . " SET revoked_at = '2026-02-05 00:00:00' WHERE badge_id = $badge AND user_id = $u");
        $this->evaluator($t)->evaluate($u, self::at('2026-02-06 00:00:00'));
        $this->assertNotNull($this->row($t, $a, $u)['unlocked_at'], 'earned stays earned');
        $this->assertSame('earned', $this->cards($t, $u)[$a]['state']);
        // An admin-revoked unlock is history: not re-earned automatically.
        self::sql('UPDATE ' . Db::table('user_achievements') . " SET revoked_at = '2026-02-07 00:00:00' WHERE achievement_id = $a AND user_id = $u");
        (new BadgeService(self::db($t)))->grantAutomatic($u, $this->newBadge($t, 'Another'), 'rule', 'h:2');
        $this->assertSame([], $this->evaluator($t)->evaluate($u, self::at('2026-02-08 00:00:00')));
    }

    public function testManualUnlockAndAutomaticUnlockShareOneIdentity(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $a = $this->ach($t, 'poll_answered', 2, ['xp_reward' => '20']);
        $this->pollResponse($t, $u);
        $this->evaluator($t)->evaluate($u, self::at());
        (new AchievementService(self::db($t)))->unlockManual($u, $a, self::ADMIN, 'Awarded by hand');
        $this->pollResponse($t, $u);
        $this->assertSame([], $this->evaluator($t)->evaluate($u, self::at()));
        $this->assertSame(1, $this->rows('user_achievements', 'achievement_id = :a AND user_id = :u', ['a' => $a, 'u' => $u]), 'one row per (learner, achievement)');
        $this->assertSame(1, $this->ledgerRows($t, $u, 'achievement:' . $a));
    }

    public function testEarnedTimeIsLmsLocalTimeAcrossDst(): void
    {
        $zone = date_default_timezone_get();
        date_default_timezone_set('Europe/Rome');
        try {
            $t = self::freshTenant();
            [$u1, $u2] = [self::learner($t, 1), self::learner($t, 2)];
            $a = $this->ach($t, 'poll_answered', 1);
            $this->pollResponse($t, $u1);
            $this->pollResponse($t, $u2);
            $this->evaluator($t)->evaluate($u1, self::at('2026-03-29 00:30:00')); // 01:30 CET, before the change
            $this->evaluator($t)->evaluate($u2, self::at('2026-03-29 01:30:00')); // 03:30 CEST, after it
            $this->assertSame(['2026-03-29 01:30:00', '2026-03-29 03:30:00'], [substr((string)$this->row($t, $a, $u1)['unlocked_at'], 0, 19), substr((string)$this->row($t, $a, $u2)['unlocked_at'], 0, 19)], 'one canonical basis: the LMS (PHP) time zone, DST-aware, no fixed-hour shift');
            $card = $this->cards($t, $u2)[$a];
            $this->assertSame('Mar 29, 2026', date('M j, Y', strtotime($card['unlocked_at'])), 'the page shows the LMS-local date');
            $this->evaluator($t)->evaluate($u1, self::at('2026-03-30 00:00:00'));
            $this->assertSame('2026-03-29 01:30:00', substr((string)$this->row($t, $a, $u1)['unlocked_at'], 0, 19), 'a later run never moves it');
        } finally {
            date_default_timezone_set($zone);
        }
    }

    public function testDeductionsAndReversalsAgainstXpAndLevelAchievements(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        (new LevelCatalogService(self::db($t)))->ensureDefaults();
        $second = (new LevelCatalogService(self::db($t)))->ladder()[1];
        $engine = new \Plugin\Gamification\Services\RewardEngine(self::db($t));
        $earned = $this->ach($t, 'xp_earned', 100);
        $milestone = $this->ach($t, 'xp_earned', 1000);
        $level = $this->ach($t, 'level_reached', 1, ['level' => (string)$second['id']]);
        $award = $engine->award(\Plugin\Gamification\Rewards\RewardRequest::automaticAward($u, max(150, $second['min_xp']), \Plugin\Gamification\Rewards\IdempotencyKey::forEvent('course.completed', $u, 'rule', 'xp:1', 1)))->transactionId;
        $gained = max(150, $second['min_xp']);
        $this->evaluator($t)->evaluate($u, self::at());
        $this->assertNotNull($this->row($t, $earned, $u)['unlocked_at']);
        $this->assertNotNull($this->row($t, $level, $u)['unlocked_at']);
        $this->assertSame($gained, (int)$this->row($t, $milestone, $u)['current_progress']);
        // A reversal takes the award back from the balance and from lifetime earned:
        // unearned progress follows the current value; earned stays earned (no silent revocation).
        $engine->reverse($award, self::ADMIN, 'Awarded in error');
        $this->evaluator($t)->evaluate($u, self::at('2026-02-04 10:00:00'));
        $this->assertSame(0, (int)$this->row($t, $milestone, $u)['current_progress'], 'unearned progress reflects the current authoritative value');
        $this->assertNotNull($this->row($t, $earned, $u)['unlocked_at'], 'historical: no silent revocation');
        $this->assertNotNull($this->row($t, $level, $u)['unlocked_at'], 'earned stays earned when the level drops');
        // A deduction lowers the balance but not lifetime earned ("XP earned" counts lifetime XP).
        $engine->award(\Plugin\Gamification\Rewards\RewardRequest::automaticAward($u, 400, \Plugin\Gamification\Rewards\IdempotencyKey::forEvent('course.completed', $u, 'rule', 'xp:2', 1)));
        $engine->deduct(\Plugin\Gamification\Rewards\RewardRequest::manualDeduction($u, 300, self::ADMIN, 'Correction'));
        $this->evaluator($t)->evaluate($u, self::at('2026-02-05 10:00:00'));
        $this->assertSame(400, (int)$this->row($t, $milestone, $u)['current_progress'], 'a deduction does not lower lifetime-earned progress');
        $this->assertSame(['earned', 'earned', 'in_progress'], [$this->cards($t, $u)[$earned]['state'], $this->cards($t, $u)[$level]['state'], $this->cards($t, $u)[$milestone]['state']]);
    }

    // ------------------------------------------------------------------ event path, retries, concurrency

    public function testDeliveredEventsEvaluateAfterTheirRewardsAndRetriesDoNotEarnTwice(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $a = $this->ach($t, 'course_completion', 1, ['xp_reward' => '30']);
        $course = self::id();
        self::sql("INSERT INTO learning_courseuser (idUser, idCourse, level, status, waiting, date_complete) VALUES ($u, $course, 3, 2, 0, '2026-02-10 08:30:00')");
        self::sql("INSERT INTO learning_course (idCourse, name) VALUES ($course, 'Done')");
        $event = NormalizedEvent::create('course.completed', $u, self::at('2026-02-10 08:30:00'), ['course_id' => $course]);
        $outbox = new OutboxRepository(self::db($t));
        $fails = 1;
        $flaky = new class ($fails) implements EventSubscriber {
            public function __construct(private int $fails)
            {
            }

            public function onEvent(NormalizedEvent $event): array
            {
                if ($this->fails-- > 0) {
                    throw new \RuntimeException('transient failure after the unlock');
                }
                return [];
            }
        };
        $clock = static fn(): \DateTimeImmutable => new \DateTimeImmutable('2026-02-10 08:31:00', new \DateTimeZone('UTC'));
        $processor = new OutboxProcessor(self::db(null), static fn(Db $db): RuleEngine => new RuleEngine($db, null, new \DateTimeZone('UTC')), static function (): void {
        }, $clock, [], null, static fn(Db $s): array => array_merge(EventSubscribers::for($s), [$flaky]));
        $id = $outbox->enqueue($event, null, $clock());
        $first = $processor->processIds([$id]);
        $this->assertSame(1, $first['retried'], 'the row is retried');
        $this->assertNotNull($this->row($t, $a, $u)['unlocked_at']);
        $later = new \DateTimeImmutable('2026-02-10 09:00:00', new \DateTimeZone('UTC'));
        $retry = new OutboxProcessor(self::db(null), static fn(Db $db): RuleEngine => new RuleEngine($db, null, new \DateTimeZone('UTC')), static function (): void {
        }, static fn() => $later, [], null, static fn(Db $s): array => array_merge(EventSubscribers::for($s), [$flaky]));
        $this->assertSame(1, $retry->run(10)['processed']);
        $this->assertSame(1, $this->ledgerRows($t, $u, 'achievement:' . $a), 'the retry paid nothing more');
        $local = self::at('2026-02-10 08:30:00')->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
        $this->assertSame($local, substr((string)$this->row($t, $a, $u)['unlocked_at'], 0, 19), 'earned at the event time, not the delivery time');
    }

    public function testConcurrentEvaluationsUnlockOnce(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $badge = $this->newBadge($t, 'Race');
        $a = $this->ach($t, 'poll_answered', 2, ['xp_reward' => '25', 'badge' => (string)$badge]);
        $b = $this->ach($t, 'poll_answered', 5);
        $this->pollResponse($t, $u);
        $this->pollResponse($t, $u);
        $results = $this->runConcurrently($t, array_fill(0, 6, ['type' => 'evaluate', 'user' => $u, 'at' => '2026-02-11 12:00:00']));
        $unlocks = 0;
        foreach ($results as $r) {
            $this->assertTrue($r['ok'], json_encode($r));
            $unlocks += count($r['unlocked']);
        }
        $this->assertSame(1, $unlocks, 'exactly one run unlocked it');
        $this->assertSame(1, $this->ledgerRows($t, $u, 'achievement:' . $a));
        $this->assertSame(1, $this->rows('user_badges', 'badge_id = :b AND user_id = :u', ['b' => $badge, 'u' => $u]));
        $this->assertSame(2, (int)$this->row($t, $b, $u)['current_progress']);
        $this->assertSame(25, (int)self::db($t)->scalar('SELECT xp_total FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $u]));
    }

    // ------------------------------------------------------------------ tenants

    public function testTenantIsolationAcrossAandBandEnterprise(): void
    {
        $ua = 1001;
        $ub = 2001;
        $ue = 11;
        $ids = [];
        foreach ([[self::A, $ua], [self::B, $ub], [null, $ue]] as [$tenant, $user]) {
            $ids[$tenant ?? 0] = $this->ach($tenant, 'poll_answered', 1, ['xp_reward' => '7']);
            $this->pollResponse($tenant, $user);
        }
        $this->assertSame([$ids[self::A]], $this->evaluator(self::A)->evaluate($ua, self::at()));
        $this->assertSame([], $this->evaluator(self::A)->evaluate($ub, self::at()), 'tenant A cannot evaluate a learner of B');
        $this->assertSame([], $this->evaluator(self::B)->evaluate($ua, self::at()));
        $this->assertSame([$ids[self::B]], $this->evaluator(self::B)->evaluate($ub, self::at()));
        $this->assertSame([$ids[0]], $this->evaluator(null)->evaluate($ue, self::at()));
        $this->assertSame(0, $this->rows('user_achievements', 'tenant_id = 0'), 'Enterprise is NULL, never 0');
        $this->assertSame(1, $this->rows('user_achievements', 'tenant_id IS NULL AND user_id = :u', ['u' => $ue]));
        $this->assertSame(1, $this->rows('user_achievements', 'tenant_id = :t AND user_id = :u', ['t' => self::A, 'u' => $ua]));
        // A's learner's poll responses never count for B's catalog, and vice versa.
        $this->assertSame(0, $this->source(self::B, $ua, 'poll_answered'));
        $this->assertArrayNotHasKey($ids[self::B], $this->cards(self::A, $ua));
    }
}
