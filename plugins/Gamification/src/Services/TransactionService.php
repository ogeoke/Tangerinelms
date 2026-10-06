<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Events\EventRegistry;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\DatabaseClock;
use Plugin\Gamification\Repositories\LearnerRepository;
use Plugin\Gamification\Repositories\TransactionRepository;

/**
 * The admin Transactions page (M8a): the tenant's persisted reward records
 * (TransactionRepository) as page rows, the Inspect details and the CSV
 * export of the full filtered set. Every request value is normalised here
 * (whitelists, bounded text and pages, dates as LMS-local days); nothing
 * from the request selects the tenant, a table or SQL.
 *
 * References shown to admins: TX-<ledger id>, BDG-<grant id>,
 * ACH-<unlock id> (the ledger id is the auditable transaction number).
 */
final class TransactionService
{
    public const PER_PAGE = 8;
    public const EXPORT_CHUNK = 500;
    private const PREFIX = ['xp' => 'TX', 'badge' => 'BDG', 'achievement' => 'ACH'];
    private const TYPE_LABELS = ['xp' => 'XP', 'badge' => 'Badge', 'achievement' => 'Achievement'];
    private const STATUS_LABELS = ['granted' => 'Granted', 'reversed' => 'Reversed', 'revoked' => 'Revoked'];

    private TransactionRepository $repo;
    private Db $db;
    private TerminologyService $terms;

    public function __construct(Db $db, TerminologyService $terms, ?TransactionRepository $repo = null)
    {
        $this->db = $db;
        $this->terms = $terms;
        $this->repo = $repo ?? new TransactionRepository($db);
    }

    /** The filter options the page offers (value => label). */
    public function options(): array
    {
        return [
            'statuses' => self::STATUS_LABELS,
            'types' => ['xp' => $this->terms->xpPlural(), 'badge' => 'Badge', 'achievement' => 'Achievement'],
            'sorts' => ['newest' => 'Sort by: Newest', 'oldest' => 'Sort by: Oldest', 'highest' => 'Sort by: Highest reward', 'lowest' => 'Sort by: Lowest reward'],
        ];
    }

    /**
     * Normalises request input: q (max 100 characters), status, type and
     * sort from their whitelists (anything else = no filter / newest), from
     * and to as Y-m-d LMS-local days (to inclusive), page >= 1. Unknown keys
     * (a forged tenant, a raw SQL fragment) are ignored.
     */
    public static function normalize(array $in): array
    {
        $day = static function ($v): string {
            $v = is_string($v) ? trim($v) : '';
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $v);
            return $d !== false && $d->format('Y-m-d') === $v ? $v : '';
        };
        $pick = static fn($v, array $allowed, string $default): string => is_string($v) && in_array($v, $allowed, true) ? $v : $default;
        $q = [
            'q' => trim(mb_substr(is_string($in['q'] ?? null) ? $in['q'] : '', 0, 100)),
            'status' => $pick($in['status'] ?? null, TransactionRepository::STATUSES, ''),
            'type' => $pick($in['type'] ?? null, TransactionRepository::TYPES, ''),
            'from' => $day($in['from'] ?? null),
            'to' => $day($in['to'] ?? null),
            'sort' => $pick($in['sort'] ?? null, array_keys(TransactionRepository::SORTS), 'newest'),
            'page' => is_numeric($in['page'] ?? null) ? max(1, min(1000000, (int)$in['page'])) : 1,
        ];
        if ($q['from'] !== '' && $q['to'] !== '' && $q['from'] > $q['to']) {
            [$q['from'], $q['to']] = [$q['to'], $q['from']];
        }
        return $q;
    }

    /** Repository filters of a normalised query: LMS-local [from 00:00, the day after to 00:00). */
    private function filters(array $q): array
    {
        $tz = new \DateTimeZone(date_default_timezone_get());
        return [
            'q' => $q['q'], 'events' => self::eventsMatching($q['q']), 'status' => $q['status'] ?: null, 'type' => $q['type'] ?: null,
            'from' => $q['from'] !== '' ? new \DateTimeImmutable($q['from'] . ' 00:00:00', $tz) : null,
            'to' => $q['to'] !== '' ? (new \DateTimeImmutable($q['to'] . ' 00:00:00', $tz))->modify('+1 day') : null,
        ];
    }

    /** One page of the filtered transactions (the page beyond the last clamps to the last). */
    public function page(array $q): array
    {
        $f = $this->filters($q);
        $total = $this->repo->count($f);
        $pages = max(1, (int)ceil($total / self::PER_PAGE));
        $page = min($pages, $q['page']);
        $offset = ($page - 1) * self::PER_PAGE;
        $rows = $this->present($this->repo->page($f, $q['sort'], self::PER_PAGE, $offset));
        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages, 'from' => $total ? $offset + 1 : 0, 'to' => $offset + count($rows), 'query' => ['page' => $page] + $q];
    }

    /** The latest $n transactions of one learner of this tenant (the Learners profile), newest first. */
    public function pageFor(int $userId, int $n): array
    {
        return $this->present($this->repo->page(['user' => $userId], 'newest', $n, 0));
    }

    /**
     * Inspect: one transaction of this tenant by its key ("xp:12",
     * "badge:3", "achievement:7"), or null - another tenant's record, an
     * unknown or malformed key all read as not found.
     */
    public function inspect(string $key): ?array
    {
        if (!preg_match('/^(xp|badge|achievement):([1-9][0-9]{0,17})$/', $key, $m)) {
            return null;
        }
        $row = $this->repo->find($m[1], (int)$m[2]);
        if ($row === null) {
            return null;
        }
        $t = $this->present([$row])[0];
        $facts = [['Reward', $t['reward']], ['Reward type', $t['reward_type_label']], ['Source', $t['source']]];
        if ($row['kind'] === 'xp') {
            if ($row['requested'] !== $row['amount']) {
                $facts[] = ['Requested', $this->terms->formatSigned($row['requested']) . ' (applied ' . $this->terms->formatSigned($row['amount']) . ': the balance never goes below 0)'];
            }
            $facts[] = ['Balance after', $this->terms->formatXp($row['balance_after'])];
            if ($row['event_name'] !== '' && $row['entry_type'] !== 'reversal') {
                $facts[] = ['Event', self::eventLabel($row['event_name'])];
            }
        }
        $facts[] = ['Rule', $t['rule']];
        if ($row['subject'] !== '' && $row['kind'] === 'xp') {
            $facts[] = ['Description', $row['subject']];
        }
        $people = (new LearnerRepository($this->db))->profiles(array_filter([$row['created_by'], $row['revoked_by']]));
        $by = $row['created_by'] !== null ? ($people[$row['created_by']]['name'] ?? 'An administrator') : null;
        if ($by !== null && ($row['kind'] !== 'xp' || in_array($row['entry_type'], ['manual_award', 'manual_deduction', 'reversal'], true))) {
            $facts[] = [$row['kind'] === 'xp' ? 'Recorded by' : 'Granted by', $by];
        }
        if ($row['kind'] === 'xp' && $row['reason'] !== '') {
            $facts[] = ['Reason', $row['reason']];
        }
        if ($row['kind'] === 'xp' && $row['reversal_of_id'] !== null && $this->repo->ledgerEntry($row['reversal_of_id']) !== null) {
            $facts[] = ['Reverses', 'TX-' . $row['reversal_of_id']];
        }
        $facts[] = ['Status', $t['status']];
        if ($row['kind'] === 'xp' && $row['status'] === 'reversed' && ($rev = $this->repo->reversalOf($row['ref'])) !== null) {
            $facts[] = ['Reversed by', 'TX-' . (int)$rev['id'] . ' · ' . $this->repo->clock()->fromDatabase((string)$rev['created_at'])->format('Y-m-d H:i') . ($rev['reason'] ? ' · ' . $rev['reason'] : '')];
        }
        if ($row['kind'] !== 'xp' && $row['status'] === 'revoked') {
            $facts[] = ['Revoked', DatabaseClock::fromLocal((string)$row['revoked_at'])->format('Y-m-d H:i')
                . ($row['revoked_by'] !== null ? ' · ' . ($people[$row['revoked_by']]['name'] ?? 'An administrator') : '')];
            if ($row['reason'] !== '') {
                $facts[] = ['Revoke reason', $row['reason']];
            }
        }
        $facts[] = ['Date / time', $t['at']];
        $facts[] = ['Transaction ID', $t['id']];
        // Nothing records which conditions a rule evaluated for a ledger row (the Event Log keeps rule summaries), so none are claimed here.
        return ['transaction' => $t, 'facts' => $facts, 'conditions' => []];
    }

    /**
     * Streams the CSV of every transaction matching the filters, in the
     * chosen order. Its membership is fixed when it starts: the set, the
     * order and each row's status are those of that moment, whatever is
     * created, reversed or revoked while it streams (bounded memory: a
     * 10-byte key per row, details in chunks). A BOM, the header row and
     * one line per transaction; text cells are neutralised against
     * spreadsheet formula injection.
     *
     * @param resource $out
     */
    public function export(array $q, $out): int
    {
        $f = $this->filters($q);
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Reference', 'Learner', 'Reward', 'Reward type', 'Amount', 'Source', 'Rule', 'Status', 'Date'], ',', '"', '');
        $n = 0;
        // Membership, order and status are decided once, at the start (TransactionRepository::snapshot);
        // the details are read EXPORT_CHUNK at a time and shown with the status the snapshot recorded.
        $snapshot = $this->repo->snapshot($f, $q['sort']);
        $total = TransactionRepository::snapshotSize($snapshot);
        for ($offset = 0; $offset < $total; $offset += self::EXPORT_CHUNK) {
            $entries = TransactionRepository::snapshotSlice($snapshot, $offset, self::EXPORT_CHUNK);
            $statusAt = [];
            foreach ($entries as [$kind, $ref, $status]) {
                $statusAt[$kind . ':' . $ref] = self::STATUS_LABELS[$status];
            }
            foreach ($this->present($this->repo->details(array_map(static fn(array $e): array => [$e[0], $e[1]], $entries))) as $t) {
                fputcsv($out, [$t['id'], self::safe($t['learner']), self::safe($t['reward']), $t['reward_type_label'], $t['amount'] === null ? '' : (string)$t['amount'],
                    self::safe($t['source']), self::safe($t['rule']), $statusAt[$t['key']], $t['at']], ',', '"', '');
                $n++;
            }
        }
        return $n;
    }

    /**
     * The events whose label contains $q: the Source column shows event
     * labels ("Course Completed"), so a search matching a label finds its
     * event (repository filter "events").
     *
     * @return list<string>
     */
    public static function eventsMatching(string $q): array
    {
        return $q === '' ? [] : array_values(array_filter(EventRegistry::names(), static fn(string $e): bool => mb_stripos(self::eventLabel($e), $q) !== false));
    }

    /**
     * Repository rows (TransactionRepository::page / details) as the
     * Transactions DTOs - the same labels, statuses, references and times
     * as the Transactions page (Reports, M9, reuses them).
     *
     * @return list<array>
     */
    public function presentRows(array $rows): array
    {
        return $this->present($rows);
    }

    /**
     * Source filter options (TransactionRepository::SOURCES) labelled as
     * the Source column labels them: code => label, by label. A rule
     * reward for an event is "event:<event name>".
     *
     * @return array<string, string>
     */
    public static function sourceOptions(): array
    {
        $out = [
            'manual_adjustment' => 'Manual adjustment', 'deduction' => 'Deduction', 'reversal' => 'Reversal', 'rule' => 'Rule',
            'badge_reward' => 'Badge reward', 'achievement_reward' => 'Achievement reward', 'challenge' => 'Challenge', 'quiz' => 'Quiz', 'poll' => 'Poll',
            'manual_award' => 'Manual award', 'progress' => 'Progress',
        ];
        foreach (EventRegistry::names() as $event) {
            $out['event:' . $event] = self::eventLabel($event);
        }
        asort($out, SORT_NATURAL | SORT_FLAG_CASE);
        return $out;
    }

    /** A text cell that a spreadsheet would read as a formula gets a leading apostrophe. */
    public static function safe(string $value): string
    {
        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $value : $value;
    }

    /** @return list<array> the page / export / inspect row DTOs */
    private function present(array $rows): array
    {
        $clock = $this->repo->clock();
        return array_map(function (array $r) use ($clock): array {
            $name = trim($r['firstname'] . ' ' . $r['lastname']);
            if ($name === '') {
                $name = $r['known'] ? 'Unnamed learner' : 'Unknown learner';
            }
            $at = $r['clock'] === 'db' ? $clock->fromDatabase($r['at']) : DatabaseClock::fromLocal($r['at']);
            $isXp = $r['kind'] === 'xp';
            return [
                'id' => self::PREFIX[$r['kind']] . '-' . $r['ref'],
                'key' => $r['kind'] . ':' . $r['ref'],
                'learner_id' => $r['known'] ? $r['user_id'] : null, // a profile link only for a learner of this tenant
                'learner' => $name,
                'initials' => self::initials($name),
                'reward' => $isXp ? $this->terms->formatSigned($r['amount']) : ($r['kind'] === 'badge' ? 'Badge: ' : 'Achievement: ') . $r['subject'],
                'reward_negative' => $isXp && $r['amount'] < 0,
                'reward_type' => $r['kind'],
                'reward_type_label' => $isXp ? $this->terms->xpPlural() : self::TYPE_LABELS[$r['kind']],
                'amount' => $isXp ? $r['amount'] : null,
                'source' => $this->source($r),
                'rule' => $r['rule_name'] ?? '—',
                'status' => self::STATUS_LABELS[$r['status']] ?? 'Granted',
                'at' => $at->format('Y-m-d H:i'),
            ];
        }, $rows);
    }

    private function source(array $r): string
    {
        if ($r['kind'] === 'xp') {
            switch ($r['entry_type']) {
                case 'reversal':
                    return 'Reversal';
                case 'manual_award':
                case 'manual_deduction':
                    return 'Manual adjustment';
                case 'deduction':
                    return 'Deduction';
            }
            switch ($r['source_type']) {
                case 'rule':
                    return $r['event_name'] !== '' ? self::eventLabel($r['event_name']) : 'Rule';
                case 'badge':
                    return 'Badge reward';
                case 'achievement':
                    return 'Achievement reward';
                case 'challenge':
                    return 'Challenge';
                case 'quiz':
                    return 'Quiz';
                case 'poll':
                    return 'Poll';
            }
            return 'Reward';
        }
        return [
            'rule' => 'Rule', 'manual' => 'Manual award', 'achievement' => 'Achievement reward', 'challenge' => 'Challenge', 'quiz' => 'Quiz', 'poll' => 'Poll', 'progress' => 'Progress',
        ][$r['source_type']] ?? 'Award';
    }

    private static function eventLabel(string $event): string
    {
        return EventRegistry::has($event) ? (string)(EventRegistry::definition($event)['label'] ?? $event) : $event;
    }

    private static function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $first = mb_substr($parts[0] ?? '', 0, 1);
        $last = count($parts) > 1 ? mb_substr((string)end($parts), 0, 1) : '';
        return mb_strtoupper($first . $last) ?: '?';
    }
}
