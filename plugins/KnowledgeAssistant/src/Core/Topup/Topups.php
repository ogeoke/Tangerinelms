<?php

namespace Plugin\KnowledgeAssistant\Core\Topup;

use Plugin\KnowledgeAssistant\Core\Audit\AiAudit;
use Plugin\KnowledgeAssistant\Core\Support\SqlRepository;

/**
 * What a client asked to buy: a request for one bundle, paid online (Paystack) or by bank transfer / purchase order. A request is pending until it is paid;
 * the tokens are added to the client's credit exactly once, when the request goes from pending to paid (an update that only succeeds for a pending request,
 * so a second confirmation, a refreshed page or two clicks cannot add them twice). The price and the tokens are copied from the bundle when the request is made.
 */
class Topups extends SqlRepository
{
    public const PAYSTACK = 'paystack';
    public const TRANSFER = 'transfer';
    public const PENDING = 'pending';
    public const PAID = 'paid';
    public const REJECTED = 'rejected';
    public const CANCELLED = 'cancelled';

    /** @var callable|null fn(array $topup, string $event): void, for tests; the default writes the audit trail and tells the people concerned */
    public static $after = null;

    /**
     * @param array  $tier   a bundle from TokenTiers (it must be active)
     * @param string $method paystack | transfer
     *
     * @throws \InvalidArgumentException
     */
    public function create(int $tenant, array $tier, string $method, ?int $user, string $po = '', string $note = ''): array
    {
        if (empty($tier['id']) || empty($tier['active'])) {
            throw new \InvalidArgumentException('That bundle is not on sale.');
        }
        if (!in_array($method, [self::PAYSTACK, self::TRANSFER], true)) {
            throw new \InvalidArgumentException('Choose how you will pay.');
        }
        $po = mb_substr(trim(strip_tags($po)), 0, 80);
        $note = mb_substr(trim(strip_tags($note)), 0, 500);
        $reference = 'KAT-' . strtoupper(bin2hex(random_bytes(6)));
        sql_query('INSERT INTO aicore_topups (tenant_id, tier_id, tier_name, tokens, price, currency, method, status, reference, po_number, note, requested_by) VALUES ('
            . max(0, $tenant) . ', ' . (int)$tier['id'] . ', ' . $this->q((string)$tier['name']) . ', ' . (int)$tier['tokens'] . ', ' . number_format((float)$tier['price'], 2, '.', '') . ', ' . $this->q((string)$tier['currency']) . ', '
            . $this->q($method) . ", 'pending', " . $this->q($reference) . ', ' . ($po === '' ? 'NULL' : $this->q($po)) . ', ' . ($note === '' ? 'NULL' : $this->q($note)) . ', ' . ($user === null ? 'NULL' : (int)$user) . ')');
        $made = $this->findByReference($reference);
        if ($made === null) {
            throw new \RuntimeException('The request could not be saved.');
        }
        $this->tell($made, 'requested');

        return $made;
    }

    public function find(int $id): ?array
    {
        $row = $this->row($this->select() . ' WHERE id = ' . (int)$id);

        return $row === null ? null : $this->shape($row);
    }

    public function findByReference(string $reference): ?array
    {
        $row = $this->row($this->select() . ' WHERE reference = ' . $this->q($reference));

        return $row === null ? null : $this->shape($row);
    }

    /**
     * Marks a pending request as paid and adds its tokens to the client's credit, once.
     *
     * @param string $providerRef the number of the payment at the bank or at Paystack (what the administrator saw or the gateway said)
     *
     * @return bool true when this call added the tokens; false when the request was not pending (nothing changes)
     */
    public function markPaid(int $id, string $providerRef, ?int $by): bool
    {
        sql_query("UPDATE aicore_topups SET status = 'paid', paid_at = " . $this->now() . ', decided_at = ' . $this->now() . ', provider_ref = ' . $this->q(mb_substr($providerRef, 0, 100)) . ', decided_by = ' . ($by === null ? 'NULL' : (int)$by) . " WHERE id = " . (int)$id . " AND status = 'pending'");
        if ((int)sql_affected_rows() !== 1) {
            return false;
        }
        $topup = $this->find($id);
        if ($topup === null) {
            return false;
        }
        (new TokenCredit())->add($topup['tenant'], $topup['tokens']);
        $this->tell($topup, 'paid');

        return true;
    }

    /** the platform turns a request down (it was not paid, or it is not right) */
    public function reject(int $id, ?int $by, string $note = ''): bool
    {
        $note = mb_substr(trim(strip_tags($note)), 0, 500);
        sql_query("UPDATE aicore_topups SET status = 'rejected', decided_at = " . $this->now() . ', decided_by = ' . ($by === null ? 'NULL' : (int)$by) . ($note !== '' ? ', note = ' . $this->q($note) : '') . ' WHERE id = ' . (int)$id . " AND status = 'pending'");
        $done = (int)sql_affected_rows() === 1;
        if ($done && ($topup = $this->find($id)) !== null) {
            $this->tell($topup, 'rejected');
        }

        return $done;
    }

    /** a client takes back its own pending request */
    public function cancel(int $id, int $tenant): bool
    {
        sql_query("UPDATE aicore_topups SET status = 'cancelled', decided_at = " . $this->now() . ' WHERE id = ' . (int)$id . ' AND tenant_id = ' . max(0, $tenant) . " AND status = 'pending'");

        return (int)sql_affected_rows() === 1;
    }

    /** @return array[] the latest requests of one client */
    public function forTenant(int $tenant, int $limit = 20): array
    {
        $rows = $this->rows($this->select() . ' WHERE tenant_id = ' . max(0, $tenant) . ' ORDER BY id DESC' . sql_get_limit(max(1, min(100, $limit)), 0, true));

        return array_map([$this, 'shape'], $rows);
    }

    /**
     * @param string $status '' for every status
     *
     * @return array [rows of one page, the number of requests that match]
     */
    public function page(string $status, string $search, int $page, int $perPage): array
    {
        $where = ' WHERE 1 = 1';
        if (in_array($status, [self::PENDING, self::PAID, self::REJECTED, self::CANCELLED], true)) {
            $where .= ' AND status = ' . $this->q($status);
        }
        $search = trim($search);
        if ($search !== '') {
            // % and _ in what was typed are only text: ! is the escape character, the same on MySQL, SQL Server and SQLite
            $like = $this->q('%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search) . '%') . " ESCAPE '!'";
            $where .= ' AND (reference LIKE ' . $like . ' OR tier_name LIKE ' . $like . ' OR po_number LIKE ' . $like . ' OR provider_ref LIKE ' . $like . ')';
        }
        $count = $this->row('SELECT COUNT(*) AS n FROM aicore_topups' . $where);
        $total = (int)($count['n'] ?? 0);
        $perPage = max(1, min(100, $perPage));
        $rows = $total > 0 ? $this->rows($this->select() . $where . ' ORDER BY (CASE WHEN status = \'pending\' THEN 0 ELSE 1 END), id DESC' . sql_get_limit($perPage, max(0, $page) * $perPage, true)) : [];

        return [array_map([$this, 'shape'], $rows), $total];
    }

    public function pendingCount(): int
    {
        $row = $this->row("SELECT COUNT(*) AS n FROM aicore_topups WHERE status = 'pending'");

        return (int)($row['n'] ?? 0);
    }

    private function select(): string
    {
        return 'SELECT id, tenant_id, tier_id, tier_name, tokens, price, currency, method, status, reference, provider_ref, po_number, note, requested_by, requested_at, paid_at, decided_by, decided_at FROM aicore_topups';
    }

    private function shape(array $row): array
    {
        return [
            'id' => (int)$row['id'], 'tenant' => (int)$row['tenant_id'], 'tier' => (int)($row['tier_id'] ?? 0), 'name' => (string)$row['tier_name'], 'tokens' => (int)$row['tokens'],
            'price' => (float)$row['price'], 'currency' => (string)$row['currency'], 'method' => (string)$row['method'], 'status' => (string)$row['status'], 'reference' => (string)$row['reference'],
            'provider_ref' => (string)($row['provider_ref'] ?? ''), 'po' => (string)($row['po_number'] ?? ''), 'note' => (string)($row['note'] ?? ''), 'requested_by' => (int)($row['requested_by'] ?? 0),
            'requested_at' => (string)($row['requested_at'] ?? ''), 'paid_at' => (string)($row['paid_at'] ?? ''), 'decided_at' => (string)($row['decided_at'] ?? ''),
        ];
    }

    /** the audit trail (never anything a person asked the AI) and, for a new request or a decision, the people concerned */
    private function tell(array $topup, string $event): void
    {
        if (self::$after !== null) {
            (self::$after)($topup, $event);

            return;
        }
        try {
            $names = ['requested' => ['AI Top-up Requested', 'A client asked to buy AI tokens', 'aicore.topup_requested'], 'paid' => ['AI Top-up Paid', 'AI tokens were bought and added', 'aicore.topup_paid'], 'rejected' => ['AI Top-up Rejected', 'A request to buy AI tokens was turned down', 'aicore.topup_rejected']];
            [$action, $summary, $type] = $names[$event];
            AiAudit::record($action, $summary, $type, 'ai', ['aicore', $topup['tenant'] > 0 ? $topup['tenant'] : null, 'Tenant ' . $topup['tenant'], 'Knowledge AI Assistant'],
                ['Bundle' => $topup['name'], 'Tokens' => (string)$topup['tokens'], 'Price' => number_format($topup['price'], 2) . ' ' . $topup['currency'], 'Method' => $topup['method'], 'Reference' => $topup['reference']]);
            (new TopupNotifier())->notify($topup, $event);
        } catch (\Throwable $e) {
            // an audit line or an e-mail that cannot be made never undoes a payment
        }
    }
}
