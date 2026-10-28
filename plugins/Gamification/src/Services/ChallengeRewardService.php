<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Events\EventRegistry;
use Plugin\Gamification\Events\EventSubscriber;
use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\ChallengeRepository;
use Plugin\Gamification\Rewards\IdempotencyKey;
use Plugin\Gamification\Rewards\RewardRequest;

/**
 * Pays a challenge's own reward - the points, optional badge and optional catalogue gift
 * set in the Challenge Builder (a gift becomes a challenge_gift_awards record,
 * GiftAwardService; it never touches points) - when its challenge.completed is delivered by the event
 * outbox (after the rules on challenge.completed have run). Through
 * RewardEngine and BadgeService only, with the deterministic identity
 * "challenge.completed | learner | challenge:<id>": a redelivered, retried
 * or crashed-and-recovered delivery pays once. Never called from a
 * controller.
 *
 * Only a completion recorded in the challenge domain is paid (the
 * participant row says completed). The reward is the challenge's configured
 * reward, which cannot change once learners take part.
 */
final class ChallengeRewardService implements EventSubscriber
{
    private Db $db;
    private ChallengeRepository $challenges;
    private RewardEngine $rewards;

    public function __construct(Db $db, ?RewardEngine $rewards = null)
    {
        $this->db = $db;
        $this->challenges = new ChallengeRepository($db);
        $this->rewards = $rewards ?? new RewardEngine($db);
    }

    public function onEvent(NormalizedEvent $event): array
    {
        if ($event->name() !== EventRegistry::CHALLENGE_COMPLETED) {
            return [];
        }
        $challengeId = (int)$event->field('challenge_id');
        $challenge = $this->challenges->find($challengeId);
        $participant = $challenge === null ? null : $this->challenges->participant($challengeId, $event->userId());
        if ($participant === null || $participant['completed_at'] === null) {
            return []; // not a completion of this tenant's challenge domain
        }
        $ref = 'challenge:' . $challengeId;
        if ($challenge['reward_xp'] > 0) {
            $this->rewards->award(
                RewardRequest::automaticAward($event->userId(), $challenge['reward_xp'], IdempotencyKey::forEvent(EventRegistry::CHALLENGE_COMPLETED, $event->userId(), 'challenge', $ref), 'Challenge completed: ' . mb_substr($challenge['title'], 0, 150))
                    ->withOccurredAt($event->occurredAt())
            );
        }
        if ($challenge['reward_badge_id'] !== null) {
            (new BadgeService($this->db, $this->rewards))->grantAutomatic($event->userId(), $challenge['reward_badge_id'], 'challenge', $ref);
        }
        if ($challenge['reward_id'] !== null) {
            // A catalogue gift: its own award record (no points, stock-checked, once per learner); an out-of-stock gift waits for stock.
            (new GiftAwardService($this->db))->award($challengeId, $event->userId(), $participant['winner_rank'] ?? null);
        }
        return [];
    }
}
