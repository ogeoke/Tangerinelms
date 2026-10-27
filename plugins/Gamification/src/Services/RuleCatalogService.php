<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Catalog\CatalogException;
use Plugin\Gamification\Events\EventRegistry;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\AuditLogRepository;
use Plugin\Gamification\Repositories\BadgeRepository;
use Plugin\Gamification\Repositories\ProcessedEventRepository;
use Plugin\Gamification\Repositories\RuleRepository;
use Plugin\Gamification\Rewards\RewardRequest;
use Plugin\Gamification\Rules\ConditionEvaluator;
use Plugin\Gamification\Rules\Rule;
use Plugin\Gamification\Rules\RuleFrequency;

/**
 * Admin management of the tenant's reward rules. Everything the Rule
 * Builder submits is validated here against EventRegistry (event,
 * condition fields, operators, typed values), RuleFrequency and
 * RewardEngine's limits. Every change is audited.
 *
 * Editing a rule changes only FUTURE evaluations: ledger rows it already
 * wrote are never touched (they keep the rule id and the rule's name at the
 * time in their description). A rule that has rewarded anyone, or that a
 * badge links as its criteria, cannot be deleted - disable it instead - so
 * rule ids in history never dangle.
 */
final class RuleCatalogService
{
    public const NAME_MAX = 120;
    public const DESCRIPTION_MAX = 255;
    public const MAX_PER_LEARNER = 100000;
    public const COOLDOWN_MAX_HOURS = 8760;

    private Db $db;
    private RuleRepository $rules;
    private BadgeRepository $badges;
    private ProcessedEventRepository $receipts;
    private AuditLogRepository $audit;

    public function __construct(Db $db)
    {
        $this->db = $db;
        $this->rules = new RuleRepository($db);
        $this->badges = new BadgeRepository($db);
        $this->receipts = new ProcessedEventRepository($db);
        $this->audit = new AuditLogRepository($db);
    }

    public static function current(): self
    {
        return new self(Db::current());
    }

    /** @return Rule[] */
    public function catalog(): array
    {
        return $this->rules->all();
    }

    public function find(int $id): ?Rule
    {
        return $this->rules->findRule($id);
    }

    /**
     * Validates Rule Builder input:
     *   name, description?, event, conditions (list or JSON list of
     *   {field, operator, value}), rewards (list or JSON list of
     *   {type: xp, amount} and at most one {type: badge, badge: id}),
     *   frequency, max_per_learner?, cooldown_hours?
     *
     * @throws CatalogException 422 with per-field messages
     */
    public function validate(array $in): array
    {
        $errors = [];
        $text = static function ($v): ?string {
            if (!is_string($v) && !is_int($v)) {
                return null;
            }
            $v = trim((string)$v);
            return mb_check_encoding($v, 'UTF-8') ? $v : null;
        };
        $name = $text($in['name'] ?? null);
        if ($name === null || $name === '') {
            $errors['name'] = 'Rule name is required.';
        } elseif (mb_strlen($name) > self::NAME_MAX) {
            $errors['name'] = 'Keep the name to ' . self::NAME_MAX . ' characters or fewer.';
        }
        $description = $text($in['description'] ?? '');
        if ($description === null || mb_strlen($description) > self::DESCRIPTION_MAX) {
            $errors['description'] = 'Keep the description to ' . self::DESCRIPTION_MAX . ' characters or fewer.';
        }
        $event = $text($in['event'] ?? null) ?? '';
        $conditions = [];
        if (!EventRegistry::isTrigger($event)) {
            $errors['event'] = 'Select an event.';
        } else {
            try {
                $conditions = ConditionEvaluator::parse($event, self::list($in['conditions'] ?? []));
            } catch (\InvalidArgumentException $e) {
                $errors['conditions'] = $e->getMessage();
            }
        }

        $xp = null;
        $badgeId = null;
        $rewards = self::list($in['rewards'] ?? []);
        $xpRows = array_values(array_filter($rewards, static fn($r) => is_array($r) && ($r['type'] ?? null) === 'xp'));
        $badgeRows = array_values(array_filter($rewards, static fn($r) => is_array($r) && ($r['type'] ?? null) === 'badge'));
        if (count($xpRows) + count($badgeRows) !== count($rewards)) {
            $errors['rewards'] = 'Rewards can be points or a badge only.';
        } elseif ($rewards === []) {
            $errors['rewards'] = 'Add a reward: points, a badge, or both.';
        } elseif (count($xpRows) > 1) {
            $errors['rewards'] = 'Add one points reward per rule.';
        } elseif (count($badgeRows) > 1) {
            $errors['rewards'] = 'A rule can award at most one badge.';
        } else {
            $xp = 0;
            if ($xpRows) {
                $amount = $xpRows[0]['amount'] ?? null;
                $xp = is_int($amount) ? $amount : (is_string($amount) && preg_match('/^\d{1,7}$/', trim($amount)) ? (int)trim($amount) : null);
                if ($xp === null || $xp < 1 || $xp > RewardRequest::MAX_AMOUNT) {
                    $errors['rewards'] = 'Enter a points amount from 1 to ' . number_format(RewardRequest::MAX_AMOUNT) . '.';
                }
            }
            if ($badgeRows) {
                $raw = $badgeRows[0]['badge'] ?? null;
                $badgeId = is_int($raw) ? $raw : (is_string($raw) && preg_match('/^\d{1,10}$/', $raw) ? (int)$raw : null);
                if ($badgeId === null || $this->badges->find($badgeId) === null) {
                    $errors['rewards'] = 'Select a badge from the list.';
                }
            }
        }

        $frequency = $text($in['frequency'] ?? null) ?? '';
        if (!RuleFrequency::has($frequency)) {
            $errors['frequency'] = 'Select a frequency.';
        } elseif ($event !== '' && EventRegistry::isTrigger($event) && !RuleFrequency::supports($frequency, $event)) {
            $errors['frequency'] = 'This event has no course, so "per course" cannot apply.';
        }
        $max = self::optionalWhole($in['max_per_learner'] ?? null);
        if ($max === false || ($max !== null && ($max < 1 || $max > self::MAX_PER_LEARNER))) {
            $errors['max_per_learner'] = 'Enter a whole number of 1 or more, or leave blank for unlimited.';
        } elseif ($max !== null && !RuleFrequency::allowsMax($frequency)) {
            $max = null; // "once" already allows one reward: the field is disabled in the builder
        }
        $cooldown = self::optionalWhole($in['cooldown_hours'] ?? null);
        if ($cooldown === false || ($cooldown !== null && $cooldown > self::COOLDOWN_MAX_HOURS)) {
            $errors['cooldown_hours'] = 'Enter 0 or a whole number of hours (at most a year).';
        } elseif (!RuleFrequency::allowsCooldown($frequency)) {
            $cooldown = 0; // only repeatable rules use a cooldown
        }
        if ($errors) {
            throw CatalogException::invalid($errors);
        }
        return [
            'name' => $name, 'description' => $description === '' ? null : $description, 'event' => $event, 'conditions' => $conditions,
            'xp' => $xp, 'badge_id' => $badgeId, 'frequency' => $frequency, 'max_per_learner' => $max, 'cooldown_hours' => (int)$cooldown,
            'priority' => 0, 'active' => true,
        ];
    }

    /** New rules are active. @return int the rule id */
    public function create(array $input, int $actorId): int
    {
        $v = $this->validate($input);
        return $this->db->transaction(function () use ($v, $actorId): int {
            $id = $this->rules->insert($v, $actorId);
            $this->audit->record('rule.created', 'rule', (string)$id, $actorId, null, self::auditShape($v));
            return $id;
        });
    }

    /** Future evaluations only; the rule keeps its active / disabled status. */
    public function update(int $id, array $input, int $actorId): void
    {
        $v = $this->validate($input);
        $this->db->transaction(function () use ($id, $v, $actorId): void {
            $before = $this->rules->lock($id) ?? throw CatalogException::notFound('rule');
            $v['active'] = $before->active;
            $v['priority'] = $before->priority;
            $this->rules->update($id, $v, $actorId);
            $this->audit->record('rule.updated', 'rule', (string)$id, $actorId, self::ruleShape($before), self::auditShape($v));
        });
    }

    public function setActive(int $id, bool $active, int $actorId): void
    {
        $this->db->transaction(function () use ($id, $active, $actorId): void {
            $before = $this->rules->lock($id) ?? throw CatalogException::notFound('rule');
            $this->rules->setActive($id, $active, $actorId);
            $this->audit->record($active ? 'rule.enabled' : 'rule.disabled', 'rule', (string)$id, $actorId, ['active' => $before->active], ['active' => $active]);
        });
    }

    /** Deletes a rule that never rewarded anyone and that no badge links. */
    public function delete(int $id, int $actorId): void
    {
        $this->db->transaction(function () use ($id, $actorId): void {
            $rule = $this->rules->lock($id) ?? throw CatalogException::notFound('rule');
            $history = max($this->rules->ledgerReferences($id), $this->receipts->countForRule($id));
            if ($history > 0) {
                throw CatalogException::conflict('"' . $rule->name . '" has already awarded ' . $history . ' reward' . ($history === 1 ? '' : 's') . ', so it can\'t be deleted. Disable it instead - past rewards stay in the ledger.');
            }
            if (($badges = $this->rules->badgeReferences($id)) > 0) {
                throw CatalogException::conflict('"' . $rule->name . '" is linked as the criteria of ' . $badges . ' badge' . ($badges === 1 ? '' : 's') . ', so it can\'t be deleted. Change those badges or disable the rule.');
            }
            $this->rules->delete($id);
            $this->audit->record('rule.deleted', 'rule', (string)$id, $actorId, self::ruleShape($rule), null);
        });
    }

    private static function auditShape(array $v): array
    {
        return ['conditions' => array_map(static fn($c) => $c->toArray(), $v['conditions'])] + $v;
    }

    private static function ruleShape(Rule $r): array
    {
        return ['name' => $r->name, 'event' => $r->event, 'conditions' => array_map(static fn($c) => $c->toArray(), $r->conditions), 'xp' => $r->xp, 'badge_id' => $r->badgeId, 'frequency' => $r->frequency, 'max_per_learner' => $r->maxPerLearner, 'cooldown_hours' => $r->cooldownHours, 'active' => $r->active];
    }

    /** A list from an array or a JSON string (the builder posts JSON). */
    private static function list($value): array
    {
        if (is_string($value)) {
            $value = $value === '' ? [] : json_decode($value, true);
        }
        return is_array($value) && array_is_list($value) ? $value : (is_array($value) && $value === [] ? [] : [null]);
    }

    /** null for blank, false for invalid, else the whole number. @return int|null|false */
    private static function optionalWhole($value)
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }
        if (is_int($value)) {
            return $value >= 0 ? $value : false;
        }
        return is_string($value) && preg_match('/^\d{1,9}$/', trim($value)) ? (int)trim($value) : false;
    }
}
