<?php

namespace Plugin\KnowledgeAssistant\Core\Topup;

use Plugin\KnowledgeAssistant\Core\Support\SqlRepository;

/**
 * The tokens a site bought and has not used yet. They carry over from month to month until used: a site spends them only when its use passes its monthly
 * allowance (the part of a call above the allowance is taken from here). Tenant 0 is the platform.
 */
class TokenCredit extends SqlRepository
{
    public function balance(int $tenant): int
    {
        $row = $this->row('SELECT balance FROM aicore_token_credit WHERE tenant_id = ' . max(0, $tenant));

        return max(0, (int)($row['balance'] ?? 0));
    }

    /** tokens bought in all, for the page of the client */
    public function purchased(int $tenant): int
    {
        $row = $this->row('SELECT purchased FROM aicore_token_credit WHERE tenant_id = ' . max(0, $tenant));

        return max(0, (int)($row['purchased'] ?? 0));
    }

    public function add(int $tenant, int $tokens): void
    {
        $tenant = max(0, $tenant);
        if ($tokens <= 0) {
            return;
        }
        sql_query('UPDATE aicore_token_credit SET balance = balance + ' . $tokens . ', purchased = purchased + ' . $tokens . ', updated_at = ' . $this->now() . ' WHERE tenant_id = ' . $tenant);
        if ((int)sql_affected_rows() < 1 && $this->row('SELECT tenant_id FROM aicore_token_credit WHERE tenant_id = ' . $tenant) === null) {
            sql_query('INSERT INTO aicore_token_credit (tenant_id, balance, purchased) VALUES (' . $tenant . ', ' . $tokens . ', ' . $tokens . ')');
        }
    }

    /** @return int how many tokens were taken (never more than the balance; the balance never goes below nothing) */
    public function consume(int $tenant, int $tokens): int
    {
        $tenant = max(0, $tenant);
        if ($tokens <= 0) {
            return 0;
        }
        $have = $this->balance($tenant);
        $take = min($have, $tokens);
        if ($take > 0) {
            sql_query('UPDATE aicore_token_credit SET balance = CASE WHEN balance >= ' . $take . ' THEN balance - ' . $take . ' ELSE 0 END, updated_at = ' . $this->now() . ' WHERE tenant_id = ' . $tenant);
        }

        return $take;
    }
}
