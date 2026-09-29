<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\DbException;
use Plugin\Gamification\Infrastructure\SqlValue;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Tests\Support\FormaDriverDatabase;
use Plugin\Gamification\Tests\Support\SqlFile;
use Plugin\Gamification\Tests\Support\TestConnection;

/**
 * Db against a real server through Forma's own driver (including its query
 * rewriting), on a freshly installed Gamification schema. Fixtures:
 * Tenant A = 101, Tenant B = 202, Enterprise = NULL.
 */
abstract class DbIntegrationTestCase extends TestCase
{
    protected const TENANT_A = 101;
    protected const TENANT_B = 202;

    private static ?TestConnection $connection = null;

    abstract protected static function open(): ?TestConnection;

    abstract protected static function label(): string;

    public static function setUpBeforeClass(): void
    {
        self::$connection = static::open();
        if (self::$connection) {
            $installer = new FormaDriverDatabase(self::$connection);
            foreach (SqlFile::statements(self::$connection->kind, 'install') as $sql) {
                $error = $installer->exec($sql);
                if ($error !== null) {
                    throw new \RuntimeException('Schema install failed: ' . $error);
                }
            }
        }
    }

    public static function tearDownAfterClass(): void
    {
        self::$connection?->drop();
        self::$connection = null;
    }

    protected function setUp(): void
    {
        if (!self::$connection) {
            $this->markTestSkipped(static::label() . ' is not configured (see tests/README.md).');
        }
    }

    protected function db(?int $tenant): Db
    {
        return new Db(self::$connection->driver, Db::driverOf(self::$connection->driver), TenantScope::forTenant($tenant));
    }

    /** Raw row by id across all tenants (verification only). */
    private function rawRow(string $table, int $id): ?array
    {
        $rows = $this->db(null)->selectAcrossTenants('SELECT * FROM {' . $table . '} WHERE id = :id', ['id' => $id]);
        return $rows[0] ?? null;
    }

    private function nextLevel(Db $db): int
    {
        return (int)$db->scalar('SELECT COALESCE(MAX(level_number), 0) + 1 FROM {levels} WHERE {tenant}');
    }

    // ------------------------------------------------------------------ typed values

    public static function trickyStrings(): array
    {
        return [
            'single quotes' => ["O'Reilly's 'quoted' text"],
            'double quotes' => ['say "hello"'],
            'backslashes' => ['C:\\path\\to\\file \\\' \\"'],
            'classic injection' => ["' OR '1'='1"],
            'drop table' => ["x'); DROP TABLE learning_gamification_levels; --"],
            'comment' => ['/* comment */ -- trailing'],
            'mysql driver rewrites' => ['a bit more, THE END; CONVERT(a, b) [bracketed] `tick` INNER JOIN'],
            'mssql driver rewrites' => ['NOW() GETDATE() WHERE 1 AND ISNULL(x) LIMIT 5 LAST_INSERT_ID()'],
            'forma prefix tokens' => ['%lms_ %adm_ %cms_ %scs_ 100% done'],
            'pdo placeholders' => ['? and :name and :1'],
            'unicode' => ['ñandú — café 日本語 🎉👩‍💻'],
            'whitespace' => ["  line\nbreak\ttab\r\n  "],
            'empty' => [''],
            'at the NVARCHAR boundary' => [str_repeat('é', 4000)],
            'beyond 4000 units' => [str_repeat('🎉', 2100)],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('trickyStrings')]
    public function testStringsRoundTripByteForByte(string $value): void
    {
        $db = $this->db(self::TENANT_A);
        $key = 'rt_' . bin2hex(random_bytes(6));
        $db->insert('settings', ['setting_key' => SqlValue::string($key, 64), 'setting_value' => SqlValue::string($value)]);
        $stored = $db->scalar('SELECT setting_value FROM {settings} WHERE {tenant} AND setting_key = :k', ['k' => $key]);
        $this->assertSame($value, (string)$stored);
        $this->assertSame(1, (int)$db->scalar('SELECT COUNT(*) FROM {settings} WHERE {tenant} AND setting_value = :v AND setting_key = :k', ['v' => $value, 'k' => $key]), 'the same value also matches in WHERE');
    }

    public function testInjectionShapedInputNeverExecutes(): void
    {
        $db = $this->db(self::TENANT_A);
        $number = $this->nextLevel($db);
        $name = "Pro'); DELETE FROM learning_gamification_levels; --";
        $id = $db->insert('levels', ['level_number' => $number, 'name' => $name, 'min_xp' => 500000 + $number]);
        $this->assertSame($name, $this->rawRow('levels', $id)['name']);
        $this->assertSame(0, (int)$db->scalar('SELECT COUNT(*) FROM {levels} WHERE {tenant} AND name = :n', ['n' => "' OR 1=1 --"]), 'OR 1=1 is just a string');
        $this->assertSame(0, count($db->select('SELECT id FROM {levels} WHERE {tenant} AND name = :n', ['n' => "x' UNION SELECT id FROM learning_gamification_settings --"])));
        $this->assertGreaterThan(0, (int)$db->scalar('SELECT COUNT(*) FROM {levels} WHERE {tenant}'), 'no row was deleted');
    }

    public function testIntegersNullBooleansDatesAndDateTimes(): void
    {
        $db = $this->db(self::TENANT_A);
        $id = $db->insert('badges', [
            'name' => 'Typed', 'xp_reward' => SqlValue::int('-2147483648'), 'max_obtainable' => 2147483647,
            'criteria_rule_id' => SqlValue::nullableInt(null), 'is_active' => false,
            'valid_from' => SqlValue::dateTime('2026-09-29 08:05:03'), 'valid_to' => SqlValue::nullableDateTime(null),
        ]);
        $row = $this->rawRow('badges', $id);
        $this->assertSame(-2147483648, (int)$row['xp_reward']);
        $this->assertSame(2147483647, (int)$row['max_obtainable']);
        $this->assertNull($row['criteria_rule_id']);
        $this->assertNull($row['valid_to']);
        $this->assertSame(0, (int)$row['is_active']);
        $this->assertSame('2026-09-29 08:05:03', substr((string)$row['valid_from'], 0, 19));
        $this->assertSame(1, (int)$db->scalar('SELECT COUNT(*) FROM {badges} WHERE {tenant} AND id = :id AND valid_from = :at AND is_active = :active', ['id' => $id, 'at' => SqlValue::dateTime('2026-09-29 08:05:03'), 'active' => false]));

        $streak = $db->insert('streak_log', ['user_id' => 900, 'activity_date' => SqlValue::date('2026-02-28')]);
        $this->assertSame('2026-02-28', substr((string)$this->rawRow('streak_log', $streak)['activity_date'], 0, 10));
        $this->assertSame(1, (int)$db->scalar('SELECT COUNT(*) FROM {streak_log} WHERE {tenant} AND activity_date = :d AND user_id = :u', ['d' => SqlValue::date('2026-02-28'), 'u' => 900]));
    }

    public function testInsertReturnsIdsAndInListsWork(): void
    {
        $db = $this->db(self::TENANT_A);
        $ids = [];
        foreach (['a', 'b', 'c'] as $n) {
            $ids[] = $db->insert('audit_log', ['action' => 'test.in_list', 'target_type' => 'x', 'target_id' => $n]);
        }
        $this->assertSame($ids, array_values(array_unique($ids)));
        $this->assertTrue($ids[0] < $ids[1] && $ids[1] < $ids[2]);
        $rows = $db->select('SELECT target_id FROM {audit_log} WHERE {tenant} AND id IN (:ids) ORDER BY id', ['ids' => SqlValue::intList([$ids[0], $ids[2]])]);
        $this->assertSame(['a', 'c'], array_column($rows, 'target_id'));
        $rows = $db->select('SELECT id FROM {audit_log} WHERE {tenant} AND target_id IN (:t) ORDER BY id', ['t' => SqlValue::stringList(['b', "x' OR '1'='1"])]);
        $this->assertSame([$ids[1]], array_map('intval', array_column($rows, 'id')));
    }

    public function testPagingIsStableAndDriverSpecific(): void
    {
        $db = $this->db(self::TENANT_A);
        foreach (range(1, 5) as $i) {
            $db->insert('audit_log', ['action' => 'test.paging', 'target_type' => 'p', 'target_id' => (string)$i]);
        }
        $page = $db->select('SELECT target_id FROM {audit_log} WHERE {tenant} AND action = :a ORDER BY id', ['a' => 'test.paging'], 2, 2);
        $this->assertSame(['3', '4'], array_column($page, 'target_id'));
    }

    // ------------------------------------------------------------------ tenant isolation

    /** @return array{a:int, b:int, e:int} ids of one level row per tenant */
    private function seedIsolationFixtures(): array
    {
        $ids = [];
        foreach (['a' => self::TENANT_A, 'b' => self::TENANT_B, 'e' => null] as $key => $tenant) {
            $db = $this->db($tenant);
            // Thresholds are unique per tenant: every fixture row gets its own (>= 900000).
            $number = $this->nextLevel($db);
            $ids[$key] = $db->insert('levels', ['level_number' => $number, 'name' => 'iso-' . $key, 'min_xp' => 900000 + $number]);
        }
        return $ids;
    }

    public function testInsertTakesTenantFromScope(): void
    {
        $ids = $this->seedIsolationFixtures();
        $this->assertSame(self::TENANT_A, (int)$this->rawRow('levels', $ids['a'])['tenant_id']);
        $this->assertSame(self::TENANT_B, (int)$this->rawRow('levels', $ids['b'])['tenant_id']);
        $this->assertNull($this->rawRow('levels', $ids['e'])['tenant_id'], 'Enterprise inserts store NULL, never 0');
    }

    public function testTenantsOnlyReadTheirOwnRows(): void
    {
        $ids = $this->seedIsolationFixtures();
        $visible = function (?int $tenant): array {
            return array_map('intval', array_column($this->db($tenant)->select('SELECT id FROM {levels} WHERE {tenant} AND min_xp >= :x', ['x' => 900000]), 'id'));
        };
        $a = $visible(self::TENANT_A);
        $b = $visible(self::TENANT_B);
        $e = $visible(null);
        $this->assertContains($ids['a'], $a);
        $this->assertNotContains($ids['b'], $a, 'A cannot read B');
        $this->assertNotContains($ids['e'], $a, 'Cloud tenants do not see Enterprise rows');
        $this->assertContains($ids['b'], $b);
        $this->assertNotContains($ids['a'], $b, 'B cannot read A');
        $this->assertContains($ids['e'], $e);
        $this->assertNotContains($ids['a'], $e, 'Enterprise sees only tenant_id IS NULL');
        $this->assertNotContains($ids['b'], $e);
        $this->assertNull($this->db(self::TENANT_A)->selectOne('SELECT id FROM {levels} WHERE {tenant} AND id = :id', ['id' => $ids['b']]), 'direct id lookup across tenants finds nothing');
    }

    public function testTenantsCannotModifyOtherTenantsRows(): void
    {
        $ids = $this->seedIsolationFixtures();
        $a = $this->db(self::TENANT_A);
        $this->assertSame(0, $a->update('levels', ['name' => 'hacked'], 'id = :id', ['id' => $ids['b']]));
        $this->assertSame(0, $a->update('levels', ['name' => 'hacked'], 'id = :id', ['id' => $ids['e']]));
        $this->assertSame(0, $a->execute('UPDATE {levels} SET min_xp = min_xp + :d WHERE {tenant} AND id = :id', ['d' => 1, 'id' => $ids['b']]));
        $this->assertSame(0, $a->execute('DELETE FROM {levels} WHERE {tenant} AND id = :id', ['id' => $ids['b']]));
        $this->assertSame(0, $this->db(null)->update('levels', ['name' => 'hacked'], 'id = :id', ['id' => $ids['a']]), 'Enterprise cannot modify tenant rows');
        $this->assertSame('iso-b', $this->rawRow('levels', $ids['b'])['name']);
        $this->assertGreaterThanOrEqual(900000, (int)$this->rawRow('levels', $ids['b'])['min_xp']);
        $this->assertSame((int)$this->rawRow('levels', $ids['b'])['level_number'] + 900000, (int)$this->rawRow('levels', $ids['b'])['min_xp'], 'min_xp unchanged by the refused increment');
        $this->assertSame('iso-e', $this->rawRow('levels', $ids['e'])['name']);
        $this->assertSame('iso-a', $this->rawRow('levels', $ids['a'])['name']);

        $this->assertSame(1, $a->update('levels', ['name' => 'renamed-a'], 'id = :id', ['id' => $ids['a']]), 'own row is updated');
        $this->assertSame('renamed-a', $this->rawRow('levels', $ids['a'])['name']);
    }

    public function testScopedAtomicIncrementTouchesOnlyTheTenantsRow(): void
    {
        $a = $this->db(self::TENANT_A);
        $b = $this->db(self::TENANT_B);
        $a->insert('user_state', ['user_id' => 7001, 'xp_total' => 100]);
        $b->insert('user_state', ['user_id' => 7002, 'xp_total' => 100]);
        $sql = 'UPDATE {user_state} SET xp_total = xp_total + :d WHERE {tenant} AND user_id IN (:u)';
        $this->assertSame(1, $a->execute($sql, ['d' => 25, 'u' => SqlValue::intList([7001, 7002])]));
        $this->assertSame(125, (int)$a->scalar('SELECT xp_total FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => 7001]));
        $this->assertSame(100, (int)$b->scalar('SELECT xp_total FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => 7002]));
    }

    // ------------------------------------------------------------------ transactions

    private function auditCount(string $action): int
    {
        return (int)$this->db(self::TENANT_A)->scalar('SELECT COUNT(*) FROM {audit_log} WHERE {tenant} AND action = :a', ['a' => $action]);
    }

    public function testTransactionCommits(): void
    {
        $db = $this->db(self::TENANT_A);
        $result = $db->transaction(function (Db $tx): string {
            $tx->insert('audit_log', ['action' => 'tx.commit', 'target_type' => 't']);
            $tx->insert('audit_log', ['action' => 'tx.commit', 'target_type' => 't']);
            $this->assertTrue($tx->inTransaction());
            return 'done';
        });
        $this->assertSame('done', $result);
        $this->assertFalse($db->inTransaction());
        $this->assertSame(2, $this->auditCount('tx.commit'));
    }

    public function testTransactionRollsBackOnException(): void
    {
        $db = $this->db(self::TENANT_A);
        try {
            $db->transaction(function (Db $tx): void {
                $tx->insert('audit_log', ['action' => 'tx.rollback', 'target_type' => 't']);
                $tx->execute('UPDATE {user_state} SET xp_total = xp_total + :d WHERE {tenant} AND user_id = :u', ['d' => 1000, 'u' => 7001]);
                throw new \RuntimeException('boom');
            });
            $this->fail('exception swallowed');
        } catch (\RuntimeException $e) {
            $this->assertSame('boom', $e->getMessage());
        }
        $this->assertFalse($db->inTransaction());
        $this->assertSame(0, $this->auditCount('tx.rollback'));
    }

    public function testTransactionRollsBackOnDatabaseError(): void
    {
        $db = $this->db(self::TENANT_A);
        $hash = str_repeat('d', 64);
        $db->insert('processed_events', ['dedupe_hash' => $hash, 'event_name' => 'tx.test']);
        try {
            $db->transaction(function (Db $tx) use ($hash): void {
                $tx->insert('audit_log', ['action' => 'tx.dberror', 'target_type' => 't']);
                $tx->insert('processed_events', ['dedupe_hash' => $hash, 'event_name' => 'tx.test']);
            });
            $this->fail('duplicate insert did not fail');
        } catch (DbException $e) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(0, $this->auditCount('tx.dberror'), 'work before the failing statement is rolled back');
    }

    public function testNestedTransactionJoinsTheOuterOne(): void
    {
        $db = $this->db(self::TENANT_A);
        try {
            $db->transaction(function (Db $outer): void {
                $outer->insert('audit_log', ['action' => 'tx.nested', 'target_type' => 'outer']);
                $outer->transaction(function (Db $inner): void {
                    $inner->insert('audit_log', ['action' => 'tx.nested', 'target_type' => 'inner']);
                });
                throw new \RuntimeException('outer fails after inner succeeded');
            });
        } catch (\RuntimeException $e) {
        }
        $this->assertSame(0, $this->auditCount('tx.nested'), 'the inner block is part of the outer transaction');
    }

    public function testCaughtInnerFailureStillRollsBackEverything(): void
    {
        $db = $this->db(self::TENANT_A);
        try {
            $db->transaction(function (Db $outer): void {
                $outer->insert('audit_log', ['action' => 'tx.inner_caught', 'target_type' => 'outer']);
                try {
                    $outer->transaction(function (): void {
                        throw new \RuntimeException('inner');
                    });
                } catch (\RuntimeException $ignored) {
                    // a careless caller swallows the inner failure
                }
            });
            $this->fail('outer commit should be refused');
        } catch (DbException $e) {
            $this->assertStringContainsString('rolled back', $e->getMessage());
        }
        $this->assertSame(0, $this->auditCount('tx.inner_caught'));
        $this->assertFalse($db->inTransaction());
        $db->transaction(fn(Db $tx) => $tx->insert('audit_log', ['action' => 'tx.after', 'target_type' => 't']));
        $this->assertSame(1, $this->auditCount('tx.after'), 'the connection is usable afterwards');
    }

    public function testFailedQueryRaisesWithoutLeakingValues(): void
    {
        $db = $this->db(self::TENANT_A);
        try {
            $db->insert('levels', ['level_number' => 1, 'name' => 'secret-value-123', 'no_such_column' => 1]);
            $this->fail('invalid insert accepted');
        } catch (DbException $e) {
            $this->assertStringNotContainsString('secret-value-123', $e->getMessage());
        }
    }
}
