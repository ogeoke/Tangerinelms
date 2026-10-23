<?php

namespace Plugin\KnowledgeAssistant\Core\Limit;

use Plugin\KnowledgeAssistant\Core\Support\Settings;
use Plugin\KnowledgeAssistant\Core\Support\SqlRepository;
use Plugin\KnowledgeAssistant\Core\Support\Tenant;

/**
 * The monthly token allowance of a site, which only the platform's super administrator decides.
 *
 *   - the platform site: the platform's own allowance (knowledgeassistant_monthly_token_limit);
 *   - a tenant: the allowance the platform set for that tenant; else the default the platform set for every tenant; else, only on an installation
 *     where the platform has set neither, the tenant's own setting (how it worked before). As soon as the platform sets a default or a tenant's
 *     allowance, what a tenant writes in its own settings no longer counts, so a tenant cannot raise its own allowance.
 *
 * 0 means no limit. The rows live in aicore_tenant_limits (tenant 0 is the default for tenants).
 */
class AllowancePolicy extends SqlRepository
{
    public const DEFAULT_ROW = 0;
    public const MAX = 2000000000000;

    public const PLATFORM = 'platform';
    public const TENANT = 'tenant';
    public const DEFAULTED = 'default';
    public const OWN = 'own';

    /** @return array{limit:int, source:string} source: platform | tenant (set for this tenant) | default (the platform's default) | own (nothing set by the platform; the tenant's own setting) */
    public function limitFor(?int $tenant): array
    {
        if ($tenant === null) {
            return ['limit' => Settings::monthlyTokenLimit(), 'source' => self::PLATFORM];
        }
        $rows = $this->rows('SELECT tenant_id, token_limit FROM aicore_tenant_limits WHERE tenant_id IN (' . (int)$tenant . ', ' . self::DEFAULT_ROW . ')');
        $by = [];
        foreach ($rows as $row) {
            $by[(int)$row['tenant_id']] = (int)$row['token_limit'];
        }
        if (isset($by[$tenant])) {
            return ['limit' => $by[$tenant], 'source' => self::TENANT];
        }
        if (isset($by[self::DEFAULT_ROW])) {
            return ['limit' => $by[self::DEFAULT_ROW], 'source' => self::DEFAULTED];
        }

        // nothing set by the platform: the tenant's own setting, which is only known while the request is that tenant's
        return ['limit' => Tenant::currentId() === $tenant ? Settings::monthlyTokenLimit() : 0, 'source' => self::OWN];
    }

    /** the allowance of the site this request is for */
    public function current(): array
    {
        return $this->limitFor(Tenant::currentId());
    }

    /** @return array [tenant id => limit], the default of the tenants under 0 */
    public function all(): array
    {
        $out = [];
        foreach ($this->rows('SELECT tenant_id, token_limit FROM aicore_tenant_limits') as $row) {
            $out[(int)$row['tenant_id']] = (int)$row['token_limit'];
        }

        return $out;
    }

    /**
     * @param int|null $limit null takes the row away (the tenant follows the default again; for the default, no default)
     *
     * @return bool true when something changed
     */
    public function set(int $tenant, ?int $limit): bool
    {
        if ($tenant < 0 || ($limit !== null && ($limit < 0 || $limit > self::MAX))) {
            throw new \InvalidArgumentException('That allowance is not valid.');
        }
        $old = $this->all()[$tenant] ?? null;
        if ($old === $limit) {
            return false;
        }
        sql_query('DELETE FROM aicore_tenant_limits WHERE tenant_id = ' . $tenant);
        if ($limit !== null) {
            sql_query('INSERT INTO aicore_tenant_limits (tenant_id, token_limit, updated_at) VALUES (' . $tenant . ', ' . $limit . ', ' . $this->now() . ')');
        }

        return true;
    }
}
