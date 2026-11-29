<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250325000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add pop function to web pages';
    }

    public function up(Schema $schema): void
    {
        $dbDriver = getDatabaseDriver();
        if($dbDriver == 'mssql'){
            $this->addSql("ALTER TABLE learning_webpages ADD show_as_popup SMALLINT NULL");
            $this->addSql("ALTER TABLE learning_webpages ADD popup_expires_at DATETIME2 NULL");
            $this->addSql("ALTER TABLE learning_webpages ALTER COLUMN description NVARCHAR(MAX) COLLATE Latin1_General_100_CI_AI_SC_UTF8 NULL");
            $this->addSql("ALTER TABLE learning_advice ALTER COLUMN description NVARCHAR(MAX) COLLATE Latin1_General_100_CI_AI_SC_UTF8 NULL");
        }
        else if($dbDriver == 'mysqli'){
            $this->addSql("ALTER TABLE learning_webpages ADD COLUMN show_as_popup TINYINT(1) NULL");
            $this->addSql("ALTER TABLE learning_webpages ADD COLUMN popup_expires_at DATETIME NULL");
            $this->addSql("ALTER TABLE learning_webpages MODIFY COLUMN description TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL");
            $this->addSql("ALTER TABLE learning_advice MODIFY COLUMN description TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL");
        }
    }


    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs

    }
}
