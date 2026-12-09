<?php

/*
 * Doctrine Migrations command line (bin/doctrine-migrations): Doctrine loads this file first when it is run from
 * the project root. Same connection as migrations-db.php, for the database in config.php (SQL Server or MySQL).
 */

use Doctrine\Migrations\Configuration\Connection\ExistingConnection;
use Doctrine\Migrations\Configuration\Migration\YamlFile;
use Doctrine\Migrations\DependencyFactory;

$connection = require __DIR__ . '/migrations-db.php';
$dependencyFactory = DependencyFactory::fromConnection(new YamlFile(__DIR__ . '/migrations.yaml'), new ExistingConnection($connection));

// as in Tangerine365Migrator::migrate(): on SQL Server one transaction around the whole run deadlocks with the
// app's own connection, which migrations use too; each migration still runs in its own transaction
if (($cfg['db_type'] ?? '') === 'mssql') {
    $dependencyFactory->getConfiguration()->setAllOrNothing(false);
}

return $dependencyFactory;
