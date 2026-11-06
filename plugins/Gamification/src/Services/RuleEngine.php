<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Events\EventRegistry;
use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\EventLogRepository;
use Plugin\Gamification\Repositories\LearnerRepository;
use Plugin\Gamification\Repositories\ProcessedEventRepository;
use Plugin\Gamification\Repositories\RuleRepository;
use Plugin\Gamification\Rewards\GrantResult;
use Plugin\Gamification\Rewards\IdempotencyKey;
use Plugin\Gamification\Rewards\RewardRequest;
use Plugin\Gamification\Rules\ActivationCutoff;
use Plugin\Gamification\Rules\ConditionEvaluator;
use Plugin\Gamification\Rules\Rule;
use Plugin\Gamification\Rules\RuleExecutionResult;
use Plugin\Gamification\Rules\RuleFrequency;
use Plugin\Gamification\Rules\RuleNotApplied;

/**
 * Turns a NormalizedEvent into rule rewards:
 *
 *   NormalizedEvent -> active rules for the event (this tenant)
 *     -> ConditionEvaluator (AND)
 *     -> RuleFrequency: the reward identity for the rule's frequency
 *     -> one transaction per rule:
 *          limits (max per learner, cooldown) under a lock on the rule row
 *          -> BadgeService (badge, if configured)
 *          -> RewardEngine (XP, if configured)
 *          -> the rule's execution record (processed_events, "rule_run")
 *   -> event_log row + RuleExecutionResult
 *
 * A rule awards XP, a badge, or both. The execution record is the
 * authority that the rule ran for an occurrence: it is unique on
 *   (tenant, event name, learner, frequency source ref, rule id, frequency occurrence)
 * so the same occurrence + rule executes once, and it is what max per
 * learner and cooldown count - whatever the rule awards. It commits only
 * with at least one applied reward: if nothing could be applied (badge
 * disabled or at its limit) or a reward fails, it rolls back.
 *
 * RuleEngine knows nothing about HTTP or Tangerine365 event classes and never
 * writes XP, balances, grants or the ledger itself: XP is an automatic
 * RewardRequest whose IdempotencyKey is the same identity with source
 * "rule" (RewardEngine's receipt stays the final XP duplicate protection),
 * and badges go through BadgeService::grantAutomatic.
 *
 * Period boundaries ("once per day") use the event time in $timezone (the
 * LMS / PHP default timezone unless given). Rules are evaluated in priority
 * order; one rule failing never undoes another's reward.
 */
final class RuleEngine
{
    private Db $db;
    private RuleRepository $rules;
    private ProcessedEventRepository $receipts;
    private LearnerRepository $learners;
    private EventLogRepository $log;
    private RewardEngine $rewards;
    private BadgeService $badges;
    private \DateTimeZone $timezone;
    /** @var callable|null test hook, called with (stage, rule id) inside a rule's transaction */
    private $checkpoint;

    public function __construct(Db $db, ?RewardEngine $rewards = null, ?\DateTimeZone $timezone = null, ?callable $checkpoint = null)
    {
        $this->db = $db;
        $this->rules = new RuleRepository($db);
        $this->receipts = new ProcessedEventRepository($db);
        $this->learners = new LearnerRepository($db);
        $this->log = new EventLogRepository($db);
        $this->rewards = $rewards ?? new RewardEngine($db);
        $this->badges = new BadgeService($db, $this->rewards);
        $this->timezone = $timezone ?? new \DateTimeZone(date_default_timezone_get());
        $this->checkpoint = $checkpoint;
    }

    public static function current(): self
    {
        return new self(Db::current());
    }

    /**
     * Evaluates every active rule of the event's tenant and pays the
     * eligible ones. Must not run inside a caller's transaction (each rule
     * commits on its own).
     *
     * @param string|null $rawEvent the source event name, for the log (Phase 4 listeners)
     */
    public function handle(NormalizedEvent $event, ?string $rawEvent = null): RuleExecutionResult
    {
        if ($this->db->inTransaction()) {
            throw new \LogicException('RuleEngine::handle() runs its own transactions; call it outside a transaction.');
        }
        $result = new RuleExecutionResult($event->name(), $event->identity(), $event->userId());
        if (!EventRegistry::isTrigger($event->name())) {
            $result->status = 'rejected';
            $result->reason = 'Not a rule event.';
        } elseif (!$this->learners->belongsToScope($event->userId())) {
            $result->status = 'rejected';
            $result->reason = 'The learner is not part of this tenant.';
        } else {
            $rules = $this->rules->activeForEvent($event->name());
            if ($rules !== []) {
                // The learner's state row exists before any rule's transaction starts.
                $this->rewards->prepare($event->userId());
            }
            foreach ($rules as $rule) {
                $result->rulesEvaluated++;
                $this->apply($rule, $event, $result);
            }
            $result->finish();
        }
        try {
            $result->logId = $this->log->record($event, $result, $this->timezone, $rawEvent);
        } catch (\Throwable $e) {
            error_log('[Gamification] Event log write failed: ' . $e->getMessage());
        }
        return $result;
    }

    private function apply(Rule $rule, NormalizedEvent $event, RuleExecutionResult $result): void
    {
        if ($rule->invalid !== null) {
            $result->add($rule, RuleExecutionResult::SKIPPED, 'rule cannot run: ' . $rule->invalid);
            return;
        }
        [$matched, $why] = ConditionEvaluator::evaluate($rule->conditions, $event);
        if (!$matched) {
            $result->add($rule, RuleExecutionResult::NO_MATCH, $why);
            return;
        }
        // Historical completion protection: an activity completed before the rule became active (or whose original
        // completion time is unknown) earns nothing from it - before any frequency, limit or idempotency step, which
        // stay as they are. Legacy rules (active_since NULL) are unaffected.
        $historical = ActivationCutoff::reason($rule->activeSince, $event->completedAt());
        if ($historical !== null) {
            $result->add($rule, RuleExecutionResult::SKIPPED, $historical);
            return;
        }
        [$identity, $why] = RuleFrequency::identity($rule->frequency, $rule->id, $event, $this->timezone);
        if ($identity === null) {
            $result->add($rule, RuleExecutionResult::SKIPPED, $why);
            return;
        }
        [$sourceRef, $occurrence] = $identity;
        $at = $event->occurredAt()->setTimezone($this->timezone);
        try {
            $outcome = $this->db->transaction(function () use ($rule, $event, $sourceRef, $occurrence, $at): array {
                if ($rule->maxPerLearner !== null || $rule->cooldownHours > 0) {
                    // Serialise this rule's rewards so limits cannot be overshot concurrently.
                    $locked = $this->rules->lock($rule->id);
                    if ($locked === null || !$locked->active) {
                        return [RuleExecutionResult::SKIPPED, 'the rule was disabled or removed', 0, null, null];
                    }
                    $history = $this->receipts->ruleHistory($rule->id, $event->userId());
                    $this->reach('limits', $rule->id);
                    if ($rule->maxPerLearner !== null && $history['count'] >= $rule->maxPerLearner) {
                        return [RuleExecutionResult::SKIPPED, 'maximum of ' . $rule->maxPerLearner . ' per learner reached', 0, null, null];
                    }
                    if ($rule->cooldownHours > 0 && $history['last'] !== null) {
                        $last = new \DateTimeImmutable($history['last'], $this->timezone);
                        if (abs($at->getTimestamp() - $last->getTimestamp()) < $rule->cooldownHours * 3600) {
                            return [RuleExecutionResult::SKIPPED, 'cooldown of ' . $rule->cooldownHours . ' h not over', 0, null, null];
                        }
                    }
                }
                $applied = false;
                $duplicate = false;
                // Badge before XP: catalog rows are always locked before the learner's state row.
                $badge = null;
                if ($rule->badgeId !== null) {
                    $badge = $this->badges->grantAutomatic($event->userId(), $rule->badgeId, 'rule', 'rule:' . $rule->id . '/' . $sourceRef, $occurrence)->status;
                    $applied = $badge === GrantResult::GRANTED;
                    $duplicate = $badge === GrantResult::DUPLICATE;
                }
                $xp = 0;
                $ledgerId = null;
                if ($rule->xp > 0) {
                    $reward = $this->rewards->award(RewardRequest::automaticAward(
                        $event->userId(), $rule->xp,
                        IdempotencyKey::forEvent($event->name(), $event->userId(), 'rule', $sourceRef, $rule->id, $occurrence),
                        'Rule: ' . mb_substr($rule->name, 0, 240),
                        $event->courseId(),
                        ['rule' => $rule->name, 'event' => $event->identity(), 'frequency' => $rule->frequency]
                    )->withOccurredAt($at));
                    $ledgerId = $reward->transactionId;
                    if ($reward->duplicate) {
                        $duplicate = true;
                    } else {
                        $applied = true;
                        $xp = $reward->appliedAmount;
                    }
                }
                $this->reach('rewarded', $rule->id);
                if (!$applied) {
                    // Nothing was awarded: roll the execution record back with the transaction.
                    throw $duplicate
                        ? new RuleNotApplied(RuleExecutionResult::DUPLICATE, 'already rewarded for this occurrence', $badge)
                        : new RuleNotApplied(RuleExecutionResult::SKIPPED, 'badge not awarded (' . $badge . ')', $badge);
                }
                // The execution record, last: the rewards above serialise concurrent deliveries
                // (badge row / learner row locks), so a racing duplicate never reaches this insert.
                $run = IdempotencyKey::forRuleExecution($event->name(), $event->userId(), $sourceRef, $rule->id, $occurrence);
                if ($this->receipts->claim($run->hash($this->db->scope()->tenantId()), $event->name(), $event->userId(), RewardRequest::RULE_EXECUTION, $sourceRef, $rule->id, $at) === null) {
                    throw new RuleNotApplied(RuleExecutionResult::DUPLICATE, 'already executed for this occurrence', $badge);
                }
                $this->rules->recordTriggered($rule->id, $at);
                return [RuleExecutionResult::REWARDED, null, $xp, $ledgerId, $badge];
            });
        } catch (RuleNotApplied $e) {
            $result->add($rule, $e->status, $e->getMessage(), 0, null, $e->badge);
            return;
        } catch (\Throwable $e) {
            error_log('[Gamification] Rule #' . $rule->id . ' failed for ' . $event->identity() . ': ' . get_class($e) . ': ' . $e->getMessage());
            $result->add($rule, RuleExecutionResult::FAILED, 'the reward could not be applied');
            return;
        }
        [$status, $reason, $xp, $ledgerId, $badge] = $outcome;
        $result->add($rule, $status, $reason, $xp, $ledgerId, $badge);
    }

    private function reach(string $stage, int $ruleId): void
    {
        if ($this->checkpoint !== null) {
            ($this->checkpoint)($stage, $ruleId);
        }
    }
}
