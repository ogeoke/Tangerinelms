<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260916000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Track recent user activity independently from the last login time';
    }

    public function up(Schema $schema): void
    {
        if (!isMssql() && sql_column_exists('core_user', 'last_activity_at')) {
            return; // the MSSQL statements below carry their own existence guards
        }

        if (isMssql()) {
            $this->addSql("IF COL_LENGTH('core_user', 'last_activity_at') IS NULL ALTER TABLE core_user ADD last_activity_at DATETIME NULL");
        } else {
            $this->addSql('ALTER TABLE core_user ADD COLUMN last_activity_at DATETIME NULL');
        }

        $this->addSql(isMssql()
            // EXEC: compiled after the column exists when the SQL is run as one script.
            ? "IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'idx_core_user_last_activity' AND object_id = OBJECT_ID('core_user')) EXEC('CREATE INDEX idx_core_user_last_activity ON core_user (last_activity_at)')"
            : 'CREATE INDEX idx_core_user_last_activity ON core_user (last_activity_at)');
    }

    public function down(Schema $schema): void
    {
        if (!sql_column_exists('core_user', 'last_activity_at')) {
            return;
        }

        if (isMssql()) {
            $this->addSql('DROP INDEX idx_core_user_last_activity ON core_user');
            $this->addSql('ALTER TABLE core_user DROP COLUMN last_activity_at');
        } else {
            $this->addSql('ALTER TABLE core_user DROP INDEX idx_core_user_last_activity');
            $this->addSql('ALTER TABLE core_user DROP COLUMN last_activity_at');
        }
    }
}
