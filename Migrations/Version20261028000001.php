<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261028000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add onegov_permission to core_user: the permission 1Gov reported at the last SSO login, so a level changed in the LMS is not reset while 1Gov is unchanged';
    }

    public function up(Schema $schema): void
    {
        $dbDriver = getDatabaseDriver();

        if ($dbDriver === 'mssql') {
            $this->addSql("IF COL_LENGTH('core_user', 'onegov_permission') IS NULL ALTER TABLE core_user ADD onegov_permission NVARCHAR(50) NULL");
        } elseif ($dbDriver === 'mysqli') {
            // MySQL has no ADD COLUMN IF NOT EXISTS, and the column may already be there (added by hand, or by a run
            // that did not record this migration), so look for it first.
            $exists = (int) $this->connection->fetchOne(
                "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'core_user' AND COLUMN_NAME = 'onegov_permission'"
            ) > 0;

            if (!$exists) {
                $this->addSql("ALTER TABLE core_user ADD COLUMN onegov_permission VARCHAR(50) NULL");
            }
        }
    }

    public function down(Schema $schema): void
    {
        $dbDriver = getDatabaseDriver();

        if ($dbDriver === 'mssql') {
            $this->addSql("ALTER TABLE core_user DROP COLUMN onegov_permission");
        } elseif ($dbDriver === 'mysqli') {
            $this->addSql("ALTER TABLE core_user DROP COLUMN onegov_permission");
        }
    }
}
