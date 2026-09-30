<?php

namespace Plugin\Gamification\Tests\Schema;

use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Tests\Support\Database;
use Plugin\Gamification\Tests\Support\SqlFile;

/**
 * Upgrading an install made with the M4 schema (tests/Schema/fixtures/m4,
 * a verbatim copy of the committed M4 install.sql): running the current
 * update.sql must add the M5 columns and indexes, keep existing data, and
 * stay a no-op on every later run. One subclass per driver.
 */
abstract class SchemaUpgradeTestCase extends TestCase
{
    private const P = 'learning_gamification_';

    private static ?Database $db = null;

    abstract protected static function connect(): ?Database;

    abstract protected static function driverLabel(): string;

    public static function setUpBeforeClass(): void
    {
        self::$db = static::connect();
    }

    public static function tearDownAfterClass(): void
    {
        self::$db?->drop();
        self::$db = null;
    }

    protected function setUp(): void
    {
        if (!self::$db) {
            $this->markTestSkipped(static::driverLabel() . ' is not configured (see tests/bootstrap.php).');
        }
    }

    private function runAll(array $statements, string $what): void
    {
        foreach ($statements as $sql) {
            $this->assertNull(self::$db->exec($sql), "$what failed on:\n" . substr($sql, 0, 300));
        }
    }

    private function hasColumn(string $table, string $column): bool
    {
        $sql = self::$db->driver() === 'mssql'
            ? "SELECT COUNT(*) FROM sys.columns WHERE object_id = OBJECT_ID('" . self::P . $table . "') AND name = '$column'"
            : "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = '" . self::P . $table . "' AND column_name = '$column'";
        return (int)self::$db->scalar($sql) === 1;
    }

    private function hasIndex(string $table, string $index): bool
    {
        $sql = self::$db->driver() === 'mssql'
            ? "SELECT COUNT(*) FROM sys.indexes WHERE object_id = OBJECT_ID('" . self::P . $table . "') AND name = '$index'"
            : "SELECT COUNT(DISTINCT index_name) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = '" . self::P . $table . "' AND index_name = '$index'";
        return (int)self::$db->scalar($sql) === 1;
    }

    public function testUpgradeFromM4AddsGrantColumnsAndIndexesAndKeepsData(): void
    {
        $driver = self::$db->driver();
        $this->runAll(SqlFile::statementsOf(__DIR__ . '/fixtures/m4/' . $driver . '/install.sql'), 'M4 install');
        $this->assertFalse($this->hasColumn('user_badges', 'grant_seq'), 'fixture is the pre-M5 schema');
        $this->assertNull(self::$db->exec("INSERT INTO " . self::P . "badges (tenant_id, name) VALUES (NULL, 'Old badge')"));
        $badge = (int)self::$db->scalar('SELECT MAX(id) FROM ' . self::P . 'badges');
        $this->assertNull(self::$db->exec("INSERT INTO " . self::P . "user_badges (tenant_id, user_id, badge_id) VALUES (NULL, 42, $badge)"));

        $this->runAll(SqlFile::statements($driver, 'update'), 'update');
        $this->assertTrue($this->hasColumn('user_badges', 'grant_seq'));
        $this->assertTrue($this->hasColumn('user_badges', 'grant_key'));
        $this->assertTrue($this->hasColumn('processed_events', 'occurred_at'), 'M6 column');
        foreach ([['levels', 'gmf_levels_threshold'], ['user_badges', 'gmf_user_badges_seq'], ['user_badges', 'gmf_user_badges_key'], ['processed_events', 'gmf_processed_rule_time']] as [$table, $index]) {
            $this->assertTrue($this->hasIndex($table, $index), "$index added");
        }
        $this->assertSame(1, (int)self::$db->scalar('SELECT grant_seq FROM ' . self::P . "user_badges WHERE badge_id = $badge AND user_id = 42"), 'existing grant becomes grant #1');
        $this->assertNotNull(self::$db->exec("INSERT INTO " . self::P . "user_badges (tenant_id, user_id, badge_id, grant_seq) VALUES (NULL, 42, $badge, 1)"), 'uniqueness enforced after upgrade');
        $this->assertNotNull(self::$db->exec("INSERT INTO " . self::P . "levels (tenant_id, level_number, name, min_xp) VALUES (NULL, 99, 'Dup threshold', 500)"), 'threshold uniqueness enforced after upgrade');

        // Later updates are no-ops.
        $this->runAll(SqlFile::statements($driver, 'update'), 'second update');
        $this->runAll(SqlFile::statements($driver, 'install'), 'reinstall');
        $this->assertSame(1, (int)self::$db->scalar('SELECT COUNT(*) FROM ' . self::P . 'user_badges'));
        $this->assertSame(5, (int)self::$db->scalar('SELECT COUNT(*) FROM ' . self::P . 'levels WHERE tenant_id IS NULL'));
    }
}
