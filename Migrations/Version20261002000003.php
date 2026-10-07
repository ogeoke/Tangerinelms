<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Add tenant mapping for Administrator Profiles.
 */
final class Version20261002000003 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'add tenant mapping for administrator profiles';
    }

    public function up(Schema $schema): void
    {
        $exists = (int)$this->connection->fetchOne(isMssql()
            ? "SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'core_adminrules_tenant'"
            : "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'core_adminrules_tenant'");
        $this->skipIf($exists > 0, 'core_adminrules_tenant already exists');

        if (isMssql()) {
            $this->addSql('
                CREATE TABLE core_adminrules_tenant (
                    id INT IDENTITY(1,1) NOT NULL,
                    idst INT NOT NULL,
                    tenant_id INT NOT NULL,
                    created_at DATETIME NULL,
                    updated_at DATETIME NULL,
                    CONSTRAINT PK_adminrules_tenant PRIMARY KEY (id),
                    CONSTRAINT UQ_adminrules_tenant UNIQUE (idst, tenant_id)
                )
            ');

            $this->addSql('
                CREATE INDEX IDX_adminrules_tenant_tenant
                ON core_adminrules_tenant (tenant_id)
            ');

            $this->addSql('
                CREATE INDEX IDX_adminrules_tenant_idst
                ON core_adminrules_tenant (idst)
            ');
        } else {
            $this->addSql('
                CREATE TABLE core_adminrules_tenant (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                    idst INT UNSIGNED NOT NULL,
                    tenant_id INT UNSIGNED NOT NULL,
                    created_at DATETIME NULL,
                    updated_at DATETIME NULL,
                    PRIMARY KEY (id),
                    UNIQUE KEY UQ_adminrules_tenant (idst, tenant_id),
                    KEY IDX_adminrules_tenant_tenant (tenant_id),
                    KEY IDX_adminrules_tenant_idst (idst)
                )
            ');
        }
    }

    public function down(Schema $schema): void
    {
    }
}