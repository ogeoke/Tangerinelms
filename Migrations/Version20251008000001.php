<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251008000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'migration for core_email_rate _limit';
    }

    public function up(Schema $schema): void
    {
        $dbDriver = getDatabaseDriver();
        if($dbDriver == 'mysqli'){
            $this->addSql("
                CREATE TABLE IF NOT EXISTS core_email_rate_limit
                (
                    id int NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    ip_address VARCHAR(45) NOT NULL,
                    email VARCHAR(45) NOT NULL,
                    last_sent datetime NOT NULL,
                    send_count int NOT NULL
                )
            ");
        }
        elseif($dbDriver == 'mssql'){
            $this->addSql("
                IF NOT EXISTS (SELECT * FROM sysobjects WHERE name='core_email_rate_limit' AND xtype='U')
                CREATE TABLE core_email_rate_limit (
                    id INT IDENTITY(1,1) PRIMARY KEY,
                    ip_address NVARCHAR(45) NOT NULL,
                    email NVARCHAR(45) NOT NULL,
                    last_sent DATETIME NOT NULL,
                    send_count INT NOT NULL
                )
            ");
        }

    }


    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs

    }
}
