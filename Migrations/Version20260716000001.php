<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260716000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add onegov_id column to core_user for 1Gov SSO integration';
    }

    public function up(Schema $schema): void
    {
        $dbDriver = getDatabaseDriver();

        if ($dbDriver === 'mssql') {
            // EXEC: the column is added in the same batch when the SQL is run as a script, so the index statement must compile later.
            $this->addSql("IF COL_LENGTH('core_user', 'onegov_id') IS NULL ALTER TABLE core_user ADD onegov_id NVARCHAR(255) NULL");
            $this->addSql("IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'UNIQ_CORE_USER_ONEGOV_ID' AND object_id = OBJECT_ID('core_user')) EXEC('CREATE UNIQUE INDEX UNIQ_CORE_USER_ONEGOV_ID ON core_user (onegov_id) WHERE onegov_id IS NOT NULL')");
        } elseif ($dbDriver === 'mysqli') {
            $this->addSql("ALTER TABLE core_user ADD COLUMN onegov_id VARCHAR(255) NULL");
            $this->addSql("CREATE UNIQUE INDEX uniq_core_user_onegov_id ON core_user (onegov_id)");
        }
    }

    public function down(Schema $schema): void
    {
        $dbDriver = getDatabaseDriver();

        if ($dbDriver === 'mssql') {
            $this->addSql("DROP INDEX UNIQ_CORE_USER_ONEGOV_ID ON core_user");
            $this->addSql("ALTER TABLE core_user DROP COLUMN onegov_id");
        } elseif ($dbDriver === 'mysqli') {
            $this->addSql("DROP INDEX uniq_core_user_onegov_id ON core_user");
            $this->addSql("ALTER TABLE core_user DROP COLUMN onegov_id");
        }
    }
}
