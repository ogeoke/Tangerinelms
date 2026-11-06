<?php

namespace Plugin\Gamification\Tests\Schema;

use Plugin\Gamification\Tests\Support\Database;
use Plugin\Gamification\Tests\Support\Tangerine365DriverDatabase;
use Plugin\Gamification\Tests\Support\TestConnection;

/** Schema upgrade tests on MySQL / MariaDB through Tangerine365's real Mysqli driver. */
final class MysqlSchemaUpgradeTest extends SchemaUpgradeTestCase
{
    protected static function connect(): ?Database
    {
        $connection = TestConnection::mysql();
        return $connection ? new Tangerine365DriverDatabase($connection) : null;
    }

    protected static function driverLabel(): string
    {
        return 'MySQL/MariaDB (GMF_TEST_MYSQL + ext-mysqli)';
    }
}
