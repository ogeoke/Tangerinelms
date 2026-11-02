<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;
use Plugin\Gamification\Rules\ActivationCutoff;
use Plugin\Gamification\Rules\Condition;
use Plugin\Gamification\Rules\Rule;

/**
 * The tenant's reward rules (learning_gamification_rules). Every query is
 * tenant-scoped by Db (Cloud: tenant_id = tenant, Enterprise: IS NULL); an
 * id from a request resolves only here, so another tenant's rule reads as
 * "not found". Archived rows (archived_at) are never listed or run.
 */
final class RuleRepository
{
    private const COLUMNS = 'id, name, description, trigger_event, conditions_json, actions_json, frequency, max_per_learner, cooldown_hours, priority, status, times_triggered, last_triggered_at, active_since';

    private Db $db;

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    /** @return Rule[] every rule, newest first */
    public function all(): array
    {
        return array_map([Rule::class, 'fromRow'], $this->db->select('SELECT ' . self::COLUMNS . ' FROM {rules} WHERE {tenant} AND archived_at IS NULL ORDER BY id DESC'));
    }

    public function findRule(int $id): ?Rule
    {
        $row = $this->db->selectOne('SELECT ' . self::COLUMNS . ' FROM {rules} WHERE {tenant} AND archived_at IS NULL AND id = :id', ['id' => $id]);
        return $row === null ? null : Rule::fromRow($row);
    }

    /** Locks one rule row until the transaction ends (serialises its limit checks and edits). */
    public function lock(int $id): ?Rule
    {
        $rows = $this->db->selectForUpdate('SELECT ' . self::COLUMNS . ' FROM {rules} r {lock} WHERE {tenant:r} AND r.archived_at IS NULL AND r.id = :id', ['id' => $id]);
        return isset($rows[0]) ? Rule::fromRow($rows[0]) : null;
    }

    /** @return Rule[] active rules for an event, highest priority first (then oldest first) */
    public function activeForEvent(string $event): array
    {
        return array_map([Rule::class, 'fromRow'], $this->db->select('SELECT ' . self::COLUMNS . ' FROM {rules} WHERE {tenant} AND archived_at IS NULL AND status = :s AND trigger_event = :e ORDER BY priority DESC, id', ['s' => 'active', 'e' => SqlValue::string($event, 64)]));
    }

    /** @return array<int, array{id: int, name: string}> non-archived rules by name (pickers, e.g. badge criteria) */
    public function options(): array
    {
        return array_map(static fn($r) => ['id' => (int)$r['id'], 'name' => (string)$r['name']], $this->db->select('SELECT id, name FROM {rules} WHERE {tenant} AND archived_at IS NULL ORDER BY name, id'));
    }

    /** Minimal lookup for pickers: ['id', 'name'] or null. */
    public function find(int $id): ?array
    {
        $row = $this->db->selectOne('SELECT id, name FROM {rules} WHERE {tenant} AND archived_at IS NULL AND id = :id', ['id' => $id]);
        return $row === null ? null : ['id' => (int)$row['id'], 'name' => (string)$row['name']];
    }

    /** A rule created active becomes active now (historical completion protection); a disabled one when enabled. */
    public function insert(array $v, ?int $actorId): int
    {
        return $this->db->insert('rules', $this->columns($v) + ['created_by' => SqlValue::nullableInt($actorId),
            'active_since' => SqlValue::nullableDateTime($v['active'] ? ActivationCutoff::now() : null)]);
    }

    public function update(int $id, array $v, ?int $actorId): void
    {
        $this->db->update('rules', $this->columns($v) + ['updated_at' => SqlValue::dateTime(new \DateTimeImmutable('now')), 'updated_by' => SqlValue::nullableInt($actorId)], 'id = :id', ['id' => $id]);
    }

    /**
     * Enabling a rule that is not active makes it active NOW (active_since
     * resets: completions made while it was off are never rewarded later);
     * enabling an active one, or disabling, keeps active_since.
     */
    public function setActive(int $id, bool $active, ?int $actorId): void
    {
        $params = ['status' => SqlValue::string($active ? 'active' : 'disabled', 16), 'at' => SqlValue::dateTime(new \DateTimeImmutable('now')), 'by' => SqlValue::nullableInt($actorId), 'id' => $id];
        if (!$active) {
            // Disabling keeps the last activation; it is ignored while the rule is off.
            $this->db->execute('UPDATE {rules} SET status = :status, updated_at = :at, updated_by = :by WHERE {tenant} AND id = :id', $params);
            return;
        }
        $this->db->execute(
            'UPDATE {rules} SET active_since = CASE WHEN status = :was THEN active_since ELSE :since END, status = :status, updated_at = :at, updated_by = :by WHERE {tenant} AND id = :id',
            $params + ['was' => 'active', 'since' => SqlValue::dateTime(ActivationCutoff::now())]
        );
    }

    public function delete(int $id): void
    {
        $this->db->execute('DELETE FROM {rules} WHERE {tenant} AND id = :id', ['id' => $id]);
    }

    /**
     * Rules by successful executions (times_triggered), most first - the
     * Overview "Most triggered rules". Rules never triggered are left out.
     *
     * @return list<array{id: int, name: string, count: int}>
     */
    public function mostTriggered(int $limit): array
    {
        return array_map(
            static fn($r) => ['id' => (int)$r['id'], 'name' => (string)$r['name'], 'count' => (int)$r['times_triggered']],
            $this->db->select('SELECT id, name, times_triggered FROM {rules} WHERE {tenant} AND archived_at IS NULL AND times_triggered > 0 ORDER BY times_triggered DESC, name, id', [], max(1, $limit))
        );
    }

    /** Counts a paid reward (Times Triggered / Last Triggered on the Rules page). */
    public function recordTriggered(int $id, \DateTimeImmutable $at): void
    {
        $this->db->execute('UPDATE {rules} SET times_triggered = times_triggered + 1, last_triggered_at = :at WHERE {tenant} AND id = :id', ['at' => SqlValue::dateTime($at), 'id' => $id]);
    }

    /** Badges whose criteria link this rule. */
    public function badgeReferences(int $id): int
    {
        return (int)$this->db->scalar('SELECT COUNT(*) AS n FROM {badges} WHERE {tenant} AND archived_at IS NULL AND criteria_rule_id = :id', ['id' => $id]);
    }

    /** Ledger rows written by this rule (history: the rule id must keep resolving). */
    public function ledgerReferences(int $id): int
    {
        return (int)$this->db->scalar('SELECT COUNT(*) AS n FROM {xp_ledger} WHERE {tenant} AND rule_id = :id', ['id' => $id]);
    }

    private function columns(array $v): array
    {
        return [
            'name' => SqlValue::string($v['name'], 150),
            'description' => SqlValue::nullableString($v['description'], 255),
            'trigger_event' => SqlValue::string($v['event'], 64),
            'conditions_json' => SqlValue::string(json_encode(array_map(static fn(Condition $c) => $c->toArray(), $v['conditions']), JSON_PRESERVE_ZERO_FRACTION)),
            'actions_json' => SqlValue::string(json_encode(['xp' => $v['xp'], 'badge_id' => $v['badge_id']])),
            'frequency' => SqlValue::string($v['frequency'], 32),
            'max_per_learner' => SqlValue::nullableInt($v['max_per_learner']),
            'cooldown_hours' => SqlValue::nullableInt($v['cooldown_hours']),
            'priority' => SqlValue::int($v['priority']),
            'status' => SqlValue::string($v['active'] ? 'active' : 'disabled', 16),
        ];
    }
}
