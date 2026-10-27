<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\LearnerRepository;
use Plugin\Gamification\Repositories\StreakRepository;
use Plugin\Gamification\Streaks\StreakCategory;
use Plugin\Gamification\Streaks\StreakSummary;

/**
 * Streak Tracking S3: rebuilds cached streak summaries (user_state
 * current_streak, longest_streak, last_activity_date) from the
 * authoritative day records (streak_log) of ONE tenant - the Db's scope,
 * chosen by trusted code (tools/streaks.php), never by a request.
 *
 * A rebuild only re-derives what the stored days already say, with the
 * same StreakCalculator every live update uses: it never records or
 * invents a day, never awards or deducts XP, issues a badge, unlocks an
 * achievement, queues a notification, replays a rule or writes an event
 * receipt. It is deterministic and idempotent - a repeated, overlapping or
 * resumed run produces the same summaries and writes nothing for a summary
 * that is already right.
 *
 * Tenant-wide runs go in bounded batches by keyset over the tenant's
 * learner state rows (ascending state row id, StreakRepository::
 * learnersAfter - every recorded day has its learner's state row): each
 * batch is
 *
 *   1. the batch's members of this tenant (one core_user query; a learner
 *      deleted or now in another tenant is skipped, nothing written);
 *   2. ONE short transaction: the members' user_state rows locked (the
 *      lock every live streak and balance update takes, so an event
 *      recorded concurrently is serialised with the batch), their days
 *      read in one streamed statement, and only the summaries that differ
 *      written, in one statement;
 *   3. on any failure of that transaction (a deadlock, a lock timeout, an
 *      error) it is rolled back and the batch retried learner by learner
 *      (StreakService::rebuild, one short transaction each); a learner that
 *      still fails is reported and the run goes on.
 *
 * Live recording creates the learner's state row before the first day and
 * state rows are never deleted, so the batches reach every recorded day.
 * Only on request (--scan-days), after the last batch, one pass reads all
 * the tenant's day records for learners without a state row
 * (StreakRepository::withoutSummary: days written outside the plugin) and
 * rebuilds them one by one - a read of the tenant's whole day history,
 * so it is not part of a routine rebuild.
 *
 * No transaction spans more than one batch. The run reports the cursor it
 * finished at (next: the last state row id), so an interrupted run
 * resumes with --after=<next>.
 */
final class StreakRebuildService
{
    public const BATCH = 200;
    public const MAX_BATCH = 1000;

    private Db $db;
    private StreakRepository $days;
    private LearnerRepository $learners;
    private StreakService $streaks;
    /** @var callable|null test hook: (stage, ?userId) */
    private $checkpoint;

    public function __construct(Db $db, ?callable $checkpoint = null)
    {
        $this->db = $db;
        $this->days = new StreakRepository($db);
        $this->learners = new LearnerRepository($db);
        $this->streaks = new StreakService($db);
        $this->checkpoint = $checkpoint;
    }

    /**
     * The categories the tenant's qualifying-activity setting counts. Unlike
     * live recording, a rebuild refuses an unreadable setting rather than
     * storing summaries for a mode nobody chose.
     */
    public function mask(): int
    {
        return StreakCategory::maskFor((string)(new SettingsService($this->db))->get('streak_qualifying_activity'));
    }

    /**
     * One learner of this tenant.
     *
     * @return array{user: int, status: string, summary: ?array}
     *         status: updated | unchanged | skipped (not a member of this tenant)
     */
    public function rebuildLearner(int $userId, int $mask): array
    {
        $rebuilt = $this->streaks->rebuild($userId, $mask);
        if ($rebuilt === null) {
            return ['user' => $userId, 'status' => 'skipped', 'summary' => null];
        }
        [$summary, $changed] = $rebuilt;
        return ['user' => $userId, 'status' => $changed ? 'updated' : 'unchanged', 'summary' => self::describe($summary)];
    }

    /**
     * Every learner of this tenant with a state row, in batches, from the
     * cursor $after (a state row id, exclusive; 0 = the beginning). With
     * $scanDays, once the batches are done, also the learners with days but
     * no state row (a read of all the tenant's day records - only needed
     * when day rows were written outside the plugin). Stops after $limit learners (0 = no limit) or when
     * $maxSeconds passed (0 = no limit), at a batch boundary.
     * $progress receives each batch's result.
     *
     * @return array{learners: int, updated: int, unchanged: int, skipped: int, failed: list<int>, batches: int, next: int, complete: bool}
     */
    public function rebuildTenant(int $mask, int $after = 0, int $batch = self::BATCH, int $limit = 0, float $maxSeconds = 0, ?callable $progress = null, bool $scanDays = false): array
    {
        if ($after < 0 || $limit < 0 || $maxSeconds < 0) {
            throw new \InvalidArgumentException('Invalid rebuild bounds.');
        }
        $batch = max(1, min(self::MAX_BATCH, $batch));
        $started = microtime(true);
        $total = ['learners' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'failed' => [], 'batches' => 0, 'next' => $after, 'complete' => false];
        while (true) {
            $size = $limit > 0 ? min($batch, $limit - $total['learners']) : $batch;
            if ($size < 1 || ($maxSeconds > 0 && microtime(true) - $started >= $maxSeconds)) {
                break;
            }
            $result = $this->rebuildBatch($mask, $total['next'], $size);
            if ($result['learners'] === 0) {
                $total['complete'] = true;
                break;
            }
            self::add($total, $result, $progress);
            $total['next'] = $result['next'];
        }
        if ($total['complete'] && $scanDays) {
            // Day records without a state row in this tenant: one pass, learner by learner.
            for ($orphan = 0; ($ids = $this->days->withoutSummary($orphan, $batch)) !== [];) {
                $result = ['phase' => 'without_state_row', 'learners' => count($ids), 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'failed' => [], 'next' => (int)end($ids), 'retried' => false];
                foreach ($ids as $userId) {
                    try {
                        $this->reach('learner', $userId);
                        $result[$this->rebuildLearner($userId, $mask)['status']]++;
                    } catch (\Throwable $e) {
                        $result['failed'][] = $userId;
                    }
                }
                self::add($total, $result, $progress);
                $orphan = $result['next'];
            }
        }
        return $total;
    }

    private static function add(array &$total, array $result, ?callable $progress): void
    {
        foreach (['learners', 'updated', 'unchanged', 'skipped'] as $k) {
            $total[$k] += $result[$k];
        }
        $total['failed'] = array_merge($total['failed'], $result['failed']);
        $total['batches']++;
        if ($progress !== null) {
            $progress($result);
        }
    }

    /**
     * One bounded batch: the next $size learners with a state row in this
     * tenant after the cursor $after (a state row id); next is the new cursor.
     *
     * @return array{learners: int, updated: int, unchanged: int, skipped: int, failed: list<int>, next: int, retried: bool}
     */
    public function rebuildBatch(int $mask, int $after, int $size): array
    {
        $mask = StreakCategory::clean($mask);
        if ($mask === 0) {
            throw new \InvalidArgumentException('A rebuild needs a qualifying-activity mask.');
        }
        $page = $this->days->learnersAfter($after, max(1, min(self::MAX_BATCH, $size)));
        $out = ['learners' => count($page), 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'failed' => [], 'next' => $page === [] ? $after : (int)array_key_last($page), 'retried' => false];
        if ($page === []) {
            return $out;
        }
        $ids = array_values($page);
        $members = $this->learners->inScope($ids);
        $out['skipped'] = count($ids) - count($members);
        if ($members === []) {
            return $out;
        }
        try {
            [$updated, $unchanged, $stateless] = $this->db->transaction(function () use ($members, $mask): array {
                $states = $this->days->lockSummaries($members);
                $this->reach('locked');
                $summaries = $this->days->summaries(array_keys($states), $mask);
                $changed = [];
                foreach ($states as $userId => $state) {
                    $summary = $summaries[$userId] ?? StreakSummary::none();
                    if (StreakService::stale($state, $summary)) {
                        $changed[$userId] = $summary;
                        $this->reach('staged', $userId);
                    }
                }
                $this->days->storeSummaries($changed);
                $this->reach('stored');
                return [count($changed), count($states) - count($changed), array_values(array_diff($members, array_keys($states)))];
            });
            $out['updated'] = $updated;
            $out['unchanged'] = $unchanged;
        } catch (\Throwable $e) {
            // Rolled back as a whole: retry the batch one learner at a time.
            $out['retried'] = true;
            $stateless = $members;
        }
        // Members without a state row here yet (days, but never prepared), or the retried batch.
        foreach ($stateless as $userId) {
            try {
                $this->reach('learner', $userId);
                $out[$this->rebuildLearner($userId, $mask)['status']]++;
            } catch (\Throwable $e) {
                $out['failed'][] = $userId;
            }
        }
        return $out;
    }

    /** @return array{last_activity_date: ?string, stored_run: int, longest: int} */
    public static function describe(StreakSummary $summary): array
    {
        return ['last_activity_date' => $summary->lastDay, 'stored_run' => $summary->run, 'longest' => $summary->longest];
    }

    private function reach(string $stage, ?int $userId = null): void
    {
        if ($this->checkpoint !== null) {
            ($this->checkpoint)($stage, $userId);
        }
    }
}
