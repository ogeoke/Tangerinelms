<?php

/*
 * PHPUnit bootstrap for the LMS Gamification plugin tests.
 * Setup, commands and the database matrix: plugins/Gamification/tests/README.md
 *
 * Database integration tests run through Tangerine365's real DbConn drivers and are
 * configured by environment variables; without them they are reported as
 * skipped, never as passed:
 *   GMF_TEST_MYSQL="host=127.0.0.1;port=3306;user=root;password=..."   (ext-mysqli)
 *   GMF_TEST_MSSQL="host=mssql,1433;user=sa;password=..."               (ext-pdo_sqlsrv)
 *   GMF_TEST_MSSQL_SQLCMD="docker exec -i <container> /opt/mssql-tools18/bin/sqlcmd -S localhost -U sa -P ... -C"
 *       (schema tests only, when pdo_sqlsrv is not installed)
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';

// Tangerine365's own safe file deletion (used by the artwork and reward image storage) is a plain class: load it for the unit tests.
if (!class_exists('Tangerine365\\lib\\Helpers\\SafeFile') && is_file(dirname(__DIR__, 3) . '/lib/Helpers/SafeFile.php')) {
    require_once dirname(__DIR__, 3) . '/lib/Helpers/SafeFile.php';
}

spl_autoload_register(static function (string $class): void {
    $prefix = 'Plugin\\Gamification\\Tests\\';
    if (strncmp($class, $prefix, strlen($prefix)) === 0) {
        $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

// Historical completion protection: the behaviour suites replay fixed historical dates, so the rules and achievements
// their fixtures create count as active since 2000. The protection's own tests pin their activation times explicitly
// (ActivationCutoff::useClock) and restore this default afterwards.
\Plugin\Gamification\Rules\ActivationCutoff::useClock(static fn(): \DateTimeImmutable => new \DateTimeImmutable('2000-01-01 00:00:00', new \DateTimeZone('UTC')));
