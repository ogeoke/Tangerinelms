<?php

namespace Plugin\Gamification\Tests\Support;

/**
 * Loads Tangerine365's real database layer (db/DbConn.php with its Mysqli and Mssql
 * drivers) for integration tests, with the few framework globals those files
 * touch stubbed: Tangerine365\lib\Get::cfg(), logError() and Events::trigger().
 * The drivers' own query rewriting, escaping and transaction code runs
 * unchanged, so tests see exactly what the LMS would send to the server.
 */
final class Tangerine365Runtime
{
    /** @var array<int, string> errors the drivers logged through logError() */
    public static array $loggedErrors = [];

    private static bool $loaded = false;

    public static function load(): void
    {
        if (self::$loaded) {
            return;
        }
        self::$loaded = true;
        if (!defined('IN_TANGERINE365')) {
            define('IN_TANGERINE365', true);
        }
        require_once __DIR__ . '/tangerine365-stubs.php';
        $root = dirname(__DIR__, 4);
        require_once $root . '/db/DbConn.php';
        // In the LMS these are loaded by Composer's autoloader.
        require_once $root . '/db/drivers/Mysqli.php';
        require_once $root . '/db/drivers/Mssql.php';
    }
}
