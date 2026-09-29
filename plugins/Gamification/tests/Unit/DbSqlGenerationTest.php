<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;
use Plugin\Gamification\Infrastructure\TenantScope;

/**
 * SQL generation without a server: literal rendering per driver, template
 * rules and tenant tokens. Behaviour against real servers is covered by
 * tests/Infrastructure/*DbTest.
 */
final class DbSqlGenerationTest extends TestCase
{
    private function db(string $driver, ?int $tenant = 7): Db
    {
        return new Db(new \stdClass(), $driver, TenantScope::forTenant($tenant));
    }

    public function testStringsRenderAsHexLiteralsWithNoQuotableCharacters(): void
    {
        $evil = "x' OR '1'='1'; DROP TABLE t; -- %lms_ ? :id [a] `b` \\ NOW() END; bit";
        $mysql = $this->db(Db::MYSQL)->literal(SqlValue::string($evil));
        $mssql = $this->db(Db::MSSQL)->literal(SqlValue::string($evil));
        $this->assertMatchesRegularExpression("/^_utf8mb4 X'[0-9A-F]+'$/", $mysql);
        $this->assertMatchesRegularExpression('/^CAST\(0x[0-9A-F]+ AS NVARCHAR\(\d+\)\)$/', $mssql);
        $this->assertSame($evil, hex2bin(substr($mysql, 11, -1)), 'MySQL literal is the UTF-8 bytes');
        $this->assertSame($evil, mb_convert_encoding(hex2bin(preg_replace('/^CAST\(0x([0-9A-F]+) .*$/', '$1', $mssql)), 'UTF-8', 'UTF-16LE'), 'MSSQL literal is the UTF-16LE bytes');
    }

    public function testStringLengthsAndEmptyStrings(): void
    {
        $this->assertSame("_utf8mb4 X''", $this->db(Db::MYSQL)->literal(SqlValue::string('')));
        $this->assertSame('CAST(0x AS NVARCHAR(1))', $this->db(Db::MSSQL)->literal(SqlValue::string('')));
        $this->assertStringEndsWith('AS NVARCHAR(2))', $this->db(Db::MSSQL)->literal(SqlValue::string('🎉')));
        $this->assertStringEndsWith('AS NVARCHAR(4000))', $this->db(Db::MSSQL)->literal(SqlValue::string(str_repeat('a', 4000))));
        $this->assertStringEndsWith('AS NVARCHAR(MAX))', $this->db(Db::MSSQL)->literal(SqlValue::string(str_repeat('a', 4001))));
    }

    public function testOtherTypesPerDriver(): void
    {
        foreach ([Db::MYSQL, Db::MSSQL] as $driver) {
            $db = $this->db($driver);
            $this->assertSame('NULL', $db->literal(SqlValue::null()));
            $this->assertSame('-15', $db->literal(SqlValue::int(-15)));
            $this->assertSame('1', $db->literal(SqlValue::bool(true)));
            $this->assertSame('0', $db->literal(SqlValue::bool(false)));
            $this->assertSame('1, 2, 3', $db->literal(SqlValue::intList([1, 2, 3])));
        }
        $this->assertSame("'2026-09-29'", $this->db(Db::MYSQL)->literal(SqlValue::date('2026-09-29')));
        $this->assertSame('DATEFROMPARTS(2026, 9, 29)', $this->db(Db::MSSQL)->literal(SqlValue::date('2026-09-29')));
        $this->assertSame("'2026-09-29 08:05:03'", $this->db(Db::MYSQL)->literal(SqlValue::dateTime('2026-09-29 08:05:03')));
        $this->assertSame('DATETIMEFROMPARTS(2026, 9, 29, 8, 5, 3, 0)', $this->db(Db::MSSQL)->literal(SqlValue::dateTime('2026-09-29 08:05:03')));
    }

    public function testTemplatesExpandTablesTenantAndPlaceholders(): void
    {
        $sql = $this->db(Db::MYSQL, 7)->compile('SELECT l.id FROM {levels} l WHERE {tenant:l} AND l.min_xp <= :xp AND l.name = :name', ['xp' => 500, 'name' => 'Pro']);
        $this->assertSame("SELECT l.id FROM learning_gamification_levels l WHERE l.tenant_id = 7 AND l.min_xp <= 500 AND l.name = _utf8mb4 X'50726F'", $sql);
        $enterprise = $this->db(Db::MSSQL, null)->compile('SELECT id FROM {levels} WHERE {tenant} AND id IN (:ids)', ['ids' => SqlValue::intList([1, 2])]);
        $this->assertSame('SELECT id FROM learning_gamification_levels WHERE tenant_id IS NULL AND id IN (1, 2)', $enterprise);
        $this->assertStringNotContainsString('= 0', $enterprise, 'Enterprise is IS NULL, never = 0');
    }

    public static function unsafeTemplates(): array
    {
        return [
            'string literal' => ["SELECT id FROM {levels} WHERE {tenant} AND name = 'x'"],
            'double quote' => ['SELECT "id" FROM {levels} WHERE {tenant}'],
            'semicolon' => ['SELECT id FROM {levels} WHERE {tenant}; DELETE FROM {levels} WHERE {tenant}'],
            'line comment' => ['SELECT id FROM {levels} WHERE {tenant} -- x'],
            'block comment' => ['SELECT id FROM {levels} /* x */ WHERE {tenant}'],
            'pdo placeholder' => ['SELECT id FROM {levels} WHERE {tenant} AND id = ?'],
            'percent prefix' => ['SELECT id FROM %lms_levels WHERE {tenant}'],
            'brackets' => ['SELECT [id] FROM {levels} WHERE {tenant}'],
            'backslash' => ['SELECT id FROM {levels} WHERE {tenant} AND x = \\N'],
            'ISNULL' => ['SELECT ISNULL(name, 1) FROM {levels} WHERE {tenant}'],
            'NOW' => ['SELECT id FROM {levels} WHERE {tenant} AND created_at < NOW()'],
            'LIMIT' => ['SELECT id FROM {levels} WHERE {tenant} LIMIT 5'],
            'TOP' => ['SELECT TOP 5 id FROM {levels} WHERE {tenant}'],
            'WHERE 1' => ['SELECT id FROM {levels} WHERE 1 AND {tenant}'],
            'WHERE placeholder' => ['SELECT id FROM {levels} WHERE :flag AND {tenant}'],
            'server variable' => ['SELECT @@version FROM {levels} WHERE {tenant}'],
            'BIT keyword' => ['SELECT CAST(is_active AS BIT) FROM {levels} WHERE {tenant}'],
        ];
    }

    #[DataProvider('unsafeTemplates')]
    public function testUnsafeTemplatesAreRejectedOnBothDrivers(string $template): void
    {
        foreach ([Db::MYSQL, Db::MSSQL] as $driver) {
            try {
                $this->db($driver)->compile($template, ['flag' => 1]);
                $this->fail("$driver accepted: $template");
            } catch (\InvalidArgumentException $e) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testPlaceholderAndTokenErrors(): void
    {
        $db = $this->db(Db::MYSQL);
        $cases = [
            ['SELECT id FROM {levels} WHERE {tenant} AND id = :id', []],
            ['SELECT id FROM {levels} WHERE {tenant}', ['id' => 1]],
            ['SELECT id FROM {core_group} WHERE {tenant}', []],
            ['SELECT id FROM {levels:l} WHERE {tenant}', []],
            ['SELECT id FROM {levels} WHERE {tenant:bad-alias}', []],
            ['SELECT id FROM {levels} WHERE {tenant} AND x = :v', ['v' => 1.5]],
        ];
        foreach ($cases as [$template, $params]) {
            try {
                $db->compile($template, $params);
                $this->fail('accepted: ' . $template);
            } catch (\InvalidArgumentException $e) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testScopedHelpersRefuseUnscopedOrTenantSuppliedWork(): void
    {
        $db = $this->db(Db::MYSQL);
        $attempts = [
            fn() => $db->select('SELECT id FROM {levels} WHERE id = :id', ['id' => 1]),
            fn() => $db->execute('DELETE FROM {levels} WHERE id = :id', ['id' => 1]),
            fn() => $db->insert('levels', ['tenant_id' => 9, 'name' => 'x']),
            fn() => $db->insert('levels', ['id' => 9, 'name' => 'x']),
            fn() => $db->insert('levels', ['name; DROP' => 'x']),
            fn() => $db->insert('core_user', ['name' => 'x']),
            fn() => $db->execute('UPDATE {core_user} SET lastenter = :x WHERE {tenant} AND idst = :id', ['x' => 1, 'id' => 1]),
            fn() => $db->execute('DELETE FROM {core_setting} WHERE {tenant} AND param_name = :n', ['n' => 'x']),
            fn() => $db->update('levels', ['tenant_id' => 9], 'id = :id', ['id' => 1]),
            fn() => $db->select('SELECT id FROM {levels} WHERE {tenant}', [], 10),
        ];
        foreach ($attempts as $i => $attempt) {
            try {
                $attempt();
                $this->fail('attempt ' . $i . ' was accepted');
            } catch (\InvalidArgumentException $e) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testOrderByOnlyUsesAllowListedExpressions(): void
    {
        $allowed = ['name' => 'l.name', 'xp' => 'l.min_xp'];
        $this->assertSame(' ORDER BY l.min_xp DESC', Db::orderBy('xp', $allowed, 'name', 'desc'));
        $this->assertSame(' ORDER BY l.name ASC', Db::orderBy('l.name; DROP TABLE x', $allowed, 'name', "desc'; --"));
        $this->assertSame(' ORDER BY l.name ASC', Db::orderBy(null, $allowed, 'name', null));
        $this->expectException(\InvalidArgumentException::class);
        Db::orderBy('x', $allowed, 'missing');
    }

    public function testIdentifiersAreValidated(): void
    {
        $this->assertSame('min_xp', Db::identifier('min_xp'));
        foreach (['', '1a', 'a b', 'a;b', 'a.b', 'a`', str_repeat('a', 65)] as $bad) {
            try {
                Db::identifier($bad);
                $this->fail('accepted identifier ' . $bad);
            } catch (\InvalidArgumentException $e) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
