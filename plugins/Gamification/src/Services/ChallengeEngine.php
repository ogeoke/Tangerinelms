<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Challenges\ChallengeState;
use Plugin\Gamification\Challenges\ChallengeTypes;
use Plugin\Gamification\Events\EventRegistry;
use Plugin\Gamification\Events\EventSubscriber;
use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\ChallengeRepository;
use Plugin\Gamification\Repositories\LearnerRepository;
use Plugin\Gamification\Repositories\OutboxRepository;
use Plugin\Gamification\Rules\ConditionEvaluator;

/**
 * Challenge progress and completion (Phase 5A), driven by the trusted
 * NormalizedEvents the event outbox delivers - never by the browser.
 * Progress logic only: rewards are not paid here (ChallengeRewardService
 * pays a completed challenge when its challenge.completed is delivered).
 *
 * For each enabled challenge counting this event whose window contains the
 * event's time (LMS timezone) and whose conditions hold:
 *
 *   one short transaction, the challenge row locked (serialises joins,
 *   progress and completions of that challenge):
 *     participant   opt-in: must have joined BEFORE the event (earlier
 *                   activity does not count); automatic: created on the
 *                   first qualifying event
 *     count         challenge_progress row, unique per (challenge, learner,
 *                   event occurrence): redeliveries and retries count once
 *     progress      derived from the counted rows (distinct units, or the
 *                   longest run of consecutive days for a streak)
 *     complete      progress >= target, not completed yet, a winner slot
 *                   left: completed_at + rank, and challenge.completed
 *                   queued in the event outbox IN THE SAME transaction -
 *                   exactly one completion occurrence per tenant,
 *                   challenge and learner
 *
 * The completion's time is the qualifying event's time, not the time it was
 * processed. Events from before a challenge existed are not replayed.
 */
final class ChallengeEngine implements EventSubscriber
{
    private Db $db;
    private ChallengeRepository $challenges;
    private LearnerRepository $learners;
    private \DateTimeZone $timezone;
    /** @var callable(): \DateTimeImmutable */
    private $clock;

    public function __construct(Db $db, ?\DateTimeZone $timezone = null, ?callable $clock = null)
    {
        $this->db = $db;
        $this->challenges = new ChallengeRepository($db);
        $this->learners = new LearnerRepository($db);
        $this->timezone = $timezone ?? new \DateTimeZone(date_default_timezone_get());
        $this->clock = $clock ?? static fn(): \DateTimeImmutable => new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    public function onEvent(NormalizedEvent $event): array
    {
        if (!ChallengeTypes::isTrigger($event->name())) {
            return [];
        }
        $local = ChallengeState::local($event->occurredAt(), $this->timezone);
        $open = $this->challenges->openFor($event->name(), $local);
        if ($open === [] || !$this->learners->belongsToScope($event->userId())) {
            return [];
        }
        // Historical completion protection: the activity itself must have been completed inside the challenge's window
        // (its original completion time, not when Tangerine365 reported it - an old completion reported again during an active
        // challenge does not count). Unknown original time: not counted. For events whose original time is their own
        // time (sign-ins, quizzes, polls) this is the window check above.
        $completed = $event->completedAt() === null ? null : ChallengeState::local($event->completedAt(), $this->timezone);
        $queued = [];
        foreach ($open as $challenge) {
            if ($completed === null || $completed < (string)$challenge['start_at'] || $completed > (string)$challenge['end_at']) {
                continue;
            }
            try {
                $conditions = ConditionEvaluator::fromStored($challenge['trigger'], $challenge['conditions']);
            } catch (\InvalidArgumentException $e) {
                continue; // a stored condition the registry no longer accepts: the challenge cannot count
            }
            if (!ConditionEvaluator::evaluate($conditions, $event)[0]) {
                continue;
            }
            $id = $this->db->transaction(fn(): ?int => $this->count($challenge['id'], $event, $local));
            if ($id !== null) {
                $queued[] = $id;
            }
        }
        return $queued;
    }

    private function count(int $challengeId, NormalizedEvent $event, string $local): ?int
    {
        $c = $this->challenges->lock($challengeId);
        // Re-checked under the lock: disabled, ended or closed meanwhile.
        if ($c === null || ChallengeState::of($c, $local, $this->challenges->completedCount($challengeId)) !== ChallengeState::ACTIVE) {
            return null;
        }
        $userId = $event->userId();
        $p = $this->challenges->participant($challengeId, $userId);
        if ($c['opt_in']) {
            if ($p === null || $p['joined_at'] === null || $p['joined_at'] > $local) {
                return null; // not joined (yet) when this happened
            }
        } elseif ($p === null) {
            $p = $this->challenges->addParticipant($challengeId, $userId, $local);
        }
        if ($p['completed_at'] !== null) {
            return null;
        }
        $key = hash('sha256', 'gmf-chp1|' . ($this->db->scope()->isEnterprise() ? 'enterprise' : 't' . $this->db->scope()->tenantId()) . '|' . $challengeId . '|' . $event->identity());
        $this->challenges->addProgress($challengeId, $userId, $key, $event->name(), ChallengeTypes::unitKey($c['type'], $event, new \DateTimeImmutable($local)), $local);

        if ($c['type'] === ChallengeTypes::STREAK) {
            $dates = $this->challenges->activityDates($challengeId, $userId);
            $achieved = ChallengeTypes::longestRun($dates);
            $progress = ChallengeTypes::currentRun($dates);
        } else {
            $achieved = $progress = $this->challenges->distinctUnits($challengeId, $userId);
        }
        // Shown progress: the target once reached; else the count (a streak: the current run).
        $this->challenges->setProgress($p['id'], $achieved >= $c['target'] ? $c['target'] : min($c['target'], $progress), $local);
        if ($achieved < $c['target']) {
            return null;
        }
        $rank = $this->challenges->completedCount($challengeId) + 1;
        if ($c['max_winners'] > 0 && $rank > $c['max_winners']) {
            return null;
        }
        $this->challenges->complete($p['id'], $local, $rank);
        return (new OutboxRepository($this->db))->enqueue(
            NormalizedEvent::create(EventRegistry::CHALLENGE_COMPLETED, $userId, $event->occurredAt(), ['challenge_id' => $challengeId]),
            'gamification.challenge',
            ($this->clock)()
        );
    }
}
