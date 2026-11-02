<?php

namespace Plugin\Gamification\Tests\Support;

/**
 * Database for the schema tests backed by Tangerine365's real driver: every
 * statement goes through DbConn::query(), including the driver's query
 * rewriting (Mysqli::translateQuery / Mssql::correctQuery) and, on SQL
 * Server, PDO::prepare - exactly the path PluginmanagerAdm::importSqlFile()
 * uses when the plugin is installed.
 */
final class Tangerine365DriverDatabase implements Database
{
    private TestConnection $connection;

    public function __construct(TestConnection $connection)
    {
        $this->connection = $connection;
    }

    public function connection(): TestConnection
    {
        return $this->connection;
    }

    public function driver(): string
    {
        return $this->connection->kind;
    }

    public function exec(string $sql): ?string
    {
        $before = count(Tangerine365Runtime::$loggedErrors);
        $result = $this->connection->driver->query($sql);
        if ($result === false) {
            $error = '';
            try {
                $error = (string)$this->connection->driver->error();
            } catch (\Throwable $e) {
            }
            return $error !== '' ? $error : (Tangerine365Runtime::$loggedErrors[$before] ?? 'query failed');
        }
        return null;
    }

    public function scalar(string $sql)
    {
        $result = $this->connection->driver->query($sql);
        if ($result === false) {
            throw new \RuntimeException('query failed: ' . $sql);
        }
        $row = $this->connection->driver->fetch_row($result);
        return $row === false ? null : $row[0];
    }

    public function rows(string $sql): array
    {
        $result = $this->connection->driver->query($sql);
        if ($result === false) {
            throw new \RuntimeException('query failed: ' . $sql);
        }
        $out = [];
        while (($row = $this->connection->driver->fetch_assoc($result)) !== false && $row !== null) {
            $out[] = $row;
        }
        return $out;
    }

    public function drop(): void
    {
        $this->connection->drop();
    }
}
