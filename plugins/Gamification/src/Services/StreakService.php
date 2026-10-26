<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\StreakRepository;
use Plugin\Gamification\Rewards\RewardException;
use Plugin\Gamification\Streaks\StreakCalculator;
use Plugin\Gamification\Streaks\StreakCategory;
use Plugin\Gamification\Streaks\StreakSummary;

/**
 * Streak summaries (Streak Tracking): the cached learner summary on
 * user_state, always derived from the authoritative
 * day records (StreakRepository) by StreakCalculator.
 *
 * recalculate() is the one write path for a summary: the learner's
 * user_state row locked (the same lock every balance mutation takes, so a
 * learner's streak updates are serialised), the qualifying days of the mode
 * read, the summary computed and stored - all in one short transaction.
 * Deterministic and idempotent: the result depends only on the stored days,
 * never on delivery order, retries or how often it runs. It never awards
 * anything.
 *
 * Reads go through StreakSummary, whose current($today) is the effective
 * current streak every screen, report and sort uses.
 */
final class StreakService
{
    private Db $db;
    private StreakRepository $days;

    public function __construct(Db $db)
    {
        $this->db = $db;
        $this->days = new StreakRepository($db);
    }

    /**
     * Rebuilds the learner's summary from the day records counting for
     * $mask (StreakCategory::maskFor(mode)). Returns null - and writes
     * nothing - when the learner is not a member of this tenant.
     */
    public function recalculate(int $userId, int $mask): ?StreakSummary
    {
        $rebuilt = $this->rebuild($userId, $mask);
        return $rebuilt === null ? null : $rebuilt[0];
    }

    /**
     * recalculate(), also telling whether the stored summary changed (the
     * rebuild CLI reports it). null - nothing written - when the learner is
     * not a member of this tenant.
     *
     * @return array{0: StreakSummary, 1: bool}|null
     */
    public function rebuild(int $userId, int $mask): ?array
    {
        if ($userId <= 0) {
            throw new \InvalidArgumentException('Invalid learner.');
        }
        // The learner must belong to this tenant; the state row exists before the transaction
        // (RewardEngine::prepare(), outside it, so a lost insert race is harmless).
        try {
            (new RewardEngine($this->db))->prepare($userId);
        } catch (RewardException $e) {
            return null;
        }
        return $this->db->transaction(function () use ($userId, $mask): ?array {
            $state = $this->days->lockSummary($userId);
            if ($state === null) {
                return null;
            }
            $summary = StreakCalculator::summarize($this->days->days($userId, $mask));
            $changed = self::stale($state, $summary);
            if ($changed) {
                $this->days->storeSummary($userId, $summary);
            }
            return [$summary, $changed];
        });
    }

    /**
     * Records one qualifying activity on the learner's $day and, when that
     * changed the history, rebuilds the summary for $mask - atomically: the
     * learner's user_state row locked, the day row written and the summary
     * stored in ONE transaction, so a retry, a duplicate or a concurrent
     * event of the same learner can never leave a day without its summary
     * (or the reverse). A repeated activity changes nothing and writes
     * nothing. Never awards anything.
     *
     * The caller (StreakTracker) has already decided the event qualifies:
     * an allowlisted event (StreakRepository refuses any other), caused by
     * the learner. Returns false - writing nothing - when the learner is not
     * a member of this tenant.
     */
    public function recordDay(int $userId, string $day, string $event, int $mask): bool
    {
        if ($userId <= 0) {
            throw new \InvalidArgumentException('Invalid learner.');
        }
        try {
            (new RewardEngine($this->db))->prepare($userId);
        } catch (RewardException $e) {
            return false;
        }
        return $this->db->transaction(function () use ($userId, $day, $event, $mask): bool {
            $state = $this->days->lockSummary($userId);
            if ($state === null) {
                return false;
            }
            if (!$this->days->record($userId, $day, $event)) {
                return false;
            }
            $summary = StreakCalculator::summarize($this->days->days($userId, $mask));
            if (self::stale($state, $summary)) {
                $this->days->storeSummary($userId, $summary);
            }
            return true;
        });
    }

    // ------------------------------------------------------------ learner views (S4)

    /**
     * The tenant's qualifying-activity mask for what learners see: the
     * current setting, course progress when unreadable (as StreakTracker).
     */
    public function mask(?SettingsService $settings = null): int
    {
        try {
            return StreakCategory::maskFor((string)($settings ?? new SettingsService($this->db))->get('streak_qualifying_activity'));
        } catch (\InvalidArgumentException $e) {
            return StreakCategory::maskFor('course_progress');
        }
    }

    /**
     * What the learner Hub shows, derived from the authoritative day records
     * under the CURRENT mode (one tenant-scoped query of the learner's
     * qualifying days) - never from the cached summary, which a mode change
     * leaves stale until the tenant is rebuilt (S3). Read-only.
     *
     * $today is the LMS-timezone calendar day. week is the last seven LMS
     * days, oldest first, today last: done (a qualifying day), missed, or
     * pending (today, nothing yet - not missed until the day is over).
     *
     * @return array{tracked: bool, current: int, longest: int, at_risk: bool, last_day: ?string, week: list<array{date: string, state: string, today: bool}>}
     */
    public function learnerView(int $userId, string $today, int $mask): array
    {
        $today = StreakCalculator::date($today);
        $days = $userId > 0 ? $this->days->days($userId, $mask, null, $today) : []; // days after today have not happened yet
        $summary = StreakCalculator::summarize($days);
        $set = array_fill_keys($days, true);
        $week = [];
        for ($i = 6, $date = StreakCalculator::date((new \DateTimeImmutable($today, new \DateTimeZone('UTC')))->modify('-6 days')->format('Y-m-d')); $i >= 0; $i--, $date = StreakCalculator::nextDay($date)) {
            $week[] = ['date' => $date, 'state' => isset($set[$date]) ? 'done' : ($i === 0 ? 'pending' : 'missed'), 'today' => $i === 0];
        }
        return [
            'tracked' => $summary->tracked(), 'current' => $summary->current($today), 'longest' => $summary->longest,
            'at_risk' => $summary->atRisk($today), 'last_day' => $summary->lastDay, 'week' => $week,
        ];
    }

    /**
     * Effective current streaks of a page of learners on $today, from their
     * recent day records under $mask (StreakRepository::currentRuns: one
     * tenant-scoped query for the page; a second, wider one only for
     * learners whose run is longer than a month) - no per-learner query, no
     * cached summary. Learners without a current run are 0.
     *
     * @param list<int> $userIds
     * @return array<int, int> user id => effective current streak
     */
    public function currentStreaks(array $userIds, string $today, int $mask): array
    {
        return $this->days->currentRuns($userIds, $mask, $today);
    }

    /**
     * Admin views (S5): each learner's streak derived from the day records
     * under $mask up to $today - effective current streak, longest run, last
     * qualifying day, at risk - in one tenant-scoped query for the page.
     *
     * @param list<int> $userIds
     * @return array<int, array{tracked: bool, current: int, longest: int, last_day: ?string, at_risk: bool}>
     */
    public function adminViews(array $userIds, string $today, int $mask): array
    {
        $today = StreakCalculator::date($today);
        $ids = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn(int $id): bool => $id > 0)));
        $summaries = $this->days->summaries($ids, $mask, $today);
        $out = [];
        foreach ($ids as $id) {
            $s = $summaries[$id] ?? StreakSummary::none();
            $out[$id] = ['tracked' => $s->tracked(), 'current' => $s->current($today), 'longest' => $s->longest, 'last_day' => $s->lastDay, 'at_risk' => $s->atRisk($today)];
        }
        return $out;
    }

    /** The cached summary (none when the learner has no state row or no qualifying day). */
    public function summary(int $userId): StreakSummary
    {
        return StreakSummary::fromState($this->days->findSummary($userId));
    }

    /**
     * The stored columns differ from the summary (compared raw: a corrupt row
     * is rewritten, not hidden by the defensive read - an unreadable stored
     * date included).
     */
    public static function stale(array $state, StreakSummary $summary): bool
    {
        if ((int)$state['current_streak'] !== $summary->run || (int)$state['longest_streak'] !== $summary->longest) {
            return true;
        }
        if ($state['last_activity_date'] === null) {
            return $summary->lastDay !== null;
        }
        try {
            return StreakCalculator::date((string)$state['last_activity_date']) !== $summary->lastDay;
        } catch (\InvalidArgumentException $e) {
            return true;
        }
    }
}
