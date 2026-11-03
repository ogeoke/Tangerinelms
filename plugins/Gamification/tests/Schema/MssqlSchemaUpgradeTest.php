<?php

namespace Plugin\Gamification\Tests\Schema;

use Plugin\Gamification\Tests\Support\Database;
use Plugin\Gamification\Tests\Support\Tangerine365DriverDatabase;
use Plugin\Gamification\Tests\Support\MssqlDatabase;
use Plugin\Gamification\Tests\Support\TestConnection;

/**
 * Schema tests on SQL Server through Tangerine365's real Mssql driver (pdo_sqlsrv).
 * Without pdo_sqlsrv, GMF_TEST_MSSQL_SQLCMD runs the same statements through
 * sqlcmd instead (no driver rewriting; see MssqlDatabase).
 */
final class MssqlSchemaUpgradeTest extends SchemaUpgradeTestCase
{
    protected static function connect(): ?Database
    {
        $connection = TestConnection::mssql();
        return $connection ? new Tangerine365DriverDatabase($connection) : MssqlDatabase::fromEnv();
    }

    protected static function driverLabel(): string
    {
        return 'SQL Server (GMF_TEST_MSSQL + ext-pdo_sqlsrv, or GMF_TEST_MSSQL_SQLCMD)';
    }
}
