<?php

namespace Plugin\AiCore\Usage;

use Plugin\AiCore\Ai\AiException;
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
        $limit = Settings::monthlyTokenLimit();
        if ($limit > 0 && $this->monthTokens() >= $limit) {
            throw new AiException('The monthly AI allowance of this site has been used. It starts again next month.');
        }
    }
}
