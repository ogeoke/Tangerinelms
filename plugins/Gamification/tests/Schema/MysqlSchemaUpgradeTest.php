<?php

namespace Plugin\Gamification\Tests\Schema;

use Plugin\Gamification\Tests\Support\Database;
use Plugin\Gamification\Tests\Support\FormaDriverDatabase;
use Plugin\Gamification\Tests\Support\TestConnection;

/** Schema upgrade tests on MySQL / MariaDB through Forma's real Mysqli driver. */
final class MysqlSchemaUpgradeTest extends SchemaUpgradeTestCase
{
    protected static function connect(): ?Database
    {
        $connection = TestConnection::mysql();
        return $connection ? new FormaDriverDatabase($connection) : null;
    }

    protected static function driverLabel(): string
    {
        return 'MySQL/MariaDB (GMF_TEST_MYSQL + ext-mysqli)';
    }
}
