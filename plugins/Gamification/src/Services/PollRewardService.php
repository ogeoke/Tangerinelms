<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Events\EventRegistry;
use Plugin\Gamification\Events\EventSubscriber;
use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\PollRepository;
use Plugin\Gamification\Rewards\IdempotencyKey;
use Plugin\Gamification\Rewards\RewardRequest;

/**
 * Pays a poll's participation reward (the XP set in the Poll Builder) when
 * its poll.completed is delivered by the event outbox, after the rules on
 * poll.completed have run. Through RewardEngine only, with the
 * deterministic identity "poll.completed | learner | poll:<id>" (the plan's
 * one reward per poll and learner): a redelivered, retried or
 * crashed-and-recovered delivery pays once. Never called from a controller.
 *
 * Only a response stored in the poll domain is paid: the event's response
 * must exist in this tenant, for this learner and this poll.
 */
final class PollRewardService implements EventSubscriber
{
    private PollRepository $polls;
    private RewardEngine $rewards;

    public function __construct(Db $db, ?RewardEngine $rewards = null)
    {
        $this->polls = new PollRepository($db);
        $this->rewards = $rewards ?? new RewardEngine($db);
    }

    public function onEvent(NormalizedEvent $event): array
    {
        if ($event->name() !== EventRegistry::POLL_COMPLETED || !preg_match('/^response:(\d{1,10})$/', $event->occurrence(), $m)) {
            return [];
        }
        $pollId = (int)$event->field('poll_id');
        $response = $this->polls->response((int)$m[1]);
        if ($response === null || $response['poll_id'] !== $pollId || $response['user_id'] !== $event->userId()) {
            return []; // not a response recorded in this tenant's poll domain
        }
        $poll = $this->polls->find($pollId);
        if ($poll !== null && $poll['xp_reward'] > 0) {
            $this->rewards->award(
                RewardRequest::automaticAward($event->userId(), $poll['xp_reward'], IdempotencyKey::forEvent(EventRegistry::POLL_COMPLETED, $event->userId(), 'poll', 'poll:' . $pollId), 'Poll answered: ' . mb_substr($poll['question'], 0, 150))
                    ->withOccurredAt($event->occurredAt())
            );
        }
        return [];
    }
}
