<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250627000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'user time tracking';
    }

    public function up(Schema $schema): void
    {
        $dbDriver = getDatabaseDriver();
        if($dbDriver == 'mssql'){
            $this->addSql(
                "IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'core_user_time_tracking')
                BEGIN
                    CREATE TABLE core_user_time_tracking (
                        id INT IDENTITY(1,1) PRIMARY KEY,
                        useridst INT NOT NULL,
                        date DATE NOT NULL,
                        time_spent INT NOT NULL, -- Time in seconds
                        CONSTRAINT unique_user_date UNIQUE (useridst, date)
                    )
                END"
            );
        }
        else if($dbDriver == 'mysqli'){
            $this->addSql("CREATE TABLE IF NOT EXISTS core_user_time_tracking(
                id INT AUTO_INCREMENT PRIMARY KEY,
                useridst INT NOT NULL,
                date DATE NOT NULL,
                time_spent INT NOT NULL COMMENT 'Time in seconds',
                UNIQUE KEY unique_user_date (useridst, date)
                )"
            );
        }
    }


    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs

    }
}
