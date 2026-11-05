<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Infrastructure\Db;

/**
 * The admin Learners directory (M8a): the Tangerine365 users of the Db's tenant,
 * read from core_user, with their persisted gamification state.
 *
 * Eligible (documented in the plan, M8a): every core_user row of the tenant
 * (tenant column where Tangerine365 has one; IS NULL for Enterprise) except Tangerine365's
 * system user "/Anonymous" - learners with no XP yet included (they have no
 * user_state row). A deleted Tangerine365 user has no core_user row and is absent.
 *
 * Status (core_user.valid, Tangerine365's suspension flag - lib.aclmanager.php
 * suspendUser() sets 0, recoverUser() sets 1; Tangerine365User refuses a sign-in
 * unless it is 1): 1 = active, anything else = inactive. Installs without
 * the column read as active.
 *
 * Level: user_state.level_id (kept by RewardEngine / the level
 * recalculation, as on the leaderboard); a learner without a state row has
 * the level of a 0 balance ($baseLevelId, the caller's ladder).
 *
 * Search (first / last / "first last" / e-mail / username), the level
 * filter, the order (name, then id) and paging run in the database.
 */
final class LearnerDirectoryRepository
{
    public const SYSTEM_USER = '/Anonymous';

    private Db $db;
    private array $columns = [];

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    /**
     * @param ?int $levelId only learners at this level (null = all)
     * @param ?int $baseLevelId the level of a 0 balance (learners without a state row)
     * @return list<array{id: int, firstname: string, lastname: string, username: string, email: string, active: bool, last_enter: ?string, xp: int, level_id: ?int}>
     */
    public function page(string $search, ?int $levelId, ?int $baseLevelId, int $limit, int $offset): array
    {
        [$sql, $params] = $this->query($search, $levelId, $baseLevelId, null);
        return array_map([$this, 'row'], $this->scoped('SELECT ' . $this->select() . $sql . ' ORDER BY u.firstname, u.lastname, u.idst', $params, $limit, $offset));
    }

    public function count(string $search, ?int $levelId, ?int $baseLevelId): int
    {
        [$sql, $params] = $this->query($search, $levelId, $baseLevelId, null);
        return (int)($this->scoped('SELECT COUNT(*) AS n' . $sql, $params)[0]['n'] ?? 0);
    }

    /** One eligible learner of this tenant, or null (unknown, another tenant's, or the system user). */
    public function find(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }
        [$sql, $params] = $this->query('', null, null, $userId);
        $rows = $this->scoped('SELECT ' . $this->select() . $sql . ' ORDER BY u.idst', $params, 1);
        return $rows ? $this->row($rows[0]) : null;
    }

    /**
     * Directory totals: eligible learners, and the level numbers summed over
     * them (learners without a level count as none).
     *
     * @return array{learners: int, with_level: int, level_sum: int}
     */
    public function summary(?int $baseLevelId): array
    {
        [$sql, $params] = $this->query('', null, null, null);
        $lv = $baseLevelId === null ? 'lv.level_number' : 'COALESCE(lv.level_number, bl.level_number)';
        $base = $baseLevelId === null ? '' : ' LEFT JOIN {levels} bl ON bl.id = :base AND {tenant:bl} AND s.user_id IS NULL';
        $row = $this->scoped('SELECT COUNT(*) AS n, COUNT(' . $lv . ') AS with_level, COALESCE(SUM(' . $lv . '), 0) AS level_sum'
            . str_replace(' WHERE ', $base . ' WHERE ', $sql), $params + ($baseLevelId === null ? [] : ['base' => $baseLevelId]))[0] ?? [];
        return ['learners' => (int)($row['n'] ?? 0), 'with_level' => (int)($row['with_level'] ?? 0), 'level_sum' => (int)($row['level_sum'] ?? 0)];
    }

    /**
     * The learner's challenges (this tenant): joined / completed times are
     * LMS-local; newest first.
     *
     * @return list<array{title: string, target: int, progress: int, joined_at: string, completed_at: ?string, status: string}>
     */
    public function challengeHistory(int $userId, int $limit): array
    {
        return array_map(static fn(array $r): array => [
            'title' => (string)$r['title'], 'target' => max(1, (int)$r['target']), 'progress' => (int)$r['progress'], 'status' => (string)$r['status'],
            'joined_at' => substr((string)$r['joined_at'], 0, 19), 'completed_at' => $r['completed_at'] === null ? null : substr((string)$r['completed_at'], 0, 19),
        ], $this->db->select(
            'SELECT c.title AS title, c.target AS target, c.status AS status, p.progress AS progress, p.joined_at AS joined_at, p.completed_at AS completed_at'
            . ' FROM {challenge_participants} p JOIN {challenges} c ON c.id = p.challenge_id AND {tenant:c} WHERE {tenant:p} AND p.user_id = :u ORDER BY p.joined_at DESC, p.id DESC',
            ['u' => $userId], $limit
        ));
    }

    /**
     * The learner's gamification quizzes (this tenant), from the persisted,
     * server-scored attempts: attempts, best score, passed, last attempt.
     *
     * @return list<array{title: string, attempts: int, best_pct: ?int, passed: bool, last_at: ?string}>
     */
    public function quizHistory(int $userId, int $limit): array
    {
        return array_map(static fn(array $r): array => [
            'title' => (string)$r['title'], 'attempts' => (int)$r['attempts'], 'best_pct' => $r['best_pct'] === null ? null : (int)$r['best_pct'],
            'passed' => (int)$r['passed'] > 0, 'last_at' => $r['last_at'] === null ? null : substr((string)$r['last_at'], 0, 19),
        ], $this->db->select(
            'SELECT q.title AS title, COUNT(*) AS attempts, MAX(a.score_pct) AS best_pct, MAX(a.passed) AS passed, MAX(a.submitted_at) AS last_at'
            . ' FROM {quiz_attempts} a JOIN {quizzes} q ON q.id = a.quiz_id AND {tenant:q} WHERE {tenant:a} AND a.user_id = :u AND a.status = :done'
            . ' GROUP BY q.id, q.title ORDER BY MAX(a.submitted_at) DESC, q.id DESC',
            ['u' => $userId, 'done' => QuizRepository::COMPLETED], $limit
        ));
    }

    /**
     * The directory's FROM / WHERE for set-based readers (Reports, M9): the
     * same eligibility, tenant handling, search and level filter as page(),
     * plus the status filter ($active true = valid 1, false = suspended).
     * Aliases: u (core_user), s (user_state), lv (the state's level). Run it
     * with scopedSelect() / scopedEach(), which apply the tenant rule for
     * installs without a core_user tenant column.
     *
     * @return array{0: string, 1: array}
     */
    public function reportQuery(string $search, ?int $levelId, ?int $baseLevelId, ?int $only, ?bool $active): array
    {
        [$sql, $params] = $this->query($search, $levelId, $baseLevelId, $only);
        if ($active !== null) {
            if ($this->has('valid')) {
                $sql .= $active ? ' AND u.valid = :act' : ' AND (u.valid IS NULL OR u.valid <> :act)';
                $params['act'] = 1;
            } elseif (!$active) {
                $sql .= ' AND u.idst < 0'; // without the column every learner reads as active
            }
        }
        return [$sql, $params];
    }

    /** A directory-based query in the tenant (see scoped()). */
    public function scopedSelect(string $sql, array $params, ?int $limit = null, int $offset = 0): array
    {
        return $this->scoped($sql, $params, $limit, $offset);
    }

    /** Streams a directory-based query in the tenant row by row (bounded memory; see scoped()). */
    public function scopedEach(string $sql, array $params, callable $each): void
    {
        if (!$this->has('tenant_id') && !$this->db->scope()->isEnterprise()) {
            return;
        }
        $this->db->selectEach($sql, $params, $each);
    }

    private function has(string $column): bool
    {
        return $this->columns[$column] ??= $this->db->columnExists('core_user', $column);
    }

    private function select(): string
    {
        return 'u.idst AS id, u.firstname AS firstname, u.lastname AS lastname, u.userid AS userid'
            . ($this->has('email') ? ', u.email AS email' : '')
            . ($this->has('valid') ? ', u.valid AS valid' : '')
            . ($this->has('lastenter') ? ', u.lastenter AS lastenter' : '')
            . ', COALESCE(s.xp_total, 0) AS xp, s.level_id AS level_id, s.user_id AS state_user';
    }

    /** @return array{0: string, 1: array} FROM ... WHERE ..., params */
    private function query(string $search, ?int $levelId, ?int $baseLevelId, ?int $only): array
    {
        $sql = ' FROM {core_user} u LEFT JOIN {user_state} s ON s.user_id = u.idst AND {tenant:s} LEFT JOIN {levels} lv ON lv.id = s.level_id AND {tenant:lv}'
            . ' WHERE u.idst > 0 AND (u.userid IS NULL OR u.userid <> :sys)';
        $params = ['sys' => self::SYSTEM_USER];
        if ($this->has('tenant_id')) {
            $sql .= ' AND ' . $this->db->scope()->predicate('u');
        }
        if ($only !== null) {
            $sql .= ' AND u.idst = :only';
            $params['only'] = $only;
        }
        if ($levelId !== null) {
            $sql .= $levelId === $baseLevelId ? ' AND (s.level_id = :lvl OR s.user_id IS NULL)' : ' AND s.level_id = :lvl';
            $params['lvl'] = $levelId;
        }
        if ($search !== '') {
            $like = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $sql .= ' AND (u.firstname LIKE :q1 ESCAPE :x1 OR u.lastname LIKE :q2 ESCAPE :x2 OR CONCAT(COALESCE(u.firstname, :sp0), :sp, COALESCE(u.lastname, :sp1)) LIKE :q3 ESCAPE :x3'
                . ' OR u.userid LIKE :q4 ESCAPE :x4' . ($this->has('email') ? ' OR u.email LIKE :q5 ESCAPE :x5' : '') . ')';
            $params += ['q1' => $like, 'q2' => $like, 'q3' => $like, 'q4' => '/' . $like, 'x1' => '!', 'x2' => '!', 'x3' => '!', 'x4' => '!', 'sp' => ' ', 'sp0' => '', 'sp1' => ''];
            if ($this->has('email')) {
                $params += ['q5' => $like, 'x5' => '!'];
            }
        }
        return [$sql, $params];
    }

    /**
     * Runs a directory query in the tenant: with the core_user tenant column
     * the predicate is in the SQL; without it only the Enterprise scope can
     * read core_user (a tenant scope cannot be verified - nothing is listed).
     */
    private function scoped(string $sql, array $params, ?int $limit = null, int $offset = 0): array
    {
        if ($this->has('tenant_id')) {
            return $this->db->select($sql, $params, $limit, $offset);
        }
        if (!$this->db->scope()->isEnterprise()) {
            return [];
        }
        return $this->db->selectAcrossTenants($sql, $params, $limit, $offset); // the plugin tables keep their {tenant:...} predicates
    }

    private function row(array $r): array
    {
        return [
            'id' => (int)$r['id'], 'firstname' => trim((string)($r['firstname'] ?? '')), 'lastname' => trim((string)($r['lastname'] ?? '')),
            'username' => ltrim((string)($r['userid'] ?? ''), '/'), 'email' => trim((string)($r['email'] ?? '')),
            'active' => !array_key_exists('valid', $r) || (int)$r['valid'] === 1,
            'last_enter' => empty($r['lastenter']) || str_starts_with((string)$r['lastenter'], '0000') ? null : substr((string)$r['lastenter'], 0, 19),
            'xp' => (int)$r['xp'], 'level_id' => $r['level_id'] === null ? null : (int)$r['level_id'], 'has_state' => $r['state_user'] !== null,
        ];
    }
}
