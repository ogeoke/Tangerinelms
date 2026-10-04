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
 * (AchievementSourceRepository: Forma's persisted completions, server-scored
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
 */
final class AchievementEvaluator implements EventSubscriber
{
    private Db $db;
    private AchievementRepository $achievements;
    private AchievementSourceRepository $sources;
    private LearnerRepository $learners;
    private AchievementService $service;
    private RewardEngine $rewards;

    public function __construct(Db $db, ?RewardEngine $rewards = null)
    {
        $this->db = $db;
        $this->achievements = new AchievementRepository($db);
        $this->sources = new AchievementSourceRepository($db);
        $this->learners = new LearnerRepository($db);
        $this->rewards = $rewards ?? new RewardEngine($db);
        $this->service = new AchievementService($db, $this->rewards);
    }

    public function onEvent(NormalizedEvent $event): array
    {
        $this->evaluate($event->userId(), $event->occurredAt());
        return [];
    }

    /**
     * Re-evaluates a learner of this tenant; returns the achievement ids
     * unlocked by this run. $at is the trusted time of what prompted it.
     *
     * @return list<int>
     */
    public function evaluate(int $userId, \DateTimeImmutable $at): array
    {
        if ($userId <= 0 || !$this->learners->belongsToScope($userId)) {
            return [];
        }
        if ($this->achievements->openFor($userId) === []) {
            return []; // nothing to evaluate (no state row is created for it)
        }
        $this->rewards->prepare($userId); // the learner's state row exists: it is the per-learner lock
        $unlocked = [];
        while (true) {
            // An achievement unlocks at most once per run, so the loop ends even if storage disagrees.
            $reached = array_diff($this->db->transaction(fn(): array => $this->progressPass($userId)), $unlocked);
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
        }
    }

    /** @return list<int> open achievements at or above their target */
    private function progressPass(int $userId): array
    {
        $this->achievements->lockLearner($userId);
        $reached = [];
        $counts = [];
        foreach ($this->achievements->openFor($userId) as $a) {
            $key = $a['type'] . '|' . $a['scope_ref'] . '|' . json_encode($a['config']);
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
