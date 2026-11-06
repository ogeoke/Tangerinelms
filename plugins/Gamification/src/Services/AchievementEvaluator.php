<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Events\EventSubscriber;
use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\AchievementRepository;
use Plugin\Gamification\Repositories\AchievementSourceRepository;
use Plugin\Gamification\Repositories\LearnerRepository;
use Plugin\Gamification\Rewards\GrantResult;

/**
 * Achievement progress and automatic unlocks (M7), from TRUSTED data only
 * (AchievementSourceRepository: Tangerine365's persisted completions, server-scored
 * quiz attempts, stored poll responses, held badges, the reward ledger's
 * projection). Nothing a request, an event payload or the browser says is
 * counted.
 *
 * When it runs - never on a page view:
 *   - for every event the outbox delivers (EventSubscriber, last in
 *     EventSubscribers::for, so it sees the rule, challenge, poll and quiz
 *     rewards of that same event);
 *   - from trusted server code that changes rewards without an event (a
 *     future admin adjustment), via evaluate().
 * Every type is derived (re-counted from its source on each run), so the
 * order and number of deliveries do not matter; the event only says WHEN
 * to look and WHEN it happened.
 *
 * Earned time: the delivered event's occurrence time (or the caller's
 * trusted time), never the time a page was viewed.
 *
 * One run for a learner:
 *   1. in one transaction holding the learner's state row lock (serialises
 *      runs for the same learner, so a slower run cannot overwrite newer
 *      progress): count each open achievement; record progress below the
 *      target; collect the ones at or above it;
 *   2. unlock each through AchievementService::unlockAutomatic (unique
 *      (achievement, learner) row + per-achievement lock: an unlock happens
 *      once; its XP has the key achievement.unlocked / achievement:<id>, so
 *      a replay, a retry or a concurrent run pays nothing more);
 *   3. an unlock can grant a badge / XP that completes another achievement
 *      (badge_earned, xp_earned, level_reached): repeat until a pass
 *      unlocks nothing - at most once per achievement, so it terminates.
 *
 * Revocation is historical: an unlocked achievement stays unlocked when its
 * source later goes down (a badge revoked, XP reversed); an achievement
 * whose unlock an admin revoked is not re-earned automatically.
 *
 * Learning streaks (Streak Tracking S6) follow the same rules: the source is
 * the learner's longest qualifying run from the day records (StreakTracker,
 * which runs earlier in the same delivery, has recorded the event's day), so
 * an expired current streak, a later mode change or the module being
 * switched off never takes an unlock back. While the module is off the type
 * is not evaluated; StreakSummaryStatus::reconcile() catches up afterwards.
 */
final class AchievementEvaluator implements EventSubscriber
{
    /**
     * Types whose source an unlock itself changes (its badge, its XP and so
     * the level): a run limited to some types widens to these once it has
     * unlocked something, so a dependent achievement is never left waiting
     * for unrelated learner activity (Streak Tracking S7).
     */
    public const CHAINED_TYPES = ['badge_earned', 'xp_earned', 'level_reached'];

    private Db $db;
    private AchievementRepository $achievements;
    private AchievementSourceRepository $sources;
    private LearnerRepository $learners;
    private AchievementService $service;
    private RewardEngine $rewards;

    /** $now: the sources' clock (streak days after today are ignored); default the real time. */
    public function __construct(Db $db, ?RewardEngine $rewards = null, ?\DateTimeImmutable $now = null)
    {
        $this->db = $db;
        $this->achievements = new AchievementRepository($db);
        $this->sources = new AchievementSourceRepository($db, $now);
        $this->learners = new LearnerRepository($db);
        $this->rewards = $rewards ?? new RewardEngine($db);
        $this->service = new AchievementService($db, $this->rewards);
    }

    public function onEvent(NormalizedEvent $event): array
    {
        // A learning-object completion with a trusted time: Tangerine365 may not have written its first_complete yet.
        $lo = (int)($event->fields()['lo_id'] ?? 0);
        $live = $event->name() === 'lo.completed' && $lo > 0 && $event->completedAt() !== null ? ['lo_id' => $lo, 'at' => $event->completedAt()] : null;
        $this->evaluate($event->userId(), $event->occurredAt(), null, $live);
        return [];
    }

    /**
     * Re-evaluates a learner of this tenant; returns the achievement ids
     * unlocked by this run. $at is the trusted time of what prompted it.
     * $types limits the run to those achievement types (the streak
     * reconciliation after a rebuild - Streak Tracking S6 - looks at
     * learning_streak only). Once such a run has unlocked something it also
     * evaluates CHAINED_TYPES (S7): an unlock's badge / XP / level may complete
     * another achievement, which is then unlocked in the same run. Bounded:
     * an achievement unlocks at most once per run.
     *
     * $live: the learning-object completion that prompted it, if any
     * (AchievementSourceRepository::startRun()).
     *
     * @param list<string>|null $types
     * @param array{lo_id: int, at: \DateTimeImmutable}|null $live
     * @return list<int>
     */
    public function evaluate(int $userId, \DateTimeImmutable $at, ?array $types = null, ?array $live = null): array
    {
        if ($userId <= 0 || !$this->learners->belongsToScope($userId)) {
            return [];
        }
        if ($this->open($userId, $types) === []) {
            return []; // nothing to evaluate (no state row is created for it)
        }
        $this->rewards->prepare($userId); // the learner's state row exists: it is the per-learner lock
        $this->sources->startRun($live);
        $unlocked = [];
        while (true) {
            // An achievement unlocks at most once per run, so the loop ends even if storage disagrees.
            $reached = array_diff($this->db->transaction(fn(): array => $this->progressPass($userId, $types)), $unlocked);
            $new = 0;
            foreach ($reached as $id) {
                if ($this->service->unlockAutomatic($userId, $id, $at)->status === GrantResult::GRANTED) {
                    $unlocked[] = $id;
                    $new++;
                }
            }
            if ($new === 0) {
                return $unlocked;
            }
            if ($types !== null) {
                $types = array_values(array_unique(array_merge($types, self::CHAINED_TYPES)));
            }
        }
    }

    /** @param list<string>|null $types */
    private function open(int $userId, ?array $types): array
    {
        $open = $this->achievements->openFor($userId);
        return $types === null ? $open : array_values(array_filter($open, static fn(array $a): bool => in_array($a['type'], $types, true)));
    }

    /**
     * @param list<string>|null $types
     * @return list<int> open achievements at or above their target
     */
    private function progressPass(int $userId, ?array $types): array
    {
        $this->achievements->lockLearner($userId);
        $reached = [];
        $counts = [];
        foreach ($this->open($userId, $types) as $a) {
            $key = $a['type'] . '|' . $a['scope_ref'] . '|' . json_encode($a['config']) . '|' . ($a['active_since'] === null ? '' : $a['active_since']->format('U'));
            $count = array_key_exists($key, $counts) ? $counts[$key] : ($counts[$key] = $this->sources->count($userId, $a));
            if ($count === null) {
                continue; // no trusted source for this type
            }
            $target = max(1, $a['target']);
            if ($count >= $target) {
                $reached[] = $a['id'];
            } elseif ($count !== ($a['recorded'] ?? 0)) {
                $this->achievements->recordProgress($a['id'], $userId, $count);
            }
        }
        return $reached;
    }
}
