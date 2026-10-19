<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Tests\Support\TestConnection;

final class MssqlCourseAchievementTenancyTest extends CourseAchievementTenancyIntegrationTestCase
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
