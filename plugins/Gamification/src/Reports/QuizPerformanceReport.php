<?php

namespace Plugin\Gamification\Reports;

use Plugin\Gamification\Infrastructure\SqlValue;
use Plugin\Gamification\Repositories\QuizRepository;

/**
 * Quiz Performance (M9B2): one row per learner and quiz, aggregated over the
 * completed attempts SUBMITTED IN THE DATE RANGE only (decision P) - never
 * placed by the learner's last-ever attempt, so September's five attempts
 * stay in the September report whatever happens in October.
 *
 *   Attempts      completed attempts submitted in the range
 *   Best score    the highest server-stored score_pct among them
 *   Status        Passed if ANY of them passed (server-stored), else Failed
 *   Last attempt  the latest submitted_at among them
 *   XP earned     the quiz's own reward (pass reward + perfect bonus,
 *                 ledger rows "quiz:<id>") created in the range, net of
 *                 reversals - a quiz pays a learner once, so attempts never
 *                 multiply it; never the quiz's configured reward
 *   Pass score    the quiz's pass mark (locked once the quiz is taken)
 *
 * Only scores the server stored are read: no answers, options or keys.
 * Archived quizzes keep their history and are labelled "(archived)".
 */
final class QuizPerformanceReport implements ReportProvider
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
        $snapshot = new KeySnapshot();
        $this->catalog->db()->selectEach('SELECT g.quiz_id AS quiz_id, g.user_id AS user_id' . $sql . ' ORDER BY ' . self::order($p), $params, static function (array $r) use ($snapshot): void {
            $snapshot->add(self::key((int)$r['quiz_id'], (int)$r['user_id']));
        });
        for ($offset = 0, $total = $snapshot->size(); $offset < $total; $offset += self::CHUNK) {
            $keys = array_column($snapshot->slice($offset, self::CHUNK), 1);
            [$chunkSql, $chunkParams] = $this->query($p, $keys);
            $rows = [];
            foreach ($this->catalog->db()->select('SELECT ' . self::COLUMNS . $chunkSql, $chunkParams) as $r) {
                $rows[self::key((int)$r['quiz_id'], (int)$r['user_id'])] = $r;
            }
            foreach ($keys as $key) {
                if (isset($rows[$key])) {
                    yield $this->row($rows[$key]);
                }
            }
        }
    }

    /** One integer per (quiz, learner) for the snapshot. */
    private static function key(int $quizId, int $userId): int
    {
        return $quizId * 4294967296 + $userId;
    }

    private const COLUMNS = 'g.user_id AS user_id, g.quiz_id AS quiz_id, g.attempts AS attempts, g.best AS best, g.passed AS passed, g.last_at AS last_at,'
        . ' z.title AS quiz, z.pass_score AS pass_score, z.archived_at AS archived_at, cu.idst AS known, cu.firstname AS firstname, cu.lastname AS lastname, rw.xp AS xp';

    /** @param ?list<int> $keys an export chunk's (quiz, learner) keys */
    private function query(array $p, ?array $keys): array
    {
        $f = $p['filters'];
        $range = ReportCatalog::range($p);
        $where = ' WHERE {tenant:qa} AND qa.status = :qpdone AND qa.submitted_at >= :qpf AND qa.submitted_at < :qpt';
        $params = ['qpdone' => QuizRepository::COMPLETED, 'qpf' => SqlValue::dateTime($range->from), 'qpt' => SqlValue::dateTime($range->to)];
        if (($f['learner'] ?? '') !== '') {
            $where .= ' AND qa.user_id = :qpuser';
            $params['qpuser'] = (int)$f['learner'];
        }
        if (($f['quiz'] ?? '') !== '') {
            $where .= ' AND qa.quiz_id = :qpquiz';
            $params['qpquiz'] = (int)$f['quiz'];
        }
        if ($keys !== null) {
            // The chunk's learners and quizzes; the exact pairs are matched when hydrating.
            $where .= ' AND qa.user_id IN (:qpusers) AND qa.quiz_id IN (:qpquizzes)';
            $params['qpusers'] = SqlValue::intList(array_values(array_unique(array_map(static fn(int $k): int => $k % 4294967296, $keys))) ?: [0]);
            $params['qpquizzes'] = SqlValue::intList(array_values(array_unique(array_map(static fn(int $k): int => intdiv($k, 4294967296), $keys))) ?: [0]);
        }
        [$reward, $rewardParams] = Figures::paidReward($this->catalog->db(), 'qpr', 'quiz', $range);
        $sql = ' FROM (SELECT qa.user_id AS user_id, qa.quiz_id AS quiz_id, COUNT(*) AS attempts, MAX(qa.score_pct) AS best,'
            . ' MAX(CASE WHEN qa.passed = 1 THEN 1 ELSE 0 END) AS passed, MAX(qa.submitted_at) AS last_at FROM {quiz_attempts} qa' . $where . ' GROUP BY qa.user_id, qa.quiz_id) g'
            . ' JOIN {quizzes} z ON z.id = g.quiz_id AND {tenant:z} LEFT JOIN {core_user} cu ON cu.idst = g.user_id';
        if ($this->tenantColumn ??= $this->catalog->db()->columnExists('core_user', 'tenant_id')) {
            $sql .= ' AND ' . $this->catalog->db()->scope()->predicate('cu');
        }
        $sql .= ' LEFT JOIN ' . $reward . ' rw ON rw.user_id = g.user_id AND rw.ref = CONCAT(:qpref, g.quiz_id) WHERE g.user_id > 0';
        $params += $rewardParams + ['qpref' => 'quiz:'];
        if (($f['result'] ?? '') !== '') {
            $sql .= ' AND g.passed = :qppassed';
            $params['qppassed'] = $f['result'] === 'Passed' ? 1 : 0;
        }
        if ($p['q'] !== '') {
            $like = '%' . strtr($p['q'], ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $sql .= ' AND (cu.firstname LIKE :qq1 ESCAPE :qx1 OR cu.lastname LIKE :qq2 ESCAPE :qx2 OR CONCAT(COALESCE(cu.firstname, :qsp0), :qsp, COALESCE(cu.lastname, :qsp1)) LIKE :qq3 ESCAPE :qx3'
                . ' OR z.title LIKE :qq4 ESCAPE :qx4)';
            $params += ['qq1' => $like, 'qq2' => $like, 'qq3' => $like, 'qq4' => $like, 'qx1' => '!', 'qx2' => '!', 'qx3' => '!', 'qx4' => '!', 'qsp' => ' ', 'qsp0' => '', 'qsp1' => ''];
        }
        return [$sql, $params];
    }

    /** ORDER BY of a whitelisted column (blanks last), ties latest attempt first. */
    private static function order(array $p): string
    {
        $dir = $p['dir'] === 'asc' ? 'ASC' : 'DESC';
        $tie = 'g.last_at DESC, g.quiz_id, g.user_id';
        switch ($p['sort']) {
            case 'learner':
                return 'cu.firstname ' . $dir . ', cu.lastname ' . $dir . ', ' . $tie;
            case 'quiz':
                return 'z.title ' . $dir . ', ' . $tie;
            case 'attempts':
                return 'g.attempts ' . $dir . ', ' . $tie;
            case 'best':
                return 'CASE WHEN g.best IS NULL THEN 1 ELSE 0 END, g.best ' . $dir . ', ' . $tie;
            case 'result':
                return 'g.passed ' . $dir . ', ' . $tie;
            case 'xp':
                return 'CASE WHEN rw.xp IS NULL THEN 1 ELSE 0 END, rw.xp ' . $dir . ', ' . $tie;
        }
        return 'g.last_at ' . $dir . ', g.quiz_id, g.user_id';
    }

    private function row(array $r): array
    {
        $known = $r['known'] !== null;
        $name = ReportCatalog::displayName((string)($r['firstname'] ?? ''), (string)($r['lastname'] ?? ''), $known);
        return [
            'learner_id' => $known ? (int)$r['user_id'] : null, 'learner' => $name, 'initials' => ReportCatalog::initials($name),
            'quiz' => (string)$r['quiz'] . ($r['archived_at'] === null ? '' : ' (archived)'),
            'attempts' => (int)$r['attempts'], 'best' => $r['best'] === null ? null : (int)$r['best'], 'pass_score' => (int)$r['pass_score'],
            'result' => (int)$r['passed'] === 1 ? 'Passed' : 'Failed', 'xp' => $r['xp'] === null ? null : (int)$r['xp'],
            'last_at' => substr((string)$r['last_at'], 0, 19),
        ];
    }
}
