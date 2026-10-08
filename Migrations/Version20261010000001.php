<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Approval of disciplines added from a CV: who added a system variable and whether it is approved.
 *
 * Existing rows become 'approved', so nothing changes for the lists admins already maintain.
 * A discipline a learner adds from a CV is saved as 'pending' until an administrator approves it.
 */
final class Version20261010000001 extends AbstractMigration
{
    private const TABLE = 'core_system_variables';

    public function getDescription(): string
    {
        return 'Add status, added_by, added_at, approved_by and approved_at to core_system_variables for discipline approval';
    }

    public function up(Schema $schema): void
    {
        $mssql = isMssql();
        $columns = [
            'status' => $mssql ? "NVARCHAR(10) NOT NULL DEFAULT 'approved'" : "VARCHAR(10) NOT NULL DEFAULT 'approved'",
            'added_by' => 'INT NULL',
            'added_at' => 'DATETIME NULL',
            'approved_by' => 'INT NULL',
            'approved_at' => 'DATETIME NULL',
        ];
        foreach ($columns as $name => $definition) {
            if (sql_column_exists(self::TABLE, $name)) {
                continue;
            }
            $this->addSql('ALTER TABLE ' . self::TABLE . ($mssql ? ' ADD ' : ' ADD COLUMN ') . $name . ' ' . $definition);
        }
    }

    public function down(Schema $schema): void
    {
        $names = ['status', 'added_by', 'added_at', 'approved_by', 'approved_at'];
        if (isMssql()) {
            // the status column has a default constraint that must be dropped before the column
            $this->addSql("DECLARE @c NVARCHAR(200);
                SELECT @c = dc.name FROM sys.default_constraints dc JOIN sys.columns c ON c.default_object_id = dc.object_id
                WHERE dc.parent_object_id = OBJECT_ID('" . self::TABLE . "') AND c.name = 'status';
                IF @c IS NOT NULL EXEC('ALTER TABLE " . self::TABLE . " DROP CONSTRAINT ' + @c);");
            foreach ($names as $name) {
                if (sql_column_exists(self::TABLE, $name)) {
                    $this->addSql('ALTER TABLE ' . self::TABLE . ' DROP COLUMN ' . $name);
                }
            }

            return;
        }
        foreach ($names as $name) {
            if (sql_column_exists(self::TABLE, $name)) {
                $this->addSql('ALTER TABLE ' . self::TABLE . ' DROP COLUMN ' . $name);
            }
        }
    }
}
