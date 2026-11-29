<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260508000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Set existing tenant page titles from tenant company names';
    }

    public function up(Schema $schema): void
    {
        //for tenant instances
        if (isCloudInstance() || isTenantInstance()) {
            if (isMssql()) {
                $this->addSql("
                    UPDATE cs
                    SET cs.param_value = cdc.title
                    FROM core_setting cs
                    INNER JOIN core_domain_configs cdc
                        ON cdc.orgId = cs.tenant_id
                    WHERE cs.param_name IN ('page_title', 'title_organigram_chart')
                    AND cs.tenant_id IS NOT NULL
                ");
            } else {
                $this->addSql("
                    UPDATE core_setting cs
                    INNER JOIN core_domain_configs cdc 
                        ON cdc.orgId = cs.tenant_id
                    SET cs.param_value = cdc.title
                    WHERE cs.param_name IN ('page_title', 'title_organigram_chart')
                    AND cs.tenant_id IS NOT NULL
                ");
            }
        }
    }

    public function down(Schema $schema): void
    {
        // Cannot safely restore old titles because they were overwritten.
    }
}