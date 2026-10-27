<?php

namespace Plugin\Gamification\Reports;

use Plugin\Gamification\Infrastructure\SqlValue;
use Plugin\Gamification\Repositories\LeaderboardRepository;

/**
 * Leaderboard (M9B1): the CURRENT standings of the M7 board - the same
 * metric, eligibility and competition ranking as the Leaderboards page
 * (LeaderboardRepository::boardTable / rankMap): all time ranks on the
 * current balance, this month / this week on the net applied XP of that
 * period. Ranks are counted over the whole board (one grouped COUNT, no
 * window functions), so a name search narrows the rows but never renumbers
 * them (1, 2, 2, 4). No historical ranking: past
 * ranks are not persisted and are not reconstructed.
 *
 *   Badges   badges currently held (distinct, not revoked) - as on the
 *            Leaderboards page
 *   Learner  the learner's real name (admin report)
 *   Current streak   the effective current streak today (S5: the cached
 *            summaries, StreakSql - only while current for the qualifying
 *            mode). Sorting by it reorders the rows; the rank stays the
 *            XP rank.
 */
final class LeaderboardReport implements ReportProvider
{
    public const CHUNK = 500;

    private ReportCatalog $catalog;
    private LeaderboardRepository $board;
    /** @var array<int, int> metric => rank on the whole board, read once per page / export */
    private array $ranks = [];

    public function __construct(ReportCatalog $catalog)
    {
        $this->catalog = $catalog;
        $this->board = new LeaderboardRepository($catalog->db());
    }

    public function count(array $p): int
    {
        [$sql, $params] = $this->query($p, null);
        return (int)$this->catalog->db()->scalar('SELECT COUNT(*) AS n' . $sql, $params);
    }

    public function page(array $p, int $limit, int $offset): array
    {
        $this->ranks = $this->board->rankMap($this->window($p));
        [$sql, $params] = $this->query($p, null);
        return array_map([$this, 'row'], $this->catalog->db()->select('SELECT ' . $this->columns() . $sql . ' ORDER BY ' . $this->order($p), $params + $this->streakParams(), $limit, $offset));
    }

    public function export(array $p): iterable
    {
        $this->ranks = $this->board->rankMap($this->window($p));
        [$sql, $params] = $this->query($p, null);
        $snapshot = new KeySnapshot();
        $this->catalog->db()->selectEach('SELECT r.user_id AS id' . $sql . ' ORDER BY ' . $this->order($p), $params + ($this->sortsByStreak($p) ? $this->streakParams() : []), static function (array $row) use ($snapshot): void {
            $snapshot->add((int)$row['id']);
        });
        for ($offset = 0, $total = $snapshot->size(); $offset < $total; $offset += self::CHUNK) {
            $ids = array_column($snapshot->slice($offset, self::CHUNK), 1);
            [$chunkSql, $chunkParams] = $this->query($p, $ids);
            $rows = [];
            foreach ($this->catalog->db()->select('SELECT ' . $this->columns() . $chunkSql, $chunkParams + $this->streakParams()) as $r) {
                $rows[(int)$r['user_id']] = $r;
            }
            foreach ($ids as $id) {
                if (isset($rows[$id])) {
                    yield $this->row($rows[$id]);
                }
            }
        }
    }

    private const COLUMNS = 'r.user_id AS user_id, r.xp AS xp, u.firstname AS firstname, u.lastname AS lastname, lv.level_number AS level_number, COALESCE(hb.n, 0) AS badges';

    /** The columns, with the effective streak while shown and current (alias s: tenant-scoped user_state). */
    private function columns(): string
    {
        $streak = $this->catalog->streakSql('s', 'lbs');
        return self::COLUMNS . ($streak === null ? '' : ', ' . $streak[0] . ' AS streak');
    }

    private function streakParams(): array
    {
        return $this->catalog->streakSql('s', 'lbs')[2] ?? [];
    }

    private function sortsByStreak(array $p): bool
    {
        return $p['sort'] === 'streak' && $this->catalog->streakSql('s', 'lbs') !== null;
    }

    private function window(array $p): ?array
    {
        return $this->catalog->window($p['filters']['period'] ?? 'all');
    }

    private function query(array $p, ?array $ids): array
    {
        [$ranked, $params] = $this->board->boardTable($this->window($p));
        $sql = ' FROM ' . $ranked . ' r JOIN {core_user} u ON u.idst = r.user_id'
            . ' LEFT JOIN {user_state} s ON s.user_id = r.user_id AND {tenant:s} LEFT JOIN {levels} lv ON lv.id = s.level_id AND {tenant:lv}'
            . ' LEFT JOIN (SELECT ub.user_id AS user_id, COUNT(DISTINCT ub.badge_id) AS n FROM {user_badges} ub JOIN {badges} bb ON bb.id = ub.badge_id AND {tenant:bb} WHERE {tenant:ub} AND ub.revoked_at IS NULL'
            . ($ids === null ? '' : ' AND ub.user_id IN (:lbids1)') . ' GROUP BY ub.user_id) hb ON hb.user_id = r.user_id'
            . ' WHERE r.user_id > 0';
        if ($ids !== null) {
            $list = SqlValue::intList($ids === [] ? [0] : $ids);
            $sql .= ' AND r.user_id IN (:lbids)';
            $params += ['lbids' => $list, 'lbids1' => $list];
        }
        if ($p['q'] !== '') {
            $like = '%' . strtr($p['q'], ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $sql .= ' AND (u.firstname LIKE :lq1 ESCAPE :lx1 OR u.lastname LIKE :lq2 ESCAPE :lx2 OR CONCAT(COALESCE(u.firstname, :lsp0), :lsp, COALESCE(u.lastname, :lsp1)) LIKE :lq3 ESCAPE :lx3)';
            $params += ['lq1' => $like, 'lq2' => $like, 'lq3' => $like, 'lx1' => '!', 'lx2' => '!', 'lx3' => '!', 'lsp' => ' ', 'lsp0' => '', 'lsp1' => ''];
        }
        return [$sql, $params];
    }

    /** ORDER BY of a whitelisted column; ties in board order (metric descending, then user id - as M7). */
    private function order(array $p): string
    {
        $dir = $p['dir'] === 'desc' ? 'DESC' : 'ASC';
        $board = 'r.xp DESC, r.user_id';
        switch ($p['sort']) {
            case 'streak':
                // Effective streak, sorted in the database before paging; ties in board order. Ranks are unchanged.
                if ($this->sortsByStreak($p)) {
                    return $this->catalog->streakSql('s', 'lbs')[0] . ' ' . $dir . ', ' . $board;
                }
                break;
            case 'learner':
                return 'u.firstname ' . $dir . ', u.lastname ' . $dir . ', ' . $board;
            case 'level':
                return 'CASE WHEN lv.level_number IS NULL THEN 1 ELSE 0 END, lv.level_number ' . $dir . ', ' . $board;
            case 'xp':
                return 'r.xp ' . $dir . ', ' . $board;
            case 'badges':
                return 'COALESCE(hb.n, 0) ' . $dir . ', ' . $board;
        }
        return $dir === 'ASC' ? $board : 'r.xp ASC, r.user_id DESC'; // rank order is board order
    }

    private function row(array $r): array
    {
        $name = ReportCatalog::displayName((string)($r['firstname'] ?? ''), (string)($r['lastname'] ?? ''), true);
        return [
            'learner_id' => (int)$r['user_id'], 'learner' => $name, 'initials' => ReportCatalog::initials($name),
            'rank' => $this->ranks[(int)$r['xp']] ?? null, 'level' => $r['level_number'] === null ? null : (int)$r['level_number'],
            'xp' => (int)$r['xp'], 'badges' => (int)$r['badges'], 'streak' => isset($r['streak']) ? (int)$r['streak'] : null,
        ];
    }
}
