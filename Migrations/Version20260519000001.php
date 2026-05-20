<?php

declare(strict_types=1);

namespace Formalms\Migrations;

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

        $tenants = sql_query("SELECT orgId FROM core_domain_configs WHERE orgId > 1");

        while ($tenant = sql_fetch_assoc($tenants)) {

            $tenantId = (int)$tenant['orgId'];

            $exists = sql_query("SELECT id FROM core_system_variables WHERE tenant_id = $tenantId LIMIT 1");

            if ($exists && sql_num_rows($exists) > 0) {
                continue;
            }

            try {

                sql_query("START TRANSACTION");

                $result = \TenantHelper::cloneSystemVariablesForTenant($tenantId);

                if (!$result['success']) {
                    throw new Exception(implode(', ', $result['errors']));
                }

                sql_query("COMMIT");

            } catch (\Throwable $e) {

                sql_query("ROLLBACK");

                throw $e;
            }
        }
    }

    public function down(Schema $schema): void
    {
        // No rollback
    }
}