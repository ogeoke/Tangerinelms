<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\DbException;
use Plugin\Gamification\Infrastructure\SqlValue;

/**
 * Points redemptions (reward_redemptions), the after-commit operations that
 * belong to them (reward_operations) and challenge gift awards
 * (challenge_gift_awards), for the Db's tenant. Status changes are guarded
 * UPDATEs (the old status is part of the WHERE), so a repeated or racing
 * change affects zero rows.
 */
final class RedemptionRepository
{
    private Db $db;

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    // ------------------------------------------------------------ redemptions

    public function find(int $id): ?array
    {
        return $this->db->selectOne('SELECT * FROM {reward_redemptions} d WHERE {tenant:d} AND d.id = :id', ['id' => $id]);
    }

    public function findByUuid(string $uuid): ?array
    {
        return $this->db->selectOne('SELECT * FROM {reward_redemptions} d WHERE {tenant:d} AND d.request_uuid = :u', ['u' => $uuid]);
    }

    public function lock(int $id): ?array
    {
        $rows = $this->db->selectForUpdate('SELECT * FROM {reward_redemptions} d {lock} WHERE {tenant:d} AND d.id = :id', ['id' => $id]);
        return $rows[0] ?? null;
    }

    public function insert(array $row): int
    {
        return $this->db->insert('reward_redemptions', $row);
    }

    /**
     * Moves a redemption from one of $from to a new status (+ extra columns)
     * only if it still is in one of them (and, when $unrefundedOnly, its points
     * are still held); returns the affected rows (1 = this call made the change).
     *
     * @param list<string> $from
     */
    public function transition(int $id, array $from, string $to, array $extra = [], bool $unrefundedOnly = false): int
    {
        $set = ['status' => SqlValue::string($to, 24)] + $extra;
        return $this->db->update('reward_redemptions', $set, 'id = :id AND status IN (:from)' . ($unrefundedOnly ? ' AND refunded_at IS NULL' : ''), ['id' => $id, 'from' => SqlValue::stringList($from, 24)]);
    }

    /** Learner-visible history, newest first. */
    public function forUser(int $userId): array
    {
        return $this->db->select('SELECT * FROM {reward_redemptions} d WHERE {tenant:d} AND d.user_id = :u ORDER BY d.id DESC', ['u' => $userId]);
    }

    /** Redemptions of one learner for one reward whose points are still held (pending .. fulfilled). */
    public function heldCount(int $userId, int $rewardId): int
    {
        return (int)$this->db->scalar('SELECT COUNT(*) FROM {reward_redemptions} d WHERE {tenant:d} AND d.user_id = :u AND d.reward_id = :r AND d.refunded_at IS NULL', ['u' => $userId, 'r' => $rewardId]);
    }

    /**
     * Points a learner has outstanding on redemptions, by what they are now: reserved (pending / approved / ready)
     * and permanently spent (fulfilled). Released points (rejected / cancelled) are in neither.
     *
     * @return array{reserved: int, spent: int}
     */
    public function pointsBreakdown(int $userId): array
    {
        $out = ['reserved' => 0, 'spent' => 0];
        foreach ($this->db->select('SELECT d.status, SUM(d.points_cost) AS pts FROM {reward_redemptions} d WHERE {tenant:d} AND d.user_id = :u AND d.refunded_at IS NULL GROUP BY d.status', ['u' => $userId]) as $r) {
            $out[$r['status'] === 'fulfilled' ? 'spent' : 'reserved'] += (int)$r['pts'];
        }
        return $out;
    }

    /** Points held by a learner, from the redemption rows (the reconciliation side of user_state.xp_spent_total). */
    public function heldPoints(int $userId): int
    {
        return (int)$this->db->scalar('SELECT COALESCE(SUM(d.points_cost), 0) FROM {reward_redemptions} d WHERE {tenant:d} AND d.user_id = :u AND d.refunded_at IS NULL', ['u' => $userId]);
    }

    // ------------------------------------------------------- admin lists (filtered, sorted, paged)

    /**
     * @param array{q?: string, status?: string, type?: string, from?: string, to?: string} $f
     * @return array{0: string, 1: array} WHERE fragment (after "{tenant:d}") and parameters
     */
    private function redemptionWhere(array $f): array
    {
        $sql = '';
        $p = [];
        foreach (self::tokens($f['q'] ?? '') as $i => $t) {
            if (self::like($t) === '') {
                continue; // nothing left of a word made of wildcard characters only
            }
            $like = SqlValue::string('%' . self::like($t) . '%', 102);
            $sql .= ' AND (u.firstname LIKE :q' . $i . ' OR u.lastname LIKE :q' . $i . ' OR u.userid LIKE :q' . $i . ' OR d.snap_name LIKE :q' . $i . ' OR d.snap_description LIKE :q' . $i
                . (preg_match('/^(?:rd-?)?0*(\d{1,9})$/i', $t, $m) ? ' OR d.id = :n' . $i : '') . ')';
            $p['q' . $i] = $like;
            if (isset($m[1])) {
                $p['n' . $i] = (int)$m[1];
            }
            unset($m);
        }
        foreach (['status' => 'd.status', 'type' => 'd.snap_type'] as $key => $column) {
            if (($f[$key] ?? '') !== '') {
                $sql .= ' AND ' . $column . ' = :' . $key;
                $p[$key] = (string)$f[$key];
            }
        }
        if (($f['from'] ?? '') !== '') {
            $sql .= ' AND d.requested_at >= :from';
            $p['from'] = SqlValue::dateTime($f['from'] . ' 00:00:00');
        }
        if (($f['to'] ?? '') !== '') {
            $sql .= ' AND d.requested_at <= :to';
            $p['to'] = SqlValue::dateTime($f['to'] . ' 23:59:59');
        }
        return [$sql, $p];
    }

    public function countRedemptions(array $f): int
    {
        [$where, $p] = $this->redemptionWhere($f);
        return (int)$this->db->scalar('SELECT COUNT(*)' . ' FROM {reward_redemptions} d LEFT JOIN {core_user} u ON u.idst = d.user_id' . ' WHERE {tenant:d}' . $where, $p);
    }

    /** @return list<array> one page, with learner names and the enrolment operation state */
    public function adminRedemptions(array $f, bool $newestFirst, int $limit, int $offset): array
    {
        [$where, $p] = $this->redemptionWhere($f);
        $dir = $newestFirst ? 'DESC' : 'ASC';
        return $this->db->select(
            'SELECT d.*, u.firstname AS u_first, u.lastname AS u_last, u.userid AS u_userid, o.status AS op_status, o.last_error AS op_error, o.attempts AS op_attempts'
            . ' FROM {reward_redemptions} d LEFT JOIN {core_user} u ON u.idst = d.user_id' . ' LEFT JOIN {reward_operations} o ON o.redemption_id = d.id AND {tenant:o} WHERE {tenant:d}' . $where . ' ORDER BY d.requested_at ' . $dir . ', d.id ' . $dir,
            $p, $limit, $offset
        );
    }

    /** One redemption with learner and enrolment details, for the admin details view. */
    public function adminRedemption(int $id): ?array
    {
        return $this->db->selectOne(
            'SELECT d.*, u.firstname AS u_first, u.lastname AS u_last, u.userid AS u_userid, u.email AS u_email, o.status AS op_status, o.last_error AS op_error, o.attempts AS op_attempts, o.manual_retries AS op_retries'
            . ' FROM {reward_redemptions} d LEFT JOIN {core_user} u ON u.idst = d.user_id' . ' LEFT JOIN {reward_operations} o ON o.redemption_id = d.id AND {tenant:o} WHERE {tenant:d} AND d.id = :id',
            ['id' => $id]
        );
    }

    private function giftWhere(array $f): array
    {
        $sql = '';
        $p = [];
        foreach (self::tokens($f['q'] ?? '') as $i => $t) {
            if (self::like($t) === '') {
                continue; // nothing left of a word made of wildcard characters only
            }
            $like = SqlValue::string('%' . self::like($t) . '%', 102);
            $sql .= ' AND (u.firstname LIKE :q' . $i . ' OR u.lastname LIKE :q' . $i . ' OR u.userid LIKE :q' . $i . ' OR g.snap_name LIKE :q' . $i . ' OR g.snap_challenge_title LIKE :q' . $i
                . (preg_match('/^(?:ga-?)?0*(\d{1,9})$/i', $t, $m) ? ' OR g.id = :n' . $i : '') . ')';
            $p['q' . $i] = $like;
            if (isset($m[1])) {
                $p['n' . $i] = (int)$m[1];
            }
            unset($m);
        }
        foreach (['status' => 'g.status', 'type' => 'g.snap_type'] as $key => $column) {
            if (($f[$key] ?? '') !== '') {
                $sql .= ' AND ' . $column . ' = :' . $key;
                $p[$key] = (string)$f[$key];
            }
        }
        if (($f['challenge'] ?? '') !== '') {
            $sql .= ' AND g.challenge_id = :challenge';
            $p['challenge'] = (int)$f['challenge'];
        }
        if (($f['from'] ?? '') !== '') {
            $sql .= ' AND g.qualified_at >= :from';
            $p['from'] = SqlValue::dateTime($f['from'] . ' 00:00:00');
        }
        if (($f['to'] ?? '') !== '') {
            $sql .= ' AND g.qualified_at <= :to';
            $p['to'] = SqlValue::dateTime($f['to'] . ' 23:59:59');
        }
        return [$sql, $p];
    }

    public function countGifts(array $f): int
    {
        [$where, $p] = $this->giftWhere($f);
        return (int)$this->db->scalar('SELECT COUNT(*)' . ' FROM {challenge_gift_awards} g LEFT JOIN {core_user} u ON u.idst = g.user_id' . ' WHERE {tenant:g}' . $where, $p);
    }

    public function adminGifts(array $f, bool $newestFirst, int $limit, int $offset): array
    {
        [$where, $p] = $this->giftWhere($f);
        $dir = $newestFirst ? 'DESC' : 'ASC';
        return $this->db->select('SELECT g.*, u.firstname AS u_first, u.lastname AS u_last, u.userid AS u_userid' . ' FROM {challenge_gift_awards} g LEFT JOIN {core_user} u ON u.idst = g.user_id' . ' WHERE {tenant:g}' . $where . ' ORDER BY g.qualified_at ' . $dir . ', g.id ' . $dir, $p, $limit, $offset);
    }

    public function adminGift(int $id): ?array
    {
        return $this->db->selectOne('SELECT g.*, u.firstname AS u_first, u.lastname AS u_last, u.userid AS u_userid, u.email AS u_email' . ' FROM {challenge_gift_awards} g LEFT JOIN {core_user} u ON u.idst = g.user_id' . ' WHERE {tenant:g} AND g.id = :id', ['id' => $id]);
    }

    /** @return list<array{id: int, title: string}> challenges that have at least one gift award (the Challenge filter) */
    public function giftChallenges(): array
    {
        $rows = $this->db->select('SELECT g.challenge_id AS id, MAX(g.snap_challenge_title) AS title FROM {challenge_gift_awards} g WHERE {tenant:g} GROUP BY g.challenge_id ORDER BY MAX(g.snap_challenge_title)');
        return array_map(static fn($r) => ['id' => (int)$r['id'], 'title' => (string)$r['title']], $rows);
    }

    /**
     * Display names of the users that appear in this tenant's audit events (ids come from tenant-scoped rows only).
     *
     * @param list<int> $ids
     * @return array<int, string>
     */
    public function userNames(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->selectAcrossTenants('SELECT u.idst, u.firstname, u.lastname, u.userid FROM {core_user} u WHERE u.idst IN (:ids) ORDER BY u.idst', ['ids' => SqlValue::intList($ids)]) as $u) {
            $out[(int)$u['idst']] = trim((string)$u['firstname'] . ' ' . (string)$u['lastname']) ?: ltrim((string)$u['userid'], '/');
        }
        return $out;
    }

    /** Whitespace-separated search words (at most 4, each at most 50 characters). @return list<string> */
    private static function tokens(string $q): array
    {
        $words = preg_split('/\s+/', trim($q), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return array_slice(array_map(static fn($w) => mb_substr($w, 0, 50), $words), 0, 4);
    }

    /** Drops LIKE wildcards from a search word (no ESCAPE clause is portable here, and a learner name never needs them). */
    private static function like(string $t): string
    {
        return (string)preg_replace('/[%_\[\\\\]/', '', $t);
    }

    // ------------------------------------------------------------- operations

    /** Queues the enrolment operation; false when this redemption already has one (op_key is unique). */
    public function addOperation(int $redemptionId, string $opKey, \DateTimeImmutable $at): bool
    {
        return $this->db->insertIfAbsent('reward_operations', [
            'op_key' => SqlValue::string($opKey, 80), 'kind' => SqlValue::string('course_enroll', 16), 'redemption_id' => SqlValue::int($redemptionId),
            'status' => SqlValue::string('pending', 16), 'attempts' => SqlValue::int(0), 'available_at' => SqlValue::dateTime($at),
        ], 'op_key') !== null;
    }

    public function operationFor(int $redemptionId): ?array
    {
        return $this->db->selectOne('SELECT * FROM {reward_operations} o WHERE {tenant:o} AND o.redemption_id = :r', ['r' => $redemptionId]);
    }

    public function lockOperation(int $redemptionId): ?array
    {
        $rows = $this->db->selectForUpdate('SELECT * FROM {reward_operations} o {lock} WHERE {tenant:o} AND o.redemption_id = :r', ['r' => $redemptionId]);
        return $rows[0] ?? null;
    }

    /** Guarded operation update: only while it still has one of the $from statuses. */
    public function updateOperation(int $id, array $from, array $set): int
    {
        return $this->db->update('reward_operations', $set, 'id = :id AND status IN (:from)', ['id' => $id, 'from' => SqlValue::stringList($from, 16)]);
    }

    /** Failed operations (admin attention), with the redemption they belong to. */
    public function failedOperations(): array
    {
        return $this->db->select('SELECT o.*, d.snap_name, d.user_id FROM {reward_operations} o JOIN {reward_redemptions} d ON d.id = o.redemption_id AND {tenant:d} WHERE {tenant:o} AND o.status = :s ORDER BY o.id', ['s' => 'failed']);
    }

    // ------------------------------------------------------------ gift awards

    public function awardFor(int $challengeId, int $userId): ?array
    {
        return $this->db->selectOne('SELECT * FROM {challenge_gift_awards} g WHERE {tenant:g} AND g.challenge_id = :c AND g.user_id = :u', ['c' => $challengeId, 'u' => $userId]);
    }

    public function award(int $id): ?array
    {
        return $this->db->selectOne('SELECT * FROM {challenge_gift_awards} g WHERE {tenant:g} AND g.id = :id', ['id' => $id]);
    }

    public function lockAward(int $id): ?array
    {
        $rows = $this->db->selectForUpdate('SELECT * FROM {challenge_gift_awards} g {lock} WHERE {tenant:g} AND g.id = :id', ['id' => $id]);
        return $rows[0] ?? null;
    }

    /** Inserts the award; null when this learner already has one for the challenge (unique key). */
    public function insertAward(array $row): ?int
    {
        try {
            return $this->db->insert('challenge_gift_awards', $row);
        } catch (DbException $e) {
            if (stripos($e->getMessage(), 'duplicate') !== false || $this->awardFor((int)$row['challenge_id']->value, (int)$row['user_id']->value) !== null) {
                return null;
            }
            throw $e;
        }
    }

    /**
     * @param list<string> $from
     */
    public function transitionAward(int $id, array $from, string $to, array $extra = []): int
    {
        return $this->db->update('challenge_gift_awards', ['status' => SqlValue::string($to, 24)] + $extra, 'id = :id AND status IN (:from)', ['id' => $id, 'from' => SqlValue::stringList($from, 24)]);
    }

    public function awardsForUser(int $userId): array
    {
        return $this->db->select('SELECT * FROM {challenge_gift_awards} g WHERE {tenant:g} AND g.user_id = :u ORDER BY g.id DESC', ['u' => $userId]);
    }

    /** Waiting awards of one reward in allocation order; the reward row must be locked by the caller. */
    public function waiting(int $rewardId, int $limit): array
    {
        return $this->db->select('SELECT * FROM {challenge_gift_awards} g WHERE {tenant:g} AND g.reward_id = :r AND g.status = :s ORDER BY g.qualified_at, g.winner_rank, g.id', ['r' => $rewardId, 's' => 'awaiting_stock'], $limit);
    }
}
