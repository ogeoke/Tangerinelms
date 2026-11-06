<?php

namespace Plugin\Gamification\Infrastructure;

/**
 * TenantRegistry backed by the LMS's own tenant records, read the way core
 * TenantContext does: a Cloud tenant is a provisioned domain configuration
 * (core_domain_configs.orgId - the id stored in tenant_id columns; see
 * TenantContext::getTenantByOrgId()), and Cloud is APP_INSTANCE
 * (TenantContext::isCloudInstance()). The record is read through the
 * plugin's own connection (read-only, allow-listed core table) because the
 * command-line boot does not load core's legacy sql_query() helpers.
 * No second tenant registry is introduced.
 */
final class Tangerine365TenantRegistry implements TenantRegistry
{
    private Db $db;

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    public function isCloudInstance(): bool
    {
        return \TenantContext::isCloudInstance();
    }

    public function exists(int $tenantId): bool
    {
        if ($tenantId <= 0) {
            return false;
        }
        $rows = $this->db->selectAcrossTenants('SELECT COUNT(*) AS n FROM {core_domain_configs} d WHERE d.orgId = :id', ['id' => SqlValue::int($tenantId)]);
        return (int)($rows[0]['n'] ?? 0) > 0;
    }
}
