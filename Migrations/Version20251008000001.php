<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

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
                    user_agent_hash CHAR(64) DEFAULT NULL,
                    window_start DATETIME NOT NULL,
                    email VARCHAR(100) DEFAULT NULL,
                    ip_count INT NOT NULL DEFAULT 0,
                    fingerprint_count INT NOT NULL DEFAULT 0,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY unique_window (ip_address, user_agent_hash, window_start),
                    INDEX idx_window (window_start)
                )
            ");
        }
        elseif($dbDriver == 'mssql'){
            $this->addSql("
                IF NOT EXISTS (SELECT * FROM sysobjects WHERE name='core_email_rate_limit' AND xtype='U')
                CREATE TABLE core_email_rate_limit (
                    id INT IDENTITY(1,1) PRIMARY KEY,
                    ip_address VARCHAR(45) NOT NULL,
                    user_agent_hash CHAR(64) NULL,
                    window_start DATETIME NOT NULL,
                    email VARCHAR(100) NULL,
                    ip_count INT NOT NULL DEFAULT 0,
                    fingerprint_count INT NOT NULL DEFAULT 0,
                    created_at DATETIME NOT NULL DEFAULT GETDATE(),
                    updated_at DATETIME NOT NULL DEFAULT GETDATE(),
                    CONSTRAINT unique_window UNIQUE (ip_address, user_agent_hash, window_start)
                )
            ");
        }

    }


    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs

    }
}
