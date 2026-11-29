<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250731000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'multi-tenancy update';
    }

    public function up(Schema $schema): void
    {
        $dbDriver = getDatabaseDriver();
        if($dbDriver == 'mssql'){
            $this->addSql("ALTER TABLE core_domain_configs ADD admin_idst INT NULL");
            $this->addSql("ALTER TABLE core_domain_configs ADD is_active SMALLINT NULL");
        }
        else if($dbDriver == 'mysqli'){
            $this->addSql("ALTER TABLE core_domain_configs ADD COLUMN admin_idst INT NULL");
            $this->addSql("ALTER TABLE core_domain_configs ADD COLUMN is_active TINYINT(1) NULL");
        }
        $this->addSql("UPDATE core_domain_configs SET is_active = 1");
    }


    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs

    }
}
