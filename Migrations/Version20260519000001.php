<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260519000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'clone system variables for existing tenants';
    }

    public function up(Schema $schema): void
    {
        if (!isCloudInstance() && !isTenantInstance()) {
            return;
        }

        // Reads go through the migrator's own connection and the writes are queued with addSql(), like any other
        // migration: sql_query() uses a second connection that, on SQL Server, waits forever for the locks this run
        // holds, and writing straight to the database would also change data on a dry run.
        $tenantIds = $this->connection->fetchFirstColumn('SELECT DISTINCT orgId FROM core_domain_configs WHERE orgId > 1');

        foreach ($tenantIds as $tenantId) {
            $tenantId = (int) $tenantId;

            if ((int) $this->connection->fetchOne('SELECT COUNT(*) FROM core_system_variables WHERE tenant_id = ?', [$tenantId]) > 0) {
                continue;
            }

            // children are matched to their cloned parent by code
            $this->abortIf(
                (int) $this->connection->fetchOne('SELECT COUNT(*) FROM (SELECT code FROM core_system_variables WHERE parent_id = 0 AND tenant_id IS NULL GROUP BY code HAVING COUNT(*) > 1) d') > 0,
                'core_system_variables has parent variables sharing a code, so they cannot be cloned by code.'
            );

            $this->addSql("
                INSERT INTO core_system_variables (parent_id, code, description, tenant_id)
                SELECT 0, code, description, {$tenantId}
                FROM core_system_variables
                WHERE parent_id = 0 AND tenant_id IS NULL
            ");

            $this->addSql("
                INSERT INTO core_system_variables (parent_id, code, description, tenant_id)
                SELECT np.id, c.code, c.description, {$tenantId}
                FROM core_system_variables c
                JOIN core_system_variables p ON p.id = c.parent_id AND p.parent_id = 0 AND p.tenant_id IS NULL
                JOIN core_system_variables np ON np.code = p.code AND np.parent_id = 0 AND np.tenant_id = {$tenantId}
                WHERE c.parent_id != 0 AND c.tenant_id IS NULL
            ");
        }
    }

    public function down(Schema $schema): void
    {
        // No rollback
    }
}
