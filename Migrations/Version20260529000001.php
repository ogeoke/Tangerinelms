<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260529000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'add tenant id to core_code_groups';
    }

    public function up(Schema $schema): void
    {
        if(isMssql()){
            if(!sql_column_exists('core_code_groups', 'tenant_id')) {
                $this->addSql("IF COL_LENGTH('core_code_groups', 'tenant_id') IS NULL ALTER TABLE core_code_groups ADD tenant_id NVARCHAR(255) NULL");
            }
        }
        else{
            if(!sql_column_exists('core_code_groups', 'tenant_id')) {
                $this->addSql("ALTER TABLE core_code_groups ADD COLUMN tenant_id VARCHAR(255) NULL");
            }
        }
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
    }
}
