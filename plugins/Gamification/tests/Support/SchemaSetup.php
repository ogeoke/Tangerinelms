<?php

namespace Plugin\Gamification\Tests\Support;

use Plugin\Gamification\Install\SchemaInstaller;

/**
 * Installs the schema into a test database the way the plugin does in the
 * LMS: Plugin::install() -> SchemaInstaller (pre-check, statements through
 * Tangerine365's driver, verification).
 */
final class SchemaSetup
{
    public static function installer(TestConnection $connection): SchemaInstaller
    {
        return new SchemaInstaller($connection->driver, $connection->kind);
    }

    public static function install(TestConnection $connection): void
    {
        $report = self::installer($connection)->install();
        if (!$report->ok) {
            throw new \RuntimeException("Schema install failed:\n" . implode("\n", $report->messages()));
        }
    }
}
