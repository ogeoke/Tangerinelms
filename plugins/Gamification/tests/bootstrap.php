<?php

/*
 * PHPUnit bootstrap for the LMS Gamification plugin tests.
 *
 * Run from the repository root with PHPUnit 10+:
 *   phpunit -c plugins/Gamification/phpunit.xml.dist
 *
 * Schema integration tests need throwaway database servers:
 *   GMF_TEST_MYSQL="host=127.0.0.1;port=3306;user=root;password=..."
 *   GMF_TEST_MSSQL_DSN / _USER / _PASSWORD   (pdo_sqlsrv), or
 *   GMF_TEST_MSSQL_SQLCMD="docker exec -i <container> /opt/mssql-tools18/bin/sqlcmd -S localhost -U sa -P ... -C"
 * Without them those tests are reported as skipped, never as passed.
 */

spl_autoload_register(static function (string $class): void {
    $prefix = 'Plugin\\Gamification\\Tests\\';
    if (strncmp($class, $prefix, strlen($prefix)) === 0) {
        $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
