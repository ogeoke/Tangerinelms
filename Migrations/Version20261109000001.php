<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Gov ECMS integration.
 *
 * - learning_ecms_task: the ECMS training task of a learner on a course, kept up to date by the ECMS webhook.
 * - core_domain_configs.ecms_tenant_id: the ministry's ECMS tenant number (its CICOD number, e.g. 100003).
 * Every statement is guarded, so it can run again.
 */
final class Version20261109000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Gov ECMS integration: learning_ecms_task table and core_domain_configs.ecms_tenant_id';
    }

    public function up(Schema $schema): void
    {
        if (getDatabaseDriver() != 'mysqli') {
            $this->addSql("
                IF NOT EXISTS (SELECT * FROM sysobjects WHERE name = 'learning_ecms_task' AND xtype = 'U')
                CREATE TABLE learning_ecms_task (
                    id INT IDENTITY(1,1) NOT NULL PRIMARY KEY,
                    ticket_id NVARCHAR(64) NOT NULL,
                    id_org INT NOT NULL,
                    id_user INT NOT NULL DEFAULT 0,
                    id_course INT NOT NULL,
                    learner_email NVARCHAR(255) NOT NULL,
                    enrolment_id NVARCHAR(64) NULL,
                    status NVARCHAR(20) NOT NULL,
                    is_closed SMALLINT NOT NULL DEFAULT 0,
                    recommended_by NVARCHAR(255) NULL,
                    closed_at DATETIME NULL,
                    created_at DATETIME NULL,
                    updated_at DATETIME NULL,
                    CONSTRAINT UQ_learning_ecms_task_ticket UNIQUE (ticket_id)
                )
            ");
            $this->addSql("
                IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'IX_learning_ecms_task_user_course')
                CREATE INDEX IX_learning_ecms_task_user_course ON learning_ecms_task (id_user, id_course)
            ");
            $this->addSql("
                IF COL_LENGTH('core_domain_configs', 'ecms_tenant_id') IS NULL
                ALTER TABLE core_domain_configs ADD ecms_tenant_id NVARCHAR(32) NULL
            ");

            return;
        }

        $this->addSql("
            CREATE TABLE IF NOT EXISTS learning_ecms_task (
                id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                ticket_id VARCHAR(64) NOT NULL,
                id_org INT NOT NULL,
                id_user INT NOT NULL DEFAULT 0,
                id_course INT NOT NULL,
                learner_email VARCHAR(255) NOT NULL,
                enrolment_id VARCHAR(64) NULL,
                status VARCHAR(20) NOT NULL,
                is_closed SMALLINT NOT NULL DEFAULT 0,
                recommended_by VARCHAR(255) NULL,
                closed_at DATETIME NULL,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                UNIQUE KEY uq_ecms_task_ticket (ticket_id),
                KEY ix_ecms_task_user_course (id_user, id_course)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        if (!sql_column_exists('core_domain_configs', 'ecms_tenant_id')) {
            $this->addSql('ALTER TABLE core_domain_configs ADD COLUMN ecms_tenant_id VARCHAR(32) NULL');
        }
    }

    public function down(Schema $schema): void
    {
        if (getDatabaseDriver() != 'mysqli') {
            $this->addSql("IF EXISTS (SELECT * FROM sysobjects WHERE name = 'learning_ecms_task' AND xtype = 'U') DROP TABLE learning_ecms_task");
            $this->addSql("IF COL_LENGTH('core_domain_configs', 'ecms_tenant_id') IS NOT NULL ALTER TABLE core_domain_configs DROP COLUMN ecms_tenant_id");

            return;
        }

        $this->addSql('DROP TABLE IF EXISTS learning_ecms_task');
        $this->addSql('ALTER TABLE core_domain_configs DROP COLUMN ecms_tenant_id');
    }
}
