<?php

namespace Plugin\Gamification\Reports;

use Plugin\Gamification\Infrastructure\SqlValue;
use Plugin\Gamification\Repositories\ActivityRepository;

/**
 * Gamification Engagement (M9B2): one row per eligible learner of the
 * tenant (the Learners directory population, as Learner Summary), every
 * figure from its own authoritative source, in the date range (Figures):
 *
 *   Net XP         signed applied XP of every ledger row created in the range
 *                  (awards, manual awards, deductions, reversals) - can be
 *                  negative; not the balance, not lifetime or gross XP
 *   Courses        Tangerine365 course completions (learning_courseuser status 2,
 *                  date_complete in the range) - Tangerine365's own record, whether
 *                  or not Gamification rewarded them
 *   Badges         badge grants awarded in the range (revoked ones included)
 *   Achievements   achievement unlocks in the range (revoked ones included)
 *   Challenges     challenges completed in the range
 *   Quizzes        distinct quizzes passed in the range
 *   Polls          NAMED polls answered in the range (anonymous-poll
 *                  participation is never attributed to a learner)
 *   Last activity  the learner's latest M8a Activity item in the range
 *                  (ActivityRepository::latestPerLearner - anonymous poll
 *                  responses excluded)
 *   Current streak the effective current streak today (S5: the cached
 *                  summaries, StreakSql - only while current for the
 *                  qualifying mode; not limited by the date range)
 *
 * No figure is derived from another domain's rows. Every page / export is
 * a fixed number of grouped queries; nothing runs per learner.
 */
final class EngagementReport implements ReportProvider
{
    public const CHUNK = 500;
    /** activity_type filter => the figure it requires above 0. */
    public const ACTIVITY = ['xp' => 'nx', 'badges' => 'bd', 'challenges' => 'ch', 'quizzes' => 'qz', 'polls' => 'po'];

    private ReportCatalog $catalog;
    private ?bool $courseTenantColumn = null;

    public function __construct(ReportCatalog $catalog)
    {
        $this->catalog = $catalog;
    }

    public function count(array $p): int
    {
        [$sql, $params] = $this->full($p, null, true);
        return (int)($this->catalog->directory()->scopedSelect('SELECT COUNT(*) AS n' . $sql, $params)[0]['n'] ?? 0);
    }

    public function page(array $p, int $limit, int $offset): array
    {
        [$sql, $params] = $this->full($p, null, false);
        return array_map([$this, 'row'], $this->catalog->directory()->scopedSelect('SELECT ' . $this->columns() . $sql . ' ORDER BY ' . $this->order($p), $params + $this->streakParams(), $limit, $offset));
    }

    public function export(array $p): iterable
    {
        [$sql, $params] = $this->full($p, null, false);
        $snapshot = new KeySnapshot();
        $this->catalog->directory()->scopedEach('SELECT u.idst AS id' . $sql . ' ORDER BY ' . $this->order($p), $params + ($this->sortsByStreak($p) ? $this->streakParams() : []), static function (array $r) use ($snapshot): void {
            $snapshot->add((int)$r['id']);
        });
        for ($offset = 0, $total = $snapshot->size(); $offset < $total; $offset += self::CHUNK) {
            $ids = array_column($snapshot->slice($offset, self::CHUNK), 1);
            [$chunkSql, $chunkParams] = $this->full($p, $ids, false);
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

    private const COLUMNS = 'u.idst AS id, u.firstname AS firstname, u.lastname AS lastname, COALESCE(nx.n, 0) AS xp, COALESCE(co.n, 0) AS courses, COALESCE(bd.n, 0) AS badges,'
        . ' COALESCE(ac.n, 0) AS achievements, COALESCE(ch.n, 0) AS challenges, COALESCE(qz.n, 0) AS quizzes, COALESCE(po.n, 0) AS polls, la.at AS last_activity';

    /** The columns, with the effective streak while shown and current (alias s: the directory's tenant-scoped user_state). */
    private function columns(): string
    {
        $streak = $this->catalog->streakSql('s', 'egs');
        return self::COLUMNS . ($streak === null ? '' : ', ' . $streak[0] . ' AS streak');
    }

    private function streakParams(): array
    {
        return $this->catalog->streakSql('s', 'egs')[2] ?? [];
    }

    private function sortsByStreak(array $p): bool
    {
        return $p['sort'] === 'streak' && $this->catalog->streakSql('s', 'egs') !== null;
    }

    /**
     * The directory's FROM / WHERE plus the figures' joins. $ids (an export
     * chunk) limits rows and figures to those learners. $counting leaves out
     * the joins no filter needs.
     */
    private function full(array $p, ?array $ids, bool $counting): array
    {
        $f = $p['filters'];
        $db = $this->catalog->db();
        [$sql, $params] = $this->catalog->directory()->reportQuery($p['q'], null, null, ($f['learner'] ?? '') === '' ? null : (int)$f['learner'], null);
        $range = ReportCatalog::range($p);
        $activity = $f['activity_type'] ?? '';
        $figures = [
            'nx' => Figures::netXp($db, 'enx', $range, $ids),
            'co' => Figures::coursesCompleted($db, 'eco', $range, $ids, $this->courseTenantColumn ??= $db->columnExists('lms_course', 'tenant_id')),
            'bd' => Figures::badgesAwarded('ebd', $range, $ids),
            'ac' => Figures::achievementsUnlocked('eac', $range, $ids),
            'ch' => Figures::challengesCompleted('ech', $range, $ids),
            'qz' => Figures::quizzesPassed('eqz', $range, $ids),
            'po' => Figures::namedPolls('epo', $range, $ids),
            'la' => (new ActivityRepository($db))->latestPerLearner($range->from, $range->to, $ids),
        ];
        $joins = '';
        foreach ($figures as $alias => [$table, $tableParams]) {
            if ($counting && $alias !== (self::ACTIVITY[$activity] ?? null)) {
                continue;
            }
            $joins .= ' LEFT JOIN ' . $table . ' ' . $alias . ' ON ' . $alias . '.user_id = u.idst';
            $params += $tableParams;
        }
        $sql = preg_replace('/ WHERE /', $joins . ' WHERE ', $sql, 1);
        if (isset(self::ACTIVITY[$activity])) {
            $sql .= ' AND ' . self::ACTIVITY[$activity] . '.n > :eact';
            $params['eact'] = 0;
        }
        if ($ids !== null) {
            $sql .= ' AND u.idst IN (:eids)';
            $params['eids'] = SqlValue::intList($ids === [] ? [0] : $ids);
        }
        return [$sql, $params];
    }

    /** ORDER BY of a whitelisted column (blanks last), ties by name then id. */
    private function order(array $p): string
    {
        $dir = $p['dir'] === 'asc' ? 'ASC' : 'DESC';
        $byName = 'u.firstname, u.lastname, u.idst';
        if ($this->sortsByStreak($p)) {
            // Effective streak, sorted in the database before paging; expired = 0; ties by name then id.
            return $this->catalog->streakSql('s', 'egs')[0] . ' ' . $dir . ', ' . $byName;
        }
        $value = ['xp' => 'COALESCE(nx.n, 0)', 'courses' => 'COALESCE(co.n, 0)', 'badges' => 'COALESCE(bd.n, 0)', 'achievements' => 'COALESCE(ac.n, 0)',
            'challenges' => 'COALESCE(ch.n, 0)', 'quizzes' => 'COALESCE(qz.n, 0)', 'polls' => 'COALESCE(po.n, 0)'];
        switch ($p['sort']) {
            case 'learner':
                return 'u.firstname ' . $dir . ', u.lastname ' . $dir . ', u.idst';
            case 'last_activity':
                return 'CASE WHEN la.at IS NULL THEN 1 ELSE 0 END, la.at ' . $dir . ', ' . $byName;
        }
        return ($value[$p['sort']] ?? $value['xp']) . ' ' . $dir . ', ' . $byName;
    }

    private function row(array $r): array
    {
        $name = ReportCatalog::displayName((string)($r['firstname'] ?? ''), (string)($r['lastname'] ?? ''), true);
        return [
            'learner_id' => (int)$r['id'], 'learner' => $name, 'initials' => ReportCatalog::initials($name),
            'xp' => (int)$r['xp'], 'courses' => (int)$r['courses'], 'badges' => (int)$r['badges'], 'achievements' => (int)$r['achievements'],
            'challenges' => (int)$r['challenges'], 'quizzes' => (int)$r['quizzes'], 'polls' => (int)$r['polls'], 'streak' => isset($r['streak']) ? (int)$r['streak'] : null,
            'last_activity' => $r['last_activity'] === null ? null : substr((string)$r['last_activity'], 0, 19),
        ];
    }
}
