<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Gov ECMS integration: learning_ecms_outbox holds the progress changes not yet accepted by ECMS.
 * The statement is guarded, so it can run again.
 */
final class Version20261109000002 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Gov ECMS integration: learning_ecms_outbox table';
    }

    public function up(Schema $schema): void
    {
        if (getDatabaseDriver() != 'mysqli') {
            $this->addSql("
                IF NOT EXISTS (SELECT * FROM sysobjects WHERE name = 'learning_ecms_outbox' AND xtype = 'U')
                CREATE TABLE learning_ecms_outbox (
                    id INT IDENTITY(1,1) NOT NULL PRIMARY KEY,
                    id_user INT NOT NULL,
                    id_course INT NOT NULL,
                    status NVARCHAR(20) NOT NULL,
                    score INT NULL,
                    occurred_at NVARCHAR(25) NOT NULL,
                    attempts INT NOT NULL DEFAULT 0,
                    last_error NVARCHAR(255) NULL,
                    failed_at DATETIME NULL,
                    INDEX IX_learning_ecms_outbox_user_course (id_user, id_course)
                )
            ");

            return;
        }

        $this->addSql("
            CREATE TABLE IF NOT EXISTS learning_ecms_outbox (
                id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                id_user INT NOT NULL,
                id_course INT NOT NULL,
                status VARCHAR(20) NOT NULL,
                score INT NULL,
                occurred_at VARCHAR(25) NOT NULL,
                attempts INT NOT NULL DEFAULT 0,
                last_error VARCHAR(255) NULL,
                failed_at DATETIME NULL,
                KEY ix_ecms_outbox_user_course (id_user, id_course)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }

    public function down(Schema $schema): void
    {
        $this->addSql(getDatabaseDriver() != 'mysqli'
            ? "IF EXISTS (SELECT * FROM sysobjects WHERE name = 'learning_ecms_outbox' AND xtype = 'U') DROP TABLE learning_ecms_outbox"
            : 'DROP TABLE IF EXISTS learning_ecms_outbox');
    }
}
