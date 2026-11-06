<?php

namespace Plugin\Gamification\Tests\Schema;

use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Tests\Support\Database;
use Plugin\Gamification\Tests\Support\Tangerine365DriverDatabase;
use Plugin\Gamification\Tests\Support\SchemaSetup;
use Plugin\Gamification\Tests\Support\SqlFile;

/**
 * Runs the real db/<driver>/*.sql files, statement by statement exactly as
 * the Plugin Manager would, against a throwaway database, then checks the
 * lifecycle behaviour and the constraints that protect data integrity and
 * tenant isolation. One subclass per driver.
 */
abstract class SchemaIntegrationTestCase extends TestCase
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

    private function db(): Database
    {
        return self::$db;
    }

    /**
     * One Plugin Manager lifecycle step: db/<driver>/<step>.sql is imported
     * (none of them executes anything), then for install / update the plugin
     * applies schema.sql through SchemaInstaller - exactly what
     * PluginmanagerAdm::callPluginMethod() -> Plugin::install() / update() do.
     */
    private function runScript(string $step): void
    {
        $this->assertSame([], SqlFile::statements($this->db()->driver(), $step), "$step.sql executes nothing");
        if (in_array($step, ['install', 'update'], true)) {
            if (!$this->db() instanceof Tangerine365DriverDatabase) {
                $this->markTestSkipped('The installer needs Tangerine365\'s driver (GMF_TEST_MSSQL / GMF_TEST_MYSQL).');
            }
            $report = SchemaSetup::installer($this->db()->connection())->install();
            $this->assertTrue($report->ok, "$step:\n" . implode("\n", $report->messages()));
            return;
        }
        foreach (SqlFile::statements($this->db()->driver(), $step) as $sql) {
            $error = $this->db()->exec($sql);
            $this->assertNull($error, "$step.sql failed on:\n" . substr($sql, 0, 300) . "\n\n" . $error);
        }
    }

    private function rows(string $table, string $where = ''): int
    {
        return (int)$this->db()->scalar('SELECT COUNT(*) FROM ' . self::P . $table . ($where !== '' ? ' WHERE ' . $where : ''));
    }

    private function tableExists(string $table): bool
    {
        $sql = $this->db()->driver() === 'mssql'
            ? "SELECT COUNT(*) FROM sys.tables WHERE name = '" . self::P . $table . "'"
            : "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = '" . self::P . $table . "'";
        return (int)$this->db()->scalar($sql) === 1;
    }

    /** The database's current time, as SQL. */
    private function now(): string
    {
        return $this->db()->driver() === 'mssql' ? 'GETDATE()' : 'CURRENT_TIMESTAMP';
    }

    private function assertAccepted(string $sql): void
    {
        $this->assertNull($this->db()->exec($sql), 'should be accepted: ' . $sql);
    }

    private function assertRejected(string $sql, string $why): void
    {
        $this->assertNotNull($this->db()->exec($sql), 'should be rejected (' . $why . '): ' . $sql);
    }

    private function ledgerRow(?int $tenant, int $user, ?int $reversalOf = null): string
    {
        return 'INSERT INTO ' . self::P . 'xp_ledger (tenant_id, user_id, entry_type, source_type, amount, applied_amount, balance_after, reversal_of_id) VALUES ('
            . ($tenant === null ? 'NULL' : $tenant) . ", $user, '" . ($reversalOf ? 'reversal' : 'award') . "', 'manual', 10, 10, 10, " . ($reversalOf ?? 'NULL') . ')';
    }

    // ------------------------------------------------------------------ lifecycle

    public function testFreshInstallCreatesEveryTableAndSeedsEnterpriseDefaults(): void
    {
        $this->runScript('install');
        foreach (array_keys(SqlFile::tables($this->db()->driver())) as $table) {
            $this->assertTrue($this->tableExists(substr($table, strlen(self::P))), "$table missing");
        }
        $this->assertSame(6, $this->rows('settings', "tenant_id IS NULL AND setting_key <> '_schema_verified'"));
        $this->assertSame(5, $this->rows('levels', 'tenant_id IS NULL'));
        $this->assertSame(0, $this->rows('settings', 'tenant_id IS NOT NULL'), 'no tenant rows are seeded by SQL');
        $this->assertSame(0, $this->rows('levels', 'tenant_id = 0'), 'Enterprise is NULL, never 0');
        $this->assertSame('XP', $this->db()->scalar("SELECT setting_value FROM " . self::P . "settings WHERE tenant_id IS NULL AND setting_key = 'xp_plural'"));
        $this->assertSame(0, (int)$this->db()->scalar("SELECT min_xp FROM " . self::P . "levels WHERE tenant_id IS NULL AND level_number = 1"));
    }

    /**
     * Every foreign key of the installed schema, read back from the database
     * catalog: [child table, child column, child type, parent table, parent column, parent type].
     * Types are the full column type (MySQL COLUMN_TYPE, e.g. "int unsigned";
     * SQL Server type name + length / precision).
     *
     * @return array<int, array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string}>
     */
    private function foreignKeys(): array
    {
        if ($this->db()->driver() === 'mssql') {
            $sql = "SELECT OBJECT_NAME(fkc.parent_object_id) AS child_table, pc.name AS child_column,"
                . " CONCAT(pt.name, '(', pc.max_length, ',', pc.precision, ',', pc.scale, ')') AS child_type,"
                . " OBJECT_NAME(fkc.referenced_object_id) AS parent_table, rc.name AS parent_column,"
                . " CONCAT(rt.name, '(', rc.max_length, ',', rc.precision, ',', rc.scale, ')') AS parent_type"
                . " FROM sys.foreign_key_columns fkc"
                . " JOIN sys.columns pc ON pc.object_id = fkc.parent_object_id AND pc.column_id = fkc.parent_column_id"
                . " JOIN sys.types pt ON pt.user_type_id = pc.user_type_id"
                . " JOIN sys.columns rc ON rc.object_id = fkc.referenced_object_id AND rc.column_id = fkc.referenced_column_id"
                . " JOIN sys.types rt ON rt.user_type_id = rc.user_type_id"
                . " WHERE OBJECT_NAME(fkc.parent_object_id) LIKE 'learning[_]gamification[_]%'";
        } else {
            $sql = "SELECT k.TABLE_NAME AS child_table, k.COLUMN_NAME AS child_column, cc.COLUMN_TYPE AS child_type,"
                . " k.REFERENCED_TABLE_NAME AS parent_table, k.REFERENCED_COLUMN_NAME AS parent_column, pc.COLUMN_TYPE AS parent_type"
                . " FROM information_schema.KEY_COLUMN_USAGE k"
                . " JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME"
                . " JOIN information_schema.COLUMNS cc ON cc.TABLE_SCHEMA = k.TABLE_SCHEMA AND cc.TABLE_NAME = k.TABLE_NAME AND cc.COLUMN_NAME = k.COLUMN_NAME"
                . " JOIN information_schema.COLUMNS pc ON pc.TABLE_SCHEMA = k.REFERENCED_TABLE_SCHEMA AND pc.TABLE_NAME = k.REFERENCED_TABLE_NAME AND pc.COLUMN_NAME = k.REFERENCED_COLUMN_NAME"
                . " WHERE k.TABLE_SCHEMA = DATABASE() AND k.REFERENCED_TABLE_NAME IS NOT NULL AND k.TABLE_NAME LIKE 'learning\\_gamification\\_%'";
        }
        $out = [];
        foreach ($this->db()->rows($sql) as $r) {
            $r = array_change_key_case($r, CASE_LOWER);
            $out[] = [(string)$r['child_table'], (string)$r['child_column'], strtolower((string)$r['child_type']), (string)$r['parent_table'], (string)$r['parent_column'], strtolower((string)$r['parent_type'])];
        }
        usort($out, static fn($a, $b) => strcmp($a[0] . $a[1], $b[0] . $b[1]));
        return $out;
    }

    /**
     * Every foreign key the schema declares exists after a fresh install and
     * joins columns of exactly the same type (MySQL: same COLUMN_TYPE, so
     * INT vs INT UNSIGNED or INT vs BIGINT cannot slip through; SQL Server:
     * same type, length and precision).
     */
    #[Depends('testFreshInstallCreatesEveryTableAndSeedsEnterpriseDefaults')]
    public function testEveryForeignKeyExistsAndJoinsIdenticalTypes(): void
    {
        $fks = $this->foreignKeys();
        $declared = substr_count(implode("\n", SqlFile::statements($this->db()->driver(), 'schema')), 'FOREIGN KEY');
        $this->assertSame($declared, count($fks), "every declared FK was created:\n" . json_encode($fks, JSON_PRETTY_PRINT));
        $this->assertGreaterThanOrEqual(15, count($fks));
        $mismatches = array_values(array_filter($fks, static fn($fk) => $fk[2] !== $fk[5]));
        $this->assertSame([], $mismatches, 'FK columns must match the referenced column type exactly');
        foreach ($fks as $fk) {
            $this->assertMatchesRegularExpression('/^(int|bigint)/', $fk[5], 'ids are signed INT / BIGINT: ' . json_encode($fk));
            $this->assertStringNotContainsString('unsigned', $fk[2] . $fk[5], json_encode($fk));
        }
    }

    #[Depends('testFreshInstallCreatesEveryTableAndSeedsEnterpriseDefaults')]
    public function testInstallAndUpdateAreIdempotentAndNeverOverwriteAdminChanges(): void
    {
        $this->assertAccepted("UPDATE " . self::P . "settings SET setting_value = 'Points' WHERE tenant_id IS NULL AND setting_key = 'xp_plural'");
        $this->assertAccepted("DELETE FROM " . self::P . "settings WHERE tenant_id IS NULL AND setting_key = 'xp_symbol'");
        $this->runScript('install');
        $this->runScript('update');
        $this->runScript('update');
        $this->assertSame(6, $this->rows('settings', "tenant_id IS NULL AND setting_key <> '_schema_verified'"), 'missing seed restored once, no duplicates');
        $this->assertSame(5, $this->rows('levels', 'tenant_id IS NULL'), 'levels not re-seeded');
        $this->assertSame('Points', $this->db()->scalar("SELECT setting_value FROM " . self::P . "settings WHERE tenant_id IS NULL AND setting_key = 'xp_plural'"), 'admin change kept');
    }

    #[Depends('testInstallAndUpdateAreIdempotentAndNeverOverwriteAdminChanges')]
    public function testUninstallDeactivateAndReinstallPreserveData(): void
    {
        $this->assertAccepted($this->ledgerRow(null, 501));
        $ledgerBefore = $this->rows('xp_ledger');
        $this->runScript('deactivate');
        $this->runScript('uninstall');
        $this->assertTrue($this->tableExists('xp_ledger'));
        $this->assertSame($ledgerBefore, $this->rows('xp_ledger'), 'ledger kept after uninstall');
        $this->assertSame(6, $this->rows('settings', "tenant_id IS NULL AND setting_key <> '_schema_verified'"));
        $this->runScript('install');
        $this->runScript('activate');
        $this->assertSame($ledgerBefore, $this->rows('xp_ledger'), 'ledger kept after reinstall');
        $this->assertSame(5, $this->rows('levels', 'tenant_id IS NULL'), 'no duplicate seeds after reinstall');
    }

    // ------------------------------------------------------------------ tenant-aware uniqueness

    #[Depends('testFreshInstallCreatesEveryTableAndSeedsEnterpriseDefaults')]
    public function testSettingKeysAreUniquePerTenantIncludingEnterpriseNull(): void
    {
        $s = self::P . 'settings';
        $this->assertRejected("INSERT INTO $s (tenant_id, setting_key, setting_value) VALUES (NULL, 'enabled', 'off')", 'duplicate Enterprise key');
        $this->assertAccepted("INSERT INTO $s (tenant_id, setting_key, setting_value) VALUES (7, 'enabled', 'off')");
        $this->assertRejected("INSERT INTO $s (tenant_id, setting_key, setting_value) VALUES (7, 'enabled', 'on')", 'duplicate tenant key');
        $this->assertAccepted("INSERT INTO $s (tenant_id, setting_key, setting_value) VALUES (8, 'enabled', 'on')");
        $this->assertSame(1, $this->rows('settings', "tenant_id IS NULL AND setting_key = 'enabled'"));
        $this->assertSame('off', $this->db()->scalar("SELECT setting_value FROM $s WHERE tenant_id = 7 AND setting_key = 'enabled'"));
        $this->assertSame('on', $this->db()->scalar("SELECT setting_value FROM $s WHERE tenant_id IS NULL AND setting_key = 'enabled'"), 'Enterprise row untouched by tenant rows');
    }

    #[Depends('testFreshInstallCreatesEveryTableAndSeedsEnterpriseDefaults')]
    public function testLevelNumbersAreUniquePerTenantIncludingEnterpriseNull(): void
    {
        $l = self::P . 'levels';
        $this->assertRejected("INSERT INTO $l (tenant_id, level_number, name, min_xp) VALUES (NULL, 1, 'Dup', 0)", 'duplicate Enterprise level');
        $this->assertAccepted("INSERT INTO $l (tenant_id, level_number, name, min_xp) VALUES (7, 1, 'Tenant 7 L1', 0)");
        $this->assertRejected("INSERT INTO $l (tenant_id, level_number, name, min_xp) VALUES (7, 1, 'Dup', 0)", 'duplicate tenant level');
        $this->assertAccepted("INSERT INTO $l (tenant_id, level_number, name, min_xp) VALUES (8, 1, 'Tenant 8 L1', 0)");
    }

    #[Depends('testFreshInstallCreatesEveryTableAndSeedsEnterpriseDefaults')]
    public function testLevelThresholdsAreUniquePerTenantIncludingEnterpriseNull(): void
    {
        $l = self::P . 'levels';
        $this->assertRejected("INSERT INTO $l (tenant_id, level_number, name, min_xp) VALUES (NULL, 90, 'Same threshold', 500)", 'duplicate Enterprise threshold');
        $this->assertAccepted("INSERT INTO $l (tenant_id, level_number, name, min_xp) VALUES (7, 90, 'Tenant 7 at 500', 500)");
        $this->assertRejected("INSERT INTO $l (tenant_id, level_number, name, min_xp) VALUES (7, 91, 'Dup', 500)", 'duplicate tenant threshold');
        $this->assertAccepted("INSERT INTO $l (tenant_id, level_number, name, min_xp) VALUES (8, 90, 'Tenant 8 at 500', 500)");
    }

    #[Depends('testFreshInstallCreatesEveryTableAndSeedsEnterpriseDefaults')]
    public function testBadgeGrantsAreUniquePerSequenceAndGrantKey(): void
    {
        $this->assertAccepted("INSERT INTO " . self::P . "badges (tenant_id, name, max_obtainable) VALUES (NULL, 'Repeatable', 3)");
        $badge = (int)$this->db()->scalar('SELECT MAX(id) FROM ' . self::P . 'badges');
        $ub = self::P . 'user_badges';
        $k1 = str_repeat('b', 64);
        $this->assertAccepted("INSERT INTO $ub (tenant_id, user_id, badge_id, grant_seq, grant_key) VALUES (NULL, 42, $badge, 1, '$k1')");
        $this->assertRejected("INSERT INTO $ub (tenant_id, user_id, badge_id, grant_seq) VALUES (NULL, 42, $badge, 1)", 'same grant number twice (Enterprise)');
        $this->assertRejected("INSERT INTO $ub (tenant_id, user_id, badge_id, grant_seq, grant_key) VALUES (NULL, 42, $badge, 2, '$k1')", 'same grant key twice');
        $this->assertAccepted("INSERT INTO $ub (tenant_id, user_id, badge_id, grant_seq) VALUES (NULL, 42, $badge, 2)");
        $this->assertAccepted("INSERT INTO $ub (tenant_id, user_id, badge_id, grant_seq, revoked_at) VALUES (NULL, 42, $badge, 3, " . $this->now() . ")");
        $this->assertRejected("INSERT INTO $ub (tenant_id, user_id, badge_id, grant_seq) VALUES (NULL, 42, $badge, 3)", 'a revoked grant keeps its number: never reused');
        $this->assertAccepted("INSERT INTO $ub (tenant_id, user_id, badge_id, grant_seq) VALUES (NULL, 43, $badge, 1)");
        $this->assertSame(3, $this->rows('user_badges', "badge_id = $badge AND grant_key IS NULL"), 'grants without a key are unlimited (NULLs distinct)');
    }

    /**
     * Tenant-aware grant uniqueness: (badge, learner, grant number) is unique
     * PER TENANT - Cloud tenants are independent, Enterprise (tenant_id IS
     * NULL) is one tenant: a row of one tenant never blocks another's, a
     * duplicate within a tenant (Enterprise included) is refused.
     */
    #[Depends('testFreshInstallCreatesEveryTableAndSeedsEnterpriseDefaults')]
    public function testBadgeGrantNumbersAreUniquePerTenantIncludingEnterpriseNull(): void
    {
        $this->assertAccepted("INSERT INTO " . self::P . "badges (tenant_id, name, max_obtainable) VALUES (NULL, 'Shared id', 5)");
        $badge = (int)$this->db()->scalar('SELECT MAX(id) FROM ' . self::P . 'badges');
        $ub = self::P . 'user_badges';
        $row = static fn(string $tenant, int $seq): string => "INSERT INTO $ub (tenant_id, user_id, badge_id, grant_seq) VALUES ($tenant, 77, $badge, $seq)";
        $this->assertAccepted($row('31', 1));
        $this->assertAccepted($row('32', 1), 'Cloud tenant 32 independent of tenant 31');
        $this->assertAccepted($row('NULL', 1), 'Enterprise independent of the Cloud tenants');
        $this->assertRejected($row('NULL', 1), 'duplicate Enterprise grant');
        $this->assertRejected($row('31', 1), 'duplicate grant in Cloud tenant 31');
        $this->assertRejected($row('32', 1), 'duplicate grant in Cloud tenant 32');
        $this->assertAccepted($row('31', 2), 'repeatable badge: the next grant number');
        $this->assertSame(4, $this->rows('user_badges', "badge_id = $badge AND user_id = 77"));
        $this->assertRejected("INSERT INTO $ub (tenant_id, user_id, badge_id, grant_seq) VALUES (31, 77, 999999, 1)", 'the foreign key is still enforced');
    }

    /**
     * Streak Tracking S1: one authoritative day row per (learner, day,
     * tenant). Enterprise (tenant_id IS NULL) is one tenant: a day of one
     * tenant never blocks another's, a duplicate day within a tenant
     * (Enterprise included) is refused; categories defaults to 0.
     */
    #[Depends('testFreshInstallCreatesEveryTableAndSeedsEnterpriseDefaults')]
    public function testStreakDaysAreUniquePerTenantIncludingEnterpriseNull(): void
    {
        $sl = self::P . 'streak_log';
        $row = static fn(string $tenant, string $day, int $categories = 1): string => "INSERT INTO $sl (tenant_id, user_id, activity_date, categories) VALUES ($tenant, 88, '$day', $categories)";
        $this->assertAccepted($row('31', '2026-10-14'));
        $this->assertAccepted($row('32', '2026-10-14'), 'Cloud tenant 32 independent of tenant 31');
        $this->assertAccepted($row('NULL', '2026-10-14'), 'Enterprise independent of the Cloud tenants');
        $this->assertRejected($row('NULL', '2026-10-14', 2), 'duplicate Enterprise day');
        $this->assertRejected($row('31', '2026-10-14', 4), 'duplicate day in Cloud tenant 31');
        $this->assertRejected($row('32', '2026-10-14', 2), 'duplicate day in Cloud tenant 32');
        $this->assertAccepted($row('31', '2026-10-15'), 'the next day');
        $this->assertSame(4, $this->rows('streak_log', 'user_id = 88'));
        $this->assertAccepted("INSERT INTO $sl (tenant_id, user_id, activity_date) VALUES (31, 89, '2026-10-14')");
        $this->assertSame(0, (int)$this->db()->scalar("SELECT categories FROM $sl WHERE user_id = 89"), 'no category unless one is recorded');
    }

    #[Depends('testFreshInstallCreatesEveryTableAndSeedsEnterpriseDefaults')]
    public function testAchievementUnlocksAreUniquePerLearner(): void
    {
        $this->assertAccepted("INSERT INTO " . self::P . "achievements (tenant_id, name, progress_type) VALUES (NULL, 'First course', 'course_completion')");
        $a = (int)$this->db()->scalar('SELECT MAX(id) FROM ' . self::P . 'achievements');
        $ua = self::P . 'user_achievements';
        $this->assertAccepted("INSERT INTO $ua (tenant_id, user_id, achievement_id) VALUES (NULL, 42, $a)");
        $this->assertRejected("INSERT INTO $ua (tenant_id, user_id, achievement_id) VALUES (NULL, 42, $a)", 'second unlock row');
        $this->assertRejected("DELETE FROM " . self::P . "achievements WHERE id = $a", 'unlocked achievement cannot be hard-deleted');
    }

    /** One achievement row (progress, then the unlock - revoked or not) per tenant, achievement and learner. */
    #[Depends('testFreshInstallCreatesEveryTableAndSeedsEnterpriseDefaults')]
    public function testAchievementRowsAreUniquePerTenantIncludingEnterpriseNull(): void
    {
        $this->assertAccepted("INSERT INTO " . self::P . "achievements (tenant_id, name, progress_type) VALUES (NULL, 'Shared goal id', 'xp_earned')");
        $a = (int)$this->db()->scalar('SELECT MAX(id) FROM ' . self::P . 'achievements');
        $ua = self::P . 'user_achievements';
        $row = static fn(string $tenant, string $unlocked = 'NULL', string $revoked = 'NULL'): string => "INSERT INTO $ua (tenant_id, user_id, achievement_id, unlocked_at, revoked_at) VALUES ($tenant, 78, $a, $unlocked, $revoked)";
        $this->assertAccepted($row('31', $this->now(), $this->now()), 'a revoked unlock (history) in Cloud tenant 31');
        $this->assertRejected($row('31', $this->now()), 'the revoked unlock is never re-earned: no second row for tenant 31');
        $this->assertAccepted($row('32'), 'Cloud tenant 32 independent of tenant 31');
        $this->assertAccepted($row('NULL', $this->now()), 'Enterprise independent of the Cloud tenants');
        $this->assertRejected($row('NULL'), 'duplicate Enterprise row');
        $this->assertRejected($row('32'), 'duplicate row in Cloud tenant 32');
        $this->assertSame(3, $this->rows('user_achievements', "achievement_id = $a AND user_id = 78"));
        $this->assertRejected("INSERT INTO $ua (tenant_id, user_id, achievement_id) VALUES (31, 78, 999999)", 'the foreign key is still enforced');
    }

    // ------------------------------------------------------------------ integrity constraints

    #[Depends('testFreshInstallCreatesEveryTableAndSeedsEnterpriseDefaults')]
    public function testLedgerAllowsManyOriginalsButEachRowCanBeReversedOnlyOnce(): void
    {
        $this->assertAccepted($this->ledgerRow(null, 601));
        $this->assertAccepted($this->ledgerRow(null, 601));
        $this->assertAccepted($this->ledgerRow(9, 602));
        $original = (int)$this->db()->scalar('SELECT MAX(id) FROM ' . self::P . 'xp_ledger WHERE user_id = 601');
        $this->assertAccepted($this->ledgerRow(null, 601, $original));
        $this->assertRejected($this->ledgerRow(null, 601, $original), 'second reversal of the same row');
        $this->assertRejected($this->ledgerRow(null, 601, 999999), 'reversal of a missing row');
        $this->assertGreaterThanOrEqual(3, $this->rows('xp_ledger', 'reversal_of_id IS NULL'), 'many non-reversal rows (NULL) allowed');
    }

    #[Depends('testFreshInstallCreatesEveryTableAndSeedsEnterpriseDefaults')]
    public function testDedupeHashIsUnique(): void
    {
        $p = self::P . 'processed_events';
        $hash = str_repeat('a', 64);
        $this->assertAccepted("INSERT INTO $p (tenant_id, dedupe_hash, event_name, user_id) VALUES (NULL, '$hash', 'course.completed', 1)");
        $this->assertRejected("INSERT INTO $p (tenant_id, dedupe_hash, event_name, user_id) VALUES (NULL, '$hash', 'course.completed', 1)", 'duplicate event');
    }

    #[Depends('testFreshInstallCreatesEveryTableAndSeedsEnterpriseDefaults')]
    public function testOneStateRowPerLearner(): void
    {
        $u = self::P . 'user_state';
        $this->assertAccepted("INSERT INTO $u (tenant_id, user_id) VALUES (NULL, 700)");
        $this->assertRejected("INSERT INTO $u (tenant_id, user_id) VALUES (NULL, 700)", 'second state row');
        $this->assertRejected("INSERT INTO $u (tenant_id, user_id, level_id) VALUES (NULL, 701, 999999)", 'unknown level');
    }

    #[Depends('testFreshInstallCreatesEveryTableAndSeedsEnterpriseDefaults')]
    public function testChallengeWinnerRanksAreUniqueButNonWinnersAreUnlimited(): void
    {
        $this->assertAccepted("INSERT INTO " . self::P . "challenges (tenant_id, title, challenge_type) VALUES (NULL, 'First to finish', 'first_to_complete')");
        $c = (int)$this->db()->scalar('SELECT MAX(id) FROM ' . self::P . 'challenges');
        $pp = self::P . 'challenge_participants';
        $this->assertAccepted("INSERT INTO $pp (tenant_id, challenge_id, user_id) VALUES (NULL, $c, 1)");
        $this->assertAccepted("INSERT INTO $pp (tenant_id, challenge_id, user_id) VALUES (NULL, $c, 2)");
        $this->assertAccepted("INSERT INTO $pp (tenant_id, challenge_id, user_id, winner_rank) VALUES (NULL, $c, 3, 1)");
        $this->assertRejected("INSERT INTO $pp (tenant_id, challenge_id, user_id, winner_rank) VALUES (NULL, $c, 4, 1)", 'second rank-1 winner');
        $this->assertRejected("INSERT INTO $pp (tenant_id, challenge_id, user_id) VALUES (NULL, $c, 1)", 'joining twice');
        $this->assertRejected("INSERT INTO $pp (tenant_id, challenge_id, user_id) VALUES (NULL, 999999, 5)", 'unknown challenge');
    }

    #[Depends('testFreshInstallCreatesEveryTableAndSeedsEnterpriseDefaults')]
    public function testPollAllowsOneSubmissionPerLearnerAndNoRepeatedChoice(): void
    {
        $this->assertAccepted("INSERT INTO " . self::P . "polls (tenant_id, question, poll_type, max_selections) VALUES (NULL, 'Formats?', 'multiple_choice', 2)");
        $poll = (int)$this->db()->scalar('SELECT MAX(id) FROM ' . self::P . 'polls');
        $this->assertAccepted("INSERT INTO " . self::P . "poll_options (tenant_id, poll_id, label, sort_order) VALUES (NULL, $poll, 'Video', 1)");
        $this->assertAccepted("INSERT INTO " . self::P . "poll_options (tenant_id, poll_id, label, sort_order) VALUES (NULL, $poll, 'Reading', 2)");
        $o1 = (int)$this->db()->scalar('SELECT MIN(id) FROM ' . self::P . "poll_options WHERE poll_id = $poll");
        $o2 = (int)$this->db()->scalar('SELECT MAX(id) FROM ' . self::P . "poll_options WHERE poll_id = $poll");
        $r = self::P . 'poll_responses';
        $this->assertAccepted("INSERT INTO $r (tenant_id, poll_id, user_id) VALUES (NULL, $poll, 42)");
        $this->assertRejected("INSERT INTO $r (tenant_id, poll_id, user_id) VALUES (NULL, $poll, 42)", 'second vote');
        $resp = (int)$this->db()->scalar("SELECT id FROM $r WHERE poll_id = $poll AND user_id = 42");
        $ro = self::P . 'poll_response_options';
        $this->assertAccepted("INSERT INTO $ro (tenant_id, response_id, poll_id, option_id) VALUES (NULL, $resp, $poll, $o1)");
        $this->assertAccepted("INSERT INTO $ro (tenant_id, response_id, poll_id, option_id) VALUES (NULL, $resp, $poll, $o2)");
        $this->assertRejected("INSERT INTO $ro (tenant_id, response_id, poll_id, option_id) VALUES (NULL, $resp, $poll, $o1)", 'same option twice');
        $this->assertRejected("INSERT INTO $ro (tenant_id, response_id, poll_id, option_id) VALUES (NULL, $resp, $poll, 999999)", 'unknown option');
    }

    #[Depends('testFreshInstallCreatesEveryTableAndSeedsEnterpriseDefaults')]
    public function testQuizAttemptNumbersAreUniquePerLearner(): void
    {
        $this->assertAccepted("INSERT INTO " . self::P . "quizzes (tenant_id, title, attempts_allowed) VALUES (NULL, 'Product basics', 2)");
        $quiz = (int)$this->db()->scalar('SELECT MAX(id) FROM ' . self::P . 'quizzes');
        $a = self::P . 'quiz_attempts';
        $this->assertAccepted("INSERT INTO $a (tenant_id, quiz_id, user_id, attempt_number) VALUES (NULL, $quiz, 42, 1)");
        $this->assertRejected("INSERT INTO $a (tenant_id, quiz_id, user_id, attempt_number) VALUES (NULL, $quiz, 42, 1)", 'racing attempt #1');
        $this->assertAccepted("INSERT INTO $a (tenant_id, quiz_id, user_id, attempt_number) VALUES (NULL, $quiz, 43, 1)");
    }

    #[Depends('testFreshInstallCreatesEveryTableAndSeedsEnterpriseDefaults')]
    public function testAwardedBadgeMustReferenceAnExistingBadge(): void
    {
        $this->assertAccepted("INSERT INTO " . self::P . "badges (tenant_id, name) VALUES (NULL, 'First Steps')");
        $badge = (int)$this->db()->scalar('SELECT MAX(id) FROM ' . self::P . 'badges');
        $ub = self::P . 'user_badges';
        $this->assertAccepted("INSERT INTO $ub (tenant_id, user_id, badge_id) VALUES (NULL, 42, $badge)");
        $this->assertRejected("INSERT INTO $ub (tenant_id, user_id, badge_id) VALUES (NULL, 42, 999999)", 'unknown badge');
        $this->assertRejected("DELETE FROM " . self::P . "badges WHERE id = $badge", 'awarded badge cannot be hard-deleted');
    }
}
