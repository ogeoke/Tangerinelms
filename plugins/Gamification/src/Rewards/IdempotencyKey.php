<?php

namespace Plugin\Gamification\Rewards;

/**
 * Deterministic identity of one rewardable occurrence.
 *
 * Contract (automatic rewards): the key is built only from trusted domain
 * identity, never from display text or random values:
 *
 *   eventName    normalised event, e.g. "course.completed"
 *   userId       the learner
 *   sourceType   allow-listed source ("rule", "challenge", "quiz", …)
 *   sourceRef    the source entity, e.g. "course:55" or "quiz_attempt:812"
 *   ruleId       the rule / reward definition, when one decides the reward
 *   occurrence   what makes a repeat distinct, when repeats are allowed
 *                (e.g. "2026-09-29" for once-per-day, an attempt id); ""
 *                when the reward is once per (event, learner, source, rule)
 *
 * RewardEngine adds the tenant (from TenantScope) and stores
 * sha256("gmf1|<tenant>|<event>|<user>|<sourceType>|<sourceRef>|<rule>|<occurrence>")
 * in processed_events.dedupe_hash (unique). So the same occurrence is
 * rewarded once per tenant; different learners, tenants, sources, rules or
 * occurrences are different rewards.
 *
 * Manual adjustments have no key unless the caller passes a submission
 * token, which only merges a double-submitted form, never two separate
 * adjustments.
 */
final class IdempotencyKey
{
    private const PART = '/^[A-Za-z0-9_.:\-\/]{1,191}$/';

    public string $eventName;
    public int $userId;
    public string $sourceType;
    public ?string $sourceRef;
    public ?int $ruleId;
    public string $occurrence;

    private function __construct()
    {
    }

    public static function forEvent(string $eventName, int $userId, string $sourceType, string $sourceRef, ?int $ruleId = null, string $occurrence = ''): self
    {
        if (!preg_match('/^[a-z][a-z0-9_]*(\.[a-z0-9_]+)+$/', $eventName) || strlen($eventName) > 64) {
            throw new \InvalidArgumentException('Event names are normalised identifiers such as "course.completed".');
        }
        if (!in_array($sourceType, RewardRequest::AUTOMATIC_SOURCES, true)) {
            throw new \InvalidArgumentException('Unknown reward source "' . $sourceType . '".');
        }
        if ($userId <= 0 || ($ruleId !== null && $ruleId <= 0)) {
            throw new \InvalidArgumentException('Invalid learner or rule id.');
        }
        foreach (['source reference' => $sourceRef, 'occurrence' => $occurrence] as $what => $part) {
            if ($part !== '' && !preg_match(self::PART, $part)) {
                throw new \InvalidArgumentException('The ' . $what . ' must be an identifier (letters, digits, _ . : - /).');
            }
        }
        if ($sourceRef === '') {
            throw new \InvalidArgumentException('A source reference is required.');
        }
        $k = new self();
        $k->eventName = $eventName;
        $k->userId = $userId;
        $k->sourceType = $sourceType;
        $k->sourceRef = $sourceRef;
        $k->ruleId = $ruleId;
        $k->occurrence = $occurrence;
        return $k;
    }

    /**
     * The identity of one successful rule execution (RuleEngine's own
     * record, whatever the rule awards). Its source type is not a reward
     * source, so such a key can never be used to pay XP.
     */
    public static function forRuleExecution(string $eventName, int $userId, string $sourceRef, int $ruleId, string $occurrence = ''): self
    {
        $k = self::forEvent($eventName, $userId, 'rule', $sourceRef, $ruleId, $occurrence);
        $k->sourceType = RewardRequest::RULE_EXECUTION;
        return $k;
    }

    /** A manual form submission (double-submit protection only). */
    public static function manualSubmission(int $userId, string $token): self
    {
        if (!preg_match('/^[A-Za-z0-9_\-]{8,64}$/', $token)) {
            throw new \InvalidArgumentException('Invalid submission token.');
        }
        $k = new self();
        $k->eventName = 'manual.adjustment';
        $k->userId = $userId;
        $k->sourceType = RewardRequest::SOURCE_MANUAL;
        $k->sourceRef = 'submission:' . $token;
        $k->ruleId = null;
        $k->occurrence = '';
        return $k;
    }

    /** The stored hash, bound to the tenant (null = Enterprise). */
    public function hash(?int $tenantId): string
    {
        return hash('sha256', implode('|', [
            'gmf1', $tenantId === null ? 'enterprise' : 't' . $tenantId, $this->eventName, $this->userId,
            $this->sourceType, (string)$this->sourceRef, $this->ruleId === null ? '-' : (string)$this->ruleId, $this->occurrence,
        ]));
    }
}
