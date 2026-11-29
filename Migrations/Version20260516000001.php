<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260516000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Replicate default app settings for existing tenants';
    }

    public function up(Schema $schema): void
    {
        if (isCloudInstance() || isTenantInstance()) {

            $currentDateFunction = isMssql() ? 'GETDATE()' : 'NOW()';

            $this->addSql("
                INSERT INTO core_appsettings (
                    param_name,
                    param_value,
                    created_at,
                    updated_at,
                    tenant_id
                )
                SELECT
                    a.param_name,
                    a.param_value,
                    {$currentDateFunction},
                    {$currentDateFunction},
                    cdc.orgId
                FROM core_appsettings a
                CROSS JOIN core_domain_configs cdc
                WHERE a.tenant_id IS NULL
                  AND cdc.orgId IS NOT NULL
                  AND NOT EXISTS (
                      SELECT 1
                      FROM core_appsettings existing
                      WHERE existing.tenant_id = cdc.orgId
                        AND existing.param_name = a.param_name
                  )
            ");
        }
    }

    public function down(Schema $schema): void
    {
        // No rollback
    }
}