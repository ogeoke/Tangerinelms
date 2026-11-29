<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250908061846 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'add tenant course catalogue id to core_domain_config table';
    }

    public function up(Schema $schema): void
    {
        if(isMssql()){
            $this->addSql("ALTER TABLE core_domain_configs ADD catalogueId INT NULL");
            $this->addSql("ALTER TABLE learning_course ALTER COLUMN box_description NVARCHAR(MAX) COLLATE Latin1_General_100_CI_AI_SC_UTF8 NULL");
            $this->addSql("ALTER TABLE learning_course ALTER COLUMN description NVARCHAR(MAX) COLLATE Latin1_General_100_CI_AI_SC_UTF8 NULL");
        }
        else{
            $this->addSql("ALTER TABLE core_domain_configs ADD COLUMN catalogueId INT NULL");
            $this->addSql("ALTER TABLE learning_course MODIFY COLUMN box_description LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL");
            $this->addSql("ALTER TABLE learning_course MODIFY COLUMN description LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL");
        }

        $this->addSql("
            UPDATE core_domain_configs
            SET catalogueId = (
                SELECT MIN(idCatalogue)
                FROM learning_catalogue 
                WHERE learning_catalogue.tenant_id = core_domain_configs.orgId
            )
            ");
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
    }
}
