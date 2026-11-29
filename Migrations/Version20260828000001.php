<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260828000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'add tenant_id to core_tickets';
    }

    public function up(Schema $schema): void
    {
        if(isMssql()){
            if(!sql_column_exists('core_tickets', 'tenant_id')) {
                $this->addSql("IF COL_LENGTH('core_tickets', 'tenant_id') IS NULL ALTER TABLE core_tickets ADD tenant_id INT NULL");
            }
        }
        else{
            if(!sql_column_exists('core_tickets', 'tenant_id')) {
                $this->addSql("ALTER TABLE core_tickets ADD COLUMN tenant_id INT NULL");
            }
        }
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
    }
}
