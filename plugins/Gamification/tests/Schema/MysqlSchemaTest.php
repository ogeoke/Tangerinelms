<?php

namespace Plugin\Gamification\Tests\Schema;

use Plugin\Gamification\Tests\Support\Database;
use Plugin\Gamification\Tests\Support\MysqlDatabase;

final class MysqlSchemaTest extends SchemaIntegrationTestCase
{
    protected static function connect(): ?Database
    {
        return MysqlDatabase::fromEnv();
    }

    protected static function driverLabel(): string
    {
        return 'MySQL (GMF_TEST_MYSQL)';
    }
}
