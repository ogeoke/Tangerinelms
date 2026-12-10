<?php

/*
 * Doctrine command line, for the database in config.php (SQL Server or MySQL). Doctrine loads this file when run from
 * the project root:
 * - bin/doctrine-migrations takes the migrations setup it returns, with the connection from migrations-db.php
 * - bin/doctrine (ORM console, for the Entity classes) finds $ormHelperSet in the global scope (not $helperSet: it overwrites that one with the return value)
 */

use Doctrine\Migrations\Configuration\Connection\ExistingConnection;
use Doctrine\Migrations\Configuration\Migration\YamlFile;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\Console\ConsoleRunner;

$connection = require __DIR__ . '/migrations-db.php';
$dependencyFactory = DependencyFactory::fromConnection(new YamlFile(__DIR__ . '/migrations.yaml'), new ExistingConnection($connection));

// as in Tangerine365Migrator::migrate(): on SQL Server one transaction around the whole run deadlocks with the
// app's own connection, which migrations use too; each migration still runs in its own transaction
if (($cfg['db_type'] ?? '') === 'mssql') {
    $dependencyFactory->getConfiguration()->setAllOrNothing(false);
}

// the ORM console only: the migrations one never needs the entity manager
if (!class_exists(\Doctrine\Migrations\Tools\Console\ConsoleRunner::class, false)) {
    $entityManager = new EntityManager($connection, ORMSetup::createAnnotationMetadataConfiguration([__DIR__ . '/Entity'], true));
    $connection->getDatabasePlatform()->registerDoctrineTypeMapping('enum', 'string');
    $ormHelperSet = ConsoleRunner::createHelperSet($entityManager);
}

return $dependencyFactory;
