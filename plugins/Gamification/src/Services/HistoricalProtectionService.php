<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;
use Plugin\Gamification\Repositories\AuditLogRepository;
use Plugin\Gamification\Rules\ActivationCutoff;

/**
 * Historical completion protection for rules and achievements that existed
 * before it (active_since NULL - "legacy"): they keep their earlier
 * behaviour (every completion is eligible) until an administrator opts
 * them in. Opting in sets active_since to NOW for every ACTIVE legacy item
 * of the Db's scope (Enterprise or one Cloud tenant): from then on, only
 * activity completed afterwards earns or counts. Nothing is inferred from
 * created_at or the audit log, nothing already earned is changed or
 * revoked, and disabled legacy items need no opt-in - enabling them
 * activates them (and sets active_since) anyway.
 *
 * Each item is set by compare-and-set (only while still NULL) and audited
 * one by one, in one transaction; a concurrent opt-in changes nothing twice.
 * Used by the Settings page (HistoricalProtectionHandler) and the CLI
 * (tools/historical-protection.php).
 */
final class HistoricalProtectionService
{
    public const KINDS = ['all', 'rules', 'achievements'];

    private Db $db;
    private AuditLogRepository $audit;
    /** @var callable|null test hook: called after the legacy items were read, before any is changed */
    private $afterRead;

    /** $afterRead: tests only - lets a concurrent opt-in complete between the read and the changes. */
    public function __construct(Db $db, ?callable $afterRead = null)
    {
        $this->db = $db;
        $this->audit = new AuditLogRepository($db);
        $this->afterRead = $afterRead;
    }

    /**
     * The scope's active legacy items, by id.
     *
     * @return array{rules: list<array{id: int, name: string}>, achievements: list<array{id: int, name: string}>}
     */
    public function legacy(): array
    {
        $rows = static fn(array $r): array => ['id' => (int)$r['id'], 'name' => (string)$r['name']];
        return [
            'rules' => array_map($rows, $this->db->select('SELECT id, name FROM {rules} WHERE {tenant} AND archived_at IS NULL AND status = :s AND active_since IS NULL ORDER BY id', ['s' => 'active'])),
            'achievements' => array_map($rows, $this->db->select('SELECT id, name FROM {achievements} WHERE {tenant} AND archived_at IS NULL AND is_active = 1 AND active_since IS NULL ORDER BY id')),
        ];
    }

    /**
     * Opts the scope's active legacy items of $kind in, now.
     *
     * @return array{rules: int, achievements: int, active_since: string} items changed and the activation (UTC)
     */
    public function optIn(?int $actorId, string $kind = 'all', ?string $reason = null): array
    {
        if (!in_array($kind, self::KINDS, true)) {
            throw new \InvalidArgumentException('Choose rules, achievements or all.');
        }
        $since = ActivationCutoff::now();
        return $this->db->transaction(function () use ($actorId, $kind, $reason, $since): array {
            $legacy = $this->legacy();
            if ($this->afterRead !== null) {
                ($this->afterRead)();
            }
            $done = ['rules' => 0, 'achievements' => 0, 'active_since' => $since->format('Y-m-d H:i:s')];
            foreach (['rules' => 'rule', 'achievements' => 'achievement'] as $table => $type) {
                if ($kind !== 'all' && $kind !== $table) {
                    continue;
                }
                foreach ($legacy[$table] as $item) {
                    $changed = $this->db->execute('UPDATE {' . $table . '} SET active_since = :since WHERE {tenant} AND id = :id AND active_since IS NULL',
                        ['since' => SqlValue::dateTime($since), 'id' => $item['id']]);
                    if ($changed !== 1) {
                        continue; // opted in concurrently
                    }
                    $this->audit->record($type . '.historical_protection', $type, (string)$item['id'], $actorId,
                        ['active_since' => null], ['active_since' => $done['active_since'] . ' UTC', 'name' => $item['name']], $reason ?? 'Historical completion protection enabled');
                    $done[$table]++;
                }
            }
            return $done;
        });
    }
}
