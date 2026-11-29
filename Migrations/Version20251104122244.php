<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251104122244 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'add session token to user table';
    }

    public function up(Schema $schema): void
    {
        //session_token
        if(isMssql()){
            $this->addSql("ALTER TABLE core_user ADD session_token VARCHAR(255) NULL");
        }
        else{
            $this->addSql("ALTER TABLE core_user ADD COLUMN session_token VARCHAR(255) NULL");
        }
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
    }
}
