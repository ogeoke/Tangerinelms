<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251105080401 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'rate limit table';
    }

    public function up(Schema $schema): void
    {
        if (isMssql()) {
            $this->addSql("
                IF NOT EXISTS (SELECT * FROM sysobjects WHERE name='core_rate_limit' AND xtype='U')
                BEGIN
                    CREATE TABLE core_rate_limit (
                        id INT IDENTITY(1,1) PRIMARY KEY,
                        scope NVARCHAR(50) NOT NULL,
                        ip NVARCHAR(45) NOT NULL,
                        fingerprint CHAR(64) NOT NULL,
                        window_start DATETIME NOT NULL,
                        ip_count INT DEFAULT 0,
                        fingerprint_count INT DEFAULT 0,
                        created_at DATETIME NOT NULL DEFAULT GETDATE(),
                    updated_at DATETIME NOT NULL DEFAULT GETDATE()
                    );
    
                    ALTER TABLE core_rate_limit ADD CONSTRAINT uq_window_scope_ip_fingerprint UNIQUE (window_start, scope, ip, fingerprint);
                    CREATE INDEX idx_window ON core_rate_limit(window_start); 
                END
            ");
        } else {
            $this->addSql("
                CREATE TABLE IF NOT EXISTS core_rate_limit
                (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    scope VARCHAR(50) NOT NULL, 
                    ip VARCHAR(45) NOT NULL,
                    fingerprint CHAR(64) NOT NULL,
                    window_start DATETIME NOT NULL,
                    ip_count INT UNSIGNED DEFAULT 0, 
                    fingerprint_count INT UNSIGNED DEFAULT 0,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY window_scope_ip_fingerprint (window_start, scope, ip, fingerprint),
                    INDEX idx_window (window_start)
                )
            ");
        }
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
    }
}
