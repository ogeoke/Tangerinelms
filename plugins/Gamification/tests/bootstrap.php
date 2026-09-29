<?php

/*
 * PHPUnit bootstrap for the LMS Gamification plugin tests.
 * Setup, commands and the database matrix: plugins/Gamification/tests/README.md
 *
 * Database integration tests run through Forma's real DbConn drivers and are
 * configured by environment variables; without them they are reported as
 * skipped, never as passed:
 *   GMF_TEST_MYSQL="host=127.0.0.1;port=3306;user=root;password=..."   (ext-mysqli)
 *   GMF_TEST_MSSQL="host=mssql,1433;user=sa;password=..."               (ext-pdo_sqlsrv)
 *   GMF_TEST_MSSQL_SQLCMD="docker exec -i <container> /opt/mssql-tools18/bin/sqlcmd -S localhost -U sa -P ... -C"
 *       (schema tests only, when pdo_sqlsrv is not installed)
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';

spl_autoload_register(static function (string $class): void {
    $prefix = 'Plugin\\Gamification\\Tests\\';
    if (strncmp($class, $prefix, strlen($prefix)) === 0) {
        $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
