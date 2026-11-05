<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Events\Actor;
use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Install\CanonicalSchema;
use Plugin\Gamification\Repositories\EventLogRepository;
use Plugin\Gamification\Repositories\OutboxRepository;
use Plugin\Gamification\Repositories\StreakRepository;
use Plugin\Gamification\Rewards\RewardException;
use Plugin\Gamification\Rules\RuleExecutionResult;
use Plugin\Gamification\Services\RewardEngine;
use Plugin\Gamification\Services\SettingsService;
use Plugin\Gamification\Services\StreakBackfillService;
use Plugin\Gamification\Services\StreakRebuildService;
use Plugin\Gamification\Services\StreakService;
use Plugin\Gamification\Streaks\StreakCalculator;
use Plugin\Gamification\Streaks\StreakCategory;
use Plugin\Gamification\Streaks\StreakSummary;

/**
 * Streak Tracking S3: rebuilding cached streak summaries from the stored
 * day records (StreakRebuildService, tools/streaks.php) and the controlled
 * backfill decision (StreakBackfillService).
 */
abstract class StreakRebuildIntegrationTestCase extends CatalogIntegrationTestCase
{
    /** Enterprise learners of this class (core_user 50-99, tenant_id NULL), handed out in order. */
    private static int $enterpriseLearner = 50;

    private static function enterpriseLearner(): int
    {
        if (self::$enterpriseLearner > 99) {
            throw new \LogicException('Out of Enterprise fixture learners.');
        }
        return self::$enterpriseLearner++;
    }

    private static function owner(?int $tenant): string
    {
        return $tenant === null ? 'tenant_id IS NULL' : 'tenant_id = ' . $tenant;
    }

    /**
     * Stores day records, leaving the cached summary as it is (stale). Like
     * live recording, the learner's state row is created first when the
     * learner belongs to the tenant; $state = false stores days without one.
     */
    private function seed(?int $tenant, int $user, array $days, string $event = 'lo.completed', bool $state = true): void
    {
        if ($state) {
            try {
                (new RewardEngine(self::db($tenant)))->prepare($user);
            } catch (RewardException $e) {
                // not a member of this tenant: days only (a stray record)
            }
        }
        $repo = new StreakRepository(self::db($tenant));
        foreach ($days as $day) {
            $repo->record($user, $day, $event);
        }
    }

    /** Writes arbitrary (possibly corrupt) summary columns, creating the state row when needed. */
    private function corrupt(?int $tenant, int $user, int $run, int $longest, ?string $day): void
    {
        $db = self::db($tenant);
        if ($db->selectOne('SELECT id FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $user]) === null) {
            $db->insert('user_state', ['user_id' => \Plugin\Gamification\Infrastructure\SqlValue::int($user)]);
        }
        $db->execute('UPDATE {user_state} SET current_streak = :r, longest_streak = :l, last_activity_date = :d WHERE {tenant} AND user_id = :u',
            ['r' => $run, 'l' => $longest, 'd' => \Plugin\Gamification\Infrastructure\SqlValue::nullableDate($day), 'u' => $user]);
    }

    /** @return array{0: ?string, 1: int, 2: int} the stored summary: last day, stored run, longest */
    private function stored(?int $tenant, int $user): array
    {
        $row = self::db($tenant)->selectOne('SELECT current_streak AS r, longest_streak AS l, last_activity_date AS d FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $user]);
        $this->assertNotNull($row, "state row of $user");
        return [$row['d'] === null ? null : StreakCalculator::date((string)$row['d']), (int)$row['r'], (int)$row['l']];
    }

    /** The learner's state row id: the rebuild cursor. */
    private function stateId(?int $tenant, int $user): int
    {
        return (int)self::db($tenant)->scalar('SELECT id FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $user]);
    }

    private function expected(?int $tenant, int $user, int $mask): array
    {
        $s = StreakCalculator::summarize((new StreakRepository(self::db($tenant)))->days($user, $mask));
        return [$s->lastDay, $s->run, $s->longest];
    }

    private function mode(?int $tenant, string $mode): int
    {
        (new SettingsService(self::db($tenant)))->save(['streak_qualifying_activity' => $mode], self::ADMIN);
        return (new StreakRebuildService(self::db($tenant)))->mask();
    }

    private function dayRows(?int $tenant): array
    {
        return self::db($tenant)->select('SELECT user_id, activity_date, categories, qualifying_event FROM {streak_log} WHERE {tenant} ORDER BY user_id, activity_date');
    }

    /**
     * Every Gamification table's content, except the streak summary columns
     * of user_state: a rebuild may change those and nothing else.
     */
    private function everythingButStreakSummaries(): array
    {
        $out = [];
        foreach (CanonicalSchema::TABLES as $table => $spec) {
            $columns = array_keys($spec['columns']);
            if ($table === 'user_state') {
                $columns = array_values(array_diff($columns, ['current_streak', 'longest_streak', 'last_activity_date', 'updated_at']));
            }
            $rows = self::db(null)->selectAcrossTenants('SELECT ' . implode(', ', $columns) . ' FROM {' . $table . '} ORDER BY id');
            $out[$table] = count($rows) . ':' . hash('sha256', json_encode($rows));
        }
        return $out;
    }

    // ------------------------------------------------------------------ rebuild semantics

    /** One learner: the summary is recomputed from the stored days (run, longest, last day); the grace rule stays a read-time rule. */
    public function testSingleLearnerRebuildRecomputesTheSummaryFromTheDays(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $mask = $this->mode($t, 'course_progress');
        $this->seed($t, $u, ['2026-09-01', '2026-09-02', '2026-09-03', '2026-09-04', '2026-09-10', '2026-09-11']);
        $this->corrupt($t, $u, 0, 0, null);
        $rebuild = new StreakRebuildService(self::db($t));

        $out = $rebuild->rebuildLearner($u, $mask);
        $this->assertSame('updated', $out['status']);
        $this->assertSame(['last_activity_date' => '2026-09-11', 'stored_run' => 2, 'longest' => 4], $out['summary']);
        $this->assertSame(['2026-09-11', 2, 4], $this->stored($t, $u));

        $summary = (new StreakService(self::db($t)))->summary($u);
        $this->assertSame(2, $summary->current('2026-09-11'), 'today');
        $this->assertSame(2, $summary->current('2026-09-12'), 'yesterday: grace, at risk');
        $this->assertTrue($summary->atRisk('2026-09-12'));
        $this->assertSame(0, $summary->current('2026-09-13'), 'two days later: broken at read time; the stored run is unchanged');
        $this->assertSame(['2026-09-11', 2, 4], $this->stored($t, $u));

        $before = self::db($t)->selectOne('SELECT * FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $u]);
        $this->assertSame('unchanged', $rebuild->rebuildLearner($u, $mask)['status'], 'repeatable');
        $this->assertSame($before, self::db($t)->selectOne('SELECT * FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $u]), 'a repeated rebuild writes nothing (updated_at too)');
    }

    /** A whole Cloud tenant in small batches: every learner with days or a stored summary, nothing else, nobody twice. */
    public function testCloudTenantRebuildCoversEveryLearnerInBoundedBatches(): void
    {
        $t = self::freshTenant();
        $other = self::freshTenant();
        $mask = $this->mode($t, 'course_progress');
        $this->mode($other, 'course_progress');
        $days = [
            1 => ['2026-10-01', '2026-10-02'],
            2 => ['2026-10-05'],
            3 => ['2026-09-01', '2026-09-02', '2026-09-03'],
            5 => ['2026-10-10', '2026-10-11', '2026-10-12', '2026-10-13'],
            6 => ['2026-08-01'],
            8 => ['2026-10-14'],
        ];
        foreach ($days as $i => $list) {
            $this->seed($t, self::learner($t, $i), $list, 'lo.completed', $i !== 6); // learner 6: days without a state row
        }
        (new StreakService(self::db($t)))->recalculate(self::learner($t, 2), $mask); // already right
        $this->corrupt($t, self::learner($t, 4), 7, 9, '2026-01-01');               // a summary without any day
        $this->seed($other, self::learner($other, 1), ['2026-10-01']);              // another tenant: untouched
        $this->corrupt($other, self::learner($other, 2), 3, 3, '2026-05-05');

        $batches = [];
        $routine = (new StreakRebuildService(self::db($t)))->rebuildTenant($mask, 0, 2);
        $this->assertSame([6, 3], [$routine['learners'], $routine['batches']], 'a routine rebuild reaches every learner with a state row ...');
        $this->assertSame(0, $this->rows('user_state', 'user_id = ' . self::learner($t, 6)), '... not days written without one (only --scan-days finds those)');
        foreach ([1, 3, 5, 8] as $i) {
            $this->corrupt($t, self::learner($t, $i), 0, 0, null); // stale again, for the full run below
        }
        $this->corrupt($t, self::learner($t, 4), 7, 9, '2026-01-01');

        $total = (new StreakRebuildService(self::db($t)))->rebuildTenant($mask, 0, 2, 0, 0, static function (array $b) use (&$batches): void {
            $batches[] = $b;
        }, true);
        $this->assertTrue($total['complete']);
        $this->assertSame(7, $total['learners'], 'learners 1, 2, 3, 4, 5, 6, 8');
        $this->assertSame(6, $total['updated']);
        $this->assertSame(1, $total['unchanged']);
        $this->assertSame(0, $total['skipped']);
        $this->assertSame([], $total['failed']);
        $this->assertSame(4, $total['batches']);
        $this->assertSame([2, 2, 2, 1], array_column($batches, 'learners'), 'bounded batches in state row order (1+2, 3+5, 8+4), then the day records without a state row (6)');
        $this->assertSame('without_state_row', $batches[3]['phase'] ?? null);
        $this->assertSame($this->stateId($t, self::learner($t, 4)), $total['next'], 'the cursor: the last state row id of the keyset batches (learner 4 got its row last)');
        foreach ([1, 2, 3, 5, 6, 8] as $i) {
            $this->assertSame($this->expected($t, self::learner($t, $i), $mask), $this->stored($t, self::learner($t, $i)), "learner $i");
        }
        $this->assertSame([null, 0, 0], $this->stored($t, self::learner($t, 4)), 'a summary without days is reset');
        $this->assertSame(0, $this->rows('user_state', self::owner($t) . ' AND user_id IN (' . self::learner($t, 7) . ', ' . self::learner($t, 9) . ')'), 'learners without streak data get no state row');
        $this->assertSame([null, 0, 0], $this->stored($other, self::learner($other, 1)), 'other tenant: not rebuilt');
        $this->assertSame(['2026-05-05', 3, 3], $this->stored($other, self::learner($other, 2)), 'other tenant: not reset');

        $again = (new StreakRebuildService(self::db($t)))->rebuildTenant($mask, 0, 3);
        $this->assertSame([7, 0, 7], [$again['learners'], $again['updated'], $again['unchanged']], 'a repeated rebuild changes nothing');
    }

    /** Enterprise (tenant_id NULL) rebuilds only NULL-tenant rows; a Cloud tenant's rows of the same user are never read or written. */
    public function testEnterpriseRebuildUsesOnlyNullTenantRows(): void
    {
        $e1 = self::enterpriseLearner();
        $e2 = self::enterpriseLearner();
        $cloud = self::freshTenant();
        $mask = $this->mode(null, 'course_progress');
        $this->seed(null, $e1, ['2026-10-01', '2026-10-02', '2026-10-03']);
        $this->seed(null, $e2, ['2026-10-03']);
        // Stray rows: the Enterprise learner's day stored under a Cloud tenant (never this learner's tenant).
        $this->seed($cloud, $e1, ['2026-10-04', '2026-10-05', '2026-10-06', '2026-10-07']);

        $total = (new StreakRebuildService(self::db(null)))->rebuildTenant($mask, $this->stateId(null, $e1) - 1, 200, 2);
        $this->assertSame([2, 2, 0, []], [$total['learners'], $total['updated'], $total['skipped'], $total['failed']]);
        $this->assertSame(['2026-10-03', 3, 3], $this->stored(null, $e1), 'only the Enterprise days count');
        $this->assertSame(['2026-10-03', 1, 1], $this->stored(null, $e2));
        $this->assertSame(1, $this->rows('user_state', "user_id = $e1"), 'one state row, Enterprise');

        // Rebuilding the Cloud tenant skips the Enterprise learner: not a member, nothing written there.
        $cloudTotal = (new StreakRebuildService(self::db($cloud)))->rebuildTenant($this->mode($cloud, 'course_progress'), 0, 200, 0, 0, null, true);
        $this->assertSame([1, 0, 1], [$cloudTotal['learners'], $cloudTotal['updated'], $cloudTotal['skipped']]);
        $this->assertSame(0, $this->rows('user_state', self::owner($cloud) . " AND user_id = $e1"));
        $this->assertSame(['2026-10-03', 3, 3], $this->stored(null, $e1), 'the Enterprise summary is untouched');
        $this->assertSame('skipped', (new StreakRebuildService(self::db($cloud)))->rebuildLearner($e1, StreakCategory::ALL)['status']);
    }

    /** Learners of other tenants are never rebuilt into this one, in every direction. */
    public function testCrossTenantIsolationInEveryDirection(): void
    {
        foreach ([[self::freshTenant(), self::freshTenant(), 'A->B'], [null, self::freshTenant(), 'Enterprise->Cloud'], [self::freshTenant(), null, 'Cloud->Enterprise']] as [$scope, $other, $label]) {
            $outsider = $other === null ? self::enterpriseLearner() : self::learner($other, 3);
            $this->seed($other, $outsider, ['2026-10-10', '2026-10-11']);
            $this->corrupt($other, $outsider, 9, 9, '2026-01-01');
            $before = $this->everythingButStreakSummaries();
            $summaryBefore = $this->stored($other, $outsider);
            $this->assertSame('skipped', (new StreakRebuildService(self::db($scope)))->rebuildLearner($outsider, StreakCategory::ALL)['status'], $label);
            $this->assertSame($summaryBefore, $this->stored($other, $outsider), "$label: the learner's own summary is not touched from another tenant");
            $this->assertSame(0, $this->rows('user_state', self::owner($scope) . " AND user_id = $outsider"), "$label: no state row in the scope's tenant");
            $this->assertSame($before, $this->everythingButStreakSummaries(), $label);
            // The learner's own tenant does rebuild it.
            $this->assertSame('updated', (new StreakRebuildService(self::db($other)))->rebuildLearner($outsider, StreakCategory::ALL)['status'], $label);
            $this->assertSame(['2026-10-11', 2, 2], $this->stored($other, $outsider), $label);
        }
    }

    /** Each qualifying mode rebuilds from the same day rows; changing modes never loses a category, and switching back restores the result. */
    public function testEveryQualifyingModeRebuildsFromTheSameDays(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $this->seed($t, $u, ['2026-10-01', '2026-10-02', '2026-10-03'], 'lo.completed');
        $this->seed($t, $u, ['2026-10-03', '2026-10-04', '2026-10-05', '2026-10-06'], 'quiz.completed');
        $this->seed($t, $u, ['2026-10-02', '2026-10-06', '2026-10-07'], 'user.login');
        $this->seed($t, $u, ['2026-10-09'], 'course.completed');
        $daysBefore = $this->dayRows($t);
        $expected = [
            'course_progress' => ['2026-10-09', 1, 3],
            'quiz_attempt' => ['2026-10-06', 4, 4],
            'login' => ['2026-10-07', 2, 2],
            'any' => ['2026-10-09', 1, 7],
        ];
        foreach (array_merge(array_keys($expected), ['course_progress']) as $mode) {
            $mask = $this->mode($t, $mode);
            $this->assertSame(StreakCategory::maskFor($mode), $mask);
            (new StreakRebuildService(self::db($t)))->rebuildTenant($mask);
            $this->assertSame($expected[$mode], $this->stored($t, $u), $mode);
            $this->assertSame($daysBefore, $this->dayRows($t), "$mode: the day records and their categories are never changed");
        }
    }

    /** No history at all: nothing to do, nothing written. A stored summary without any day is reset. */
    public function testEmptyHistory(): void
    {
        $t = self::freshTenant();
        $mask = $this->mode($t, 'any');
        $before = $this->everythingButStreakSummaries();
        $total = (new StreakRebuildService(self::db($t)))->rebuildTenant($mask);
        $this->assertSame([0, 0, true], [$total['learners'], $total['batches'], $total['complete']]);
        $this->assertSame($before, $this->everythingButStreakSummaries());
        $this->assertSame(0, $this->rows('user_state', self::owner($t)));
        // A learner with nothing at all: a single rebuild leaves an empty summary (state row created, no reward).
        $out = (new StreakRebuildService(self::db($t)))->rebuildLearner(self::learner($t, 2), $mask);
        $this->assertSame(['unchanged', ['last_activity_date' => null, 'stored_run' => 0, 'longest' => 0]], [$out['status'], $out['summary']]);
        $this->assertSame([null, 0, 0], $this->stored($t, self::learner($t, 2)));
    }

    /** Every kind of corrupt cached summary is detected (compared raw) and rewritten from the days. */
    public function testCorruptedSummariesAreRecovered(): void
    {
        $t = self::freshTenant();
        $mask = $this->mode($t, 'course_progress');
        $corruptions = [
            1 => [-3, 2, '2026-10-03'],     // negative run
            2 => [3, 1, '2026-10-03'],      // longest below the run
            3 => [3, 3, '2026-10-04'],      // wrong last day
            4 => [3, 3, '2099-01-01'],      // future day
            5 => [3, 3, null],              // run without a day
            6 => [0, 0, null],              // looks empty, days exist
            7 => [2147483647, 2147483647, '2026-10-03'],
        ];
        foreach ($corruptions as $i => [$run, $longest, $day]) {
            $this->seed($t, self::learner($t, $i), ['2026-10-01', '2026-10-02', '2026-10-03']);
            $this->corrupt($t, self::learner($t, $i), $run, $longest, $day);
        }
        $total = (new StreakRebuildService(self::db($t)))->rebuildTenant($mask);
        $this->assertSame([7, 7, 0], [$total['learners'], $total['updated'], $total['unchanged']]);
        foreach (array_keys($corruptions) as $i) {
            $this->assertSame(['2026-10-03', 3, 3], $this->stored($t, self::learner($t, $i)), "corruption $i");
        }
    }

    /** --limit stops at a batch boundary with a cursor; resuming from it finishes the tenant; restarting from 0 is equally safe. */
    public function testInterruptedRunResumesFromItsCursor(): void
    {
        $t = self::freshTenant();
        $mask = $this->mode($t, 'course_progress');
        for ($i = 1; $i <= 9; $i++) {
            $this->seed($t, self::learner($t, $i), array_map(static fn($d) => sprintf('2026-10-%02d', $d), range(1, $i)));
        }
        $first = (new StreakRebuildService(self::db($t)))->rebuildTenant($mask, 0, 2, 4);
        $this->assertSame([4, false, $this->stateId($t, self::learner($t, 4))], [$first['learners'], $first['complete'], $first['next']]);
        $this->assertSame(0, $this->rows('user_state', self::owner($t) . ' AND current_streak <> 0 AND user_id > ' . self::learner($t, 4)), 'nothing beyond the cursor yet');
        $rest = (new StreakRebuildService(self::db($t)))->rebuildTenant($mask, $first['next'], 2);
        $this->assertSame([5, true, 5], [$rest['learners'], $rest['complete'], $rest['updated']]);
        for ($i = 1; $i <= 9; $i++) {
            $this->assertSame([sprintf('2026-10-%02d', $i), $i, $i], $this->stored($t, self::learner($t, $i)), "learner $i");
        }
        $restart = (new StreakRebuildService(self::db($t)))->rebuildTenant($mask);
        $this->assertSame([9, 0], [$restart['learners'], $restart['updated']], 'restarting from the beginning is harmless');
    }

    /**
     * A batch transaction that fails part-way is rolled back as a whole and
     * retried learner by learner; a learner that still fails is reported
     * (its summary untouched) and the run goes on; a rerun repairs it.
     */
    public function testAFailedBatchTransactionIsRolledBackRetriedAndReported(): void
    {
        $t = self::freshTenant();
        $mask = $this->mode($t, 'course_progress');
        foreach ([1, 2, 3] as $i) {
            $this->seed($t, self::learner($t, $i), ['2026-10-01', '2026-10-02']);
            $this->corrupt($t, self::learner($t, $i), 0, 0, null);
        }
        $poisoned = self::learner($t, 2);
        $seen = [];
        $fault = static function (string $stage, ?int $user) use ($poisoned, &$seen): void {
            $seen[] = $stage . ':' . $user;
            if ($user === $poisoned) {
                throw new \RuntimeException('injected failure');
            }
        };
        // A failure after the batch's summaries were written: the whole batch rolls back, then the retry rebuilds every learner.
        $once = true;
        $late = static function (string $stage) use (&$once): void {
            if ($stage === 'stored' && $once) {
                $once = false;
                throw new \RuntimeException('injected failure after the write');
            }
        };
        $lateBatch = (new StreakRebuildService(self::db($t), $late))->rebuildBatch($mask, 0, 10);
        $this->assertSame([true, 3, 3, []], [$lateBatch['retried'], $lateBatch['learners'], $lateBatch['updated'], $lateBatch['failed']], 'every learner rebuilt by the retry');
        foreach ([1, 2, 3] as $i) {
            $this->assertSame(['2026-10-02', 2, 2], $this->stored($t, self::learner($t, $i)));
            $this->corrupt($t, self::learner($t, $i), 0, 0, null);
        }

        // A learner that fails every time: rolled back, retried alone, reported; the others are rebuilt.
        $batch = (new StreakRebuildService(self::db($t), $fault))->rebuildBatch($mask, 0, 10);
        $this->assertTrue($batch['retried'], 'the batch transaction failed');
        $this->assertContains('staged:' . self::learner($t, 1), $seen, 'learner 1 was in the failed transaction ...');
        $this->assertSame([3, 2, [$poisoned]], [$batch['learners'], $batch['updated'], $batch['failed']]);
        $this->assertSame(['2026-10-02', 2, 2], $this->stored($t, self::learner($t, 1)), '... and rebuilt again by the retry');
        $this->assertSame(['2026-10-02', 2, 2], $this->stored($t, self::learner($t, 3)));
        $this->assertSame([null, 0, 0], $this->stored($t, $poisoned), 'the failing learner is left as it was (rolled back)');
        $this->assertFalse(self::db($t)->inTransaction(), 'no transaction left open');

        $rerun = (new StreakRebuildService(self::db($t)))->rebuildTenant($mask);
        $this->assertSame([[], 1], [$rerun['failed'], $rerun['updated']]);
        $this->assertSame(['2026-10-02', 2, 2], $this->stored($t, $poisoned), 'a rerun repairs it');
    }

    /** A learner deleted from the LMS, or moved to another tenant, is skipped: nothing written for them. */
    public function testDeletedOrMovedLearnersAreSkipped(): void
    {
        $t = self::freshTenant();
        $moved = self::learner($t, 1);
        $kept = self::learner($t, 2);
        $mask = $this->mode($t, 'course_progress');
        $this->seed($t, $moved, ['2026-10-01', '2026-10-02']);
        $this->seed($t, $kept, ['2026-10-01']);
        $this->seed($t, 99999, ['2026-10-01']); // not in core_user at all
        $this->corrupt($t, $moved, 5, 5, '2026-01-01');
        self::$raw->exec('UPDATE core_user SET tenant_id = ' . self::B . ' WHERE idst = ' . $moved);
        try {
            $total = (new StreakRebuildService(self::db($t)))->rebuildTenant($mask, 0, 200, 0, 0, null, true);
            $this->assertSame([3, 1, 2, []], [$total['learners'], $total['updated'], $total['skipped'], $total['failed']]);
            $this->assertSame(['2026-01-01', 5, 5], $this->stored($t, $moved), 'a learner who left the tenant is not rewritten');
            $this->assertSame(0, $this->rows('user_state', 'user_id = 99999'), 'no state row for a deleted user');
            $this->assertSame(['2026-10-01', 1, 1], $this->stored($t, $kept));
        } finally {
            self::$raw->exec('UPDATE core_user SET tenant_id = ' . $t . ' WHERE idst = ' . $moved);
        }
    }

    /** An older qualifying day recorded after newer activity (a late delivery) merges runs; rebuild and live recording agree. */
    public function testAnOlderDayArrivingLaterMergesRuns(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $mask = $this->mode($t, 'course_progress');
        $streaks = new StreakService(self::db($t));
        foreach (['2026-10-01', '2026-10-02', '2026-10-04', '2026-10-05'] as $day) {
            $streaks->recordDay($u, $day, 'lo.completed', $mask);
        }
        $this->assertSame(['2026-10-05', 2, 2], $this->stored($t, $u));
        $streaks->recordDay($u, '2026-10-03', 'course.completed', $mask); // late: the gap day
        $this->assertSame(['2026-10-05', 5, 5], $this->stored($t, $u));
        $this->assertSame('unchanged', (new StreakRebuildService(self::db($t)))->rebuildLearner($u, $mask)['status'], 'the rebuild agrees with live recording');
    }

    /**
     * Live recording and two overlapping tenant-wide rebuilds, on separate
     * connections: no failure, one row per day, and every summary matches
     * the stored days afterwards.
     */
    public function testConcurrentRecordingAndOverlappingRebuilds(): void
    {
        $t = self::freshTenant();
        $mask = $this->mode($t, 'any');
        for ($i = 1; $i <= 6; $i++) {
            $this->seed($t, self::learner($t, $i), ['2026-10-01', '2026-10-02', '2026-10-03']);
            $this->corrupt($t, self::learner($t, $i), 0, 0, null);
        }
        $ops = [['type' => 'streak_rebuild', 'mask' => $mask, 'batch' => 2], ['type' => 'streak_rebuild', 'mask' => $mask, 'batch' => 4]];
        foreach ([1, 3, 5, 7] as $n => $i) {
            $u = self::learner($t, $i);
            foreach (['2026-10-04', '2026-10-05'] as $k => $day) {
                $ops[] = ['type' => 'streak_event', 'event' => 'lo.completed', 'user' => $u, 'at' => $day . ' 09:00:0' . $k, 'fields' => ['lo_id' => 9, 'course_id' => 5],
                    'occurrence' => 'occ:' . $n . ':' . $k, 'actor_kind' => 'user', 'actor_id' => $u];
            }
        }
        $results = $this->runConcurrently($t, $ops);
        $this->assertSame([], array_values(array_filter(array_map(fn($r) => $r['ok'] ? null : $r['error'], $results))), 'no worker failed');
        foreach (array_slice($results, 0, 2) as $r) {
            $this->assertSame([], $r['total']['failed'], 'no learner failed in either rebuild');
        }
        for ($i = 1; $i <= 7; $i++) {
            $u = self::learner($t, $i);
            $this->assertSame($this->expected($t, $u, $mask), $this->stored($t, $u), "learner $i: the summary matches the stored days");
            $this->assertSame(count(self::db($t)->select('SELECT DISTINCT activity_date FROM {streak_log} WHERE {tenant} AND user_id = :u', ['u' => $u])),
                $this->rows('streak_log', self::owner($t) . " AND user_id = $u"), "learner $i: one row per day");
        }
        $this->assertSame(['2026-10-05', 5, 5], $this->stored($t, self::learner($t, 1)));
        $this->assertSame(['2026-10-05', 2, 2], $this->stored($t, self::learner($t, 7)));
    }

    // ------------------------------------------------------------------ side effects, backfill

    /**
     * A rebuild changes only streak summary columns: no XP, ledger, receipt,
     * badge, achievement, notification, rule execution, event log, outbox or
     * day row - even when the rebuilt streak crosses a streak achievement's
     * threshold (S6 owns unlocking).
     */
    public function testRebuildHasNoRewardOrNotificationSideEffects(): void
    {
        $t = self::freshTenant();
        $mask = $this->mode($t, 'course_progress');
        (new SettingsService(self::db($t)))->save(['enabled' => true], self::ADMIN);
        self::db($t)->insert('achievements', ['name' => 'Seven-day streak', 'progress_type' => 'streak_days', 'target' => \Plugin\Gamification\Infrastructure\SqlValue::int(7)]);
        $this->award($t, self::learner($t, 1), 50);
        for ($i = 1; $i <= 3; $i++) {
            $this->seed($t, self::learner($t, $i), array_map(static fn($d) => sprintf('2026-10-%02d', $d), range(1, 10)), 'lo.completed', $i !== 3);
        }
        $this->corrupt($t, self::learner($t, 1), 0, 0, null);
        $before = $this->everythingButStreakSummaries();
        $xp = $this->xpFingerprint($t);
        $total = (new StreakRebuildService(self::db($t)))->rebuildTenant($mask, 0, 200, 0, 0, null, true);
        $this->assertSame(3, $total['updated']);
        $this->assertSame(['2026-10-10', 10, 10], $this->stored($t, self::learner($t, 2)));
        $after = $this->everythingButStreakSummaries();
        // Learner 3 had days but no state row: the rebuild created it (XP 0, no level) - the only new row anywhere.
        $this->assertSame(array_diff_key($before, ['user_state' => 1]), array_diff_key($after, ['user_state' => 1]), 'no other table changed');
        $this->assertSame($xp, $this->xpFingerprint($t), 'no XP awarded or deducted');
        $this->assertSame(2, $this->rows('user_state', self::owner($t) . ' AND xp_total = 0 AND xp_earned_total = 0 AND level_id IS NULL'), 'new state rows carry no XP or level');
        $this->assertSame(0, $this->rows('user_achievements', self::owner($t)), 'no streak achievement unlocked');
        $this->assertSame($before['notifications'], $after['notifications'], 'no notification queued');
    }

    /**
     * Backfill is an explicit no-op: the stored history cannot prove learner
     * attribution or a deduplicated, accepted occurrence. It reports what it
     * examined (Polls excluded) and writes nothing.
     */
    public function testBackfillIsAnExplicitNoOpThatWritesNothing(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 1);
        $db = self::db($t);
        $this->mode($t, 'any');
        $log = new EventLogRepository($db);
        $at = new \DateTimeImmutable('2026-09-01 09:00:00', new \DateTimeZone('UTC'));
        $lo = NormalizedEvent::create('lo.completed', $u, $at, ['lo_id' => 9, 'course_id' => 5], '');
        // The same occurrence logged three times (a retry and a duplicate delivery), a failure, and Polls.
        $log->record($e = $lo, self::logResult($e, RuleExecutionResult::REWARDED), new \DateTimeZone('UTC'));
        $log->record($e = $lo, self::logResult($e, RuleExecutionResult::DUPLICATE), new \DateTimeZone('UTC'));
        $log->record($e = $lo, self::logResult($e, RuleExecutionResult::DUPLICATE), new \DateTimeZone('UTC'));
        $log->record($e = NormalizedEvent::create('user.login', $u, $at, [], 'login:20260901090000'), self::logResult($e, RuleExecutionResult::FAILED), new \DateTimeZone('UTC'));
        $log->record($e = NormalizedEvent::create('poll.completed', $u, $at, ['poll_id' => 6, 'poll_type' => 'single_choice'], 'response:61'), self::logResult($e, RuleExecutionResult::REWARDED), new \DateTimeZone('UTC'));
        // Outbox rows: unattributed (pre-S2), the learner's own, and an administrator's.
        $outbox = new OutboxRepository($db);
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $outbox->enqueue(NormalizedEvent::create('lo.completed', $u, $at, ['lo_id' => 9, 'course_id' => 5], 'occ:old'), 't', $now);
        $outbox->enqueue(NormalizedEvent::create('lo.completed', $u, $at, ['lo_id' => 9, 'course_id' => 5], 'occ:own')->withActor(Actor::user($u)), 't', $now);
        $outbox->enqueue(NormalizedEvent::create('course.completed', $u, $at, ['course_id' => 5], 'occ:admin')->withActor(Actor::user(self::learner($t, 9))), 't', $now);
        $outbox->enqueue(NormalizedEvent::create('poll.completed', $u, $at, ['poll_id' => 6, 'poll_type' => 'single_choice'], 'response:62')->withActor(Actor::user($u)), 't', $now);

        $before = $this->everythingButStreakSummaries();
        $out = (new StreakBackfillService($db))->backfill();
        $this->assertFalse($out['supported']);
        $this->assertSame(0, $out['written']);
        $this->assertStringContainsString('no actor', $out['reason']);
        $this->assertSame('no - not stored', $out['requirements']['event_log']['learner_actor']);
        $this->assertNotContains('poll.completed', $out['examined']['events'], 'Polls are never a streak source');
        $this->assertSame(['duplicate' => 2, 'failed' => 1, 'rewarded' => 1], $out['examined']['event_log_by_result'], 'Poll log rows are not even counted');
        $this->assertSame(['learner' => 1, 'other' => 1, 'unknown' => 1], $out['examined']['outbox_by_actor']);
        $this->assertSame($before, $this->everythingButStreakSummaries(), 'nothing written anywhere');
        $this->assertSame(0, $this->rows('streak_log', self::owner($t)), 'no historical day invented');
        $this->assertSame(0, $this->rows('user_state', self::owner($t)));
        // Another tenant's (and Enterprise's) audit sees none of these rows.
        foreach ([self::freshTenant(), null] as $other) {
            $audit = (new StreakBackfillService(self::db($other)))->backfill()['examined'];
            $this->assertSame([], $audit['event_log_by_result'], 'event log of another tenant');
            $this->assertSame(['learner' => 0, 'other' => 0, 'unknown' => 0], $audit['outbox_by_actor'], 'outbox of another tenant');
        }
    }

    private static function logResult(NormalizedEvent $e, string $status): RuleExecutionResult
    {
        $r = new RuleExecutionResult($e->name(), $e->identity(), $e->userId());
        $r->status = $status;
        return $r;
    }

    /**
     * The command-line tenant registry reads the LMS's provisioned tenants
     * (core_domain_configs.orgId, as core TenantContext does): a provisioned
     * tenant exists; any other id, 0 and a negative id do not.
     */
    public function testTheTenantRegistryReadsTheProvisionedTenants(): void
    {
        $mssql = self::$connection->kind === 'mssql';
        self::$raw->exec($mssql ? "IF OBJECT_ID('core_domain_configs', 'U') IS NOT NULL DROP TABLE core_domain_configs" : 'DROP TABLE IF EXISTS core_domain_configs');
        self::$raw->exec('CREATE TABLE core_domain_configs (id INT NOT NULL PRIMARY KEY, title VARCHAR(255) NULL, domain VARCHAR(255) NULL, orgId INT NULL)');
        self::$raw->exec("INSERT INTO core_domain_configs (id, title, domain, orgId) VALUES (1, 'A', 'a', " . self::A . "), (2, 'B', 'b', " . self::B . '), (3, NULL, NULL, NULL)');
        $registry = new \Plugin\Gamification\Infrastructure\Tangerine365TenantRegistry(self::db(null));
        $this->assertTrue($registry->exists(self::A));
        $this->assertTrue($registry->exists(self::B));
        $this->assertFalse($registry->exists(7099), 'not provisioned');
        $this->assertFalse($registry->exists(0));
        $this->assertFalse($registry->exists(-1));
        $this->assertFalse($registry->exists(1), 'a configuration row id is not a tenant id');
    }

    /** The rebuild refuses an unreadable mask and an unknown mode instead of storing summaries for a mode nobody chose. */
    public function testInvalidMasksAreRefused(): void
    {
        $t = self::freshTenant();
        $this->expectException(\InvalidArgumentException::class);
        (new StreakRebuildService(self::db($t)))->rebuildBatch(0, 0, 10);
    }
}
