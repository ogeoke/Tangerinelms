<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250510000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add pop function to web pages';
    }

    public function up(Schema $schema): void
    {
        $dbDriver = getDatabaseDriver();
        if($dbDriver == 'mssql'){
            $this->addSql("ALTER TABLE learning_testquest ALTER COLUMN title_quest NVARCHAR(MAX) COLLATE Latin1_General_100_CI_AI_SC_UTF8 NULL");
            $this->addSql("ALTER TABLE learning_testquestanswer ALTER COLUMN answer NVARCHAR(MAX) COLLATE Latin1_General_100_CI_AI_SC_UTF8 NULL");
            $this->addSql("ALTER TABLE learning_testquestanswer ALTER COLUMN comment NVARCHAR(MAX) COLLATE Latin1_General_100_CI_AI_SC_UTF8 NULL");
            $this->addSql("ALTER TABLE learning_testquest_extra ALTER COLUMN extra_info NVARCHAR(MAX) COLLATE Latin1_General_100_CI_AI_SC_UTF8 NULL");
            $this->addSql("ALTER TABLE learning_testquestanswer_associate ALTER COLUMN answer NVARCHAR(MAX) COLLATE Latin1_General_100_CI_AI_SC_UTF8 NULL");
        }
        else if($dbDriver == 'mysqli'){
            $this->addSql("ALTER TABLE learning_testquest MODIFY COLUMN title_quest LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL");
            $this->addSql("ALTER TABLE learning_testquestanswer MODIFY COLUMN answer LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL");
            $this->addSql("ALTER TABLE learning_testquestanswer MODIFY COLUMN comment LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL");
            $this->addSql("ALTER TABLE learning_testquest_extra MODIFY COLUMN extra_info LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL");
            $this->addSql("ALTER TABLE learning_testquestanswer_associate MODIFY COLUMN answer LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL");
        }
    }


    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs

    }
}
