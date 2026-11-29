<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260508000003 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Replicate default mail config for existing tenants';
    }

    public function up(Schema $schema): void
    {
        //for tenant instances
        if (isCloudInstance() || isTenantInstance()) {
            if (isMssql()) {
                $this->addSql("
                    INSERT INTO core_mail_configs (
                        title,
                        [system],
                        tenant_id
                    )
                    SELECT
                        mc.title,
                        mc.[system],
                        cdc.orgId
                    FROM core_mail_configs mc
                    CROSS JOIN core_domain_configs cdc
                    WHERE mc.tenant_id IS NULL
                    AND mc.[system] = 1
                    AND cdc.orgId IS NOT NULL
                    AND NOT EXISTS (
                        SELECT 1
                        FROM core_mail_configs existing
                        WHERE existing.tenant_id = cdc.orgId
                    )
                ");

                $this->addSql("
                    INSERT INTO core_mail_configs_fields (
                        mailConfigId,
                        type,
                        value
                    )
                    SELECT
                        tenantConfig.id,
                        mcf.type,
                        mcf.value
                    FROM core_mail_configs tenantConfig
                    INNER JOIN core_domain_configs cdc
                        ON cdc.orgId = tenantConfig.tenant_id
                    INNER JOIN core_mail_configs defaultConfig
                        ON defaultConfig.tenant_id IS NULL
                    AND defaultConfig.[system] = 1
                    INNER JOIN core_mail_configs_fields mcf
                        ON mcf.mailConfigId = defaultConfig.id
                    WHERE NOT EXISTS (
                        SELECT 1
                        FROM core_mail_configs_fields existingField
                        WHERE existingField.mailConfigId = tenantConfig.id
                        AND existingField.type = mcf.type
                    )
                ");
            } else {
                $this->addSql("
                    INSERT INTO core_mail_configs (
                        title,
                        `system`,
                        tenant_id
                    )
                    SELECT
                        mc.title,
                        mc.`system`,
                        cdc.orgId
                    FROM core_mail_configs mc
                    CROSS JOIN core_domain_configs cdc
                    WHERE mc.tenant_id IS NULL
                    AND mc.`system` = 1
                    AND cdc.orgId IS NOT NULL
                    AND NOT EXISTS (
                        SELECT 1
                        FROM core_mail_configs existing
                        WHERE existing.tenant_id = cdc.orgId
                    )
                ");

                $this->addSql("
                    INSERT INTO core_mail_configs_fields (
                        mailConfigId,
                        type,
                        value
                    )
                    SELECT
                        tenantConfig.id,
                        mcf.type,
                        mcf.value
                    FROM core_mail_configs tenantConfig
                    INNER JOIN core_domain_configs cdc
                        ON cdc.orgId = tenantConfig.tenant_id
                    INNER JOIN core_mail_configs defaultConfig
                        ON defaultConfig.tenant_id IS NULL
                    AND defaultConfig.`system` = 1
                    INNER JOIN core_mail_configs_fields mcf
                        ON mcf.mailConfigId = defaultConfig.id
                    WHERE NOT EXISTS (
                        SELECT 1
                        FROM core_mail_configs_fields existingField
                        WHERE existingField.mailConfigId = tenantConfig.id
                        AND existingField.type = mcf.type
                    )
                ");
            }
        }
    }

    public function down(Schema $schema): void
    {
        // No rollback. Tenants may edit these configs after migration.
    }
}