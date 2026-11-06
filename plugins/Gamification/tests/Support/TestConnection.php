<?php

namespace Plugin\Gamification\Tests\Support;

/**
 * A throwaway database on a test server, opened through Tangerine365's own driver
 * (Tangerine365\db\DbConn::getConnection). Configuration:
 *
 *   GMF_TEST_MYSQL = "host=127.0.0.1;port=3306;user=root;password=..."   (mysqli)
 *   GMF_TEST_MSSQL = "host=mssql,1433;user=sa;password=..."               (pdo_sqlsrv)
 *
 * Returns null when the variable or the PHP extension is missing, so the
 * calling test is reported as skipped (never as passed).
 */
final class TestConnection
{
    /** @var object Tangerine365\db\drivers\Mysqli|Mssql */
    public $driver;
    public string $kind;
    public string $name;
    /** @var callable */
    private $dropper;

    private function __construct($driver, string $kind, string $name, callable $dropper)
    {
        $this->driver = $driver;
        $this->kind = $kind;
        $this->name = $name;
        $this->dropper = $dropper;
    }

    public static function mysql(): ?self
    {
        $cfg = self::config('GMF_TEST_MYSQL');
        if ($cfg === null || !extension_loaded('mysqli')) {
            return null;
        }
        Tangerine365Runtime::load();
        $name = 'gmf_test_' . bin2hex(random_bytes(4));
        mysqli_report(MYSQLI_REPORT_OFF);
        $admin = new \mysqli($cfg['host'], $cfg['user'], $cfg['password'], '', (int)$cfg['port']);
        if ($admin->connect_errno) {
            throw new \RuntimeException('MySQL connection failed: ' . $admin->connect_error);
        }
        $admin->query('CREATE DATABASE ' . $name . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        // Tangerine365's Mysqli driver connects without a port argument.
        ini_set('mysqli.default_port', (string)$cfg['port']);
        $driver = \Tangerine365\db\DbConn::getConnection('mysqli', $cfg['host'], $cfg['user'], $cfg['password'], $name, false);
        if (!\Tangerine365\db\DbConn::$connected) {
            throw new \RuntimeException('Tangerine365 Mysqli driver could not connect.');
        }
        return new self($driver, 'mysqli', $name, static function () use ($admin, $name, $driver): void {
            $driver->close();
            $admin->query('DROP DATABASE IF EXISTS ' . $name);
            $admin->close();
        });
    }

    public static function mssql(): ?self
    {
        $cfg = self::config('GMF_TEST_MSSQL');
        if ($cfg === null || !extension_loaded('pdo_sqlsrv')) {
            return null;
        }
        Tangerine365Runtime::load();
        $name = 'gmf_test_' . bin2hex(random_bytes(4));
        $admin = new \PDO('sqlsrv:Server=' . $cfg['host'] . ';TrustServerCertificate=true', $cfg['user'], $cfg['password'], [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        $admin->exec('CREATE DATABASE ' . $name);
        $driver = \Tangerine365\db\DbConn::getConnection('mssql', $cfg['host'], $cfg['user'], $cfg['password'], $name, false);
        if (!\Tangerine365\db\DbConn::$connected) {
            throw new \RuntimeException('Tangerine365 Mssql driver could not connect.');
        }
        return new self($driver, 'mssql', $name, static function () use ($admin, $name, $driver): void {
            $driver->close();
            $admin->exec('ALTER DATABASE ' . $name . ' SET SINGLE_USER WITH ROLLBACK IMMEDIATE');
            $admin->exec('DROP DATABASE ' . $name);
        });
    }

    /**
     * The settings this connection was opened with, as Tangerine365's config keys
     * would give them (for the reopen tests).
     *
     * @return array{host: string, user: string, pass: string, name: string}
     */
    public function credentials(): array
    {
        $cfg = self::config($this->kind === 'mssql' ? 'GMF_TEST_MSSQL' : 'GMF_TEST_MYSQL') ?? [];
        return ['host' => (string)($cfg['host'] ?? ''), 'user' => (string)($cfg['user'] ?? ''), 'pass' => (string)($cfg['password'] ?? ''), 'name' => $this->name];
    }

    public function drop(): void
    {
        ($this->dropper)();
    }

    /**
     * Opens another Tangerine365 driver connection to an existing test database
     * (for concurrency workers in separate processes). Never drops it.
     */
    public static function attach(string $kind, string $name): self
    {
        Tangerine365Runtime::load();
        $cfg = self::config($kind === 'mssql' ? 'GMF_TEST_MSSQL' : 'GMF_TEST_MYSQL');
        if ($cfg === null) {
            throw new \RuntimeException('No configuration for ' . $kind . '.');
        }
        if ($kind === 'mysqli') {
            ini_set('mysqli.default_port', (string)$cfg['port']);
        }
        $driver = \Tangerine365\db\DbConn::getConnection($kind, $cfg['host'], $cfg['user'], $cfg['password'], $name, false);
        if (!\Tangerine365\db\DbConn::$connected) {
            throw new \RuntimeException('Tangerine365 driver could not connect.');
        }
        return new self($driver, $kind, $name, static function () use ($driver): void {
            $driver->close();
        });
    }

    private static function config(string $env): ?array
    {
        $raw = getenv($env);
        if (!$raw) {
            return null;
        }
        $cfg = [];
        foreach (explode(';', $raw) as $pair) {
            [$k, $v] = array_pad(explode('=', $pair, 2), 2, '');
            $cfg[trim($k)] = $v;
        }
        return $cfg + ['host' => '127.0.0.1', 'port' => '3306', 'user' => 'root', 'password' => ''];
    }
}
