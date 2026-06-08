<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260608000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'add last_updated_by id to core_tickets';
    }

    public function up(Schema $schema): void
    {
        if(isMssql()){
            if(!sql_column_exists('core_tickets', 'last_updated_by')) {
                $this->addSql("ALTER TABLE core_tickets ADD last_updated_by NVARCHAR(255) NULL");
            }
        }
        else{
            if(!sql_column_exists('core_tickets', 'last_updated_by')) {
                $this->addSql("ALTER TABLE core_tickets ADD COLUMN last_updated_by VARCHAR(255) NULL");
            }
        }
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
    }
}
