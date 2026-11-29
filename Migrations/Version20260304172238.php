<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260304172238 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'add metadata to core_domain_configs';
    }

    public function up(Schema $schema): void
    {
        if(isMssql()){
            if(!sql_column_exists('core_domain_configs', 'metadata')) {
                $this->addSql("IF COL_LENGTH('core_domain_configs', 'metadata') IS NULL ALTER TABLE core_domain_configs ADD metadata NVARCHAR(MAX) NULL");
            }
        }
        else{
            if(!sql_column_exists('core_domain_configs', 'metadata')) {
                $this->addSql("ALTER TABLE core_domain_configs ADD COLUMN metadata LONGTEXT NULL");
            }
        }
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
    }
}
