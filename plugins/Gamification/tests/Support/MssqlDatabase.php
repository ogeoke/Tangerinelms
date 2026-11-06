<?php

namespace Plugin\Gamification\Tests\Support;

/**
 * Fallback SQL Server client for the schema tests on machines without
 * pdo_sqlsrv: runs each statement through an sqlcmd command line given in
 * GMF_TEST_MSSQL_SQLCMD, e.g.
 *   docker exec -i mssql /opt/mssql-tools18/bin/sqlcmd -S localhost -U sa -P secret -C
 * with QUOTED_IDENTIFIER and ANSI_NULLS ON (the PDO sqlsrv defaults). It does
 * not exercise Tangerine365's Mssql driver; with pdo_sqlsrv the tests use
 * Tangerine365DriverDatabase instead.
 */
final class MssqlDatabase implements Database
{
    private string $sqlcmd;
    private string $name;

    private function __construct(string $sqlcmd, string $name)
    {
        $this->sqlcmd = $sqlcmd;
        $this->name = $name;
    }

    public static function fromEnv(): ?self
    {
        $name = 'gmf_test_' . bin2hex(random_bytes(4));
        $sqlcmd = getenv('GMF_TEST_MSSQL_SQLCMD');
        if (!$sqlcmd) {
            return null;
        }
        $db = new self($sqlcmd, $name);
        $error = $db->run('CREATE DATABASE ' . $name, 'master');
        if ($error !== null) {
            throw new \RuntimeException('MSSQL: could not create test database: ' . $error);
        }
        return $db;
    }

    public function driver(): string
    {
        return 'mssql';
    }

    public function exec(string $sql): ?string
    {
        return $this->run($sql);
    }

    public function scalar(string $sql)
    {
        $out = [];
        $error = $this->run($sql, null, $out);
        if ($error !== null) {
            throw new \RuntimeException($error . "\n" . $sql);
        }
        $lines = array_values(array_filter(array_map('trim', $out), static fn($l) => $l !== ''));
        if (!$lines || $lines[0] === 'NULL') {
            return null;
        }
        return $lines[0];
    }

    public function rows(string $sql): array
    {
        throw new \RuntimeException('rows() needs pdo_sqlsrv (GMF_TEST_MSSQL); the sqlcmd fallback cannot return result sets.');
    }

    public function drop(): void
    {
        $this->run('ALTER DATABASE ' . $this->name . ' SET SINGLE_USER WITH ROLLBACK IMMEDIATE', 'master');
        $this->run('DROP DATABASE ' . $this->name, 'master');
    }

    /** Runs one statement through sqlcmd; returns null or the error text. */
    private function run(string $sql, ?string $database = null, array &$output = []): ?string
    {
        $cmd = $this->sqlcmd . ' -b -I -h -1 -W -d ' . escapeshellarg($database ?? $this->name);
        $spec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $proc = proc_open($cmd, $spec, $pipes);
        if (!is_resource($proc)) {
            return 'could not start sqlcmd';
        }
        fwrite($pipes[0], "SET NOCOUNT ON\nSET ANSI_NULLS ON\nGO\n" . $sql . "\nGO\n");
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);
        $output = explode("\n", (string)$stdout);
        if ($code !== 0 || preg_match('/^Msg \d+, Level (1[1-9]|2\d)/m', (string)$stdout)) {
            return trim($stdout . "\n" . $stderr) ?: ('sqlcmd exit code ' . $code);
        }
        return null;
    }
}
