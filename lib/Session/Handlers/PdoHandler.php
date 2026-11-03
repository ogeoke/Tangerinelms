<?php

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

namespace Tangerine365\lib\Session\Handlers;

use Tangerine365\lib\Session\SessionConfig;
use Symfony\Component\HttpFoundation\Session\Storage\Handler\PdoSessionHandler;

class PdoHandler extends PdoSessionHandler
{
    private $table = 'sessions';
    private $idCol = 'sess_id';
    private $dataCol = 'sess_data';
    private $lifetimeCol = 'sess_lifetime';
    private $timeCol = 'sess_time';

    public function __construct(SessionConfig $config)
    {
        $options = [];
        if ($config->getPrefix()) {
            $options['db_table'] = $config->getPrefix();
        }

        $options = array_merge($options, $config->getOptions());

        // keep our own copies of column names
        $this->table = $options['db_table'] ?? $this->table;
        $this->idCol = $options['db_id_col'] ?? $this->idCol;
        $this->dataCol = $options['db_data_col'] ?? $this->dataCol;
        $this->lifetimeCol = $options['db_lifetime_col'] ?? $this->lifetimeCol;
        $this->timeCol = $options['db_time_col'] ?? $this->timeCol;

        try {
            $driver = $this->normalizeDriver($options['driver'] ?? 'mysql');
            $pdoOptions = [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            ];

            if ($driver === 'sqlsrv') {
                $server = $config->getHost();
                if ($config->getPort()) {
                    $server .= ',' . $config->getPort();
                }

                $dsn = sprintf(
                    'sqlsrv:Server=%s;Database=%s;TrustServerCertificate=true',
                    $server,
                    $config->getName()
                );

                if (\defined('\PDO::SQLSRV_ATTR_ENCODING') && \defined('\PDO::SQLSRV_ENCODING_UTF8')) {
                    $pdoOptions[\PDO::SQLSRV_ATTR_ENCODING] = \PDO::SQLSRV_ENCODING_UTF8;
                }
            } else {
                $charset = $options['charset'] ?? 'utf8mb4';
                $dsn = sprintf(
                    'mysql:host=%s;%sdbname=%s;charset=%s',
                    $config->getHost(),
                    $config->getPort() ? sprintf('port=%u;', $config->getPort()) : '',
                    $config->getName(),
                    $charset
                );
            }

            $pdo = new \PDO(
                $dsn,
                $config->getUser(),
                $config->getPassword(),
                $pdoOptions
            );

            parent::__construct($pdo, $options);

        } catch (\Throwable $exception) {
            throw $exception;
        }
    }

    private function normalizeDriver(string $driver): string
    {
        return match (strtolower($driver)) {
            'mysql', 'mysqli', 'pdo_mysql' => 'mysql',
            'mssql', 'sqlsrv', 'pdo_sqlsrv' => 'sqlsrv',
            default => strtolower($driver),
        };
    }

    protected function doWrite(string $sessionId, string $data)
    {
        $pdo = $this->getConnection();
        $driver = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);

        if ($driver !== 'sqlsrv') {
            return parent::doWrite($sessionId, $data);
        }

        $maxlifetime = (int)ini_get('session.gc_maxlifetime');

        $expiry = time() + $maxlifetime;
        $time = time();

        // convert session payload to hex
        $hexData = '0x' . bin2hex($data);

        $sessionId = $pdo->quote($sessionId);

        $sql = "
        MERGE INTO {$this->table} WITH (HOLDLOCK)
        USING (SELECT 1 AS dummy) AS src
        ON ({$this->idCol} = $sessionId)

        WHEN NOT MATCHED THEN
            INSERT ({$this->idCol}, {$this->dataCol}, {$this->lifetimeCol}, {$this->timeCol})
            VALUES ($sessionId, $hexData, $expiry, $time)

        WHEN MATCHED THEN
            UPDATE SET
                {$this->dataCol} = $hexData,
                {$this->lifetimeCol} = $expiry,
                {$this->timeCol} = $time;
    ";

        $pdo->exec($sql);

        return true;
    }

    public function createTable()
    {
        $pdo = $this->getConnection();
        $driver = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);

        // check if table already exists
        switch ($driver) {

            case 'mysql':
                $checkSql = "SHOW TABLES LIKE '{$this->table}'";
                break;

            case 'sqlite':
                $checkSql = "SELECT name FROM sqlite_master WHERE type='table' AND name='{$this->table}'";
                break;

            case 'pgsql':
                $checkSql = "SELECT to_regclass('public.{$this->table}')";
                break;

            case 'oci':
                $checkSql = "SELECT table_name FROM user_tables WHERE table_name = UPPER('{$this->table}')";
                break;

            case 'sqlsrv':
                $checkSql = "SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = '{$this->table}'";
                break;

            default:
                throw new \DomainException(sprintf(
                    'Creating the session table is currently not implemented for PDO driver "%s".',
                    $driver
                ));
        }

        $stmt = $pdo->query($checkSql);

        if ($stmt && $stmt->fetch()) {
            return; // table already exists
        }

        switch ($driver) {

            case 'mysql':
                $sql = "CREATE TABLE {$this->table} (
                {$this->idCol} VARBINARY(128) NOT NULL PRIMARY KEY,
                {$this->dataCol} LONGBLOB NOT NULL,
                {$this->lifetimeCol} INTEGER UNSIGNED NOT NULL,
                {$this->timeCol} INTEGER UNSIGNED NOT NULL
            ) COLLATE utf8mb4_bin ENGINE=InnoDB";
                break;

            case 'sqlite':
                $sql = "CREATE TABLE {$this->table} (
                {$this->idCol} TEXT NOT NULL PRIMARY KEY,
                {$this->dataCol} BLOB NOT NULL,
                {$this->lifetimeCol} INTEGER NOT NULL,
                {$this->timeCol} INTEGER NOT NULL
            )";
                break;

            case 'pgsql':
                $sql = "CREATE TABLE {$this->table} (
                {$this->idCol} VARCHAR(128) NOT NULL PRIMARY KEY,
                {$this->dataCol} BYTEA NOT NULL,
                {$this->lifetimeCol} INTEGER NOT NULL,
                {$this->timeCol} INTEGER NOT NULL
            )";
                break;

            case 'oci':
                $sql = "CREATE TABLE {$this->table} (
                {$this->idCol} VARCHAR2(128) NOT NULL PRIMARY KEY,
                {$this->dataCol} BLOB NOT NULL,
                {$this->lifetimeCol} INTEGER NOT NULL,
                {$this->timeCol} INTEGER NOT NULL
            )";
                break;

            case 'sqlsrv':
                $sql = "CREATE TABLE {$this->table} (
                {$this->idCol} VARCHAR(128) NOT NULL PRIMARY KEY,
                {$this->dataCol} VARBINARY(MAX) NOT NULL,
                {$this->lifetimeCol} INTEGER NOT NULL,
                {$this->timeCol} INTEGER NOT NULL
                )";
                break;
        }

        $pdo->exec($sql);

        // create expiry index if possible
        try {
            $pdo->exec("CREATE INDEX EXPIRY ON {$this->table} ({$this->lifetimeCol})");
        } catch (\PDOException $e) {
            // ignore if index already exists
        }
    }
}
