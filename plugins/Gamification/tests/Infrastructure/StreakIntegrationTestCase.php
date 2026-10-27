<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Repositories\StreakRepository;
use Plugin\Gamification\Services\StreakService;
use Plugin\Gamification\Streaks\StreakCalculator;
use Plugin\Gamification\Streaks\StreakCategory;

/**
 * Streak Tracking S1: the authoritative day records (StreakRepository) and
 * the summary rebuild (StreakService) on a real database.
 *
 * Tenant isolation runs in four directions - Cloud A -> B, Cloud B -> A,
 * Enterprise (tenant_id IS NULL) -> Cloud and Cloud -> Enterprise - with a
 * stray day row of the foreign tenant on the same learner id and day.
 */
abstract class StreakIntegrationTestCase extends CatalogIntegrationTestCase
{
    private static int $enterpriseLearner = 40;

    /** @return list<array{0: ?int, 1: ?int, 2: string}> [owner tenant, foreign tenant, label] */
    private function directions(): array
    {
        return [[self::freshTenant(), self::freshTenant(), 'A->B'], [self::freshTenant(), self::freshTenant(), 'B->A'],
            [null, self::freshTenant(), 'Enterprise->Cloud'], [self::freshTenant(), null, 'Cloud->Enterprise']];
    }

    /** A learner of the tenant no other test of this class uses (Enterprise: users 40-99). */
    private static function newLearner(?int $tenant, int $i = 1): int
    {
        return $tenant === null ? self::$enterpriseLearner++ : self::learner($tenant, $i);
    }

    private static function days(?int $tenant): StreakRepository
    {
        return new StreakRepository(self::db($tenant));
    }

    private static function service(?int $tenant): StreakService
    {
        return new StreakService(self::db($tenant));
    }

    private static function owner(?int $tenant): string
    {
        return $tenant === null ? 'tenant_id IS NULL' : 'tenant_id = ' . $tenant;
    }

    /** [current_streak, longest_streak, last_activity_date] as stored. */
    private function stored(?int $tenant, int $user): ?array
    {
        $row = self::db($tenant)->selectOne('SELECT current_streak, longest_streak, last_activity_date FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $user]);
        return $row === null ? null : [(int)$row['current_streak'], (int)$row['longest_streak'], $row['last_activity_date'] === null ? null : StreakCalculator::date((string)$row['last_activity_date'])];
    }

    public function testRecordingADayIsIdempotentAndCategoriesAccumulate(): void
    {
        $t = self::freshTenant();
        $u = self::newLearner($t);
        $repo = self::days($t);
        $this->assertTrue($repo->record($u, '2026-10-14', 'lo.completed'), 'a new day');
        $this->assertFalse($repo->record($u, '2026-10-14', 'lo.completed'), 'the same activity again: no change');
        $this->assertFalse($repo->record($u, '2026-10-14', 'course.completed'), 'another event of the same category: no change');
        $this->assertSame(StreakCategory::PROGRESS, $repo->categories($u, '2026-10-14'));
        $this->assertTrue($repo->record($u, '2026-10-14', 'quiz.completed'), 'a new category on the day');
        $this->assertTrue($repo->record($u, '2026-10-14 23:59:59', 'user.login'));
        $this->assertSame(StreakCategory::ALL, $repo->categories($u, '2026-10-14'));
        $this->assertSame(1, $this->rows('streak_log', self::owner($t) . " AND user_id = $u"), 'several activities on one day: one row');
        $this->assertSame('lo.completed', self::db($t)->scalar('SELECT qualifying_event FROM {streak_log} WHERE {tenant} AND user_id = :u', ['u' => $u]), 'the first qualifying event is kept');
        $this->assertNull($repo->categories($u, '2026-10-13'));
    }

    public function testOnlyApprovedEventsCanBeRecorded(): void
    {
        $t = self::freshTenant();
        $u = self::newLearner($t);
        foreach (['poll.completed', 'test.passed', 'quiz.passed', 'course.enrolled', 'certificate.earned', 'competency.earned', 'challenge.completed', 'manual.adjustment'] as $event) {
            try {
                self::days($t)->record($u, '2026-10-14', $event);
                $this->fail("$event was recorded");
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('Not a streak-qualifying event', $e->getMessage(), $event);
            }
        }
        $this->assertSame(0, $this->rows('streak_log', "user_id = $u"), 'nothing persisted - Polls never reach the day log');
    }

    public function testDaysFollowTheModeMask(): void
    {
        $t = self::freshTenant();
        $u = self::newLearner($t);
        $repo = self::days($t);
        $repo->record($u, '2026-10-10', 'lo.completed');
        $repo->record($u, '2026-10-11', 'test.completed');
        $repo->record($u, '2026-10-12', 'user.login');
        $repo->record($u, '2026-10-12', 'course.completed');
        $repo->record($u, '2026-10-13', 'user.login');
        $this->assertSame(['2026-10-10', '2026-10-12'], $repo->days($u, StreakCategory::maskFor('course_progress')));
        $this->assertSame(['2026-10-11'], $repo->days($u, StreakCategory::maskFor('quiz_attempt')));
        $this->assertSame(['2026-10-12', '2026-10-13'], $repo->days($u, StreakCategory::maskFor('login')));
        $this->assertSame(['2026-10-10', '2026-10-11', '2026-10-12', '2026-10-13'], $repo->days($u, StreakCategory::maskFor('any')));
        $this->assertSame(['2026-10-11', '2026-10-12'], $repo->days($u, StreakCategory::ALL, '2026-10-11', '2026-10-12'), 'a date window');
        $this->assertSame([], $repo->days($u, 0));
        $this->assertSame([], $repo->days($u, 64), 'unknown bits select nothing');
    }

    /** A stray day row of another tenant (same learner id, same day) never blocks, is never read, never counted, never changed. */
    public function testAnotherTenantsDayNeverBlocksOrCountsInEveryDirection(): void
    {
        foreach ($this->directions() as $n => [$owner, $foreign, $label]) {
            $u = self::newLearner($owner, 2);
            self::days($foreign)->record($u, '2026-10-12', 'lo.completed');
            self::days($foreign)->record($u, '2026-10-13', 'lo.completed');
            self::days($foreign)->record($u, '2026-10-14', 'user.login');
            $repo = self::days($owner);
            $this->assertNull($repo->categories($u, '2026-10-13'), "$label: the foreign day is not this tenant's");
            $this->assertSame([], $repo->days($u, StreakCategory::ALL), "$label: no foreign days read");
            $this->assertTrue($repo->record($u, '2026-10-13', 'quiz.completed'), "$label: the legitimate day is not blocked by the foreign row");
            $this->assertSame(StreakCategory::ASSESSMENT, $repo->categories($u, '2026-10-13'), "$label: own categories only");
            $this->assertSame(StreakCategory::PROGRESS, self::days($foreign)->categories($u, '2026-10-13'), "$label: the foreign row is unchanged");
            $summary = self::service($owner)->recalculate($u, StreakCategory::ALL);
            $this->assertSame(['2026-10-13', 1, 1], [$summary->lastDay, $summary->run, $summary->longest], "$label: the foreign days are not counted");
            $this->assertSame([1, 1, '2026-10-13'], $this->stored($owner, $u), $label);
            $this->assertSame(3, $this->rows('streak_log', self::owner($foreign) . " AND user_id = $u"), "$label: foreign rows kept");
            $this->assertSame(1, $this->rows('streak_log', self::owner($owner) . " AND user_id = $u"), $label);
        }
    }

    /** Same tenant (Cloud and Enterprise NULL): one row per learner and day, enforced by the unique key itself. */
    public function testASameTenantDuplicateDayIsRefusedByTheKey(): void
    {
        foreach ([self::freshTenant(), null] as $tenant) {
            $label = $tenant === null ? 'Enterprise' : 'Cloud';
            $u = self::newLearner($tenant, 3);
            self::days($tenant)->record($u, '2026-10-14', 'lo.completed');
            $sql = 'INSERT INTO ' . \Plugin\Gamification\Infrastructure\Db::table('streak_log') . ' (tenant_id, user_id, activity_date, categories, created_at) VALUES ('
                . ($tenant === null ? 'NULL' : $tenant) . ", $u, '2026-10-14', 2, '2026-10-14 10:00:00')";
            $this->assertNotNull(self::$raw->exec($sql), "$label: a second row for the same day is refused");
            $this->assertSame(1, $this->rows('streak_log', self::owner($tenant) . " AND user_id = $u"), $label);
        }
    }

    /** Arrival order (late, out of order, repeated) never changes the result. */
    public function testTheSummaryIsTheSameForEveryArrivalOrder(): void
    {
        $t = self::freshTenant();
        $days = ['2026-10-01', '2026-10-02', '2026-10-03', '2026-10-05', '2026-10-06', '2026-10-06', '2026-10-02'];
        $expected = StreakCalculator::summarize($days);
        $this->assertSame(['2026-10-06', 2, 3], [$expected->lastDay, $expected->run, $expected->longest]);
        mt_srand(14);
        foreach ([1, 2, 3, 4, 5] as $i) {
            $u = self::newLearner($t, $i);
            $order = $days;
            shuffle($order);
            foreach ($order as $day) {
                self::days($t)->record($u, $day, 'lo.completed');
                self::service($t)->recalculate($u, StreakCategory::PROGRESS); // after every arrival, as event processing will
            }
            $this->assertSame([2, 3, '2026-10-06'], $this->stored($t, $u), implode(',', $order));
        }
        // A late day joins the two runs.
        $u = self::newLearner($t, 1);
        self::days($t)->record($u, '2026-10-04', 'test.completed');
        $this->assertSame([2, 3, '2026-10-06'], $this->stored($t, $u), 'not yet recalculated');
        self::service($t)->recalculate($u, StreakCategory::PROGRESS);
        $this->assertSame([2, 3, '2026-10-06'], $this->stored($t, $u), 'an assessment day does not count in course-progress mode');
        $joined = self::service($t)->recalculate($u, StreakCategory::PROGRESS | StreakCategory::ASSESSMENT);
        $this->assertSame([6, 6, '2026-10-06'], $this->stored($t, $u), 'the late day joins both runs: the longest grows');
        $this->assertTrue($joined->equals(self::service($t)->summary($u)));
    }

    public function testRecalculationIsIdempotentAndRepairsACorruptSummary(): void
    {
        $t = self::freshTenant();
        $u = self::newLearner($t);
        foreach (['2026-10-12', '2026-10-13'] as $day) {
            self::days($t)->record($u, $day, 'lo.completed');
        }
        self::service($t)->recalculate($u, StreakCategory::PROGRESS);
        $before = self::db($t)->selectOne('SELECT * FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $u]);
        sleep(1);
        self::service($t)->recalculate($u, StreakCategory::PROGRESS);
        $this->assertSame($before, self::db($t)->selectOne('SELECT * FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $u]), 'a second rebuild writes nothing (not even updated_at)');
        self::$raw->exec('UPDATE ' . \Plugin\Gamification\Infrastructure\Db::table('user_state') . " SET current_streak = 40, longest_streak = 3, last_activity_date = '2025-01-01' WHERE tenant_id = $t AND user_id = $u");
        self::service($t)->recalculate($u, StreakCategory::PROGRESS);
        $this->assertSame([2, 2, '2026-10-13'], $this->stored($t, $u), 'a corrupt cache is rebuilt from the day rows');
    }

    /** Switching the qualifying-activity mode is a rebuild from the same rows - nothing lost, nothing stale. */
    public function testAModeChangeIsARebuildFromTheSameRows(): void
    {
        $t = self::freshTenant();
        $u = self::newLearner($t);
        foreach (['2026-10-10', '2026-10-11', '2026-10-12', '2026-10-13'] as $day) {
            self::days($t)->record($u, $day, 'user.login');
        }
        self::days($t)->record($u, '2026-10-13', 'lo.completed');
        self::service($t)->recalculate($u, StreakCategory::maskFor('login'));
        $this->assertSame([4, 4, '2026-10-13'], $this->stored($t, $u));
        self::service($t)->recalculate($u, StreakCategory::maskFor('course_progress'));
        $this->assertSame([1, 1, '2026-10-13'], $this->stored($t, $u));
        self::service($t)->recalculate($u, StreakCategory::maskFor('quiz_attempt'));
        $this->assertSame([0, 0, null], $this->stored($t, $u), 'no qualifying day in this mode: untracked again, not a fabricated value');
        $this->assertFalse(self::service($t)->summary($u)->tracked());
        self::service($t)->recalculate($u, StreakCategory::maskFor('any'));
        $this->assertSame([4, 4, '2026-10-13'], $this->stored($t, $u));
        $this->assertSame(4, $this->rows('streak_log', self::owner($t) . " AND user_id = $u"), 'the day rows never change with the mode');
    }

    /** A rebuild never touches balances, levels, the ledger or another learner - and never awards anything. */
    public function testRecalculationNeverTouchesRewards(): void
    {
        $t = self::freshTenant();
        $u = self::newLearner($t);
        $other = self::newLearner($t, 2);
        $this->award($t, $u, 150);
        $this->award($t, $other, 70);
        $before = [$this->xpFingerprint($t), self::db($t)->select('SELECT user_id, xp_total, xp_earned_total, level_id FROM {user_state} WHERE {tenant} ORDER BY user_id')];
        $notifications = $this->rows('notifications', self::owner($t));
        self::days($t)->record($u, '2026-10-14', 'lo.completed');
        self::service($t)->recalculate($u, StreakCategory::ALL);
        self::service($t)->recalculate($u, StreakCategory::ALL);
        $this->assertSame($before, [$this->xpFingerprint($t), self::db($t)->select('SELECT user_id, xp_total, xp_earned_total, level_id FROM {user_state} WHERE {tenant} ORDER BY user_id')]);
        $this->assertSame([1, 1, '2026-10-14'], $this->stored($t, $u));
        $this->assertSame([0, 0, null], $this->stored($t, $other), 'another learner is untouched');
        $this->assertSame($notifications, $this->rows('notifications', self::owner($t)), 'no celebration queued');
    }

    /** The learner must be a member of the tenant: no state row is created, nothing is written. */
    public function testRecalculationRefusesALearnerOfAnotherTenant(): void
    {
        foreach ($this->directions() as [$viewer, $foreign, $label]) {
            $u = self::newLearner($foreign, 4);
            self::days($viewer)->record($u, '2026-10-14', 'lo.completed'); // a stray row in the viewer's tenant
            $this->assertNull(self::service($viewer)->recalculate($u, StreakCategory::ALL), $label);
            $this->assertSame(0, $this->rows('user_state', self::owner($viewer) . " AND user_id = $u"), "$label: no state row created");
            $this->assertNull($this->stored($foreign, $u), "$label: nor in the learner's own tenant");
        }
    }

    public function testConcurrentRecordsOfOneDayKeepOneRowWithEveryCategory(): void
    {
        $t = self::freshTenant();
        $u = self::newLearner($t);
        $ops = [];
        foreach (['lo.completed', 'course.completed', 'test.completed', 'quiz.completed', 'user.login', 'lo.completed', 'quiz.completed', 'user.login', 'course.completed', 'test.completed'] as $event) {
            $ops[] = ['type' => 'streak_record', 'user' => $u, 'day' => '2026-10-14', 'event' => $event];
        }
        $results = $this->runConcurrently($t, $ops);
        $this->assertSame([], array_values(array_filter(array_map(fn($r) => $r['ok'] ? null : $r['error'], $results))), 'no worker failed');
        $this->assertSame(1, $this->rows('streak_log', self::owner($t) . " AND user_id = $u"), 'one row for the day');
        $this->assertSame(StreakCategory::ALL, self::days($t)->categories($u, '2026-10-14'), 'every category recorded');
        $changed = count(array_filter($results, fn($r) => $r['changed']));
        $this->assertGreaterThanOrEqual(3, $changed, 'the day and each new category changed history');
        $this->assertLessThanOrEqual(count($ops), $changed);
    }

    public function testConcurrentRebuildsAgree(): void
    {
        $t = self::freshTenant();
        $u = self::newLearner($t);
        foreach (['2026-10-09', '2026-10-10', '2026-10-12', '2026-10-13', '2026-10-14'] as $day) {
            self::days($t)->record($u, $day, 'lo.completed');
        }
        $results = $this->runConcurrently($t, array_fill(0, 8, ['type' => 'streak_recalculate', 'user' => $u, 'mask' => StreakCategory::ALL]));
        $this->assertSame([], array_values(array_filter(array_map(fn($r) => $r['ok'] ? null : $r['error'], $results))), 'no worker failed');
        foreach ($results as $r) {
            $this->assertSame(['2026-10-14', 3, 3], $r['summary']);
        }
        $this->assertSame([3, 3, '2026-10-14'], $this->stored($t, $u));
        $this->assertSame(1, $this->rows('user_state', self::owner($t) . " AND user_id = $u"), 'one state row');
    }

    /** The effective current streak of a stored summary depends only on today's LMS date. */
    public function testTheStoredSummaryReadsBackWithTheGraceRule(): void
    {
        $t = self::freshTenant();
        $u = self::newLearner($t);
        $this->assertFalse(self::service($t)->summary($u)->tracked(), 'a new learner: no streak yet');
        foreach (['2026-10-11', '2026-10-12', '2026-10-13'] as $day) {
            self::days($t)->record($u, $day, 'lo.completed');
        }
        self::service($t)->recalculate($u, StreakCategory::PROGRESS);
        $s = self::service($t)->summary($u);
        $this->assertSame([3, false], [$s->current('2026-10-13'), $s->atRisk('2026-10-13')]);
        $this->assertSame([3, true], [$s->current('2026-10-14'), $s->atRisk('2026-10-14')]);
        $this->assertSame([0, false], [$s->current('2026-10-15'), $s->atRisk('2026-10-15')]);
        $this->assertSame(3, $s->longest);
    }
}
