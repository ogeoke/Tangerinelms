<?php

/*
 * The database connection for the Doctrine Migrations command line (bin/doctrine-migrations), for the database in
 * config.php: SQL Server or MySQL. cli-config.php uses it too.
 */

use Doctrine\DBAL\DriverManager;
use Tangerine365\lib\Database\Tangerine365Migrator;

if (file_exists(__DIR__ . '/config.php')) {
    require __DIR__ . '/config.php';
} elseif (file_exists(sys_get_temp_dir() . '/config.php')) {
    require sys_get_temp_dir() . '/config.php';
}

// migrations also call the app's own helpers (sql_query, sql_column_exists...) on its connection
\Tangerine365\db\DbConn::getInstance(null, $cfg);

$connection = DriverManager::getConnection(Tangerine365Migrator::connectionParams($cfg));

// the CLI does not go through Tangerine365Migrator::setup(), so rename pre-Tangerine365 version rows here too
$storage = (new \Doctrine\Migrations\Configuration\Migration\YamlFile(__DIR__ . '/migrations.yaml'))
    ->getConfiguration()->getMetadataStorageConfiguration();
Tangerine365Migrator::renameLegacyVersions($connection, $storage);

return $connection;
