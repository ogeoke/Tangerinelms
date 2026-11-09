<?php

namespace Plugin\KnowledgeAssistant\Core\Usage;

use Plugin\KnowledgeAssistant\Core\Ai\AiException;
use Plugin\KnowledgeAssistant\Core\Limit\AllowanceNotifier;
use Plugin\KnowledgeAssistant\Core\Limit\LearnerBudget;
use Plugin\KnowledgeAssistant\Core\Limit\AllowancePolicy;
use Plugin\KnowledgeAssistant\Core\Support\Settings;
use Plugin\KnowledgeAssistant\Core\Support\SqlRepository;
use Plugin\KnowledgeAssistant\Core\Support\Tenant;
use Plugin\KnowledgeAssistant\Core\Topup\TokenCredit;

/**
 * Counts what the AI plugins spend, per site (the platform, or one tenant), and stops the AI calls of a site that has used its
 * monthly allowance (setting monthly_token_limit, 0 = no limit). Only counts are kept: which plugin, what kind of call, how many
 * tokens, when. Never what was asked or answered.
 */
class UsageMeter extends SqlRepository
{
    public function record(string $plugin, string $kind, int $tokens): void
    {
        if ($tokens <= 0) {
            return;
        }
        $tenant = Tenant::currentId();
        $this->monthTokens();   // counts what was recorded before the running totals existed, once, before this call is added
        sql_query('INSERT INTO aicore_usage (tenant_id, plugin, kind, tokens, created_at) VALUES ('
            . ($tenant === null ? 'NULL' : $tenant) . ', ' . $this->q(mb_substr($plugin, 0, 40)) . ', ' . $this->q(mb_substr($kind, 0, 16)) . ', ' . $tokens . ', ' . $this->now() . ')');
        $this->totals()->add($this->monthKey($tenant), $tokens);
        if (LearnerBudget::user() !== null) {
            LearnerBudget::add(LearnerBudget::user(), $tokens);
        }
        $this->spendCredit($tenant, $tokens);
        $this->warn($tenant, $tokens);
    }

    /** the part of a call that is above the monthly allowance is paid from the tokens the site bought (they carry over until used); never lets a failure reach the AI call */
    private function spendCredit(?int $tenant, int $tokens): void
    {
        try {
            $limit = (new AllowancePolicy())->limitFor($tenant)['limit'];
            if ($limit <= 0) {
                return;
            }
            $after = $this->monthTokens();
            $over = $after - max(max(0, $after - $tokens), $limit);
            if ($over > 0) {
                (new TokenCredit())->consume($tenant ?? 0, $over);
            }
        } catch (\Throwable $e) {
            // best effort
        }
    }

    private function totals(): RunningTotal
    {
        return new RunningTotal('aicore_usage_month', ['tenant_id', 'month_key']);
    }

    private function monthKey(?int $tenant, ?int $now = null): array
    {
        return ['tenant_id' => $tenant ?? 0, 'month_key' => date('Y-m', $now ?? time())];
    }

    /** tells the platform when this call took the site past 80% or 100% of its allowance; never lets a failure reach the AI call */
    private function warn(?int $tenant, int $tokens): void
    {
        try {
            $limit = (new AllowancePolicy())->limitFor($tenant)['limit'];
            if ($limit <= 0) {
                return;
            }
            $after = $this->monthTokens();
            $name = $tenant === null ? 'The platform' : ((new UsageReport())->tenantName($tenant) ?? 'Tenant ' . $tenant);
            (new AllowanceNotifier())->after($tenant, $name, $limit, max(0, $after - $tokens), $after);
        } catch (\Throwable $e) {
            // best effort
        }
    }

    /** tokens this site has used since the first of the month: one row read; worked out from the detail rows only the first time */
    public function monthTokens(?int $now = null): int
    {
        $tenant = Tenant::currentId();
        $key = $this->monthKey($tenant, $now);
        $total = $this->totals()->get($key);
        if ($total === null) {
            $row = $this->row('SELECT SUM(tokens) AS total FROM aicore_usage WHERE created_at >= ' . $this->q(date('Y-m-01 00:00:00', $now ?? time()))
                . ' AND ' . ($tenant === null ? 'tenant_id IS NULL' : 'tenant_id = ' . $tenant));
            $total = (int)($row['total'] ?? 0);
            $this->totals()->start($key, $total);
            $total = $this->totals()->get($key) ?? $total;
        }

        return $total;
    }

    /** whether the site still has tokens it bought */
    private function hasCredit(): bool
    {
        try {
            return (new TokenCredit())->balance(Tenant::currentId() ?? 0) > 0;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * @throws AiException when the site has used its monthly allowance
     * @throws \Plugin\KnowledgeAssistant\Core\Limit\LearnerBudgetException when the learner the call is made for has used the day's tokens
     */
    public function assertWithinLimit(): void
    {
        LearnerBudget::assertWithin();
        $limit = (new AllowancePolicy())->current()['limit'];
        if ($limit > 0 && $this->monthTokens() >= $limit && !$this->hasCredit()) {
            throw new AiException('The monthly AI allowance of this site has been used. It starts again next month, or you can buy a top-up of tokens.');
        }
    }
}
