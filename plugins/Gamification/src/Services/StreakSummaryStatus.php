<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\StreakSummaryStateRepository;
use Plugin\Gamification\Streaks\StreakCategory;

/**
 * Streak Tracking S5: whether a tenant's CACHED streak summaries
 * (user_state) may be trusted, and the workflow that makes them trustworthy
 * again after the qualifying-activity mode changes.
 *
 * The cache is kept right by live recording (StreakService::recordDay, one
 * learner at a time, under the mode of the moment). A mode change makes
 * every cached summary stale at once, and a tenant-wide rebuild is too long
 * for a web request. So:
 *
 *   1. SettingsService::save() - in the same transaction as the new mode -
 *      marks the summaries "rebuilding" for that mode (request()): one row.
 *   2. Until the rebuild finishes, isCurrent() is false: every reader that
 *      relies on the cache (sortable reports, streak sorting; streak
 *      achievements in S6) shows streaks as "updating" and offers no streak
 *      sorting - a stale value is never presented as authoritative. Views
 *      that derive streaks from the day records themselves (learner Hub and
 *      Leaderboard, admin directory and profile) are unaffected.
 *   3. The event worker (tools/process-events.php run, cron) advances the
 *      rebuild in bounded batches (advance(): StreakRebuildService, the
 *      user_state lock, compare-and-set progress), and marks the summaries
 *      current when a full pass for the CURRENT mode completes without a
 *      failure. tools/streaks.php rebuild does the same in one run.
 *
 * Safe to retry and to race: the rebuild is idempotent; a newer mode change
 * supersedes a running rebuild (a new token, from the start); a failed
 * learner keeps the state "rebuilding" and the next worker run retries it
 * with a new full pass (one failed pass per run, never a retry loop).
 * Day records are never changed. A tenant without a marker (installed
 * before S5) is not current until its first rebuild completes.
 */
final class StreakSummaryStatus
{
    public const BATCH = 500;

    /** Learners per streak-achievement reconciliation batch (S6): each is a full, locked achievement evaluation. */
    public const RECONCILE_BATCH = 100;

    /** The achievement types the reconciliation re-evaluates (S6). */
    public const RECONCILE_TYPES = ['learning_streak'];

    private Db $db;
    private StreakSummaryStateRepository $repo;
    private ?SettingsService $settings;
    private ?StreakRebuildService $rebuild;
    /** @var (\Closure(int, \DateTimeImmutable, ?\DateTimeImmutable): list<int>)|null */
    private ?\Closure $evaluate;

    /**
     * $rebuild: the S3 rebuild to use (tests inject one with a fault hook);
     * $evaluate: the reconciliation's per-learner evaluation (tests inject a
     * failing one); defaults: the tenant's own.
     */
    public function __construct(Db $db, ?SettingsService $settings = null, ?StreakRebuildService $rebuild = null, ?\Closure $evaluate = null)
    {
        $this->db = $db;
        $this->repo = new StreakSummaryStateRepository($db);
        $this->settings = $settings;
        $this->rebuild = $rebuild;
        $this->evaluate = $evaluate;
    }

    /**
     * The tenant's qualifying-activity mode now (course progress when
     * unreadable, as live recording). Read from storage unless a request's
     * SettingsService was given: a worker run that outlives a settings save
     * must not rebuild or reconcile for the mode it cached earlier (S6).
     */
    public function mode(): string
    {
        $mode = (string)($this->settings !== null ? $this->settings->get('streak_qualifying_activity') : (new SettingsService($this->db))->fresh('streak_qualifying_activity'));
        return isset(StreakCategory::MODES[$mode]) ? $mode : 'course_progress';
    }

    /**
     * @return array{current: bool, state: string, mode: string, done: int, total: int, failed: int, since: ?string}
     *         state: current | updating; since: when the current state began (UTC, Y-m-d H:i:s)
     */
    public function state(): array
    {
        $raw = $this->repo->raw();
        if ($raw === null) {
            // A tenant whose settings were never initialised gets them now - with a "current" marker, as it has no
            // cached summaries yet (SettingsService::initialise). A tenant from before S5 keeps no marker: not current.
            (new SettingsService($this->db))->all();
            $raw = $this->repo->raw();
        }
        $mode = $this->mode();
        $marker = StreakSummaryStateRepository::decode($raw);
        $current = $marker !== null && $marker['state'] === 'current' && $marker['mode'] === $mode;
        $ours = $marker !== null && $marker['mode'] === $mode;
        return [
            'current' => $current, 'state' => $current ? 'current' : 'updating', 'mode' => $mode,
            'done' => $ours && !$current ? (int)($marker['done'] ?? 0) : 0, 'total' => $ours && !$current ? (int)($marker['total'] ?? 0) : 0,
            'failed' => $ours && !$current ? count((array)($marker['failed'] ?? [])) : 0, 'since' => $marker['since'] ?? null,
            'reconciling' => $current && self::owesReconcile($marker),
            'reconciled_learners' => $current && is_array($marker['reconcile'] ?? null) ? (int)($marker['reconcile']['done'] ?? 0) : 0,
            'reconcile_failed' => $current && is_array($marker['reconcile'] ?? null) ? count((array)($marker['reconcile']['failed'] ?? [])) + (int)($marker['reconcile']['retried'] ?? 0) : 0,
        ];
    }

    public function isCurrent(): bool
    {
        return $this->state()['current'];
    }

    /** A marker for $mode. */
    public static function marker(string $mode, string $state, int $total = 0): array
    {
        return ['mode' => $mode, 'state' => $state, 'token' => bin2hex(random_bytes(8)), 'cursor' => 0, 'total' => $total, 'done' => 0, 'failed' => [],
            'since' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s')];
    }

    /** Marks the summaries "rebuilding" for $mode (a settings change): the newest request always wins. */
    public function request(string $mode): void
    {
        StreakCategory::maskFor($mode);
        $total = (int)$this->db->scalar('SELECT COUNT(*) AS n FROM {user_state} WHERE {tenant}');
        $this->repo->replace(self::marker($mode, 'rebuilding', $total));
    }

    /**
     * Advances this tenant's rebuild by at most $maxLearners learners or
     * $maxSeconds (at a batch boundary). Nothing to do when current.
     *
     * @return array{state: string, learners: int, updated: int, failed: int}
     */
    public function advance(int $maxLearners, float $maxSeconds = 0): array
    {
        $started = microtime(true);
        $out = ['state' => 'current', 'learners' => 0, 'updated' => 0, 'failed' => 0];
        $rebuild = $this->rebuild ?? new StreakRebuildService($this->db);
        for ($guard = 0; $guard < 1000; $guard++) {
            $mode = $this->mode();
            $raw = $this->repo->raw();
            $marker = StreakSummaryStateRepository::decode($raw);
            if ($marker === null || $marker['mode'] !== $mode) {
                // No marker yet (installed before S5) or a mode change not seen by save(): rebuild for the current mode.
                $next = self::marker($mode, 'rebuilding', (int)$this->db->scalar('SELECT COUNT(*) AS n FROM {user_state} WHERE {tenant}'));
                $this->repo->compareAndSet($raw, $next);
                continue;
            }
            if ($marker['state'] === 'current') {
                $out['state'] = 'current';
                return $out;
            }
            $out['state'] = 'rebuilding';
            $budget = $maxLearners - $out['learners'];
            if ($budget < 1 || ($maxSeconds > 0 && microtime(true) - $started >= $maxSeconds)) {
                return $out;
            }
            $size = min(self::BATCH, $budget);
            $pass = $rebuild->rebuildTenant(StreakCategory::maskFor($mode), (int)($marker['cursor'] ?? 0), $size, $size);
            $out['learners'] += $pass['learners'];
            $out['updated'] += $pass['updated'];
            $out['failed'] += count($pass['failed']);
            $failed = array_values(array_unique(array_merge((array)($marker['failed'] ?? []), $pass['failed'])));
            if ($pass['complete']) {
                // Current: the streak achievements are then reconciled against the new summaries (S6, reconcile()).
                $next = $failed === []
                    ? ['state' => 'current', 'cursor' => 0, 'failed' => [], 'since' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s'), 'done' => (int)($marker['done'] ?? 0) + $pass['learners'],
                        'reconcile' => self::reconcileJob(), 'reconciled' => false]
                    : ['cursor' => 0, 'failed' => [], 'done' => 0, 'retried' => (int)($marker['retried'] ?? 0) + 1]; // a learner failed: another full pass retries it
            } else {
                $next = ['cursor' => $pass['next'], 'failed' => $failed, 'done' => (int)($marker['done'] ?? 0) + $pass['learners']];
            }
            // Superseded meanwhile (a newer mode change, another worker): re-read; the work done is never wrong.
            $this->repo->compareAndSet($raw, $next + $marker);
            if ($pass['complete'] && $failed === []) {
                $out['state'] = $this->isCurrent() ? 'current' : 'rebuilding';
                return $out;
            }
            if ($pass['complete']) {
                return $out; // a learner failed: the retry pass is the next worker run's, never a hot loop in this one
            }
        }
        return $out;
    }

    /**
     * After a complete tenant rebuild for $mode outside the worker
     * (tools/streaks.php): marks the summaries current - only if the marker
     * is still the one read before the rebuild ($before) and the mode has
     * not changed meanwhile.
     */
    public function completedFullRebuild(?string $before, string $mode): bool
    {
        if ($this->mode() !== $mode) {
            return false;
        }
        return $this->repo->compareAndSet($before, self::marker($mode, 'current') + ['reconcile' => self::reconcileJob(), 'reconciled' => false]);
    }

    // ------------------------------------------------------------ streak achievements (S6)

    /**
     * Whether a current marker still owes a streak-achievement
     * reconciliation: one is pending, or this marker has never completed one
     * (a rebuild just finished, or the tenant predates S6).
     */
    private static function owesReconcile(array $marker): bool
    {
        return isset($marker['reconcile']) || empty($marker['reconciled']);
    }

    private static function reconcileJob(): array
    {
        return ['token' => bin2hex(random_bytes(8)), 'cursor' => 0, 'done' => 0, 'unlocked' => 0, 'failed' => [], 'retried' => 0];
    }

    /**
     * Asks the worker to reconcile the streak achievements from the start (a
     * flag on the marker: no evaluation in this request). Called when the
     * Streaks module is switched back on and when a learning-streak
     * achievement is created, edited or enabled. While the summaries are
     * rebuilding nothing is needed: the rebuild's completion reconciles.
     */
    public function requestReconcile(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $raw = $this->repo->raw();
            $marker = StreakSummaryStateRepository::decode($raw);
            if ($marker === null || $marker['state'] !== 'current') {
                return; // no marker yet (the first rebuild reconciles) or rebuilding (its completion does)
            }
            if ($this->repo->compareAndSet($raw, ['reconcile' => self::reconcileJob()] + $marker)) {
                return;
            }
        }
    }

    /**
     * Reconciles the tenant's streak achievements after its summaries became
     * current (S6): every learner who may now meet an open learning-streak
     * achievement - or whose recorded progress on one is out of date - is
     * re-evaluated by the established AchievementEvaluator (learning_streak
     * only), which decides from the authoritative day records under the mode
     * as stored now and unlocks through AchievementService (one unlock per
     * learner and achievement, XP / badge / notification exactly once).
     *
     * Only while the marker is current for the tenant's current mode - the
     * cached summaries pick the candidates, so a rebuilding, missing,
     * corrupt or other-mode marker means "wait". Bounded ($maxLearners,
     * $maxSeconds at a batch boundary), resumable (a keyset cursor in the
     * marker) and idempotent; every step is a compare-and-set, so a mode
     * change (which replaces the marker) or another worker stops this run.
     * Nothing while the Streaks module is off (re-enabling requests a new
     * reconciliation). Unlocks are timed $now (the reconciliation's time).
     *
     * A learner whose evaluation fails (an exception) does not stop the
     * others: it is recorded, and once the pass has looked at everyone a new
     * pass starts on the next worker run (the learners already unlocked are
     * no longer candidates, so it retries only what is still owed). Logged
     * without the exception's message (no data in logs).
     *
     * @return array{state: string, learners: int, unlocked: int, failed: int}
     *         state: none (nothing owed) | done | reconciling (budget spent, or a pass with failures to retry)
     *         | waiting (summaries not current) | module_off
     */
    public function reconcile(int $maxLearners, float $maxSeconds = 0, ?\DateTimeImmutable $now = null): array
    {
        $started = microtime(true);
        $out = ['state' => 'none', 'learners' => 0, 'unlocked' => 0, 'failed' => 0];
        for ($guard = 0; $guard < 1000; $guard++) {
            $raw = $this->repo->raw();
            $marker = StreakSummaryStateRepository::decode($raw);
            if ($marker === null || $marker['state'] !== 'current' || $marker['mode'] !== $this->mode()) {
                $out['state'] = 'waiting';
                return $out;
            }
            if (!self::owesReconcile($marker)) {
                return $out;
            }
            if (!(new SettingsService($this->db))->fresh('module_streaks')) {
                $out['state'] = 'module_off';
                return $out;
            }
            $budget = $maxLearners - $out['learners'];
            if ($budget < 1 || ($maxSeconds > 0 && microtime(true) - $started >= $maxSeconds)) {
                $out['state'] = 'reconciling';
                return $out;
            }
            $job = is_array($marker['reconcile'] ?? null) ? $marker['reconcile'] + self::reconcileJob() : self::reconcileJob();
            $ids = $this->candidates(max(0, (int)$job['cursor']), min(self::RECONCILE_BATCH, $budget));
            if ($ids === [] && (array)$job['failed'] !== []) {
                // Everyone looked at, some failed: a new pass retries them - on the next run, never a loop in this one.
                $this->repo->compareAndSet($raw, ['reconcile' => ['cursor' => 0, 'failed' => [], 'retried' => (int)$job['retried'] + 1] + $job] + $marker);
                $out['state'] = 'reconciling';
                return $out;
            }
            if ($ids === []) {
                $next = $marker;
                unset($next['reconcile']);
                $next['reconciled'] = true;
                if ($this->repo->compareAndSet($raw, $next)) {
                    $out['state'] = 'done';
                    return $out;
                }
                continue; // superseded: re-read
            }
            $at = $now ?? new \DateTimeImmutable('now');
            $evaluator = new AchievementEvaluator($this->db, null, $now);
            $evaluate = $this->evaluate ?? static fn(int $id, \DateTimeImmutable $at): array => $evaluator->evaluate($id, $at, self::RECONCILE_TYPES);
            $unlocked = 0;
            $failed = [];
            foreach ($ids as $id) {
                try {
                    $unlocked += count($evaluate($id, $at, $now));
                } catch (\Throwable $e) {
                    $failed[] = $id;
                    error_log('[Gamification] Streak achievement reconciliation: learner ' . $id . ' failed (' . get_class($e) . '); it is retried on the next pass.');
                }
            }
            $out['learners'] += count($ids);
            $out['unlocked'] += $unlocked;
            $out['failed'] += count($failed);
            $job = ['cursor' => (int)end($ids), 'done' => (int)$job['done'] + count($ids), 'unlocked' => (int)$job['unlocked'] + $unlocked,
                'failed' => array_values(array_unique(array_merge((array)$job['failed'], $failed)))] + $job;
            // A failed set means a newer state (a mode change, another worker): re-read. The unlocks made are
            // never wrong - each was decided from the day records under the mode stored at that moment.
            $this->repo->compareAndSet($raw, ['reconcile' => $job] + $marker);
        }
        return $out;
    }

    /**
     * The next learners (after $after, by user id) the reconciliation must
     * look at: an active, open learning-streak achievement whose target the
     * cached longest streak reaches, or a recorded progress on one that
     * differs from it. A pre-filter only - the evaluator decides.
     *
     * @return list<int>
     */
    private function candidates(int $after, int $limit): array
    {
        $rows = $this->db->select(
            'SELECT s.user_id AS u FROM {user_state} s WHERE {tenant:s} AND s.user_id > :after AND ('
            . 'EXISTS (SELECT 1 FROM {achievements} a WHERE {tenant:a} AND a.progress_type = :t1 AND a.is_active = 1 AND a.archived_at IS NULL AND a.target <= s.longest_streak'
            . ' AND NOT EXISTS (SELECT 1 FROM {user_achievements} ua WHERE {tenant:ua} AND ua.achievement_id = a.id AND ua.user_id = s.user_id AND ua.unlocked_at IS NOT NULL))'
            . ' OR EXISTS (SELECT 1 FROM {user_achievements} up JOIN {achievements} p ON p.id = up.achievement_id AND {tenant:p}'
            . ' WHERE {tenant:up} AND up.user_id = s.user_id AND up.unlocked_at IS NULL AND p.progress_type = :t2 AND p.is_active = 1 AND p.archived_at IS NULL AND up.current_progress <> s.longest_streak)'
            . ') ORDER BY s.user_id',
            ['after' => $after, 't1' => 'learning_streak', 't2' => 'learning_streak'],
            $limit
        );
        return array_map(static fn(array $r): int => (int)$r['u'], $rows);
    }

    public function raw(): ?string
    {
        return $this->repo->raw();
    }

    /**
     * The event worker's maintenance step (cron): advances every tenant whose
     * summaries are not current - each under its own TenantScope - within a
     * total of $maxLearners learners and $maxSeconds.
     *
     * Then (S6) reconciles the streak achievements of every current tenant
     * that owes it, within the same budget.
     *
     * @return array{tenants: int, learners: int, updated: int, failed: int, pending: int, reconciled: int, unlocked: int, reconcile_failed: int}
     */
    public static function advanceAll(Db $system, int $maxLearners, float $maxSeconds): array
    {
        $started = microtime(true);
        $out = ['tenants' => 0, 'learners' => 0, 'updated' => 0, 'failed' => 0, 'pending' => 0, 'reconciled' => 0, 'unlocked' => 0, 'reconcile_failed' => 0];
        foreach ((new StreakSummaryStateRepository($system))->allTenants() as $row) {
            $marker = StreakSummaryStateRepository::decode($row['marker']);
            $mode = isset(StreakCategory::MODES[(string)$row['mode']]) ? (string)$row['mode'] : 'course_progress';
            if ($marker !== null && $marker['state'] === 'current' && $marker['mode'] === $mode && !self::owesReconcile($marker)) {
                continue;
            }
            $left = $maxSeconds - (microtime(true) - $started);
            if ($out['learners'] + $out['reconciled'] >= $maxLearners || $left <= 0) {
                $out['pending']++;
                continue;
            }
            $tenant = new self($system->withScope(\Plugin\Gamification\Infrastructure\TenantScope::forTenant($row['tenant'])));
            $result = $tenant->advance($maxLearners - $out['learners'] - $out['reconciled'], $left);
            $out['tenants']++;
            $out['learners'] += $result['learners'];
            $out['updated'] += $result['updated'];
            $out['failed'] += $result['failed'];
            if ($result['state'] === 'current') {
                // S6: then the streak achievements, from the summaries now current (each in the tenant's own scope).
                $reconciled = $tenant->reconcile($maxLearners - $out['learners'] - $out['reconciled'], $maxSeconds - (microtime(true) - $started));
                $out['reconciled'] += $reconciled['learners'];
                $out['unlocked'] += $reconciled['unlocked'];
                $out['reconcile_failed'] += $reconciled['failed'];
                $out['pending'] += $reconciled['state'] === 'reconciling' ? 1 : 0;
            } else {
                $out['pending']++;
            }
        }
        return $out;
    }
}
