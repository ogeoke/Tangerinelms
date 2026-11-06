<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;

/**
 * Leaderboard standings (M7), computed in the database for one tenant
 * (Db scope; never from the request).
 *
 * Metric (plan §22, the XP the learner sees):
 *   all time   the effective balance, user_state.xp_total - kept equal to
 *              SUM(xp_ledger.applied_amount) by RewardEngine in the same
 *              transaction as every ledger row, so deductions, manual
 *              adjustments and reversals are already in it
 *   a period   SUM(xp_ledger.applied_amount) of the rows created in
 *              [from, to): awards minus deductions / reversals made then
 *
 * Board = eligible learners with a metric above 0. Eligible: a Tangerine365 user
 * of the tenant (core_user, tenant column where Tangerine365 has one) that is
 * active (core_user.valid = 1); a deleted user has no core_user row.
 *
 * Order: metric descending, then user id ascending (a stable, engine-
 * independent order inside a tie). Rank = competition ranking: 1 + the
 * number of board learners with a strictly higher metric, so equal metrics
 * share a rank (1, 2, 2, 4). The same COUNT gives a rank on any page.
 *
 * Rows expose display data only (name parts, level number, badge count,
 * streak); never the e-mail or the username.
 */
final class LeaderboardRepository
{
    private Db $db;
    private ?bool $tenantColumn = null;
    private ?bool $validColumn = null;
    private ?int $databaseOffset = null;

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    /**
     * One page of the board, ordered. $search narrows by name (first, last
     * or "first last", case as the database collation decides); $only limits
     * to one learner.
     *
     * @param array{0: \DateTimeImmutable, 1: \DateTimeImmutable}|null $window null = all time
     * @return list<array{user_id: int, xp: int, firstname: string, lastname: string, level_number: ?int, level_name: string, badges: int, streak: int}>
     */
    public function page(?array $window, ?string $search, int $limit, int $offset, ?int $only = null): array
    {
        [$from, $where, $params] = $this->board($window, $search, $only);
        $rows = $this->db->select(
            'SELECT b.user_id AS user_id, b.xp AS xp, u.firstname AS firstname, u.lastname AS lastname, lv.level_number AS level_number, lv.name AS level_name, s.current_streak AS streak,'
            . ' (SELECT COUNT(DISTINCT ub.badge_id) FROM {user_badges} ub JOIN {badges} bb ON bb.id = ub.badge_id AND {tenant:bb} WHERE ' . $this->db->scope()->predicate('ub') . ' AND ub.user_id = b.user_id AND ub.revoked_at IS NULL) AS badges'
            . $from . ' LEFT JOIN {user_state} s ON s.user_id = b.user_id AND {tenant:s} LEFT JOIN {levels} lv ON lv.id = s.level_id AND {tenant:lv}'
            . $where . ' ORDER BY b.xp DESC, b.user_id',
            $params, $limit, $offset
        );
        return array_map(static fn(array $r): array => [
            'user_id' => (int)$r['user_id'], 'xp' => (int)$r['xp'],
            'firstname' => trim((string)($r['firstname'] ?? '')), 'lastname' => trim((string)($r['lastname'] ?? '')),
            'level_number' => $r['level_number'] === null ? null : (int)$r['level_number'], 'level_name' => $r['level_name'] === null ? '' : (string)$r['level_name'],
            'badges' => (int)$r['badges'], 'streak' => (int)($r['streak'] ?? 0),
        ], $rows);
    }

    /** How many learners the board (optionally narrowed by $search) holds. */
    public function count(?array $window, ?string $search = null): int
    {
        [$from, $where, $params] = $this->board($window, $search, null);
        return (int)$this->db->scalar('SELECT COUNT(*) AS n' . $from . $where, $params);
    }

    /** Competition rank of a metric value on the whole board: 1 + learners strictly above it. */
    public function rankOf(?array $window, int $xp): int
    {
        [$from, $where, $params] = $this->board($window, null, null);
        return 1 + (int)$this->db->scalar('SELECT COUNT(*) AS n' . $from . $where . ' AND b.xp > :above', $params + ['above' => $xp]);
    }

    /**
     * The whole board as a derived table (user_id, xp) for set-based readers
     * (Reports, M9): the same metric and eligibility as page() / rankOf().
     * A learner not on the board (no metric above 0, suspended, another
     * tenant's) has no row - callers show no rank for them. Ordering by rank
     * is ordering by xp descending, then user id (as page()).
     *
     * @param array{0: \DateTimeImmutable, 1: \DateTimeImmutable}|null $window null = all time
     * @return array{0: string, 1: array} '(SELECT ...)' and its parameters
     */
    public function boardTable(?array $window): array
    {
        [$from, $where, $params] = $this->board($window, null, null);
        return ['(SELECT b.user_id AS user_id, b.xp AS xp' . $from . $where . ')', $params];
    }

    /**
     * Competition rank of every metric value on the whole board, from ONE
     * grouped query (no window functions, plan §22): the distinct values with
     * their learner counts, highest first; a value's rank is 1 + the learners
     * strictly above it - the rankOf() COUNT, for all values at once. Memory
     * follows the number of distinct values, not of learners.
     *
     * @return array<int, int> metric value => rank
     */
    public function rankMap(?array $window): array
    {
        [$from, $where, $params] = $this->board($window, null, null);
        $ranks = [];
        $above = 0;
        foreach ($this->db->select('SELECT b.xp AS xp, COUNT(*) AS n' . $from . $where . ' GROUP BY b.xp ORDER BY b.xp DESC', $params) as $r) {
            $ranks[(int)$r['xp']] = $above + 1;
            $above += (int)$r['n'];
        }
        return $ranks;
    }

    /**
     * The database-clock wall time of an instant. Ledger created_at is the
     * database's CURRENT_TIMESTAMP: the server's zone, or - with Tangerine365's
     * set_mysql_tz - the fixed UTC offset PHP had when the connection opened.
     * Either way a fixed offset from UTC, measured once (rounded to 15
     * minutes). The instant itself comes from a DST-aware local date, so a
     * period boundary is converted correctly on both sides of a DST change.
     */
    public function databaseClock(\DateTimeImmutable $at): \DateTimeImmutable
    {
        if ($this->databaseOffset === null) {
            $row = $this->db->selectAcrossTenants('SELECT CURRENT_TIMESTAMP AS n');
            $wall = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', substr((string)($row[0]['n'] ?? ''), 0, 19), new \DateTimeZone('UTC'));
            $this->databaseOffset = $wall === false ? 0 : (int)(round(($wall->getTimestamp() - time()) / 900) * 900);
        }
        return $at->setTimezone(new \DateTimeZone('UTC'))->modify(sprintf('%+d seconds', $this->databaseOffset));
    }

    /**
     * XP awarded in [from, to): the applied amount of the ledger's award
     * entries (automatic and manual awards) created then, for this tenant.
     * Deductions and reversals are not awards and are not subtracted.
     */
    public function awardedBetween(\DateTimeImmutable $from, \DateTimeImmutable $to): int
    {
        return (int)$this->db->scalar(
            'SELECT COALESCE(SUM(applied_amount), 0) AS n FROM {xp_ledger} WHERE {tenant} AND entry_type IN (:types) AND created_at >= :f AND created_at < :t',
            ['types' => SqlValue::stringList(['award', 'manual_award']), 'f' => SqlValue::dateTime($this->databaseClock($from)), 't' => SqlValue::dateTime($this->databaseClock($to))]
        );
    }

    /**
     * FROM clause of the board - b (user_id, xp) joined to the Tangerine365 user u -
     * and its WHERE clause (eligibility, search), which callers may extend
     * with AND.
     *
     * @return array{0: string, 1: string, 2: array}
     */
    private function board(?array $window, ?string $search, ?int $only): array
    {
        $params = [];
        if ($window === null) {
            $metric = 'SELECT s0.user_id AS user_id, s0.xp_total AS xp FROM {user_state} s0 WHERE {tenant:s0} AND s0.xp_total > 0';
        } else {
            $metric = 'SELECT l.user_id AS user_id, SUM(l.applied_amount) AS xp FROM {xp_ledger} l WHERE {tenant:l} AND l.created_at >= :wfrom AND l.created_at < :wto'
                . ' GROUP BY l.user_id HAVING SUM(l.applied_amount) > 0';
            $params['wfrom'] = SqlValue::dateTime($this->databaseClock($window[0]));
            $params['wto'] = SqlValue::dateTime($this->databaseClock($window[1]));
        }
        $where = ' WHERE b.user_id > 0';
        if ($this->tenantColumn ??= $this->db->columnExists('core_user', 'tenant_id')) {
            $where .= ' AND ' . $this->db->scope()->predicate('u');
        }
        if ($this->validColumn ??= $this->db->columnExists('core_user', 'valid')) {
            $where .= ' AND u.valid = 1';
        }
        if ($only !== null) {
            $where .= ' AND b.user_id = :only';
            $params['only'] = $only;
        }
        if ($search !== null && $search !== '') {
            $like = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $where .= ' AND (u.firstname LIKE :q1 ESCAPE :e1 OR u.lastname LIKE :q2 ESCAPE :e2 OR CONCAT(COALESCE(u.firstname, :sp0), :sp, COALESCE(u.lastname, :sp1)) LIKE :q3 ESCAPE :e3)';
            $params += ['q1' => $like, 'q2' => $like, 'q3' => $like, 'e1' => '!', 'e2' => '!', 'e3' => '!', 'sp' => ' ', 'sp0' => '', 'sp1' => ''];
        }
        return [' FROM (' . $metric . ') b JOIN {core_user} u ON u.idst = b.user_id', $where, $params];
    }
}
