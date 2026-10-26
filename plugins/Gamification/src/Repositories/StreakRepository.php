<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\DbException;
use Plugin\Gamification\Infrastructure\SqlValue;
use Plugin\Gamification\Streaks\StreakCalculator;
use Plugin\Gamification\Streaks\StreakCategory;
use Plugin\Gamification\Streaks\StreakSummary;

/**
 * The authoritative qualifying-day records (learning_gamification_streak_log,
 * Streak Tracking): one row per tenant, learner and LMS-timezone calendar
 * day - UNIQUE (user_id, activity_date, tenant) - with the bit set of the
 * qualifying activity kinds seen that day (StreakCategory).
 *
 * Tenant-scoped by Db: every read and write is limited to the Db's tenant,
 * so a row of another tenant (Cloud A, Cloud B, Enterprise NULL) is never
 * read, counted, updated or able to block this tenant's day.
 *
 * Only an event StreakCategory maps can be recorded: Polls (and every other
 * event) never reach this table. Rows are never deleted.
 *
 * record() is idempotent - recording the same event's day again changes
 * nothing - and safe to race: a pre-check, then an INSERT whose duplicate-
 * key error (a concurrent insert of the same day) is recognised and turned
 * into the category update. The caller serialises a learner's days by
 * holding the learner's user_state lock (StreakService).
 *
 * The cached summary (current_streak, longest_streak, last_activity_date on
 * user_state) is written here too: the only user_state columns this class
 * may set (RewardInvariantTest) - never a balance, the level or a row. The
 * state row itself is created by RewardEngine::prepare().
 */
final class StreakRepository
{
    private Db $db;

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    /**
     * Records $event's category on the learner's $day. Returns true when the
     * stored history changed (a new day, or a category new to that day).
     */
    public function record(int $userId, string $day, string $event): bool
    {
        $category = StreakCategory::forEvent($event);
        if ($category === 0) {
            throw new \InvalidArgumentException('Not a streak-qualifying event: ' . $event);
        }
        $day = StreakCalculator::date($day);
        $existing = $this->categories($userId, $day);
        if ($existing === null) {
            try {
                $this->db->insert('streak_log', [
                    'user_id' => SqlValue::int($userId), 'activity_date' => SqlValue::date($day),
                    'qualifying_event' => SqlValue::string($event, 64), 'categories' => SqlValue::int($category),
                    'created_at' => SqlValue::dateTime(new \DateTimeImmutable('now')),
                ]);
                return true;
            } catch (DbException $e) {
                // Inserted concurrently in this tenant: fall through to the category update.
                $existing = $this->categories($userId, $day);
                if ($existing === null) {
                    throw $e;
                }
            }
        }
        if (($existing & $category) === $category) {
            return false;
        }
        $this->db->execute(
            'UPDATE {streak_log} SET categories = categories | :c WHERE {tenant} AND user_id = :u AND activity_date = :d',
            ['c' => SqlValue::int($category), 'u' => $userId, 'd' => SqlValue::date($day)]
        );
        return true;
    }

    /** The categories recorded on the learner's day (only known bits), or null when the day has no row. */
    public function categories(int $userId, string $day): ?int
    {
        $value = $this->db->scalar(
            'SELECT categories FROM {streak_log} WHERE {tenant} AND user_id = :u AND activity_date = :d',
            ['u' => $userId, 'd' => SqlValue::date(StreakCalculator::date($day))]
        );
        return $value === null || $value === false ? null : StreakCategory::clean((int)$value);
    }

    /**
     * The learner's qualifying days for a mode's category mask, oldest first.
     * A day counts when it has at least one category of the mask.
     *
     * @return list<string> Y-m-d
     */
    public function days(int $userId, int $mask, ?string $from = null, ?string $to = null): array
    {
        $mask = StreakCategory::clean($mask);
        if ($mask === 0) {
            return [];
        }
        $sql = 'SELECT activity_date AS d FROM {streak_log} WHERE {tenant} AND user_id = :u AND (categories & :m) <> 0';
        $params = ['u' => $userId, 'm' => SqlValue::int($mask)];
        if ($from !== null) {
            $sql .= ' AND activity_date >= :from';
            $params['from'] = SqlValue::date(StreakCalculator::date($from));
        }
        if ($to !== null) {
            $sql .= ' AND activity_date <= :to';
            $params['to'] = SqlValue::date(StreakCalculator::date($to));
        }
        return array_map(static fn(array $r): string => StreakCalculator::date((string)$r['d']), $this->db->select($sql . ' ORDER BY activity_date', $params));
    }

    /**
     * Locks the learner's state row until the transaction ends (the lock
     * every balance mutation takes) and returns its streak columns, or null
     * when the learner has no state row in this tenant.
     */
    public function lockSummary(int $userId): ?array
    {
        $rows = $this->db->selectForUpdate('SELECT id, user_id, current_streak, longest_streak, last_activity_date FROM {user_state} s {lock} WHERE {tenant:s} AND s.user_id = :u', ['u' => $userId]);
        return $rows[0] ?? null;
    }

    /** The cached summary, or null when the learner has no state row in this tenant. */
    public function findSummary(int $userId): ?array
    {
        return $this->db->selectOne('SELECT current_streak, longest_streak, last_activity_date FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $userId]);
    }

    // ------------------------------------------------------------ rebuild (S3)

    /**
     * The next learners to rebuild, by keyset over this tenant's learner
     * state rows: ascending state row id above $after, at most $limit - a
     * pure range read of the (tenant_id) index, whose entries are ordered by
     * the row id on every engine, never the tenant's whole population.
     * Every recorded day has its learner's state row (recording creates it
     * first, RewardEngine::prepare()), and state rows are never deleted;
     * days without one are found by withoutSummary().
     *
     * @return array<int, int> state row id => user id, ascending
     */
    public function learnersAfter(int $after, int $limit): array
    {
        if ($limit < 1) {
            throw new \InvalidArgumentException('A batch needs a positive size.');
        }
        $out = [];
        foreach ($this->db->select('SELECT id, user_id AS u FROM {user_state} WHERE {tenant} AND id > :a ORDER BY id', ['a' => $after], $limit) as $r) {
            $out[(int)$r['id']] = (int)$r['u'];
        }
        return $out;
    }

    /**
     * Learners above $after with day records in this tenant but no state
     * row here (days stored outside StreakService, or a learner whose state
     * row belongs to another tenant), ascending. One pass over the tenant's
     * day records per call: run once after the keyset batches, not per batch.
     *
     * @return list<int>
     */
    public function withoutSummary(int $after, int $limit): array
    {
        if ($limit < 1) {
            throw new \InvalidArgumentException('A batch needs a positive size.');
        }
        $rows = $this->db->select(
            'SELECT DISTINCT l.user_id AS u FROM {streak_log} l LEFT JOIN {user_state} s ON s.user_id = l.user_id AND {tenant:s}'
            . ' WHERE {tenant:l} AND l.user_id > :a AND s.id IS NULL ORDER BY l.user_id',
            ['a' => $after], $limit
        );
        return array_map(static fn(array $r): int => (int)$r['u'], $rows);
    }

    /**
     * lockSummary() for a batch, in one statement (user id order): the
     * learners' state rows locked until the transaction ends.
     *
     * @param list<int> $userIds
     * @return array<int, array> user id => streak columns (learners without a state row in this tenant are absent)
     */
    public function lockSummaries(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }
        $rows = $this->db->selectForUpdate(
            'SELECT id, user_id, current_streak, longest_streak, last_activity_date FROM {user_state} s {lock} WHERE {tenant:s} AND s.user_id IN (:ids) ORDER BY s.user_id',
            ['ids' => SqlValue::intList(array_values($userIds))]
        );
        $out = [];
        foreach ($rows as $row) {
            $out[(int)$row['user_id']] = $row;
        }
        return $out;
    }

    /**
     * days() for a batch, in one streamed statement: each learner's
     * qualifying days for $mask (up to $to when given; from $from when given -
     * an achievement's activation day, historical completion protection)
     * summarised. Learners without a qualifying day are absent.
     *
     * @param list<int> $userIds
     * @return array<int, StreakSummary>
     */
    public function summaries(array $userIds, int $mask, ?string $to = null, ?string $from = null): array
    {
        $mask = StreakCategory::clean($mask);
        if ($userIds === [] || $mask === 0) {
            return [];
        }
        $out = [];
        $user = null;
        $days = [];
        $this->db->selectEach(
            'SELECT user_id AS u, activity_date AS d FROM {streak_log} WHERE {tenant} AND user_id IN (:ids) AND (categories & :m) <> 0'
            . ($to === null ? '' : ' AND activity_date <= :to') . ($from === null ? '' : ' AND activity_date >= :from') . ' ORDER BY user_id, activity_date',
            ['ids' => SqlValue::intList(array_values($userIds)), 'm' => SqlValue::int($mask)] + ($to === null ? [] : ['to' => SqlValue::date(StreakCalculator::date($to))])
                + ($from === null ? [] : ['from' => SqlValue::date(StreakCalculator::date($from))]),
            static function (array $row) use (&$out, &$user, &$days): void {
                $u = (int)$row['u'];
                if ($u !== $user) {
                    if ($user !== null) {
                        $out[$user] = StreakCalculator::summarize($days);
                    }
                    $user = $u;
                    $days = [];
                }
                $days[] = (string)$row['d'];
            }
        );
        if ($user !== null) {
            $out[$user] = StreakCalculator::summarize($days);
        }
        return $out;
    }

    /**
     * Effective current streaks on $today of a page of learners (the
     * learner Leaderboard, S4): the run of consecutive qualifying days for
     * $mask ending today or yesterday, else 0. Only the recent days are read:
     * one query over the last 32 days for the whole page; only learners whose
     * run reaches back to the window's first day are read further, one
     * learner per query (an index seek on every engine), the next older days
     * of an eight times wider window (256, 2,048 days, then unbounded) - no
     * day is read twice. So a page costs one query, plus one per learner
     * whose current run is longer than a month (at most the page's learners,
     * up to three each). Days after $today are not counted.
     *
     * @param list<int> $userIds
     * @return array<int, int> user id => current streak (every given id)
     */
    public function currentRuns(array $userIds, int $mask, string $today): array
    {
        $today = StreakCalculator::date($today);
        $ids = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn(int $id): bool => $id > 0)));
        $out = array_fill_keys($ids, 0);
        $mask = StreakCategory::clean($mask);
        $yesterday = StreakCalculator::previousDay($today);
        $pending = $mask === 0 ? [] : $ids;
        $runs = [];
        $before = null; // each wider pass reads only the days older than the previous pass
        for ($window = 32; $pending !== []; $window *= 8) {
            $from = $window > 2048 ? null : (new \DateTimeImmutable($today, new \DateTimeZone('UTC')))->modify('-' . ($window - 1) . ' days')->format('Y-m-d');
            // The first pass reads the whole page at once; wider passes read each remaining learner
            // alone - an equality seek on (user_id, activity_date) whatever the engine's estimate
            // (SQL Server scans the table for a wide IN-list range).
            foreach ($window === 32 ? [$pending] : array_map(static fn(int $u): array => [$u], $pending) as $group) {
                $params = ['ids' => SqlValue::intList($group), 'm' => SqlValue::int($mask)];
                $params += $before === null ? ['today' => SqlValue::date($today)] : ['before' => SqlValue::date($before)];
                $params += $from === null ? [] : ['from' => SqlValue::date($from)];
                $this->db->selectEach(
                    'SELECT user_id AS u, activity_date AS d FROM {streak_log} WHERE {tenant} AND user_id IN (:ids) AND (categories & :m) <> 0'
                    . ($before === null ? ' AND activity_date <= :today' : ' AND activity_date < :before') . ($from === null ? '' : ' AND activity_date >= :from')
                    . ' ORDER BY user_id, activity_date DESC',
                    $params,
                    static function (array $row) use (&$runs, $today, $yesterday): void {
                        $u = (int)$row['u'];
                        $day = StreakCalculator::date((string)$row['d']);
                        if (!isset($runs[$u])) {
                            // The newest day: the run is current only when it is today or yesterday.
                            $runs[$u] = ($day === $today || $day === $yesterday) ? ['n' => 1, 'last' => $day, 'open' => true] : ['n' => 0, 'last' => $day, 'open' => false];
                        } elseif ($runs[$u]['open'] && $day === StreakCalculator::previousDay($runs[$u]['last'])) {
                            $runs[$u]['n']++;
                            $runs[$u]['last'] = $day;
                        } else {
                            $runs[$u]['open'] = false;
                        }
                    }
                );
            }
            $next = [];
            foreach ($pending as $u) {
                if (!isset($runs[$u])) {
                    continue;
                }
                $out[$u] = $runs[$u]['n'];
                if ($runs[$u]['open'] && $from !== null && $runs[$u]['last'] === $from) {
                    $next[] = $u; // the run may continue before the window
                } else {
                    $runs[$u]['open'] = false;
                }
            }
            $pending = $next;
            $before = $from;
        }
        return $out;
    }

    /**
     * storeSummary() for a batch of locked state rows, in ONE statement
     * (user id => summary): the same four columns, a CASE per column.
     *
     * @param array<int, StreakSummary> $summaries
     */
    public function storeSummaries(array $summaries): void
    {
        if ($summaries === []) {
            return;
        }
        $params = ['now' => SqlValue::dateTime(new \DateTimeImmutable('now')), 'ids' => SqlValue::intList(array_keys($summaries))];
        $run = $longest = $day = 'CASE user_id';
        $i = 0;
        foreach ($summaries as $userId => $summary) {
            $params['u' . $i] = SqlValue::int($userId);
            $params['r' . $i] = SqlValue::int($summary->run);
            $params['l' . $i] = SqlValue::int($summary->longest);
            $params['d' . $i] = SqlValue::nullableDate($summary->lastDay);
            $run .= ' WHEN :u' . $i . ' THEN :r' . $i;
            $longest .= ' WHEN :u' . $i . ' THEN :l' . $i;
            $day .= ' WHEN :u' . $i . ' THEN :d' . $i;
            $i++;
        }
        $this->db->execute(
            'UPDATE {user_state} SET current_streak = ' . $run . ' ELSE current_streak END, longest_streak = ' . $longest . ' ELSE longest_streak END, last_activity_date = ' . $day . ' ELSE last_activity_date END, updated_at = :now WHERE {tenant} AND user_id IN (:ids)',
            $params
        );
    }

    /**
     * Writes the summary of a locked state row: current_streak is the run
     * ending on last_activity_date, not the streak as of today (StreakSummary).
     */
    public function storeSummary(int $userId, StreakSummary $summary): void
    {
        $this->db->execute(
            'UPDATE {user_state} SET current_streak = :run, longest_streak = :longest, last_activity_date = :day, updated_at = :now WHERE {tenant} AND user_id = :u',
            ['run' => SqlValue::int($summary->run), 'longest' => SqlValue::int($summary->longest), 'day' => SqlValue::nullableDate($summary->lastDay),
                'now' => SqlValue::dateTime(new \DateTimeImmutable('now')), 'u' => $userId]
        );
    }
}
