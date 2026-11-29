<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260515000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'add tenant id to the following tables';
    }

    public function up(Schema $schema): void
    {
        if (isMssql()) {
            $this->addSql("IF COL_LENGTH('core_appbanners', 'tenant_id') IS NULL ALTER TABLE core_appbanners ADD tenant_id INT NULL");   
            $this->addSql("IF COL_LENGTH('core_appsettings', 'tenant_id') IS NULL ALTER TABLE core_appsettings ADD tenant_id INT NULL");   
        } else {
            $this->addSql("ALTER TABLE core_appbanners ADD COLUMN tenant_id INT UNSIGNED NULL");
            $this->addSql("ALTER TABLE core_appsettings ADD COLUMN tenant_id INT UNSIGNED NULL");
        }
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
    }
}
