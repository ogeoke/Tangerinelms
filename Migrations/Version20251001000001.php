<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251001000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'add first_complete and last_complete to learning_games_track';
    }

    public function up(Schema $schema): void
    {
        if(isMssql()){
            $this->addSql("ALTER TABLE learning_games_track ADD first_complete DATETIME NULL");
            $this->addSql("ALTER TABLE learning_games_track ADD last_complete DATETIME NULL");
        }
        else{
            $this->addSql("ALTER TABLE learning_games_track ADD COLUMN first_complete DATETIME NULL");
            $this->addSql("ALTER TABLE learning_games_track ADD COLUMN last_complete DATETIME NULL");
        }
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
    }
}
