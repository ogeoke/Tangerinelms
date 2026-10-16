<?php

namespace Plugin\AiCore\Usage;

use Plugin\AiCore\Ai\AiException;
use Plugin\AiCore\Limit\AllowanceNotifier;
use Plugin\AiCore\Limit\AllowancePolicy;
use Plugin\AiCore\Support\Settings;
use Plugin\AiCore\Support\SqlRepository;
use Plugin\AiCore\Support\Tenant;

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
        sql_query('INSERT INTO aicore_usage (tenant_id, plugin, kind, tokens, created_at) VALUES ('
            . ($tenant === null ? 'NULL' : $tenant) . ', ' . $this->q(mb_substr($plugin, 0, 40)) . ', ' . $this->q(mb_substr($kind, 0, 16)) . ', ' . $tokens . ', ' . $this->now() . ')');
        $this->warn($tenant, $tokens);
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

    /** tokens this site has used since the first of the month */
    public function monthTokens(?int $now = null): int
    {
        $tenant = Tenant::currentId();
        $row = $this->row('SELECT SUM(tokens) AS total FROM aicore_usage WHERE created_at >= ' . $this->q(date('Y-m-01 00:00:00', $now ?? time()))
            . ' AND ' . ($tenant === null ? 'tenant_id IS NULL' : 'tenant_id = ' . $tenant));

        return (int)($row['total'] ?? 0);
    }

    /**
     * @throws AiException when the site has used its monthly allowance
     */
    public function assertWithinLimit(): void
    {
        $limit = (new AllowancePolicy())->current()['limit'];
        if ($limit > 0 && $this->monthTokens() >= $limit) {
            throw new AiException('The monthly AI allowance of this site has been used. It starts again next month.');
        }
    }
}
