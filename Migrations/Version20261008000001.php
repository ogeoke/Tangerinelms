<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * CV / resume import: user skills, career preferences and the CV consent log.
 */
final class Version20261008000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create core_user_skill, core_user_career_pref and core_user_cv_consent for the CV import';
    }

    public function up(Schema $schema): void
    {
        if (getDatabaseDriver() == 'mysqli') {
            $this->addSql("
                CREATE TABLE IF NOT EXISTS core_user_skill (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    user_idst INT NOT NULL,
                    skill_name VARCHAR(150) NOT NULL,
                    skill_level VARCHAR(20) NOT NULL DEFAULT 'intermediate',
                    want_to_develop TINYINT(1) NOT NULL DEFAULT 0,
                    source VARCHAR(10) NOT NULL DEFAULT 'manual',
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY uq_user_skill (user_idst, skill_name),
                    KEY idx_user_skill_user (user_idst)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
            $this->addSql("
                CREATE TABLE IF NOT EXISTS core_user_career_pref (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    user_idst INT NOT NULL,
                    desired_role VARCHAR(255) NULL,
                    desired_department VARCHAR(255) NULL,
                    learning_goals TEXT NULL,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY uq_user_career_pref (user_idst)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
            $this->addSql("
                CREATE TABLE IF NOT EXISTS core_user_cv_consent (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    user_idst INT NOT NULL,
                    consent_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    ip_address VARCHAR(64) NULL,
                    last_import_at DATETIME NULL,
                    UNIQUE KEY uq_user_cv_consent (user_idst)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
        } else {
            $this->addSql("
                IF NOT EXISTS (SELECT * FROM sysobjects WHERE name='core_user_skill' AND xtype='U')
                CREATE TABLE core_user_skill (
                    id INT IDENTITY(1,1) PRIMARY KEY,
                    user_idst INT NOT NULL,
                    skill_name NVARCHAR(150) NOT NULL,
                    skill_level NVARCHAR(20) NOT NULL DEFAULT 'intermediate',
                    want_to_develop BIT NOT NULL DEFAULT 0,
                    source NVARCHAR(10) NOT NULL DEFAULT 'manual',
                    created_at DATETIME DEFAULT GETDATE(),
                    updated_at DATETIME DEFAULT GETDATE(),
                    CONSTRAINT uq_user_skill UNIQUE (user_idst, skill_name)
                )
            ");
            $this->addSql("
                IF NOT EXISTS (SELECT * FROM sysobjects WHERE name='core_user_career_pref' AND xtype='U')
                CREATE TABLE core_user_career_pref (
                    id INT IDENTITY(1,1) PRIMARY KEY,
                    user_idst INT NOT NULL,
                    desired_role NVARCHAR(255) NULL,
                    desired_department NVARCHAR(255) NULL,
                    learning_goals NVARCHAR(MAX) NULL,
                    created_at DATETIME DEFAULT GETDATE(),
                    updated_at DATETIME DEFAULT GETDATE(),
                    CONSTRAINT uq_user_career_pref UNIQUE (user_idst)
                )
            ");
            $this->addSql("
                IF NOT EXISTS (SELECT * FROM sysobjects WHERE name='core_user_cv_consent' AND xtype='U')
                CREATE TABLE core_user_cv_consent (
                    id INT IDENTITY(1,1) PRIMARY KEY,
                    user_idst INT NOT NULL,
                    consent_at DATETIME DEFAULT GETDATE(),
                    ip_address NVARCHAR(64) NULL,
                    last_import_at DATETIME NULL,
                    CONSTRAINT uq_user_cv_consent UNIQUE (user_idst)
                )
            ");
        }
    }

    public function down(Schema $schema): void
    {
        foreach (['core_user_skill', 'core_user_career_pref', 'core_user_cv_consent'] as $table) {
            $this->addSql("DROP TABLE IF EXISTS $table");
        }
    }
}
