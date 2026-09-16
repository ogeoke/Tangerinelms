<?php

declare(strict_types=1);

namespace Formalms\Migrations;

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
        if (sql_column_exists('core_user', 'last_activity_at')) {
            return;
        }

        if (isMssql()) {
            $this->addSql('ALTER TABLE core_user ADD last_activity_at DATETIME NULL');
        } else {
            $this->addSql('ALTER TABLE core_user ADD COLUMN last_activity_at DATETIME NULL');
        }

        $this->addSql('CREATE INDEX idx_core_user_last_activity ON core_user (last_activity_at)');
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
