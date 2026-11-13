<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Courses assigned to a learner by their supervisor through Gov PMS (POST /api/courses/{course_id}/assignments).
 *
 * One row per ministry, course and learner email. id_user stays 0 while the learner has no LMS account; they are enrolled
 * at their first 1Gov sign-in. Every statement is guarded, so it can run again.
 */
final class Version20261113000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Gov PMS course assignments: learning_pms_assignment table';
    }

    public function up(Schema $schema): void
    {
        if (getDatabaseDriver() != 'mysqli') {
            $this->addSql("
                IF NOT EXISTS (SELECT * FROM sysobjects WHERE name = 'learning_pms_assignment' AND xtype = 'U')
                CREATE TABLE learning_pms_assignment (
                    id INT IDENTITY(1,1) NOT NULL PRIMARY KEY,
                    id_org INT NOT NULL,
                    id_course INT NOT NULL,
                    id_user INT NOT NULL DEFAULT 0,
                    learner_email NVARCHAR(255) NOT NULL,
                    learner_name NVARCHAR(255) NULL,
                    assigned_by_email NVARCHAR(255) NOT NULL,
                    assigned_by_name NVARCHAR(255) NULL,
                    status NVARCHAR(20) NOT NULL,
                    email_sent SMALLINT NOT NULL DEFAULT 0,
                    created_at DATETIME NULL,
                    enrolled_at DATETIME NULL,
                    CONSTRAINT UQ_learning_pms_assignment UNIQUE (id_org, id_course, learner_email)
                )
            ");
            $this->addSql("
                IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'IX_learning_pms_assignment_pending')
                CREATE INDEX IX_learning_pms_assignment_pending ON learning_pms_assignment (id_org, learner_email, id_user)
            ");

            return;
        }

        $this->addSql("
            CREATE TABLE IF NOT EXISTS learning_pms_assignment (
                id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                id_org INT NOT NULL,
                id_course INT NOT NULL,
                id_user INT NOT NULL DEFAULT 0,
                learner_email VARCHAR(255) NOT NULL,
                learner_name VARCHAR(255) NULL,
                assigned_by_email VARCHAR(255) NOT NULL,
                assigned_by_name VARCHAR(255) NULL,
                status VARCHAR(20) NOT NULL,
                email_sent SMALLINT NOT NULL DEFAULT 0,
                created_at DATETIME NULL,
                enrolled_at DATETIME NULL,
                UNIQUE KEY uq_pms_assignment (id_org, id_course, learner_email),
                KEY ix_pms_assignment_pending (id_org, learner_email, id_user)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }

    public function down(Schema $schema): void
    {
        if (getDatabaseDriver() != 'mysqli') {
            $this->addSql("IF EXISTS (SELECT * FROM sysobjects WHERE name = 'learning_pms_assignment' AND xtype = 'U') DROP TABLE learning_pms_assignment");

            return;
        }

        $this->addSql('DROP TABLE IF EXISTS learning_pms_assignment');
    }
}
