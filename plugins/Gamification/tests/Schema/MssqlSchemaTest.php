<?php

namespace Plugin\Gamification\Tests\Schema;

use Plugin\Gamification\Tests\Support\Database;
use Plugin\Gamification\Tests\Support\MssqlDatabase;

final class MssqlSchemaTest extends SchemaIntegrationTestCase
{
    protected static function connect(): ?Database
    {
        return MssqlDatabase::fromEnv();
    }

    protected static function driverLabel(): string
    {
        return 'SQL Server (GMF_TEST_MSSQL_DSN or GMF_TEST_MSSQL_SQLCMD)';
    }
}
