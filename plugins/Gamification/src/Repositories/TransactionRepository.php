<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;

/**
 * The admin Transactions stream (M8a): PERSISTED reward records of the Db's
 * tenant only - nothing is synthesised:
 *
 *   xp           every xp_ledger row (awards, deductions, manual adjustments,
 *                reversals) - created_at is the database clock
 *   badge        every user_badges grant - awarded_at (LMS-local)
 *   achievement  every user_achievements unlock - unlocked_at (LMS-local)
 *
 * Status (persisted state only): granted; reversed (a ledger row another
 * row reverses - unique reversal_of_id); revoked (a badge grant or an
 * unlock with revoked_at). Skipped rule outcomes are not transactions:
 * they are the Event Log's.
 *
 * Search (learner name, reward / source text, rule name, event), filters
 * (type, status, LMS-local date range - converted per clock), the
 * whitelisted sorts and paging all run in the database. The tenant is the
 * Db scope's; nothing from the request selects it.
 *
 * Two steps, so the database never sorts wide rows: keys() filters, sorts
 * and pages a narrow stream (kind, id, time, amount, status - plus the
 * searched texts only while searching); details() then reads the full
 * records of just those keys.
 */
final class TransactionRepository
{
    public const TYPES = ['xp', 'badge', 'achievement'];
    public const STATUSES = ['granted', 'reversed', 'revoked'];
    /**
     * Source filter codes (Reports, M9): each selects exactly the rows
     * TransactionService::source() labels the same way - "event" (with
     * $f['event'], a rule reward for that event), rule, manual_adjustment,
     * deduction, reversal, badge_reward, achievement_reward, challenge,
     * quiz, poll, manual_award (manual badge grants / unlocks), progress
     * (automatic unlocks). An unknown code matches nothing.
     */
    public const SOURCES = ['event', 'rule', 'manual_adjustment', 'deduction', 'reversal', 'badge_reward', 'achievement_reward', 'challenge', 'quiz', 'poll', 'manual_award', 'progress'];
    /** sort key => ORDER BY (whitelist; nothing from the request reaches SQL). */
    public const SORTS = [
        'newest' => 't.sort_at DESC, t.kind, t.ref DESC',
        'oldest' => 't.sort_at, t.kind, t.ref',
        'highest' => 't.reward_sort DESC, t.sort_at DESC, t.kind, t.ref DESC',
        'lowest' => 't.reward_sort, t.sort_at DESC, t.kind, t.ref DESC',
    ];

    private Db $db;
    private DatabaseClock $clock;
    private ?bool $tenantColumn = null;

    public function __construct(Db $db, ?DatabaseClock $clock = null)
    {
        $this->db = $db;
        $this->clock = $clock ?? new DatabaseClock($db);
    }

    public function clock(): DatabaseClock
    {
        return $this->clock;
    }

    /**
     * @param array{user?: ?int, type?: ?string, status?: ?string, from?: ?\DateTimeImmutable, to?: ?\DateTimeImmutable, q?: string, events?: list<string>, kind?: string, ref?: int} $f
     *        from / to: LMS-local instants, [from, to); events: event names whose
     *        label matches q (the Source column shows labels)
     */
    public function page(array $f, string $sort, int $limit, int $offset): array
    {
        return $this->details($this->keys($f, $sort, $limit, $offset));
    }

    public function count(array $f): int
    {
        [$sql, $params] = $this->query($f);
        return (int)$this->db->scalar('SELECT COUNT(*) AS n' . $sql, $params);
    }

    /**
     * The ordered keys of the filtered stream (one page).
     *
     * @return list<array{0: string, 1: int}> [kind, id]
     */
    public function keys(array $f, string $sort, int $limit, int $offset = 0): array
    {
        [$sql, $params] = $this->query($f);
        $order = self::SORTS[$sort] ?? self::SORTS['newest'];
        return array_map(static fn(array $r): array => [(string)$r['kind'], (int)$r['ref']], $this->db->select('SELECT t.kind AS kind, t.ref AS ref' . $sql . ' ORDER BY ' . $order, $params, $limit, $offset));
    }

    /** Kind / status codes of a membership snapshot (one byte each). */
    private const KIND_CODE = ['xp' => 1, 'badge' => 2, 'achievement' => 3];
    private const STATUS_CODE = ['granted' => 1, 'reversed' => 2, 'revoked' => 3];
    private const ENTRY = 10; // bytes per snapshot entry: kind, status, 64-bit id

    /**
     * The export's membership, decided once: ONE statement reads the keys of
     * every transaction matching the filters - with the status each had at
     * that moment - in the chosen order, streamed (Db::selectEach) into a
     * packed string of 10 bytes per transaction (about 1 MB for 100,000).
     * The export then reads details from it in chunks, so a transaction
     * created, reversed or revoked while the file streams can neither enter,
     * leave, repeat nor move inside it. Nothing is locked or written.
     */
    public function snapshot(array $f, string $sort): string
    {
        [$sql, $params] = $this->query($f);
        $order = self::SORTS[$sort] ?? self::SORTS['newest'];
        $packed = '';
        $this->db->selectEach('SELECT t.kind AS kind, t.ref AS ref, t.status AS status' . $sql . ' ORDER BY ' . $order, $params, static function (array $r) use (&$packed): void {
            $packed .= pack('CCJ', self::KIND_CODE[(string)$r['kind']], self::STATUS_CODE[(string)$r['status']], (int)$r['ref']);
        });
        return $packed;
    }

    public static function snapshotSize(string $snapshot): int
    {
        return intdiv(strlen($snapshot), self::ENTRY);
    }

    /**
     * Entries [$offset, $offset + $count) of a snapshot.
     *
     * @return list<array{0: string, 1: int, 2: string}> [kind, id, status at snapshot time]
     */
    public static function snapshotSlice(string $snapshot, int $offset, int $count): array
    {
        $kinds = array_flip(self::KIND_CODE);
        $statuses = array_flip(self::STATUS_CODE);
        $out = [];
        foreach (str_split(substr($snapshot, $offset * self::ENTRY, $count * self::ENTRY), self::ENTRY) ?: [] as $entry) {
            if (strlen($entry) === self::ENTRY) {
                $e = unpack('Ck/Cs/Jr', $entry);
                $out[] = [$kinds[$e['k']], $e['r'], $statuses[$e['s']]];
            }
        }
        return $out;
    }

    /** One transaction of this tenant by kind and id, or null. */
    public function find(string $kind, int $ref): ?array
    {
        if (!in_array($kind, self::TYPES, true) || $ref <= 0) {
            return null;
        }
        return $this->details([[$kind, $ref]])[0] ?? null;
    }

    /** The reversal row of a ledger entry (this tenant), or null. */
    public function reversalOf(int $ledgerId): ?array
    {
        return $this->db->selectOne('SELECT id, created_at, reason, created_by FROM {xp_ledger} WHERE {tenant} AND reversal_of_id = :id', ['id' => $ledgerId]);
    }

    /** A ledger row of this tenant (for "reversal of"), or null. */
    public function ledgerEntry(int $ledgerId): ?array
    {
        return $this->db->selectOne('SELECT id, created_at, description, entry_type, applied_amount FROM {xp_ledger} WHERE {tenant} AND id = :id', ['id' => $ledgerId]);
    }

    /**
     * The full records of these keys - this tenant's only (a key of another
     * tenant is simply absent) - in the keys' order.
     *
     * @param list<array{0: string, 1: int}> $keys
     */
    public function details(array $keys): array
    {
        $ids = [];
        foreach ($keys as [$kind, $ref]) {
            $ids[$kind][] = $ref;
        }
        $rows = [];
        if (!empty($ids['xp'])) {
            foreach ($this->db->select(
                'SELECT l.id AS ref, l.user_id AS user_id, l.created_at AS at_raw, l.applied_amount AS amount, l.amount AS requested, l.balance_after AS balance_after,'
                . ' l.description AS subject, l.entry_type AS entry_type, l.source_type AS source_type, l.event_name AS event_name, l.rule_id AS rule_id,'
                . ' r.id AS reversed_by, l.reversal_of_id AS reversal_of_id, l.created_by AS created_by, l.reason AS reason, ru.name AS rule_name'
                . ' FROM {xp_ledger} l LEFT JOIN {xp_ledger} r ON r.reversal_of_id = l.id AND {tenant:r} LEFT JOIN {rules} ru ON ru.id = l.rule_id AND {tenant:ru}'
                . ' WHERE {tenant:l} AND l.id IN (:ids)', ['ids' => SqlValue::intList($ids['xp'])]
            ) as $r) {
                $rows['xp:' . (int)$r['ref']] = ['kind' => 'xp', 'clock' => 'db', 'status' => $r['reversed_by'] === null ? 'granted' : 'reversed'] + $r;
            }
        }
        if (!empty($ids['badge'])) {
            foreach ($this->db->select(
                'SELECT ub.id AS ref, ub.user_id AS user_id, ub.awarded_at AS at_raw, b.name AS subject, ub.source_type AS source_type, ub.revoked_at AS revoked_at,'
                . ' ub.revoked_by AS revoked_by, ub.awarded_by AS created_by, ub.revoke_reason AS reason FROM {user_badges} ub JOIN {badges} b ON b.id = ub.badge_id AND {tenant:b}'
                . ' WHERE {tenant:ub} AND ub.id IN (:ids)', ['ids' => SqlValue::intList($ids['badge'])]
            ) as $r) {
                $rows['badge:' . (int)$r['ref']] = ['kind' => 'badge', 'clock' => 'local', 'status' => $r['revoked_at'] === null ? 'granted' : 'revoked', 'source_type' => $r['source_type'] ?? 'manual'] + $r;
            }
        }
        if (!empty($ids['achievement'])) {
            foreach ($this->db->select(
                'SELECT ua.id AS ref, ua.user_id AS user_id, ua.unlocked_at AS at_raw, a.name AS subject, ua.unlocked_by AS created_by, ua.revoked_at AS revoked_at, ua.revoked_by AS revoked_by, ua.revoke_reason AS reason'
                . ' FROM {user_achievements} ua JOIN {achievements} a ON a.id = ua.achievement_id AND {tenant:a}'
                . ' WHERE {tenant:ua} AND ua.unlocked_at IS NOT NULL AND ua.id IN (:ids)', ['ids' => SqlValue::intList($ids['achievement'])]
            ) as $r) {
                $rows['achievement:' . (int)$r['ref']] = ['kind' => 'achievement', 'clock' => 'local', 'status' => $r['revoked_at'] === null ? 'granted' : 'revoked', 'source_type' => $r['created_by'] === null ? 'progress' : 'manual'] + $r;
            }
        }
        $names = $this->names(array_column($rows, 'user_id'));
        $out = [];
        foreach ($keys as [$kind, $ref]) {
            if (isset($rows[$kind . ':' . $ref])) {
                $out[] = self::row($rows[$kind . ':' . $ref], $names);
            }
        }
        return $out;
    }

    /** First / last names of this tenant's learners among $userIds (another tenant's user is absent). */
    private function names(array $userIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn($id) => $id > 0)));
        if ($ids === []) {
            return [];
        }
        $sql = 'SELECT cu.idst AS id, cu.firstname AS firstname, cu.lastname AS lastname FROM {core_user} cu WHERE cu.idst IN (:ids)';
        if ($this->tenantColumn ??= $this->db->columnExists('core_user', 'tenant_id')) {
            $rows = $this->db->select($sql . ' AND {tenant:cu}', ['ids' => SqlValue::intList($ids)]);
        } elseif ($this->db->scope()->isEnterprise()) {
            $rows = $this->db->selectAcrossTenants($sql, ['ids' => SqlValue::intList($ids)]);
        } else {
            return [];
        }
        return array_column($rows, null, 'id');
    }

    /**
     * FROM / WHERE of the narrow stream: kind, ref, user_id, sort_at,
     * at_raw, clock, reward_sort, status (+ the searched texts while
     * searching).
     *
     * @return array{0: string, 1: array}
     */
    private function query(array $f): array
    {
        $q = trim((string)($f['q'] ?? ''));
        $searching = $q !== '';
        $userOnly = static fn(string $alias, string $p): string => isset($f['user']) ? ' AND ' . $alias . '.user_id = :' . $p : '';
        $user = static fn(string $p): array => isset($f['user']) ? [$p => (int)$f['user']] : [];
        // The type filter picks the branches (an unknown type matches nothing).
        $types = ($f['type'] ?? null) !== null ? array_intersect([(string)$f['type']], self::TYPES) : self::TYPES;
        $none = $types === [] ? ' AND l.id < 0' : '';
        $types = $types === [] ? ['xp'] : $types;
        // The searched texts (subject, event, rule) are selected only while searching.
        $text = static fn(string $subject, string $event, string $rule): string => $searching ? ', ' . $subject . ' AS subject, ' . $event . ' AS event_name, ' . $rule . ' AS rule_id' : '';
        $branches = [];
        $params = [];
        $source = $this->sourceConditions($f);
        if (in_array('xp', $types, true)) {
            $branches[] = 'SELECT :kx AS kind, l.id AS ref, l.user_id AS user_id, ' . $this->clock->localSortExpression('l.created_at') . ' AS sort_at, l.created_at AS at_raw, :cdb AS clock,'
                . ' l.applied_amount AS reward_sort, CASE WHEN r.id IS NULL THEN :sg1 ELSE :sr1 END AS status' . $text('l.description', 'l.event_name', 'l.rule_id')
                . ' FROM {xp_ledger} l LEFT JOIN {xp_ledger} r ON r.reversal_of_id = l.id AND {tenant:r} WHERE {tenant:l}' . $none . $userOnly('l', 'ul') . $source['xp'][0];
            $params += ['kx' => 'xp', 'cdb' => 'db', 'sg1' => 'granted', 'sr1' => 'reversed'] + $user('ul') + $source['xp'][1];
        }
        if (in_array('badge', $types, true)) {
            $branches[] = 'SELECT :kb AS kind, ub.id AS ref, ub.user_id AS user_id, ub.awarded_at AS sort_at, ub.awarded_at AS at_raw, :cl1 AS clock, 0 AS reward_sort,'
                . ' CASE WHEN ub.revoked_at IS NULL THEN :sg2 ELSE :sv2 END AS status' . $text('b.name', ':e2', 'NULL')
                . ' FROM {user_badges} ub' . ($searching ? ' JOIN {badges} b ON b.id = ub.badge_id AND {tenant:b}' : '') . ' WHERE {tenant:ub}' . $userOnly('ub', 'ub') . $source['badge'][0];
            $params += ['kb' => 'badge', 'cl1' => 'local', 'sg2' => 'granted', 'sv2' => 'revoked'] + ($searching ? ['e2' => ''] : []) + $user('ub') + $source['badge'][1];
        }
        if (in_array('achievement', $types, true)) {
            $branches[] = 'SELECT :ka AS kind, ua.id AS ref, ua.user_id AS user_id, ua.unlocked_at AS sort_at, ua.unlocked_at AS at_raw, :cl2 AS clock, 0 AS reward_sort,'
                . ' CASE WHEN ua.revoked_at IS NULL THEN :sg3 ELSE :sv3 END AS status' . $text('a.name', ':e3', 'NULL')
                . ' FROM {user_achievements} ua' . ($searching ? ' JOIN {achievements} a ON a.id = ua.achievement_id AND {tenant:a}' : '') . ' WHERE {tenant:ua} AND ua.unlocked_at IS NOT NULL' . $userOnly('ua', 'ua') . $source['achievement'][0];
            $params += ['ka' => 'achievement', 'cl2' => 'local', 'sg3' => 'granted', 'sv3' => 'revoked'] + ($searching ? ['e3' => ''] : []) + $user('ua') + $source['achievement'][1];
        }
        $sql = ' FROM (' . implode(' UNION ALL ', $branches) . ') t';
        if ($searching) {
            $sql .= ' LEFT JOIN {core_user} cu ON cu.idst = t.user_id LEFT JOIN {rules} ru ON ru.id = t.rule_id AND {tenant:ru}';
            if ($this->tenantColumn ??= $this->db->columnExists('core_user', 'tenant_id')) {
                $sql = str_replace('ON cu.idst = t.user_id', 'ON cu.idst = t.user_id AND ' . $this->db->scope()->predicate('cu'), $sql);
            }
        }
        $where = ' WHERE t.ref > 0';
        if (isset($f['kind'])) {
            $where .= ' AND t.kind = :fkind AND t.ref = :fref';
            $params += ['fkind' => (string)$f['kind'], 'fref' => (int)$f['ref']];
        }
        if (($f['status'] ?? null) !== null) {
            $where .= ' AND t.status = :fstatus';
            $params['fstatus'] = (string)$f['status'];
        }
        // Date range in LMS-local time: database-clock rows compare with the converted bounds, LMS-local rows with the bounds as they are.
        foreach (['from' => '>=', 'to' => '<'] as $key => $op) {
            if (($f[$key] ?? null) instanceof \DateTimeImmutable) {
                $where .= ' AND ((t.clock = :' . $key . 'cd AND t.at_raw ' . $op . ' :' . $key . 'd) OR (t.clock = :' . $key . 'cl AND t.at_raw ' . $op . ' :' . $key . 'l))';
                $params += [$key . 'cd' => 'db', $key . 'd' => SqlValue::dateTime($this->clock->toDatabase($f[$key])), $key . 'cl' => 'local',
                    $key . 'l' => SqlValue::dateTime($f[$key]->setTimezone(new \DateTimeZone(date_default_timezone_get())))];
            }
        }
        if ($searching) {
            $like = '%' . strtr($q, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $where .= ' AND (cu.firstname LIKE :q1 ESCAPE :x1 OR cu.lastname LIKE :q2 ESCAPE :x2 OR CONCAT(COALESCE(cu.firstname, :sp0), :sp, COALESCE(cu.lastname, :sp1)) LIKE :q3 ESCAPE :x3'
                . ' OR t.subject LIKE :q4 ESCAPE :x4 OR ru.name LIKE :q5 ESCAPE :x5 OR t.event_name LIKE :q6 ESCAPE :x6'
                . (!empty($f['events']) ? ' OR t.event_name IN (:qevents)' : '') . ')';
            if (!empty($f['events'])) {
                $params['qevents'] = SqlValue::stringList(array_values($f['events']));
            }
            foreach (range(1, 6) as $i) {
                $params['q' . $i] = $like;
                $params['x' . $i] = '!';
            }
            $params += ['sp' => ' ', 'sp0' => '', 'sp1' => ''];
        }
        return [$sql . $where, $params];
    }

    /**
     * Per-branch conditions of the source filter ($f['source'], SOURCES):
     * the same classification TransactionService::source() applies to a
     * row, so the filter keeps exactly the rows showing that label. A kind
     * the source cannot produce gets a condition no row meets. Each branch
     * carries its own parameters (added only with that branch).
     *
     * @return array{xp: array{0: string, 1: array}, badge: array{0: string, 1: array}, achievement: array{0: string, 1: array}}
     */
    private function sourceConditions(array $f): array
    {
        $code = $f['source'] ?? null;
        if ($code === null) {
            return ['xp' => ['', []], 'badge' => ['', []], 'achievement' => ['', []]];
        }
        $none = ['xp' => [' AND l.id < 0', []], 'badge' => [' AND ub.id < 0', []], 'achievement' => [' AND ua.id < 0', []]];
        $award = static fn(string $type, string $extra = '', array $p = []): array => [' AND l.entry_type = :srcaw AND l.source_type = :srcst' . $extra, ['srcaw' => 'award', 'srcst' => $type] + $p];
        $granted = static fn(string $type): array => [' AND ub.source_type = :srcbt', ['srcbt' => $type]];
        switch (in_array($code, self::SOURCES, true) ? $code : '') {
            case 'event':
                return ['xp' => $award('rule', ' AND l.event_name = :srcev', ['srcev' => (string)($f['event'] ?? '')])] + $none;
            case 'rule':
                return ['xp' => $award('rule', ' AND (l.event_name IS NULL OR l.event_name = :srcempty)', ['srcempty' => '']), 'badge' => $granted('rule')] + $none;
            case 'manual_adjustment':
                return ['xp' => [' AND l.entry_type IN (:srcmanual)', ['srcmanual' => SqlValue::stringList(['manual_award', 'manual_deduction'])]]] + $none;
            case 'deduction':
            case 'reversal':
                return ['xp' => [' AND l.entry_type = :srcentry', ['srcentry' => $code]]] + $none;
            case 'badge_reward':
                return ['xp' => $award('badge')] + $none;
            case 'achievement_reward':
            case 'challenge':
            case 'quiz':
            case 'poll':
                $type = $code === 'achievement_reward' ? 'achievement' : $code;
                return ['xp' => $award($type), 'badge' => $granted($type)] + $none;
            case 'manual_award':
                return ['badge' => [' AND (ub.source_type = :srcman OR ub.source_type IS NULL)', ['srcman' => 'manual']], 'achievement' => [' AND ua.unlocked_by IS NOT NULL', []]] + $none;
            case 'progress':
                return ['achievement' => [' AND ua.unlocked_by IS NULL', []]] + $none;
        }
        return $none;
    }

    private static function row(array $r, array $names): array
    {
        $n = $names[(int)$r['user_id']] ?? null;
        return [
            'kind' => (string)$r['kind'], 'ref' => (int)$r['ref'], 'user_id' => (int)$r['user_id'],
            'at' => substr((string)$r['at_raw'], 0, 19), 'clock' => (string)$r['clock'],
            'amount' => (int)($r['amount'] ?? 0), 'requested' => (int)($r['requested'] ?? 0), 'balance_after' => (int)($r['balance_after'] ?? 0),
            'subject' => (string)($r['subject'] ?? ''), 'entry_type' => (string)($r['entry_type'] ?? ''), 'source_type' => (string)($r['source_type'] ?? ''),
            'event_name' => (string)($r['event_name'] ?? ''), 'rule_id' => ($r['rule_id'] ?? null) === null ? null : (int)$r['rule_id'],
            'rule_name' => ($r['rule_name'] ?? null) === null ? null : (string)$r['rule_name'], 'status' => (string)$r['status'],
            'reversal_of_id' => ($r['reversal_of_id'] ?? null) === null ? null : (int)$r['reversal_of_id'],
            'created_by' => ($r['created_by'] ?? null) === null ? null : (int)$r['created_by'], 'reason' => ($r['reason'] ?? null) === null ? '' : (string)$r['reason'],
            'revoked_at' => ($r['revoked_at'] ?? null) === null ? null : substr((string)$r['revoked_at'], 0, 19),
            'revoked_by' => ($r['revoked_by'] ?? null) === null ? null : (int)$r['revoked_by'],
            'firstname' => trim((string)($n['firstname'] ?? '')), 'lastname' => trim((string)($n['lastname'] ?? '')), 'known' => $n !== null,
        ];
    }
}
