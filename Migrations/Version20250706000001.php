<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250706000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'scheduler log and calendar start date edit';
    }

    public function up(Schema $schema): void
    {
        $dbDriver = getDatabaseDriver();
        if($dbDriver == 'mssql'){
            $this->addSql("ALTER TABLE core_calendar ALTER COLUMN start_date datetime NULL");
            $this->addSql(
                "IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'task_runs')
                BEGIN
                    CREATE TABLE task_runs (
                        task_name NVARCHAR(255) PRIMARY KEY,
                        last_run DATETIME
                    )
                END"
            );
        }
        else if($dbDriver == 'mysqli'){
            $this->addSql("ALTER TABLE core_calendar MODIFY COLUMN start_date datetime NULL");
            $this->addSql("CREATE TABLE IF NOT EXISTS task_runs(
                task_name VARCHAR(255) PRIMARY KEY,
                last_run DATETIME
                )"
            );
        }
    }


    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs

    }
}
