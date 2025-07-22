<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250722000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'log Final Chunk';
    }

    public function up(Schema $schema): void
    {
        $dbDriver = getDatabaseDriver();
        if($dbDriver == 'mssql'){
            $this->addSql(
                "IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'proctoring_final_chunk')
                BEGIN
                    CREATE TABLE core_chunk_path (
                        id INT IDENTITY(1,1) PRIMARY KEY,
                        idTrack INT NOT NULL,
                        session_token VARCHAR(100) NOT NULL,
                        file_path NVARCHAR(MAX) NOT NULL,
                        status VARCHAR(20) NOT NULL DEFAULT 'pending',
                        created_at DATETIME NOT NULL DEFAULT GETDATE(),
                        updated_at DATETIME DEFAULT GETDATE()
                    );
                END"
            );
        }
        else if($dbDriver == 'mysqli'){
            $this->addSql("
                CREATE TABLE core_chunk_path (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    idTrack VARCHAR(100) NOT NULL,
                    session_token VARCHAR(100) NOT NULL,
                    file_path TEXT NOT NULL,
                    status ENUM('pending', 'processing', 'done', 'error') DEFAULT 'pending',
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
                );"
            );
        }
    }


    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs

    }
}
