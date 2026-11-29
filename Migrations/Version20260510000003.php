<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260510000003 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Replicate default mail templates for existing tenants';
    }

    public function up(Schema $schema): void
    {
        //for tenant instances
        if (isCloudInstance() || isTenantInstance()) {
            $currentDateFunction = isMssql() ? 'GETDATE()' : 'NOW()';
            if (isMssql()) {
                $this->addSql("DROP INDEX emailCode ON core_mail_templates");
                $this->addSql("
                    CREATE UNIQUE INDEX emailCode_tenant_unique
                    ON core_mail_templates (emailCode, tenant_id)
                ");
            } else {
                $this->addSql("ALTER TABLE core_mail_templates DROP INDEX emailCode");
                $this->addSql("
                    ALTER TABLE core_mail_templates
                    ADD UNIQUE emailCode_tenant_unique (emailCode, tenant_id)
                ");
            }
            
            $this->addSql("
                INSERT INTO core_mail_templates (
                    title,
                    emailCode,
                    subject,
                    body,
                    status,
                    tenant_id,
                    created_at,
                    updated_at
                )
                SELECT 
                    mt.title,
                    mt.emailCode,
                    mt.subject,
                    mt.body,
                    mt.status,
                    cdc.orgId,
                    {$currentDateFunction},
                    {$currentDateFunction}
                FROM core_mail_templates mt
                CROSS JOIN (SELECT DISTINCT orgId FROM core_domain_configs WHERE orgId IS NOT NULL) cdc
                WHERE mt.tenant_id IS NULL
                AND NOT EXISTS (
                    SELECT 1
                    FROM core_mail_templates existing
                    WHERE existing.tenant_id = cdc.orgId
                        AND existing.emailCode = mt.emailCode
                )
            ");
        }
    }

    public function down(Schema $schema): void
    {
        // No rollback
    }
}