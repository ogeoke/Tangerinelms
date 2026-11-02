<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;

/**
 * Gamification ACTIVITY HISTORY (M8a): one row per meaningful,
 * learner-facing domain action, read from the persisted records of the
 * Db's tenant only. Never processing noise (outbox, rule internals).
 *
 *   kind               source (time)                             XP shown with it
 *   xp                 xp_ledger rows NOT attached below         the row's applied amount
 *                      (rule rewards, manual awards / deductions,
 *                      reversals) - created_at (database clock)
 *   badge              user_badges.awarded_at                    its own ledger row (user_badges.ledger_id)
 *   badge_revoked      user_badges.revoked_at                    -
 *   achievement        user_achievements.unlocked_at             its own ledger row (ledger_id)
 *   achievement_revoked user_achievements.revoked_at             -
 *   level              notifications kind level_up, written in   - (the XP is its own row)
 *                      the reward transaction - created_at (database clock)
 *   challenge_joined   challenge_participants.joined_at          -
 *   challenge          challenge_participants.completed_at       the challenge reward (source_ref challenge:<id>)
 *   quiz               quiz_attempts (completed), submitted_at   the quiz reward + perfect bonus (quiz:<id>), on the
 *                                                                passing attempt (a quiz pays once; no retake after a pass)
 *   poll               poll_responses.submitted_at               the participation reward (poll:<id>)
 *
 * Deduplication: an award paid FOR a badge, achievement, challenge, quiz or
 * poll (ledger source_type badge / achievement / challenge / quiz / poll,
 * entry award) is shown on that item, not again as an "xp" row. Reversals,
 * deductions and manual adjustments are always their own rows.
 *
 * Tenant scope: every table carries its OWN tenant predicate - the activity
 * row, and each object it references (badge, achievement, challenge, quiz,
 * poll, reward ledger entry). An inconsistent row pointing at another
 * tenant's object therefore never resolves that tenant's metadata (M9B2).
 *
 * Every branch is portable SQL; rows from both clocks are ordered on the
 * LMS-local basis (DatabaseClock), newest first; within the same second the
 * later stage of an action first (stage 1: a revoke, a challenge completion,
 * a level-up - after the grant / join / reward it follows), then kind, then id.
 * Counting, filtering, searching and paging happen in the database.
 */
final class ActivityRepository
{
    /** Ledger source types whose AWARD rows are shown on their domain item. */
    public const ATTACHED_SOURCES = ['badge', 'achievement', 'challenge', 'quiz', 'poll'];
    public const KINDS = ['xp', 'badge', 'badge_revoked', 'achievement', 'achievement_revoked', 'level', 'challenge_joined', 'challenge', 'quiz', 'poll'];

    private Db $db;
    private DatabaseClock $clock;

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
     * Activity rows, newest first.
     *
     * @param ?int $userId one learner, or null = every learner of the tenant
     * @param ?list<string> $kinds only these kinds (null = all)
     * @return list<array{kind: string, ref: int, user_id: int, at: string, clock: string, xp: int, subject: string, tag: string, tag2: string, num: int}>
     */
    public function page(?int $userId, ?array $kinds, bool $xpOnly, string $search, int $limit, int $offset): array
    {
        [$from, $where, $params] = $this->query($userId, $kinds, $xpOnly, $search);
        return array_map([self::class, 'row'], $this->db->select('SELECT u.*' . $from . $where . ' ORDER BY u.sort_at DESC, u.stage DESC, u.kind, u.ref DESC', $params, $limit, $offset));
    }

    public function count(?int $userId, ?array $kinds, bool $xpOnly, string $search): int
    {
        [$from, $where, $params] = $this->query($userId, $kinds, $xpOnly, $search);
        return (int)$this->db->scalar('SELECT COUNT(*) AS n' . $from . $where, $params);
    }

    /**
     * The latest $limit rows of the whole tenant: each branch fetches only
     * its own latest $limit (indexed by tenant and time), merged here - a
     * bounded window instead of sorting the tenant's full history.
     */
    public function recent(int $limit): array
    {
        $rows = [];
        foreach ($this->branches(null) as [$sql, $params]) {
            foreach ($this->db->select('SELECT b.* FROM (' . $sql . ') b WHERE b.ref > 0 ORDER BY b.sort_at DESC, b.ref DESC', $params, $limit) as $r) {
                $rows[] = $r;
            }
        }
        usort($rows, static fn($a, $b) => [(string)$b['sort_at'], (int)$b['stage'], $a['kind'], (int)$b['ref']] <=> [(string)$a['sort_at'], (int)$a['stage'], $b['kind'], (int)$a['ref']]);
        return array_map([self::class, 'row'], array_slice($rows, 0, $limit));
    }

    /** @return array{0: string, 1: string, 2: array} FROM (union) u, WHERE, params */
    private function query(?int $userId, ?array $kinds, bool $xpOnly, string $search): array
    {
        $sql = [];
        $params = [];
        foreach ($this->branches($userId) as [$branch, $p]) {
            $sql[] = $branch;
            $params += $p;
        }
        $where = ' WHERE u.ref > 0';
        if ($kinds !== null) {
            $kinds = array_values(array_intersect($kinds, self::KINDS));
            $where .= ' AND u.kind IN (:kinds)';
            $params['kinds'] = SqlValue::stringList($kinds === [] ? ['none'] : $kinds);
        }
        if ($xpOnly) {
            $where .= ' AND u.xp <> 0';
        }
        if ($search !== '') {
            $where .= ' AND u.subject LIKE :q ESCAPE :esc';
            $params['q'] = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $params['esc'] = '!';
        }
        return [' FROM (' . implode(' UNION ALL ', $sql) . ') u', $where, $params];
    }

    /**
     * Each learner's latest activity in [$fromLocal, $toLocal) - the Reports
     * Engagement "Last activity" (M9B2) - as a grouped derived table
     * (user_id, at), at on the LMS-local basis. The same sources and time
     * columns as the branches below (ledger rows not attached to an item,
     * badge grants / revokes, achievement unlocks / revokes, level-ups,
     * challenge joins / completions, completed quiz attempts, poll
     * responses - each with its item, every table tenant-scoped), timestamps
     * only, EXCEPT anonymous poll responses: a
     * learner-level report never dates an anonymous answer (its attached
     * reward is not an "xp" row either). $only limits it to those learners.
     *
     * @return array{0: string, 1: array}
     */
    public function latestPerLearner(\DateTimeImmutable $fromLocal, \DateTimeImmutable $toLocal, ?array $only): array
    {
        $ledgerAt = $this->clock->localSortExpression('l.created_at');
        $noteAt = $this->clock->localSortExpression('n.created_at');
        $u = static fn(string $alias): string => $only === null ? '' : ' AND ' . $alias . '.user_id IN (:lpids)';
        $sql = '(SELECT a.user_id AS user_id, MAX(a.at) AS at FROM ('
            . 'SELECT l.user_id AS user_id, ' . $ledgerAt . ' AS at FROM {xp_ledger} l WHERE {tenant:l} AND (l.entry_type <> :lpaw OR l.source_type NOT IN (:lpatt))' . $u('l')
            . ' UNION ALL SELECT ub.user_id, ub.awarded_at FROM {user_badges} ub JOIN {badges} b ON b.id = ub.badge_id AND {tenant:b} WHERE {tenant:ub}' . $u('ub')
            . ' UNION ALL SELECT ub.user_id, ub.revoked_at FROM {user_badges} ub JOIN {badges} b ON b.id = ub.badge_id AND {tenant:b} WHERE {tenant:ub} AND ub.revoked_at IS NOT NULL' . $u('ub')
            . ' UNION ALL SELECT ua.user_id, ua.unlocked_at FROM {user_achievements} ua JOIN {achievements} a ON a.id = ua.achievement_id AND {tenant:a} WHERE {tenant:ua} AND ua.unlocked_at IS NOT NULL' . $u('ua')
            . ' UNION ALL SELECT ua.user_id, ua.revoked_at FROM {user_achievements} ua JOIN {achievements} a ON a.id = ua.achievement_id AND {tenant:a} WHERE {tenant:ua} AND ua.revoked_at IS NOT NULL' . $u('ua')
            . ' UNION ALL SELECT n.user_id, ' . $noteAt . ' FROM {notifications} n WHERE {tenant:n} AND n.kind = :lplv' . $u('n')
            . ' UNION ALL SELECT p.user_id, p.joined_at FROM {challenge_participants} p JOIN {challenges} c ON c.id = p.challenge_id AND {tenant:c} WHERE {tenant:p}' . $u('p')
            . ' UNION ALL SELECT p.user_id, p.completed_at FROM {challenge_participants} p JOIN {challenges} c ON c.id = p.challenge_id AND {tenant:c} WHERE {tenant:p} AND p.completed_at IS NOT NULL' . $u('p')
            . ' UNION ALL SELECT qa.user_id, qa.submitted_at FROM {quiz_attempts} qa JOIN {quizzes} z ON z.id = qa.quiz_id AND {tenant:z} WHERE {tenant:qa} AND qa.status = :lpdone AND qa.submitted_at IS NOT NULL' . $u('qa')
            . ' UNION ALL SELECT pr.user_id, pr.submitted_at FROM {poll_responses} pr JOIN {polls} po ON po.id = pr.poll_id AND {tenant:po}'
            . ' WHERE {tenant:pr} AND po.is_anonymous = :lpnamed' . $u('pr')
            . ') a WHERE a.at >= :lpf AND a.at < :lpt GROUP BY a.user_id)';
        $params = ['lpaw' => 'award', 'lpatt' => SqlValue::stringList(self::ATTACHED_SOURCES), 'lplv' => 'level_up', 'lpdone' => QuizRepository::COMPLETED,
            'lpnamed' => 0, 'lpf' => SqlValue::dateTime($fromLocal), 'lpt' => SqlValue::dateTime($toLocal)];
        if ($only !== null) {
            $params['lpids'] = SqlValue::intList($only === [] ? [0] : $only);
        }
        return [$sql, $params];
    }

    /**
     * The source branches: each yields (kind, ref, user_id, sort_at, at_raw,
     * clock, xp, subject, tag, tag2, num).
     *
     * @return list<array{0: string, 1: array}>
     */
    private function branches(?int $userId): array
    {
        $db = 'db';
        $local = 'local';
        $user = static fn(string $alias, string $p): string => $userId === null ? '' : ' AND ' . $alias . '.user_id = :' . $p;
        $u = static fn(string $p): array => $userId === null ? [] : [$p => $userId];
        $ledgerAt = $this->clock->localSortExpression('l.created_at');
        $noteAt = $this->clock->localSortExpression('n.created_at');
        $sum = static fn(string $p, string $source, string $idColumn, string $userColumn): string =>
            '(SELECT COALESCE(SUM(x.applied_amount), 0) FROM {xp_ledger} x WHERE ' . '{tenant:x}' . ' AND x.user_id = ' . $userColumn
            . ' AND x.entry_type = :' . $p . 'a AND x.source_type = :' . $p . 's AND x.source_ref = CONCAT(:' . $p . 'r, ' . $idColumn . '))';
        $sumParams = static fn(string $p, string $source): array => [$p . 'a' => 'award', $p . 's' => $source, $p . 'r' => $source . ':'];

        return [
            ['SELECT :k1 AS kind, l.id AS ref, l.user_id AS user_id, ' . $ledgerAt . ' AS sort_at, l.created_at AS at_raw, :c1 AS clock, l.applied_amount AS xp,'
                . ' COALESCE(l.description, :e1) AS subject, l.entry_type AS tag, COALESCE(l.event_name, :e1b) AS tag2, COALESCE(l.reversal_of_id, 0) AS num, 0 AS stage'
                . ' FROM {xp_ledger} l WHERE {tenant:l}' . $user('l', 'u1') . ' AND (l.entry_type <> :aw1 OR l.source_type NOT IN (:att1))',
                ['k1' => 'xp', 'c1' => $db, 'e1' => '', 'e1b' => '', 'aw1' => 'award', 'att1' => SqlValue::stringList(self::ATTACHED_SOURCES)] + $u('u1')],
            ['SELECT :k2 AS kind, ub.id AS ref, ub.user_id AS user_id, ub.awarded_at AS sort_at, ub.awarded_at AS at_raw, :c2 AS clock, COALESCE(lb.applied_amount, 0) AS xp,'
                . ' b.name AS subject, :t2 AS tag, COALESCE(b.icon, :t2b) AS tag2, 0 AS num, 0 AS stage'
                . ' FROM {user_badges} ub JOIN {badges} b ON b.id = ub.badge_id AND {tenant:b} LEFT JOIN {xp_ledger} lb ON lb.id = ub.ledger_id AND {tenant:lb} WHERE {tenant:ub}' . $user('ub', 'u2'),
                ['k2' => 'badge', 'c2' => $local, 't2' => '', 't2b' => 'award'] + $u('u2')],
            ['SELECT :k3 AS kind, ub.id AS ref, ub.user_id AS user_id, ub.revoked_at AS sort_at, ub.revoked_at AS at_raw, :c3 AS clock, 0 AS xp,'
                . ' b.name AS subject, :t3 AS tag, COALESCE(b.icon, :t3b) AS tag2, 0 AS num, 1 AS stage'
                . ' FROM {user_badges} ub JOIN {badges} b ON b.id = ub.badge_id AND {tenant:b} WHERE {tenant:ub} AND ub.revoked_at IS NOT NULL' . $user('ub', 'u3'),
                ['k3' => 'badge_revoked', 'c3' => $local, 't3' => '', 't3b' => 'award'] + $u('u3')],
            ['SELECT :k4 AS kind, ua.id AS ref, ua.user_id AS user_id, ua.unlocked_at AS sort_at, ua.unlocked_at AS at_raw, :c4 AS clock, COALESCE(la.applied_amount, 0) AS xp,'
                . ' a.name AS subject, :t4 AS tag, COALESCE(a.icon, :t4b) AS tag2, 0 AS num, 0 AS stage'
                . ' FROM {user_achievements} ua JOIN {achievements} a ON a.id = ua.achievement_id AND {tenant:a} LEFT JOIN {xp_ledger} la ON la.id = ua.ledger_id AND {tenant:la}'
                . ' WHERE {tenant:ua} AND ua.unlocked_at IS NOT NULL' . $user('ua', 'u4'),
                ['k4' => 'achievement', 'c4' => $local, 't4' => '', 't4b' => 'trophy'] + $u('u4')],
            ['SELECT :k5 AS kind, ua.id AS ref, ua.user_id AS user_id, ua.revoked_at AS sort_at, ua.revoked_at AS at_raw, :c5 AS clock, 0 AS xp,'
                . ' a.name AS subject, :t5 AS tag, COALESCE(a.icon, :t5b) AS tag2, 0 AS num, 1 AS stage'
                . ' FROM {user_achievements} ua JOIN {achievements} a ON a.id = ua.achievement_id AND {tenant:a} WHERE {tenant:ua} AND ua.revoked_at IS NOT NULL' . $user('ua', 'u5'),
                ['k5' => 'achievement_revoked', 'c5' => $local, 't5' => '', 't5b' => 'trophy'] + $u('u5')],
            ['SELECT :k6 AS kind, n.id AS ref, n.user_id AS user_id, ' . $noteAt . ' AS sort_at, n.created_at AS at_raw, :c6 AS clock, 0 AS xp,'
                . ' COALESCE(n.payload_json, :e6) AS subject, :t6 AS tag, :t6b AS tag2, 0 AS num, 1 AS stage'
                . ' FROM {notifications} n WHERE {tenant:n} AND n.kind = :lv6' . $user('n', 'u6'),
                ['k6' => 'level', 'c6' => $db, 'e6' => '', 't6' => '', 't6b' => '', 'lv6' => 'level_up'] + $u('u6')],
            ['SELECT :k7 AS kind, p.id AS ref, p.user_id AS user_id, p.joined_at AS sort_at, p.joined_at AS at_raw, :c7 AS clock, 0 AS xp,'
                . ' c.title AS subject, :t7 AS tag, :t7b AS tag2, 0 AS num, 0 AS stage'
                . ' FROM {challenge_participants} p JOIN {challenges} c ON c.id = p.challenge_id AND {tenant:c} WHERE {tenant:p}' . $user('p', 'u7'),
                ['k7' => 'challenge_joined', 'c7' => $local, 't7' => '', 't7b' => ''] + $u('u7')],
            ['SELECT :k8 AS kind, p.id AS ref, p.user_id AS user_id, p.completed_at AS sort_at, p.completed_at AS at_raw, :c8 AS clock, ' . $sum('s8', 'challenge', 'p.challenge_id', 'p.user_id') . ' AS xp,'
                . ' c.title AS subject, :t8 AS tag, :t8b AS tag2, 0 AS num, 1 AS stage'
                . ' FROM {challenge_participants} p JOIN {challenges} c ON c.id = p.challenge_id AND {tenant:c} WHERE {tenant:p} AND p.completed_at IS NOT NULL' . $user('p', 'u8'),
                ['k8' => 'challenge', 'c8' => $local, 't8' => '', 't8b' => ''] + $sumParams('s8', 'challenge') + $u('u8')],
            ['SELECT :k9 AS kind, qa.id AS ref, qa.user_id AS user_id, qa.submitted_at AS sort_at, qa.submitted_at AS at_raw, :c9 AS clock,'
                . ' CASE WHEN qa.passed = 1 THEN ' . $sum('s9', 'quiz', 'qa.quiz_id', 'qa.user_id') . ' ELSE 0 END AS xp,'
                . ' q.title AS subject, CASE WHEN qa.passed = 1 THEN :t9p ELSE :t9f END AS tag, :t9b AS tag2, COALESCE(qa.score_pct, 0) AS num, 0 AS stage'
                . ' FROM {quiz_attempts} qa JOIN {quizzes} q ON q.id = qa.quiz_id AND {tenant:q} WHERE {tenant:qa} AND qa.status = :st9 AND qa.submitted_at IS NOT NULL' . $user('qa', 'u9'),
                ['k9' => 'quiz', 'c9' => $local, 't9p' => 'passed', 't9f' => 'completed', 't9b' => '', 'st9' => QuizRepository::COMPLETED] + $sumParams('s9', 'quiz') + $u('u9')],
            ['SELECT :k10 AS kind, pr.id AS ref, pr.user_id AS user_id, pr.submitted_at AS sort_at, pr.submitted_at AS at_raw, :c10 AS clock, ' . $sum('s10', 'poll', 'pr.poll_id', 'pr.user_id') . ' AS xp,'
                . ' po.question AS subject, CASE WHEN po.is_anonymous = 1 THEN :t10a ELSE :t10n END AS tag, :t10b AS tag2, 0 AS num, 0 AS stage'
                . ' FROM {poll_responses} pr JOIN {polls} po ON po.id = pr.poll_id AND {tenant:po} WHERE {tenant:pr}' . $user('pr', 'u10'),
                ['k10' => 'poll', 'c10' => $local, 't10a' => 'anonymous', 't10n' => '', 't10b' => ''] + $sumParams('s10', 'poll') + $u('u10')],
        ];
    }

    private static function row(array $r): array
    {
        return [
            'kind' => (string)$r['kind'], 'ref' => (int)$r['ref'], 'user_id' => (int)$r['user_id'],
            'at' => substr((string)$r['at_raw'], 0, 19), 'clock' => (string)$r['clock'], 'xp' => (int)$r['xp'],
            'subject' => (string)$r['subject'], 'tag' => (string)$r['tag'], 'tag2' => (string)$r['tag2'], 'num' => (int)$r['num'],
        ];
    }
}
