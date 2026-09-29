<?php

namespace Plugin\Gamification\Tests\Support;

/**
 * MySQL test database over mysqli. Configured by GMF_TEST_MYSQL, e.g.
 * "host=127.0.0.1;port=3306;user=root;password=secret".
 */
final class MysqlDatabase implements Database
{
    private \mysqli $conn;
    private string $name;

    private function __construct(\mysqli $conn, string $name)
    {
        $this->conn = $conn;
        $this->name = $name;
    }

    public static function fromEnv(): ?self
    {
        $dsn = getenv('GMF_TEST_MYSQL');
        if (!$dsn || !extension_loaded('mysqli')) {
            return null;
        }
        parse_str(str_replace(';', '&', $dsn), $cfg);
        mysqli_report(MYSQLI_REPORT_OFF);
        $conn = new \mysqli($cfg['host'] ?? '127.0.0.1', $cfg['user'] ?? 'root', $cfg['password'] ?? '', '', (int)($cfg['port'] ?? 3306));
        if ($conn->connect_errno) {
            throw new \RuntimeException('MySQL connection failed: ' . $conn->connect_error);
        }
        $name = 'gmf_test_' . bin2hex(random_bytes(4));
        $conn->query('CREATE DATABASE ' . $name . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $conn->select_db($name);
        $conn->set_charset('utf8mb4');
        return new self($conn, $name);
    }

    public function driver(): string
    {
        return 'mysqli';
    }

    public function exec(string $sql): ?string
    {
        return $this->conn->query($sql) === false ? ($this->conn->error ?: 'unknown error') : null;
    }

    public function scalar(string $sql)
    {
        $res = $this->conn->query($sql);
        if ($res === false) {
            throw new \RuntimeException($this->conn->error . "\n" . $sql);
        }
        $row = $res->fetch_row();
        return $row[0] ?? null;
    }

    public function drop(): void
    {
        $this->conn->query('DROP DATABASE IF EXISTS ' . $this->name);
        $this->conn->close();
    }
}
