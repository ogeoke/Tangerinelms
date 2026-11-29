<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20240805000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE learning_courseuser SET [status]=0 WHERE [status] IS NULL;");
        //Check if the default value is already set before adding
        $this->addSql("IF EXISTS (SELECT * FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = 'learning_courseuser' AND COLUMN_NAME = 'status' AND COLUMN_DEFAULT IS NULL) BEGIN ALTER TABLE learning_courseuser ADD DEFAULT 0 FOR status; END;");

        $this->addSql("IF EXISTS (SELECT * FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = 'learning_courseuser' AND COLUMN_NAME = 'waiting' AND COLUMN_DEFAULT IS NULL) BEGIN ALTER TABLE learning_courseuser ADD DEFAULT 0 FOR waiting; END;");


    }


    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs

    }
}
