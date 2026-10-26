<?php

namespace Plugin\Gamification\Rules;

use Plugin\Gamification\Events\EventRegistry;
use Plugin\Gamification\Rewards\RewardRequest;

/**
 * A reward rule as the domain sees it (not a database row):
 * WHEN event, IF all conditions, THEN award XP, a badge, or both (never
 * neither), within its frequency and limits. Immutable.
 *
 * Stored in learning_gamification_rules: trigger_event, conditions_json
 * (typed conditions), actions_json ({"xp": n, "badge_id": id|null}),
 * frequency, max_per_learner, cooldown_hours, priority, status
 * (active | disabled), times_triggered, last_triggered_at.
 */
final class Rule
{
    public int $id;
    public string $name;
    public ?string $description;
    public string $event;
    /** @var Condition[] */
    public array $conditions;
    public int $xp;
    public ?int $badgeId;
    public string $frequency;
    public ?int $maxPerLearner;
    public int $cooldownHours;
    public int $priority;
    public bool $active;
    public int $timesTriggered;
    public ?string $lastTriggeredAt;
    /** When the rule last became active (UTC); null = legacy rule without the historical cutoff (ActivationCutoff). */
    public ?\DateTimeImmutable $activeSince = null;
    /** Why a stored rule cannot run (e.g. its event left the registry); null when valid. */
    public ?string $invalid = null;

    private function __construct()
    {
    }

    public static function fromRow(array $r): self
    {
        $rule = new self();
        $rule->id = (int)$r['id'];
        $rule->name = (string)$r['name'];
        $rule->description = $r['description'] === null || $r['description'] === '' ? null : (string)$r['description'];
        $rule->event = (string)$r['trigger_event'];
        $actions = json_decode((string)($r['actions_json'] ?? ''), true);
        $rule->xp = (int)($actions['xp'] ?? 0);
        $rule->badgeId = isset($actions['badge_id']) ? (int)$actions['badge_id'] : null;
        $rule->frequency = (string)$r['frequency'];
        $rule->maxPerLearner = $r['max_per_learner'] === null ? null : (int)$r['max_per_learner'];
        $rule->cooldownHours = (int)($r['cooldown_hours'] ?? 0);
        $rule->priority = (int)($r['priority'] ?? 0);
        $rule->active = (string)$r['status'] === 'active';
        $rule->timesTriggered = (int)($r['times_triggered'] ?? 0);
        $rule->lastTriggeredAt = $r['last_triggered_at'] === null ? null : substr((string)$r['last_triggered_at'], 0, 19);
        $rule->activeSince = ActivationCutoff::fromStored($r['active_since'] ?? null);
        $rule->conditions = [];
        if (!EventRegistry::isTrigger($rule->event)) {
            $rule->invalid = 'unknown event';
        } elseif (!RuleFrequency::has($rule->frequency)) {
            $rule->invalid = 'unknown frequency';
        } elseif ($rule->xp < 0 || $rule->xp > RewardRequest::MAX_AMOUNT) {
            $rule->invalid = 'invalid XP amount';
        } elseif ($rule->xp === 0 && $rule->badgeId === null) {
            $rule->invalid = 'no reward';
        } else {
            try {
                $rule->conditions = ConditionEvaluator::fromStored($rule->event, json_decode((string)($r['conditions_json'] ?? '[]'), true) ?: []);
            } catch (\InvalidArgumentException $e) {
                $rule->invalid = 'invalid conditions';
            }
        }
        return $rule;
    }
}
