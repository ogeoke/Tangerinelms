<?php

namespace Plugin\Gamification\Reports;

use Plugin\Gamification\Infrastructure\SqlValue;

/**
 * Poll Participation (M9B2) - a RESPONSE reporting surface. Final privacy
 * rule: anonymous poll responses are anonymous; reward transactions remain
 * auditable (the XP ledger and the Transactions report may name who got
 * XP - this report never does for an anonymous poll).
 *
 *   Named poll      one row per response in the range: learner, poll,
 *                   "Answered", submitted, the poll reward actually paid
 *                   (ledger "poll:<id>", net of reversals)
 *   Anonymous poll  exactly ONE aggregate row per anonymous poll in scope -
 *                   never a learner row, name, id, response id, option,
 *                   rating or text. Its respondents in the range are
 *                   disclosed only from DISCLOSURE_MIN (5): "N respondents",
 *                   the latest submission date, the total reward XP. Below
 *                   it (0-4) the row says "Suppressed for privacy" and every
 *                   value is empty - no count, no date, no XP.
 *
 * What may never reveal a sub-threshold cohort:
 *   - which anonymous rows exist: decided by poll METADATA only (an
 *     anonymous, non-draft poll whose schedule overlaps the range), never
 *     by responses - so 0 and 4 respondents look the same, and the record
 *     count / pages never move with hidden respondents;
 *   - the learner filter: a learner-filtered report has NO anonymous rows
 *     (whoever the learner is);
 *   - search: matches an anonymous row by its poll question only;
 *   - sort: suppressed values are empty, ordered last, ties by poll id;
 *   - exports: the anonymous rows' values are read ONCE at export start
 *     (the snapshot pass) and reused - a cohort crossing 4 -> 5 mid-export
 *     cannot disclose anything partially. CSV, Excel and PDF all render the
 *     same suppressed rows; nothing hidden is rendered and then masked.
 */
final class PollParticipationReport implements ReportProvider
{
    public const CHUNK = 500;
    public const DISCLOSURE_MIN = 5;
    public const SUPPRESSED = 'Suppressed for privacy';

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
        return array_map([$this, 'row'], $this->catalog->db()->select('SELECT t.*' . $sql . ' ORDER BY ' . self::order($p), $params, $limit, $offset));
    }

    public function export(array $p): iterable
    {
        [$sql, $params] = $this->query($p, null);
        $snapshot = new KeySnapshot(['named', 'anonymous']);
        $anonymous = [];
        // One pass fixes the membership AND the anonymous rows' disclosed values.
        $this->catalog->db()->selectEach('SELECT t.*' . $sql . ' ORDER BY ' . self::order($p), $params, static function (array $r) use ($snapshot, &$anonymous): void {
            $snapshot->add((int)$r['ref'], (string)$r['kind']);
            if ($r['kind'] === 'anonymous') {
                $anonymous[(int)$r['ref']] = $r;
            }
        });
        for ($offset = 0, $total = $snapshot->size(); $offset < $total; $offset += self::CHUNK) {
            $keys = $snapshot->slice($offset, self::CHUNK);
            $named = array_values(array_map(static fn(array $k): int => $k[1], array_filter($keys, static fn(array $k): bool => $k[0] === 'named')));
            $rows = [];
            if ($named !== []) {
                [$chunkSql, $chunkParams] = $this->query($p, $named);
                foreach ($this->catalog->db()->select('SELECT t.*' . $chunkSql, $chunkParams) as $r) {
                    $rows[(int)$r['ref']] = $r;
                }
            }
            foreach ($keys as [$kind, $ref]) {
                if ($kind === 'anonymous') {
                    yield $this->row($anonymous[$ref]);
                } elseif (isset($rows[$ref])) {
                    yield $this->row($rows[$ref]);
                }
            }
        }
    }

    /**
     * FROM / WHERE over the union of named response rows and anonymous
     * aggregate rows. $named (an export chunk) limits the named branch to
     * those responses and drops the anonymous branch (fixed at export start).
     */
    private function query(array $p, ?array $named): array
    {
        $f = $p['filters'];
        $db = $this->catalog->db();
        $range = ReportCatalog::range($p);
        $from = SqlValue::dateTime($range->from);
        $to = SqlValue::dateTime($range->to);
        $learner = ($f['learner'] ?? '') === '' ? null : (int)$f['learner'];
        $poll = ($f['poll'] ?? '') === '' ? null : (int)$f['poll'];
        $like = $p['q'] === '' ? null : '%' . strtr($p['q'], ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';

        [$rewardN, $params] = Figures::paidReward($db, 'ppn', 'poll', null);
        $names = ' LEFT JOIN {core_user} cu ON cu.idst = pr.user_id';
        if ($this->tenantColumn ??= $db->columnExists('core_user', 'tenant_id')) {
            $names .= ' AND ' . $db->scope()->predicate('cu');
        }
        $namedBranch = 'SELECT :ppkn AS kind, pr.id AS ref, pr.user_id AS user_id, cu.idst AS known, cu.firstname AS firstname, cu.lastname AS lastname, pl.question AS poll,'
            . ' pr.submitted_at AS submitted_at, rn.xp AS xp, 1 AS respondents, pl.id AS poll_id'
            . ' FROM {poll_responses} pr JOIN {polls} pl ON pl.id = pr.poll_id AND {tenant:pl}' . $names
            . ' LEFT JOIN ' . $rewardN . ' rn ON rn.user_id = pr.user_id AND rn.ref = CONCAT(:ppnref, pr.poll_id)'
            . ' WHERE {tenant:pr} AND pl.is_anonymous = :ppnamed AND pr.submitted_at >= :ppnf AND pr.submitted_at < :ppnt';
        $params += ['ppkn' => 'named', 'ppnref' => 'poll:', 'ppnamed' => 0, 'ppnf' => $from, 'ppnt' => $to];
        if ($learner !== null) {
            $namedBranch .= ' AND pr.user_id = :ppuser';
            $params['ppuser'] = $learner;
        }
        if ($poll !== null) {
            $namedBranch .= ' AND pr.poll_id = :ppnpoll';
            $params['ppnpoll'] = $poll;
        }
        if ($named !== null) {
            $namedBranch .= ' AND pr.id IN (:ppids)';
            $params['ppids'] = SqlValue::intList($named === [] ? [0] : $named);
        }
        if ($like !== null) {
            $namedBranch .= ' AND (cu.firstname LIKE :ppq1 ESCAPE :ppx1 OR cu.lastname LIKE :ppq2 ESCAPE :ppx2 OR CONCAT(COALESCE(cu.firstname, :ppsp0), :ppsp, COALESCE(cu.lastname, :ppsp1)) LIKE :ppq3 ESCAPE :ppx3'
                . ' OR pl.question LIKE :ppq4 ESCAPE :ppx4)';
            $params += ['ppq1' => $like, 'ppq2' => $like, 'ppq3' => $like, 'ppq4' => $like, 'ppx1' => '!', 'ppx2' => '!', 'ppx3' => '!', 'ppx4' => '!', 'ppsp' => ' ', 'ppsp0' => '', 'ppsp1' => ''];
        }
        $branches = [$namedBranch];

        // Anonymous aggregate rows: never with a learner filter, never in an export chunk (fixed at export start).
        if ($learner === null && $named === null) {
            [$rewardA, $rewardParams] = Figures::paidReward($db, 'ppa', 'poll', null);
            $min = ':ppmin';
            $branches[] = 'SELECT :ppka AS kind, pl.id AS ref, NULL AS user_id, NULL AS known, NULL AS firstname, NULL AS lastname, pl.question AS poll,'
                . ' CASE WHEN COALESCE(ag.n, 0) >= ' . $min . '1 THEN ag.last_at ELSE NULL END AS submitted_at,'
                . ' CASE WHEN COALESCE(ag.n, 0) >= ' . $min . '2 THEN ag.xp ELSE NULL END AS xp,'
                . ' CASE WHEN COALESCE(ag.n, 0) >= ' . $min . '3 THEN ag.n ELSE NULL END AS respondents, pl.id AS poll_id'
                . ' FROM {polls} pl LEFT JOIN (SELECT ar.poll_id AS poll_id, COUNT(*) AS n, MAX(ar.submitted_at) AS last_at, SUM(COALESCE(ra.xp, 0)) AS xp'
                . ' FROM {poll_responses} ar LEFT JOIN ' . $rewardA . ' ra ON ra.user_id = ar.user_id AND ra.ref = CONCAT(:pparef, ar.poll_id)'
                . ' WHERE {tenant:ar} AND ar.submitted_at >= :ppaf AND ar.submitted_at < :ppat GROUP BY ar.poll_id) ag ON ag.poll_id = pl.id'
                // Scope from the poll's own metadata only: anonymous, not a draft, its schedule overlapping the range.
                . ' WHERE {tenant:pl} AND pl.is_anonymous = :ppanon AND pl.status <> :ppdraft'
                . ' AND (pl.start_at IS NULL OR pl.start_at < :ppas) AND (COALESCE(pl.closed_at, pl.end_at) IS NULL OR COALESCE(pl.closed_at, pl.end_at) >= :ppae)';
            $params += $rewardParams + ['ppka' => 'anonymous', 'pparef' => 'poll:', 'ppaf' => $from, 'ppat' => $to, 'ppanon' => 1, 'ppdraft' => 'draft',
                'ppas' => $to, 'ppae' => $from, 'ppmin1' => self::DISCLOSURE_MIN, 'ppmin2' => self::DISCLOSURE_MIN, 'ppmin3' => self::DISCLOSURE_MIN];
            if ($poll !== null) {
                $branches[1] .= ' AND pl.id = :ppapoll';
                $params['ppapoll'] = $poll;
            }
            if ($like !== null) {
                $branches[1] .= ' AND pl.question LIKE :ppq5 ESCAPE :ppx5';
                $params += ['ppq5' => $like, 'ppx5' => '!'];
            }
        }
        return [' FROM (' . implode(' UNION ALL ', $branches) . ') t', $params];
    }

    /** ORDER BY of a whitelisted column (blanks - and suppressed values - last), ties by kind and id. */
    private static function order(array $p): string
    {
        $dir = $p['dir'] === 'asc' ? 'ASC' : 'DESC';
        $tie = 't.kind, t.poll_id, t.ref';
        switch ($p['sort']) {
            case 'learner':
                return 'CASE WHEN t.firstname IS NULL AND t.lastname IS NULL THEN 1 ELSE 0 END, t.firstname ' . $dir . ', t.lastname ' . $dir . ', ' . $tie;
            case 'poll':
                return 't.poll ' . $dir . ', ' . $tie;
            case 'xp':
                return 'CASE WHEN t.xp IS NULL THEN 1 ELSE 0 END, t.xp ' . $dir . ', ' . $tie;
        }
        return 'CASE WHEN t.submitted_at IS NULL THEN 1 ELSE 0 END, t.submitted_at ' . $dir . ', ' . $tie;
    }

    private function row(array $r): array
    {
        if ($r['kind'] === 'anonymous') {
            $disclosed = $r['respondents'] !== null;
            return [
                'learner_id' => null, 'learner' => 'Anonymous poll', 'initials' => '', '_aggregate' => true,
                'poll' => (string)$r['poll'],
                'participation' => $disclosed ? number_format((int)$r['respondents']) . ' respondents' : self::SUPPRESSED,
                'submitted_at' => $disclosed && $r['submitted_at'] !== null ? substr((string)$r['submitted_at'], 0, 10) : null,
                'xp' => $disclosed && $r['xp'] !== null ? (int)$r['xp'] : null,
            ];
        }
        $known = $r['known'] !== null;
        $name = ReportCatalog::displayName((string)($r['firstname'] ?? ''), (string)($r['lastname'] ?? ''), $known);
        return [
            'learner_id' => $known ? (int)$r['user_id'] : null, 'learner' => $name, 'initials' => ReportCatalog::initials($name),
            'poll' => (string)$r['poll'], 'participation' => 'Answered',
            'submitted_at' => substr((string)$r['submitted_at'], 0, 19), 'xp' => $r['xp'] === null ? null : (int)$r['xp'],
        ];
    }
}
