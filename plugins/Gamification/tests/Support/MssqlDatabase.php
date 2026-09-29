<?php

namespace Plugin\Gamification\Tests\Support;

/**
 * SQL Server test database. Uses pdo_sqlsrv when available (GMF_TEST_MSSQL_DSN
 * = "sqlsrv:Server=host,port;TrustServerCertificate=1" plus GMF_TEST_MSSQL_USER /
 * GMF_TEST_MSSQL_PASSWORD), otherwise an sqlcmd command line given in
 * GMF_TEST_MSSQL_SQLCMD, e.g.
 *   docker exec -i mssql /opt/mssql-tools18/bin/sqlcmd -S localhost -U sa -P secret -C
 * Every statement runs on its own with QUOTED_IDENTIFIER and ANSI_NULLS ON,
 * which is what the LMS's PDO sqlsrv connection uses.
 */
final class MssqlDatabase implements Database
{
    private ?\PDO $pdo;
    private ?string $sqlcmd;
    private string $name;

    private function __construct(?\PDO $pdo, ?string $sqlcmd, string $name)
    {
        $this->pdo = $pdo;
        $this->sqlcmd = $sqlcmd;
        $this->name = $name;
    }

    public static function fromEnv(): ?self
    {
        $name = 'gmf_test_' . bin2hex(random_bytes(4));
        $dsn = getenv('GMF_TEST_MSSQL_DSN');
        if ($dsn && extension_loaded('pdo_sqlsrv')) {
            $pdo = new \PDO($dsn, (string)getenv('GMF_TEST_MSSQL_USER'), (string)getenv('GMF_TEST_MSSQL_PASSWORD'), [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
            $pdo->exec('CREATE DATABASE ' . $name);
            $pdo->exec('USE ' . $name);
            return new self($pdo, null, $name);
        }
        $sqlcmd = getenv('GMF_TEST_MSSQL_SQLCMD');
        if (!$sqlcmd) {
            return null;
        }
        $db = new self(null, $sqlcmd, $name);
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
        if ($this->pdo) {
            try {
                $this->pdo->exec($sql);
                return null;
            } catch (\PDOException $e) {
                return $e->getMessage();
            }
        }
        return $this->run($sql);
    }

    public function scalar(string $sql)
    {
        if ($this->pdo) {
            $value = $this->pdo->query($sql)->fetchColumn();
            return $value === false ? null : $value;
        }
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

    public function drop(): void
    {
        if ($this->pdo) {
            $this->pdo->exec('USE master');
            $this->pdo->exec('ALTER DATABASE ' . $this->name . ' SET SINGLE_USER WITH ROLLBACK IMMEDIATE');
            $this->pdo->exec('DROP DATABASE ' . $this->name);
            return;
        }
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
