<?php

namespace Plugin\Gamification\Admin;

use Plugin\Gamification\Catalog\BadgeOptions;
use Plugin\Gamification\Events\EventRegistry;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\ProcessedEventRepository;
use Plugin\Gamification\Repositories\RuleRepository;
use Plugin\Gamification\Rules\Rule;
use Plugin\Gamification\Rules\RuleFrequency;
use Plugin\Gamification\Services\BadgeCatalogService;
use Plugin\Gamification\Services\RuleCatalogService;
use Plugin\Gamification\Services\TerminologyService;

/**
 * What the Rules page renders, from real rules and the event registry: the
 * table rows, the Rule Builder's definition (events with their own
 * condition fields and operators, frequencies, the tenant's badges) and the
 * frequency policy cards.
 */
final class RulePresenter
{
    private RuleCatalogService $rules;
    private BadgeCatalogService $badges;
    private Db $db;
    private TerminologyService $terms;

    public function __construct(RuleCatalogService $rules, BadgeCatalogService $badges, Db $db, TerminologyService $terms)
    {
        $this->rules = $rules;
        $this->badges = $badges;
        $this->db = $db;
        $this->terms = $terms;
    }

    public function rows(): array
    {
        $badges = [];
        foreach ($this->badges->catalog() as $b) {
            $badges[$b['id']] = $b;
        }
        $repo = new RuleRepository($this->db);
        $receipts = new ProcessedEventRepository($this->db);
        $out = [];
        foreach ($this->rules->catalog() as $rule) {
            $badge = $rule->badgeId !== null ? ($badges[$rule->badgeId] ?? null) : null;
            $history = max($repo->ledgerReferences($rule->id), $receipts->countForRule($rule->id));
            $linked = $repo->badgeReferences($rule->id);
            $event = EventRegistry::has($rule->event) ? EventRegistry::definition($rule->event) : null;
            $out[] = [
                'id' => $rule->id, 'name' => $rule->name, 'description' => $rule->description ?? '',
                'event' => $rule->event, 'event_label' => $event['label'] ?? $rule->event,
                'conditions' => self::conditionsText($rule),
                'xp_label' => $rule->xp > 0 ? '+' . $this->terms->formatXp($rule->xp) : '',
                'badge' => $badge ? ['name' => $badge['name'], 'tone' => BadgeOptions::tone($badge['rarity'])] : null,
                'frequency' => self::frequencyText($rule),
                'times_triggered' => $rule->timesTriggered, 'last_triggered' => $rule->lastTriggeredAt,
                'status' => $rule->active ? 'Active' : 'Disabled',
                'deletable' => $history === 0 && $linked === 0,
                'delete_hint' => $history > 0 ? 'This rule has awarded rewards, so it can\'t be deleted. Disable it instead.' : ($linked > 0 ? 'A badge links this rule as its criteria.' : ''),
                'config' => $this->config($rule),
            ];
        }
        return $out;
    }

    /** The builder's shape of a stored rule (values as the form shows them). */
    public function config(Rule $rule): array
    {
        $rewards = $rule->xp > 0 ? [['type' => 'xp', 'amount' => $rule->xp]] : [];
        if ($rule->badgeId !== null) {
            $rewards[] = ['type' => 'badge', 'badge' => (string)$rule->badgeId];
        }
        return [
            'id' => $rule->id, 'name' => $rule->name, 'event' => $rule->event, 'active' => $rule->active,
            'conditions' => array_map(static fn($c) => ['field' => $c->field, 'operator' => $c->operator, 'value' => is_bool($c->value) ? ($c->value ? 'true' : 'false') : (string)$c->value], $rule->conditions),
            'rewards' => $rewards, 'frequency' => $rule->frequency,
            'max_per_learner' => $rule->maxPerLearner, 'cooldown_hours' => $rule->cooldownHours,
        ];
    }

    /** The Rule Builder's data-definition. */
    public function builder(): array
    {
        $frequencies = [];
        foreach (RuleFrequency::DEFINITIONS as $code => $f) {
            $frequencies[] = ['code' => $code, 'label' => $f['label'], 'limits' => ['max' => $f['max'], 'cooldown' => $f['cooldown']]];
        }
        return [
            'point_label' => $this->terms->xpPlural(),
            'events' => EventRegistry::builderEvents(),
            'operators' => EventRegistry::OPERATOR_LABELS,
            'reward_types' => [
                ['code' => 'xp', 'label' => $this->terms->xpPlural() . ' amount', 'icon' => 'star'],
                ['code' => 'badge', 'label' => 'Badge', 'icon' => 'trophy'],
            ],
            'frequencies' => $frequencies,
            'badges' => array_map(static fn($b) => ['value' => (string)$b['id'], 'label' => $b['name'] . ($b['active'] ? '' : ' (disabled)')], $this->badges->catalog()),
            'defaults' => [
                'name' => '', 'event' => EventRegistry::DEFAULT_RULE_EVENT, 'conditions' => [],
                'rewards' => [['type' => 'xp', 'amount' => 50]], 'frequency' => 'once_per_course', 'max_per_learner' => null, 'cooldown_hours' => 0,
            ],
        ];
    }

    /** "Abuse protection" cards: one per frequency plus the limits. */
    public static function policies(): array
    {
        $out = [];
        foreach (RuleFrequency::DEFINITIONS as $code => $f) {
            $out[] = ['code' => $code, 'description' => $f['label'], 'icon' => $f['icon'], 'color' => $f['color']];
        }
        $out[] = ['code' => 'max_per_learner / cooldown', 'description' => 'Optional lifetime cap per learner, and a cooldown (hours) for repeatable rules', 'icon' => 'clock', 'color' => 'pink'];
        return $out;
    }

    private static function conditionsText(Rule $rule): string
    {
        if ($rule->conditions === [] || !EventRegistry::has($rule->event)) {
            return '';
        }
        $fields = EventRegistry::fields($rule->event);
        $symbols = ['equals' => '=', 'not_equals' => '≠', 'gt' => '>', 'gte' => '≥', 'lt' => '<', 'lte' => '≤'];
        return implode(' and ', array_map(static function ($c) use ($fields, $symbols) {
            $f = $fields[$c->field] ?? ['label' => $c->field];
            $value = is_bool($c->value) ? ($c->value ? 'yes' : 'no') : (isset($f['options'][$c->value]) ? $f['options'][$c->value] : (string)$c->value);
            return $f['label'] . ' ' . ($symbols[$c->operator] ?? $c->operator) . ' ' . $value;
        }, $rule->conditions));
    }

    private static function frequencyText(Rule $rule): string
    {
        $text = RuleFrequency::DEFINITIONS[$rule->frequency]['label'] ?? $rule->frequency;
        if ($rule->maxPerLearner !== null) {
            $text .= ' · max ' . $rule->maxPerLearner;
        }
        if ($rule->cooldownHours > 0) {
            $text .= ' · ' . $rule->cooldownHours . ' h cooldown';
        }
        return $text;
    }
}
