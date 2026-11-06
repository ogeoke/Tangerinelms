<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Tests\Support\TestConnection;

/** Settings on SQL Server through Tangerine365's real Mssql driver (pdo_sqlsrv). */
final class MssqlSettingsTest extends SettingsIntegrationTestCase
{
    protected static function open(): ?TestConnection
    {
        return TestConnection::mssql();
    }

    protected static function label(): string
    {
        return 'SQL Server (GMF_TEST_MSSQL + ext-pdo_sqlsrv)';
    }
}
