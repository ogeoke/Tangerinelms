<?php

namespace Plugin\Gamification\Reports;

use Plugin\Gamification\Admin\ChallengePresenter;
use Plugin\Gamification\Challenges\ChallengeState;
use Plugin\Gamification\Challenges\ChallengeTypes;
use Plugin\Gamification\Infrastructure\SqlValue;
use Plugin\Gamification\Repositories\ChallengeRepository;

/**
 * Challenge Participation (M9B2): one row per PERSISTED participation
 * (challenge_participants) - never learner x challenge, never mere
 * eligibility - of the tenant's challenges.
 *
 *   Date range  the participation's joined_at (LMS-local) - the approved
 *               M9A rule ("the date the learner joined")
 *   Progress    the persisted progress against the target ("3 / 5 courses")
 *   Status      ChallengePresenter::outcome() - the admin participants
 *               dialog's canonical wording: Winner #n (the persisted
 *               winner_rank, challenges with winner slots) / Completed,
 *               In progress, Did not finish (the challenge has ended,
 *               ChallengeState::ENDED)
 *   XP reward   the challenge reward actually paid to that learner, net of
 *               reversals (ledger rows "challenge:<id>"); none when nothing
 *               was paid. Never the challenge's configured reward.
 *
 * Challenges are never deleted (disabled / ended ones keep their history).
 */
final class ChallengeParticipationReport implements ReportProvider
{
    public const CHUNK = 500;
    public const STATUSES = ['completed' => 'Completed / Winner', 'in_progress' => 'In progress', 'did_not_finish' => 'Did not finish'];

    private ReportCatalog $catalog;
    /** @var array<int, array> challenge id => normalized challenge */
    private array $challenges;
    /** @var list<int> challenges that have ended (ChallengeState::ENDED) now */
    private array $ended = [];
    private ?bool $tenantColumn = null;

    public function __construct(ReportCatalog $catalog)
    {
        $this->catalog = $catalog;
        $this->challenges = array_column((new ChallengeRepository($catalog->db()))->all(), null, 'id');
        $now = $catalog->localNow();
        foreach ($this->challenges as $id => $c) {
            if (ChallengeState::of($c, $now) === ChallengeState::ENDED) {
                $this->ended[] = $id;
            }
        }
    }

    public function count(array $p): int
    {
        [$sql, $params] = $this->query($p, null);
        return (int)$this->catalog->db()->scalar('SELECT COUNT(*) AS n' . $sql, $params);
    }

    public function page(array $p, int $limit, int $offset): array
    {
        [$sql, $params] = $this->query($p, null);
        [$order, $orderParams] = $this->order($p);
        return array_map([$this, 'row'], $this->catalog->db()->select('SELECT ' . self::COLUMNS . $sql . ' ORDER BY ' . $order, $params + $orderParams, $limit, $offset));
    }

    public function export(array $p): iterable
    {
        [$sql, $params] = $this->query($p, null);
        $snapshot = new KeySnapshot();
        [$order, $orderParams] = $this->order($p);
        $this->catalog->db()->selectEach('SELECT p.id AS id' . $sql . ' ORDER BY ' . $order, $params + $orderParams, static function (array $r) use ($snapshot): void {
            $snapshot->add((int)$r['id']);
        });
        for ($offset = 0, $total = $snapshot->size(); $offset < $total; $offset += self::CHUNK) {
            $ids = array_column($snapshot->slice($offset, self::CHUNK), 1);
            [$chunkSql, $chunkParams] = $this->query($p, $ids);
            $rows = [];
            foreach ($this->catalog->db()->select('SELECT ' . self::COLUMNS . $chunkSql, $chunkParams) as $r) {
                $rows[(int)$r['ref']] = $r;
            }
            foreach ($ids as $id) {
                if (isset($rows[$id])) {
                    yield $this->row($rows[$id]);
                }
            }
        }
    }

    private const COLUMNS = 'p.id AS ref, p.user_id AS user_id, p.challenge_id AS challenge_id, p.progress AS progress, p.joined_at AS joined_at, p.completed_at AS completed_at,'
        . ' p.winner_rank AS winner_rank, cu.idst AS known, cu.firstname AS firstname, cu.lastname AS lastname, rw.xp AS xp';

    private function query(array $p, ?array $ids): array
    {
        $f = $p['filters'];
        $range = ReportCatalog::range($p);
        [$reward, $params] = Figures::paidReward($this->catalog->db(), 'cpr', 'challenge', null);
        $sql = ' FROM {challenge_participants} p JOIN {challenges} c ON c.id = p.challenge_id AND {tenant:c}'
            . ' LEFT JOIN {core_user} cu ON cu.idst = p.user_id';
        if ($this->tenantColumn ??= $this->catalog->db()->columnExists('core_user', 'tenant_id')) {
            $sql .= ' AND ' . $this->catalog->db()->scope()->predicate('cu');
        }
        $sql .= ' LEFT JOIN ' . $reward . ' rw ON rw.user_id = p.user_id AND rw.ref = CONCAT(:cpref, p.challenge_id)'
            . ' WHERE {tenant:p} AND p.joined_at >= :cpf AND p.joined_at < :cpt';
        $params += ['cpref' => 'challenge:', 'cpf' => SqlValue::dateTime($range->from), 'cpt' => SqlValue::dateTime($range->to)];
        if (($f['learner'] ?? '') !== '') {
            $sql .= ' AND p.user_id = :cpuser';
            $params['cpuser'] = (int)$f['learner'];
        }
        if (($f['challenge'] ?? '') !== '') {
            $sql .= ' AND p.challenge_id = :cpchallenge';
            $params['cpchallenge'] = (int)$f['challenge'];
        }
        switch ($f['participation_status'] ?? '') {
            case 'completed':
                $sql .= ' AND p.completed_at IS NOT NULL';
                break;
            case 'in_progress':
                $sql .= ' AND p.completed_at IS NULL AND p.challenge_id NOT IN (:cpended)';
                $params['cpended'] = SqlValue::intList($this->ended === [] ? [0] : $this->ended);
                break;
            case 'did_not_finish':
                $sql .= ' AND p.completed_at IS NULL AND p.challenge_id IN (:cpended)';
                $params['cpended'] = SqlValue::intList($this->ended === [] ? [0] : $this->ended);
                break;
        }
        if ($ids !== null) {
            $sql .= ' AND p.id IN (:cpids)';
            $params['cpids'] = SqlValue::intList($ids === [] ? [0] : $ids);
        }
        if ($p['q'] !== '') {
            $like = '%' . strtr($p['q'], ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $sql .= ' AND (cu.firstname LIKE :cq1 ESCAPE :cx1 OR cu.lastname LIKE :cq2 ESCAPE :cx2 OR CONCAT(COALESCE(cu.firstname, :csp0), :csp, COALESCE(cu.lastname, :csp1)) LIKE :cq3 ESCAPE :cx3'
                . ' OR c.title LIKE :cq4 ESCAPE :cx4)';
            $params += ['cq1' => $like, 'cq2' => $like, 'cq3' => $like, 'cq4' => $like, 'cx1' => '!', 'cx2' => '!', 'cx3' => '!', 'cx4' => '!', 'csp' => ' ', 'csp0' => '', 'csp1' => ''];
        }
        return [$sql, $params];
    }

    /**
     * ORDER BY of a whitelisted column (blanks last), ties newest
     * participation first, and its parameters.
     *
     * @return array{0: string, 1: array}
     */
    private function order(array $p): array
    {
        $dir = $p['dir'] === 'asc' ? 'ASC' : 'DESC';
        $tie = 'p.joined_at DESC, p.id DESC';
        switch ($p['sort']) {
            case 'learner':
                return ['cu.firstname ' . $dir . ', cu.lastname ' . $dir . ', ' . $tie, []];
            case 'challenge':
                return ['c.title ' . $dir . ', ' . $tie, []];
            case 'challenge_type':
                // By label: the type codes ranked by their labels.
                $labels = array_map(static fn(array $t): string => $t['label'], ChallengeTypes::TYPES);
                asort($labels);
                $case = 'CASE c.challenge_type';
                $params = [];
                foreach (array_keys($labels) as $i => $code) {
                    $case .= ' WHEN :cpty' . $i . ' THEN ' . $i;
                    $params['cpty' . $i] = $code;
                }
                return [$case . ' ELSE ' . count($labels) . ' END ' . $dir . ', ' . $tie, $params];
            case 'status':
                // Completed (by winner rank), In progress, Did not finish.
                return ['CASE WHEN p.completed_at IS NOT NULL THEN 0 WHEN p.challenge_id IN (:cpendo) THEN 2 ELSE 1 END ' . $dir . ', p.winner_rank ' . $dir . ', ' . $tie,
                    ['cpendo' => SqlValue::intList($this->ended === [] ? [0] : $this->ended)]];
            case 'completed_at':
                return ['CASE WHEN p.completed_at IS NULL THEN 1 ELSE 0 END, p.completed_at ' . $dir . ', ' . $tie, []];
            case 'xp':
                return ['CASE WHEN rw.xp IS NULL THEN 1 ELSE 0 END, rw.xp ' . $dir . ', ' . $tie, []];
        }
        return ['p.joined_at ' . $dir . ', p.id ' . $dir, []];
    }

    private function row(array $r): array
    {
        $c = $this->challenges[(int)$r['challenge_id']];
        $known = $r['known'] !== null;
        $name = ReportCatalog::displayName((string)($r['firstname'] ?? ''), (string)($r['lastname'] ?? ''), $known);
        $participant = ['progress' => (int)$r['progress'], 'completed_at' => $r['completed_at'], 'winner_rank' => $r['winner_rank'] === null ? null : (int)$r['winner_rank']];
        $outcome = ChallengePresenter::outcome($c, $participant, in_array($c['id'], $this->ended, true), ChallengeTypes::unitNoun($c['type'], $c['trigger'], $c['target']));
        return [
            'learner_id' => $known ? (int)$r['user_id'] : null, 'learner' => $name, 'initials' => ReportCatalog::initials($name),
            'challenge' => $c['title'], 'challenge_type' => ChallengeTypes::TYPES[$c['type']]['label'] ?? $c['type'],
            'joined_at' => substr((string)$r['joined_at'], 0, 19), 'progress' => $outcome['progress'], 'status' => $outcome['status'],
            'completed_at' => $r['completed_at'] === null ? null : substr((string)$r['completed_at'], 0, 19),
            'xp' => $r['xp'] === null ? null : (int)$r['xp'],
        ];
    }
}
