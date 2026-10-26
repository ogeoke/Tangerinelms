<?php

namespace Plugin\Gamification\Reports;

use Plugin\Gamification\Infrastructure\SqlValue;
use Plugin\Gamification\Repositories\LeaderboardRepository;

/**
 * Learner Summary (M9B1): one row per eligible learner of the tenant - the
 * Learners directory's population and search (M8a: every core_user of the
 * tenant except /Anonymous, suspended and zero-XP learners included).
 *
 *   Rank          M7 competition rank on the all-time board (current XP,
 *                 ties share: 1, 2, 2, 4) - LeaderboardRepository's board
 *                 and rank map (one grouped COUNT, no window functions);
 *                 learners not on the board (0 XP, suspended) have none -
 *                 shown as "—"
 *   Level         current level (user_state.level_id; no state row = the
 *                 level of a 0 balance) - never a highest-ever level
 *   Current XP    the current balance, user_state.xp_total
 *   Badges earned historical grants, revoked included
 *   Achievements earned  historical unlocks, revoked included
 *   Challenges    challenges completed in the date range
 *   Quizzes       quizzes with a passing completed attempt in the range
 *   Polls         named (non-anonymous) polls answered in the range -
 *                 anonymous-poll participation is never attributed to a
 *                 learner
 *   Current / Longest streak   the effective current streak today and the
 *                 longest run (S5: the cached summaries, StreakSql - only
 *                 while current for the qualifying mode; otherwise the
 *                 columns read "Updating" and cannot be sorted)
 *
 * Every figure is computed set-based in the database (grouped derived
 * tables joined to the directory; the board joined for eligibility, the
 * ranks from one grouped query per page / export) - no per-learner queries. Badges / Achievements earned are
 * all-time; the date range applies to Challenges / Quizzes / Polls.
 */
final class LearnerSummaryReport implements ReportProvider
{
    public const CHUNK = 500;

    private ReportCatalog $catalog;
    private LeaderboardRepository $board;
    /** @var array<int, int> current XP => rank (the all-time board), read once per page / export */
    private array $ranks = [];

    public function __construct(ReportCatalog $catalog)
    {
        $this->catalog = $catalog;
        $this->board = new LeaderboardRepository($catalog->db());
    }

    public function count(array $p): int
    {
        [$sql, $params] = $this->base($p);
        return (int)($this->catalog->directory()->scopedSelect('SELECT COUNT(*) AS n' . $sql, $params)[0]['n'] ?? 0);
    }

    public function page(array $p, int $limit, int $offset): array
    {
        $this->ranks = $this->board->rankMap(null);
        [$sql, $params] = $this->full($p, null);
        return array_map([$this, 'row'], $this->catalog->directory()->scopedSelect('SELECT ' . $this->columns() . $sql . ' ORDER BY ' . $this->order($p), $params + $this->streakParams(), $limit, $offset));
    }

    public function export(array $p): iterable
    {
        $this->ranks = $this->board->rankMap(null);
        [$sql, $params] = $this->full($p, null);
        $snapshot = new KeySnapshot();
        $this->catalog->directory()->scopedEach('SELECT u.idst AS id' . $sql . ' ORDER BY ' . $this->order($p), $params + ($this->sortsByStreak($p) ? $this->streakParams() : []), static function (array $r) use ($snapshot): void {
            $snapshot->add((int)$r['id']);
        });
        for ($offset = 0, $total = $snapshot->size(); $offset < $total; $offset += self::CHUNK) {
            $ids = array_column($snapshot->slice($offset, self::CHUNK), 1);
            [$chunkSql, $chunkParams] = $this->full($p, $ids);
            $rows = [];
            foreach ($this->catalog->directory()->scopedSelect('SELECT ' . $this->columns() . $chunkSql, $chunkParams + $this->streakParams()) as $r) {
                $rows[(int)$r['id']] = $r;
            }
            foreach ($ids as $id) {
                if (isset($rows[$id])) {
                    yield $this->row($rows[$id]);
                }
            }
        }
    }

    private const COLUMNS = 'u.idst AS id, u.firstname AS firstname, u.lastname AS lastname, COALESCE(s.xp_total, 0) AS xp, rk.user_id AS ranked, rk.xp AS board_xp,'
        . ' COALESCE(lv.level_number, bl.level_number) AS level_number, COALESCE(bd.n, 0) AS badges, COALESCE(ac.n, 0) AS achievements,'
        . ' COALESCE(ch.n, 0) AS challenges, COALESCE(qz.n, 0) AS quizzes, COALESCE(po.n, 0) AS polls';

    /** The columns, with the streak figures while they are shown and current (alias s: the directory's tenant-scoped user_state). */
    private function columns(): string
    {
        $streak = $this->catalog->streakSql('s', 'lss');
        return self::COLUMNS . ($streak === null ? '' : ', ' . $streak[0] . ' AS streak, ' . $streak[1] . ' AS longest_streak');
    }

    private function streakParams(): array
    {
        return $this->catalog->streakSql('s', 'lss')[2] ?? [];
    }

    private function sortsByStreak(array $p): bool
    {
        return in_array($p['sort'], ['streak', 'longest_streak'], true) && $this->catalog->streakSql('s', 'lss') !== null;
    }

    /** The directory's FROM / WHERE with the report's filters. */
    private function base(array $p): array
    {
        $f = $p['filters'];
        $status = ($f['status'] ?? '') === '' ? null : $f['status'] === 'Active';
        return $this->catalog->directory()->reportQuery($p['q'], ($f['level'] ?? '') === '' ? null : (int)$f['level'], $this->catalog->baseLevelId(),
            ($f['learner'] ?? '') === '' ? null : (int)$f['learner'], $status);
    }

    /**
     * The base plus the figures' joins. $ids (an export chunk) limits the
     * rows and every grouped table to those learners.
     */
    private function full(array $p, ?array $ids): array
    {
        [$sql, $params] = $this->base($p);
        $range = ReportCatalog::range($p);
        [$ranked, $rankParams] = $this->board->boardTable(null);
        $only = static fn(string $alias, string $name): string => $ids === null ? '' : ' AND ' . $alias . '.user_id IN (:' . $name . ')';
        $base = $this->catalog->baseLevelId();
        $joins = ($base === null ? ' LEFT JOIN {levels} bl ON bl.id < 0 AND {tenant:bl}' : ' LEFT JOIN {levels} bl ON bl.id = :lsbase AND {tenant:bl} AND s.user_id IS NULL')
            . ' LEFT JOIN ' . $ranked . ' rk ON rk.user_id = u.idst'
            . ' LEFT JOIN (SELECT ub.user_id AS user_id, COUNT(*) AS n FROM {user_badges} ub JOIN {badges} bb ON bb.id = ub.badge_id AND {tenant:bb} WHERE {tenant:ub}' . $only('ub', 'lsids1') . ' GROUP BY ub.user_id) bd ON bd.user_id = u.idst'
            . ' LEFT JOIN (SELECT ua.user_id AS user_id, COUNT(*) AS n FROM {user_achievements} ua JOIN {achievements} aa ON aa.id = ua.achievement_id AND {tenant:aa} WHERE {tenant:ua} AND ua.unlocked_at IS NOT NULL' . $only('ua', 'lsids2') . ' GROUP BY ua.user_id) ac ON ac.user_id = u.idst';
        [$ch, $chParams] = Figures::challengesCompleted('lsc', $range, $ids);
        [$qz, $qzParams] = Figures::quizzesPassed('lsq', $range, $ids);
        [$po, $poParams] = Figures::namedPolls('lsp', $range, $ids);
        $joins .= ' LEFT JOIN ' . $ch . ' ch ON ch.user_id = u.idst LEFT JOIN ' . $qz . ' qz ON qz.user_id = u.idst LEFT JOIN ' . $po . ' po ON po.user_id = u.idst';
        $sql = preg_replace('/ WHERE /', $joins . ' WHERE ', $sql, 1);
        $params += $rankParams + $chParams + $qzParams + $poParams + ($base === null ? [] : ['lsbase' => $base]);
        if ($ids !== null) {
            $list = SqlValue::intList($ids === [] ? [0] : $ids);
            $sql .= ' AND u.idst IN (:lsids)';
            $params += ['lsids' => $list, 'lsids1' => $list, 'lsids2' => $list];
        }
        return [$sql, $params];
    }

    /** ORDER BY of a whitelisted column (blanks last), ties by name then id. */
    private function order(array $p): string
    {
        $dir = $p['dir'] === 'desc' ? 'DESC' : 'ASC';
        $name = 'u.firstname ' . $dir . ', u.lastname ' . $dir . ', u.idst';
        $byName = 'u.firstname, u.lastname, u.idst';
        $value = [
            'level' => 'COALESCE(lv.level_number, bl.level_number)', 'xp' => 'COALESCE(s.xp_total, 0)', 'badges' => 'COALESCE(bd.n, 0)',
            'achievements' => 'COALESCE(ac.n, 0)', 'challenges' => 'COALESCE(ch.n, 0)', 'quizzes' => 'COALESCE(qz.n, 0)', 'polls' => 'COALESCE(po.n, 0)',
        ];
        $streak = $this->catalog->streakSql('s', 'lss');
        switch ($p['sort']) {
            case 'learner':
                return $name;
            case 'streak':
            case 'longest_streak':
                // Effective streak, sorted in the database before paging; expired = 0; ties by name then id.
                if ($streak !== null) {
                    return ($p['sort'] === 'streak' ? $streak[0] : $streak[1]) . ' ' . $dir . ', ' . $byName;
                }
                break;
            case 'level':
                return 'CASE WHEN COALESCE(lv.level_number, bl.level_number) IS NULL THEN 1 ELSE 0 END, ' . $value['level'] . ' ' . $dir . ', ' . $byName;
            case 'rank':
                // Rank order = board order: XP descending, then user id (M7); learners without a rank last.
                return 'CASE WHEN rk.user_id IS NULL THEN 1 ELSE 0 END, rk.xp ' . ($dir === 'ASC' ? 'DESC' : 'ASC') . ', u.idst ' . $dir;
        }
        return isset($value[$p['sort']]) ? $value[$p['sort']] . ' ' . $dir . ', ' . $byName : 'CASE WHEN rk.user_id IS NULL THEN 1 ELSE 0 END, rk.xp DESC, u.idst';
    }

    private function row(array $r): array
    {
        $name = ReportCatalog::displayName((string)($r['firstname'] ?? ''), (string)($r['lastname'] ?? ''), true);
        return [
            'learner_id' => (int)$r['id'], 'learner' => $name, 'initials' => ReportCatalog::initials($name),
            'rank' => $r['ranked'] === null ? null : ($this->ranks[(int)$r['board_xp']] ?? null), 'level' => $r['level_number'] === null ? null : (int)$r['level_number'],
            'xp' => (int)$r['xp'], 'badges' => (int)$r['badges'], 'achievements' => (int)$r['achievements'],
            'challenges' => (int)$r['challenges'], 'quizzes' => (int)$r['quizzes'], 'polls' => (int)$r['polls'],
            'streak' => isset($r['streak']) ? (int)$r['streak'] : null, 'longest_streak' => isset($r['longest_streak']) ? (int)$r['longest_streak'] : null,
        ];
    }
}
