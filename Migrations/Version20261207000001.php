<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * LDAP profile details kept on the user: employee id, department and job role. Set at each sign-in from the directory
 * entry (see Tangerine365User::syncLdapProfileFields) and left empty where the directory does not have them. Guarded,
 * so it can run again.
 */
final class Version20261207000001 extends AbstractMigration
{
    private const COLUMNS = ['employee_id', 'department', 'job_role'];

    public function getDescription(): string
    {
        return 'core_user: employee_id, department and job_role (from LDAP)';
    }

    public function up(Schema $schema): void
    {
        $mssql = getDatabaseDriver() != 'mysqli';
        $where = $mssql ? 'table_catalog = DB_NAME()' : 'table_schema = DATABASE()';
        foreach (self::COLUMNS as $column) {
            if ((int) $this->connection->fetchOne("SELECT COUNT(*) FROM information_schema.columns WHERE $where AND table_name = 'core_user' AND column_name = '$column'") > 0) {
                continue;
            }
            $this->addSql($mssql ? "ALTER TABLE core_user ADD $column NVARCHAR(255) NULL" : "ALTER TABLE core_user ADD COLUMN $column VARCHAR(255) NULL");
        }
    }

    public function down(Schema $schema): void
    {
        foreach (self::COLUMNS as $column) {
            $this->addSql("ALTER TABLE core_user DROP COLUMN $column");
        }
    }
}
