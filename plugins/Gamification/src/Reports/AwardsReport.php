<?php

namespace Plugin\Gamification\Reports;

use Plugin\Gamification\Infrastructure\SqlValue;

/**
 * Badges & Achievements (M9B1): the HISTORY of badge grants and achievement
 * unlocks of the tenant - one row per grant (a repeatable badge has a row per
 * grant) and per unlock, revoked ones included with Status "Revoked": a
 * revoke ends the holding, it does not erase that the award happened.
 *
 *   Earned      the grant's awarded_at / the unlock's unlocked_at
 *               (LMS-local) - the date range applies to it
 *   XP reward   the XP actually paid for that grant / unlock: the applied
 *               amount of its own ledger entry (ledger_id), not the
 *               definition's current reward; none when nothing was paid
 *   Item        the definition's name (a definition with history cannot be
 *               deleted - FK + catalog services - so it always resolves; a
 *               renamed one shows its current name)
 *
 * Learner names come from core_user (another tenant's or a deleted user
 * reads "Unknown learner", as on the Transactions page).
 */
final class AwardsReport implements ReportProvider
{
    public const CHUNK = 500;

    private ReportCatalog $catalog;
    private ?bool $tenantColumn = null;

    public function __construct(ReportCatalog $catalog)
    {
        $this->catalog = $catalog;
    }

    public function count(array $p): int
    {
        [$sql, $params] = $this->query($p, null);
        return (int)$this->catalog->db()->scalar('SELECT COUNT(*) AS n' . $sql, $params);
    }

    public function page(array $p, int $limit, int $offset): array
    {
        [$sql, $params] = $this->query($p, null);
        return array_map([$this, 'row'], $this->catalog->db()->select('SELECT ' . self::COLUMNS . $sql . ' ORDER BY ' . self::order($p), $params, $limit, $offset));
    }

    public function export(array $p): iterable
    {
        [$sql, $params] = $this->query($p, null);
        $snapshot = new KeySnapshot(['badge', 'achievement']);
        $this->catalog->db()->selectEach('SELECT t.kind AS kind, t.ref AS ref' . $sql . ' ORDER BY ' . self::order($p), $params, static function (array $r) use ($snapshot): void {
            $snapshot->add((int)$r['ref'], (string)$r['kind']);
        });
        for ($offset = 0, $total = $snapshot->size(); $offset < $total; $offset += self::CHUNK) {
            $keys = $snapshot->slice($offset, self::CHUNK);
            [$chunkSql, $chunkParams] = $this->query($p, $keys);
            $rows = [];
            foreach ($this->catalog->db()->select('SELECT ' . self::COLUMNS . $chunkSql, $chunkParams) as $r) {
                $rows[$r['kind'] . ':' . (int)$r['ref']] = $r;
            }
            foreach ($keys as [$kind, $ref]) {
                if (isset($rows[$kind . ':' . $ref])) {
                    yield $this->row($rows[$kind . ':' . $ref]);
                }
            }
        }
    }

    private const COLUMNS = 't.kind AS kind, t.ref AS ref, t.user_id AS user_id, t.item AS item, t.rarity AS rarity, t.xp AS xp, t.earned_at AS earned_at,'
        . ' t.revoked AS revoked, cu.idst AS known, cu.firstname AS firstname, cu.lastname AS lastname';

    /**
     * FROM / WHERE: the grant and unlock branches (only those the type /
     * item filter allows), the learner join, the filters and search.
     * $keys (an export chunk) limits the branches to those rows.
     *
     * @param ?list<array{0: string, 1: int}> $keys
     */
    private function query(array $p, ?array $keys): array
    {
        $f = $p['filters'];
        $range = ReportCatalog::range($p);
        $type = ($f['item_type'] ?? '') === '' ? null : $f['item_type'];
        $item = ($f['item'] ?? '') === '' ? null : explode(':', $f['item'], 2);
        $chunk = ['badge' => [], 'achievement' => []];
        foreach ($keys ?? [] as [$kind, $ref]) {
            $chunk[$kind][] = $ref;
        }
        $learner = ($f['learner'] ?? '') === '' ? null : (int)$f['learner'];
        $params = [];
        $branches = [];
        foreach (['badge', 'achievement'] as $kind) {
            if (($type !== null && $type !== $kind) || ($item !== null && $item[0] !== $kind) || ($keys !== null && $chunk[$kind] === [])) {
                continue;
            }
            $a = $kind === 'badge' ? 'ub' : 'ua';
            $where = ' WHERE {tenant:' . $a . '}' . ($kind === 'achievement' ? ' AND ua.unlocked_at IS NOT NULL' : '')
                . ' AND ' . $a . '.' . ($kind === 'badge' ? 'awarded_at' : 'unlocked_at') . ' >= :' . $a . 'from AND ' . $a . '.' . ($kind === 'badge' ? 'awarded_at' : 'unlocked_at') . ' < :' . $a . 'to';
            $params += [$a . 'from' => SqlValue::dateTime($range->from), $a . 'to' => SqlValue::dateTime($range->to)];
            if ($learner !== null) {
                $where .= ' AND ' . $a . '.user_id = :' . $a . 'user';
                $params[$a . 'user'] = $learner;
            }
            if ($item !== null) {
                $where .= ' AND ' . $a . '.' . ($kind === 'badge' ? 'badge_id' : 'achievement_id') . ' = :' . $a . 'item';
                $params[$a . 'item'] = (int)$item[1];
            }
            if ($keys !== null) {
                $where .= ' AND ' . $a . '.id IN (:' . $a . 'ids)';
                $params[$a . 'ids'] = SqlValue::intList($chunk[$kind]);
            }
            $branches[] = $kind === 'badge'
                ? 'SELECT :kb AS kind, ub.id AS ref, ub.user_id AS user_id, b.name AS item, b.rarity AS rarity, lb.applied_amount AS xp, ub.awarded_at AS earned_at,'
                    . ' CASE WHEN ub.revoked_at IS NULL THEN :no1 ELSE :yes1 END AS revoked FROM {user_badges} ub JOIN {badges} b ON b.id = ub.badge_id AND {tenant:b}'
                    . ' LEFT JOIN {xp_ledger} lb ON lb.id = ub.ledger_id AND {tenant:lb}' . $where
                : 'SELECT :ka AS kind, ua.id AS ref, ua.user_id AS user_id, a.name AS item, NULL AS rarity, la.applied_amount AS xp, ua.unlocked_at AS earned_at,'
                    . ' CASE WHEN ua.revoked_at IS NULL THEN :no2 ELSE :yes2 END AS revoked FROM {user_achievements} ua JOIN {achievements} a ON a.id = ua.achievement_id AND {tenant:a}'
                    . ' LEFT JOIN {xp_ledger} la ON la.id = ua.ledger_id AND {tenant:la}' . $where;
            $params += $kind === 'badge' ? ['kb' => 'badge', 'no1' => 0, 'yes1' => 1] : ['ka' => 'achievement', 'no2' => 0, 'yes2' => 1];
        }
        if ($branches === []) {
            // Nothing can match (e.g. an achievement filter on badges): an empty branch keeps one statement shape.
            $branches[] = 'SELECT :kb AS kind, ub.id AS ref, ub.user_id AS user_id, b.name AS item, b.rarity AS rarity, ub.id AS xp, ub.awarded_at AS earned_at, ub.id AS revoked'
                . ' FROM {user_badges} ub JOIN {badges} b ON b.id = ub.badge_id AND {tenant:b} WHERE {tenant:ub} AND ub.id < 0';
            $params['kb'] = 'badge';
        }
        $sql = ' FROM (' . implode(' UNION ALL ', $branches) . ') t LEFT JOIN {core_user} cu ON cu.idst = t.user_id';
        if ($this->tenantColumn ??= $this->catalog->db()->columnExists('core_user', 'tenant_id')) {
            $sql .= ' AND ' . $this->catalog->db()->scope()->predicate('cu');
        }
        $sql .= ' WHERE t.ref > 0';
        if ($p['q'] !== '') {
            $like = '%' . strtr($p['q'], ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $sql .= ' AND (cu.firstname LIKE :aq1 ESCAPE :ax1 OR cu.lastname LIKE :aq2 ESCAPE :ax2 OR CONCAT(COALESCE(cu.firstname, :asp0), :asp, COALESCE(cu.lastname, :asp1)) LIKE :aq3 ESCAPE :ax3'
                . ' OR t.item LIKE :aq4 ESCAPE :ax4)';
            $params += ['aq1' => $like, 'aq2' => $like, 'aq3' => $like, 'aq4' => $like, 'ax1' => '!', 'ax2' => '!', 'ax3' => '!', 'ax4' => '!', 'asp' => ' ', 'asp0' => '', 'asp1' => ''];
        }
        return [$sql, $params];
    }

    /** ORDER BY of a whitelisted column (blanks last), ties newest first. */
    private static function order(array $p): string
    {
        $dir = $p['dir'] === 'asc' ? 'ASC' : 'DESC';
        $tie = 't.earned_at DESC, t.kind, t.ref DESC';
        switch ($p['sort']) {
            case 'learner':
                return 'cu.firstname ' . $dir . ', cu.lastname ' . $dir . ', ' . $tie;
            case 'item_type':
                return 't.kind ' . $dir . ', ' . $tie;
            case 'item':
                return 't.item ' . $dir . ', ' . $tie;
            case 'rarity':
                return 'CASE WHEN t.rarity IS NULL THEN 1 ELSE 0 END, t.rarity ' . $dir . ', ' . $tie;
            case 'xp':
                return 'CASE WHEN t.xp IS NULL THEN 1 ELSE 0 END, t.xp ' . $dir . ', ' . $tie;
            case 'status':
                return 't.revoked ' . $dir . ', ' . $tie;
        }
        return 't.earned_at ' . $dir . ', t.kind, t.ref ' . $dir;
    }

    private function row(array $r): array
    {
        $known = $r['known'] !== null;
        $name = ReportCatalog::displayName((string)($r['firstname'] ?? ''), (string)($r['lastname'] ?? ''), $known);
        return [
            'learner_id' => $known ? (int)$r['user_id'] : null, 'learner' => $name, 'initials' => ReportCatalog::initials($name),
            'item_type' => $r['kind'] === 'badge' ? 'Badge' : 'Achievement', 'item' => (string)$r['item'],
            'rarity' => $r['rarity'] === null || $r['rarity'] === '' ? null : (string)$r['rarity'],
            'xp' => $r['xp'] === null ? null : (int)$r['xp'], 'earned_at' => substr((string)$r['earned_at'], 0, 19),
            'status' => (int)$r['revoked'] === 1 ? 'Revoked' : 'Earned',
        ];
    }
}
