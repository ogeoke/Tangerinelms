<?php

namespace Tangerine365\lib\Database;
/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2023 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

use Doctrine\DBAL\DriverManager;


use Doctrine\DBAL\Driver\PDO\PDOException;
use Doctrine\Migrations\DependencyFactory;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Doctrine\Migrations\Exception\MetadataStorageError;
use Doctrine\Migrations\Configuration\Migration\YamlFile;
use Doctrine\Migrations\Tools\Console\Command\ListCommand;
use Doctrine\Migrations\Tools\Console\Command\StatusCommand;
use Doctrine\Migrations\Tools\Console\Command\CurrentCommand;
use Doctrine\Migrations\Tools\Console\Command\MigrateCommand;
use Doctrine\Migrations\Tools\Console\Command\UpToDateCommand;
use Doctrine\Migrations\Tools\Console\Command\SyncMetadataCommand;
use Doctrine\Migrations\Configuration\Connection\ExistingConnection;


class Tangerine365Migrator
{
    private static ?Tangerine365Migrator $instance = null;

    protected $connection;

    protected $dependencyFactory;

    protected YamlFile $configFile;

    public const ADMITTABLE_COMMANDS = ['list', 'migrate', 'status', 'current', 'uptodate'];

    /**
     * @return Tangerine365Migrator
     */
    public static function getInstance(): Tangerine365Migrator
    {
        if (self::$instance === null) {
            $c = __CLASS__;
            self::$instance = new $c();
        }

        return self::$instance;
    }

    public function __construct()
    {

        $this->configFile = new YamlFile(_base_ . '/migrations.yaml');

    }

    public function setup()
    {

        $cfg = [];
        if (file_exists(_base_ . '/config.php')) {
            require _base_ . '/config.php';
        } else {
            if (file_exists(sys_get_temp_dir() . '/config.php')) {
                require sys_get_temp_dir() . '/config.php';
            }

        }

        try {
            $this->connection = DriverManager::getConnection(self::connectionParams($cfg));
            $this->dependencyFactory = DependencyFactory::fromConnection(
                $this->configFile,
                new ExistingConnection($this->connection)
            );
        } catch (PDOException $pdoException) {

        } catch (\Exception $e) {

        }

        self::renameLegacyVersions($this->connection, $this->getMigrationTableSettings());
        $this->syncMetadata();

    }

    /**
     * The Doctrine connection for the database in config.php: SQL Server (pdo_sqlsrv) or MySQL (mysqli), from db_type.
     * Shared by the browser upgrade and the command line (migrations-db.php, cli-config.php).
     */
    public static function connectionParams(array $cfg): array
    {
        return [
            'driver' => ($cfg['db_type'] ?? '') === 'mssql' ? 'pdo_sqlsrv' : 'mysqli',
            'user' => $cfg['db_user'],
            'password' => $cfg['db_pass'],
            'dbname' => $cfg['db_name'],
            'host' => $cfg['db_host'],
        ];
    }

    /**
     * Migrations moved from the Formalms\Migrations namespace to Tangerine365\Migrations. Doctrine identifies an executed
     * migration by its class name, so rows still recorded under the old name are renamed before Doctrine compares
     * them; otherwise every migration would look new and run again. Cheap once done: the LIKE finds nothing.
     */
    public static function renameLegacyVersions($connection, $storage): void
    {
        if (!$connection) {
            return;
        }
        $table = $storage->getTableName();
        $column = $storage->getVersionColumnName();
        try {
            // LIKE without a backslash in the pattern behaves the same on MySQL and SQL Server
            $connection->executeStatement(
                "UPDATE $table SET $column = REPLACE($column, ?, ?) WHERE $column LIKE 'Formalms%'",
                ['Formalms\\Migrations\\', 'Tangerine365\\Migrations\\']
            );
        } catch (\Throwable $e) {
            // no versions table yet (fresh install): nothing to rename
        }
    }

    public function executeCommand(string $command, array $args = [])
    {
        $this->setup();
        if (!in_array($command, self::ADMITTABLE_COMMANDS)) {
            throw new Exception("Not Implement Command");
        }

        if (PHP_VERSION_ID < 80000) {
            return $this->$command(extract($args));
        }
        return $this->$command(...$args);
    }

    private function migrate($debug = false, $test = false)
    {
        $response['success'] = true;
        $writeSqlFile = _base_ . "/files/logs/migration" . floor(microtime(true) * 1000) . ".sql";
        $response[$writeSqlFile] = $writeSqlFile;
        $arguments = [];
        if ($debug) {
            $arguments['--write-sql'] = $writeSqlFile;
        }

        if ($test) {
            $arguments['--dry-run'] = true;
        }

        // On SQL Server DDL is transactional, so one transaction around the whole run keeps schema locks that the
        // helpers migrations call (sql_query, sql_column_exists... on the app's own connection) wait on forever.
        // Each migration still runs in its own transaction.
        if (getDatabaseDriver() === 'mssql') {
            $this->dependencyFactory->getConfiguration()->setAllOrNothing(false);
        }

        $command = new MigrateCommand($this->dependencyFactory);

        $input = new ArrayInput($arguments);
        $input->setInteractive(false);

        $output = new BufferedOutput();


        $exitcode = $command->run($input, $output);


        $response['success'] = $exitcode === 0;
        $response['message'] = $output->fetch(); // fetch() empties the buffer: call it once
        if ($test) {
            $response['message'] = $writeSqlFile;
        }

        return $response;
    }

    private function syncMetadata()
    {

        $command = new SyncMetadataCommand($this->dependencyFactory);

        $input = new ArrayInput([]);
        $input->setInteractive(false);

        $output = new BufferedOutput();


        $exitcode = $command->run($input, $output);


        return $output->fetch();
    }

    private function uptodate()
    {


        $command = new UpToDateCommand($this->dependencyFactory);

        $input = new ArrayInput([]);
        $input->setInteractive(false);

        $output = new BufferedOutput();

        try {
            $exitcode = $command->run($input, $output);
        } catch (MetadataStorageError $e) {

            return '[ERROR]';
        }
        //if ($exitcode > 0) {
        //    throw new Exception($output->fetch());
        //}

        return $output->fetch();

    }


    private function list()
    {

        $command = new ListCommand($this->dependencyFactory);

        $input = new ArrayInput([]);
        $input->setInteractive(false);

        $output = new BufferedOutput();

        $exitcode = $command->run($input, $output);
        if ($exitcode > 0) {
            throw new Exception($output->fetch());
        }

        return $output->fetch();

    }

    private function current()
    {
        $command = new CurrentCommand($this->dependencyFactory);

        $input = new ArrayInput([]);
        $input->setInteractive(false);

        $output = new BufferedOutput();
        $exitcode = $command->run($input, $output);
        if ($exitcode > 0) {
            throw new Exception($output->fetch());
        }

        return $output->fetch();

    }

    private function status()
    {

        $command = new StatusCommand($this->dependencyFactory);
        $arguments['--show-versions'] = true;
        $input = new ArrayInput([]);
        $input->setInteractive(false);

        $output = new BufferedOutput();

        $exitcode = $command->run($input, $output);
        if ($exitcode > 0) {
            throw new Exception($output->fetch());
        }

        return $output->fetch();

    }

    /**
     * The migrations the next upgrade will run, in the order it runs them.
     *
     * @param string[] $except versions the upgrade records as executed without running them
     *
     * @return array<int, array{name: string, description: string}>
     */
    public function getPendingMigrations(array $except = []): array
    {
        $this->setup();

        $pending = [];
        foreach ($this->dependencyFactory->getMigrationStatusCalculator()->getNewMigrations()->getItems() as $item) {
            $version = (string) $item->getVersion();
            if (in_array($version, $except, true)) {
                continue;
            }
            $pending[] = [
                'name' => substr((string) strrchr($version, '\\'), 1),
                'description' => trim($item->getMigration()->getDescription()),
            ];
        }

        return $pending;
    }

    /**
     * @return \Doctrine\Migrations\Configuration\Configuration
     */
    public function getConfiguration()
    {

        return $this->configFile->getConfiguration();
    }


    public function getMigrationTableSettings()
    {

        return $this->configFile->getConfiguration()->getMetaDataStorageConfiguration();
    }

    public function getConnection() {

        return $this->connection;
    }

}

