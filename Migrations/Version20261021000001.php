<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Tag the deleted-user and deleted-enrolment archives with the tenant of the deleted user.
 * Rows archived before this migration keep a NULL tenant_id (the user is gone, so it cannot be derived).
 */
final class Version20261021000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'add tenant_id to core_deleted_user and learning_courseuser_deleted';
    }

    public function up(Schema $schema): void
    {
        $type = isMssql() ? 'INT NULL' : 'INT UNSIGNED NULL';
        $add = isMssql() ? 'ADD' : 'ADD COLUMN';

        foreach (['core_deleted_user', 'learning_courseuser_deleted'] as $table) {
            if (!sql_column_exists($table, 'tenant_id')) {
                $this->addSql(isMssql()
                    ? "IF COL_LENGTH('$table', 'tenant_id') IS NULL ALTER TABLE $table $add tenant_id $type"
                    : "ALTER TABLE $table $add tenant_id $type");
            }
        }
    }

    public function down(Schema $schema): void
    {
    }
}
