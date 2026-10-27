<?php

namespace Plugin\Gamification\Reports;

use Plugin\Gamification\Repositories\TransactionRepository;
use Plugin\Gamification\Services\TransactionService;

/**
 * XP / Transactions (M9B1): the Transactions page's own stream, reused as
 * is - TransactionRepository (persisted ledger rows, badge grants and
 * achievement unlocks of the tenant; statuses Granted / Reversed / Revoked;
 * never Event Log outcomes) and TransactionService's presentation (source
 * labels, references TX- / BDG- / ACH-, signed applied XP, LMS-local times).
 * Nothing here re-interprets a transaction.
 *
 * Filters: date range (each row's own clock), learner, source (the Source
 * column's labels), type and status; search as on the Transactions page.
 * Order: the page's whitelisted sorts - date (newest / oldest) and XP
 * (highest / lowest). Exports use the page's membership snapshot (status as
 * at the start of the export).
 */
final class TransactionsReport implements ReportProvider
{
    private ReportCatalog $catalog;
    private TransactionRepository $repo;
    private TransactionService $service;

    public function __construct(ReportCatalog $catalog)
    {
        $this->catalog = $catalog;
        $this->repo = new TransactionRepository($catalog->db());
        $this->service = new TransactionService($catalog->db(), $catalog->terms(), $this->repo);
    }

    public function count(array $p): int
    {
        return $this->repo->count($this->filters($p));
    }

    public function page(array $p, int $limit, int $offset): array
    {
        $rows = $this->repo->page($this->filters($p), self::sort($p), $limit, $offset);
        return array_map([$this, 'row'], $this->service->presentRows($rows));
    }

    public function export(array $p): iterable
    {
        $snapshot = $this->repo->snapshot($this->filters($p), self::sort($p));
        $labels = ['granted' => 'Granted', 'reversed' => 'Reversed', 'revoked' => 'Revoked'];
        for ($offset = 0, $total = TransactionRepository::snapshotSize($snapshot); $offset < $total; $offset += TransactionService::EXPORT_CHUNK) {
            $entries = TransactionRepository::snapshotSlice($snapshot, $offset, TransactionService::EXPORT_CHUNK);
            $statusAt = [];
            foreach ($entries as [$kind, $ref, $status]) {
                $statusAt[$kind . ':' . $ref] = $labels[$status];
            }
            $details = $this->repo->details(array_map(static fn(array $e): array => [$e[0], $e[1]], $entries));
            foreach ($this->service->presentRows($details) as $t) {
                $row = $this->row($t);
                $row['tx_status'] = $statusAt[$t['key']]; // the status this transaction had when the export started
                yield $row;
            }
        }
    }

    /** The Transactions page's whitelisted sort for the report's column and direction. */
    private static function sort(array $p): string
    {
        if ($p['sort'] === 'amount') {
            return $p['dir'] === 'asc' ? 'lowest' : 'highest';
        }
        return $p['dir'] === 'asc' ? 'oldest' : 'newest';
    }

    /** Repository filters from the validated report parameters. */
    private function filters(array $p): array
    {
        $f = $p['filters'];
        $range = ReportCatalog::range($p);
        [$source, $event] = ReportCatalog::source((string)($f['event_type'] ?? ''));
        return array_filter([
            'q' => $p['q'], 'events' => TransactionService::eventsMatching($p['q']),
            'user' => ($f['learner'] ?? '') === '' ? null : (int)$f['learner'],
            'type' => ($f['transaction_type'] ?? '') === '' ? null : $f['transaction_type'],
            'status' => ($f['tx_status'] ?? '') === '' ? null : $f['tx_status'],
            'source' => $source, 'event' => $event,
            'from' => $range->from, 'to' => $range->to,
        ], static fn($v) => $v !== null);
    }

    /** A Transactions DTO as a report row (column keys). */
    private function row(array $t): array
    {
        return [
            'learner_id' => $t['learner_id'], 'learner' => $t['learner'], 'initials' => $t['initials'],
            'at' => $t['at'], 'source' => $t['source'], 'rule' => $t['rule'] === '—' ? null : $t['rule'], 'reward' => $t['reward'],
            'amount' => $t['amount'], 'reward_type' => $t['reward_type_label'], 'tx_status' => $t['status'], 'reference' => $t['id'],
        ];
    }
}
