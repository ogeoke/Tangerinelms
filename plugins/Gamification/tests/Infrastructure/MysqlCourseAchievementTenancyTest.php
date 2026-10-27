<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Tests\Support\TestConnection;

final class MysqlCourseAchievementTenancyTest extends CourseAchievementTenancyIntegrationTestCase
{
    protected static function open(): ?TestConnection
    {
        return TestConnection::mysql();
    }

    protected static function label(): string
    {
        return 'MySQL/MariaDB (GMF_TEST_MYSQL + ext-mysqli)';
    }
}
