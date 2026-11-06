<?php

namespace Plugin\Gamification\Tests\Schema;

use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Install\InstallReport;
use Plugin\Gamification\Install\SchemaGuard;
use Plugin\Gamification\Install\SchemaInstaller;
use Plugin\Gamification\Tests\Support\Database;
use Plugin\Gamification\Tests\Support\Tangerine365DriverDatabase;
use Plugin\Gamification\Tests\Support\SchemaSetup;
use Plugin\Gamification\Tests\Support\SqlFile;

/**
 * Installing over what a real database may already hold, through the real
 * installer (Plugin::install / update -> SchemaInstaller), each scenario on
 * its own empty database:
 *
 *   - an earlier version of this plugin (M1-M4 share one schema: fixtures/m4;
 *     M5: fixtures/m5, verbatim copies of the committed install.sql):
 *     upgraded in place, data kept, later runs are no-ops;
 *   - a foreign learning_gamification_* schema (fixtures/legacy: other id
 *     types, no setting_value, no level_number / tenant_uq - the failed
 *     real install): refused before anything runs; after quarantine (rename,
 *     never drop) the install succeeds and the old data is still there;
 *   - an install interrupted part-way: re-running completes it;
 *   - the Cross-Tenant release (fixtures/xt, the committed schema.sql before
 *     tenant-aware grant uniqueness): its tenant-blind grant keys are
 *     replaced in place - new key first, verified, then the old one dropped -
 *     the data is kept, and an update interrupted after any step finishes
 *     on the next run.
 *
 * One subclass per driver.
 */
abstract class SchemaUpgradeTestCase extends TestCase
{
    private const P = 'learning_gamification_';

    /** @var Database[] */
    private array $opened = [];

    abstract protected static function connect(): ?Database;

    abstract protected static function driverLabel(): string;

    protected function tearDown(): void
    {
        foreach ($this->opened as $db) {
            $db->drop();
        }
        $this->opened = [];
    }

    /** A new, empty database for one scenario. */
    private function fresh(): Tangerine365DriverDatabase
    {
        $db = static::connect();
        if (!$db instanceof Tangerine365DriverDatabase) {
            $db?->drop();
            $this->markTestSkipped(static::driverLabel() . ' with Tangerine365\'s driver is not configured (see tests/bootstrap.php).');
        }
        $this->opened[] = $db;
        return $db;
    }

    private function installer(Tangerine365DriverDatabase $db): SchemaInstaller
    {
        return SchemaSetup::installer($db->connection());
    }

    private function runAll(Database $db, array $statements, string $what): void
    {
        foreach ($statements as $sql) {
            $this->assertNull($db->exec($sql), "$what failed on:\n" . substr($sql, 0, 300));
        }
    }

    private function installed(Tangerine365DriverDatabase $db, string $what): InstallReport
    {
        $report = $this->installer($db)->install();
        $this->assertTrue($report->ok, "$what:\n" . implode("\n", $report->messages()));
        $this->assertSame([], $this->installer($db)->verify(), $what);
        return $report;
    }

    private function hasColumn(Database $db, string $table, string $column): bool
    {
        $sql = $db->driver() === 'mssql'
            ? "SELECT COUNT(*) FROM sys.columns WHERE object_id = OBJECT_ID('$table') AND name = '$column'"
            : "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = '$table' AND column_name = '$column'";
        return (int)$db->scalar($sql) === 1;
    }

    private function hasIndex(Database $db, string $table, string $index): bool
    {
        $sql = $db->driver() === 'mssql'
            ? "SELECT COUNT(*) FROM sys.indexes WHERE object_id = OBJECT_ID('" . self::P . $table . "') AND name = '$index'"
            : "SELECT COUNT(DISTINCT index_name) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = '" . self::P . $table . "' AND index_name = '$index'";
        return (int)$db->scalar($sql) === 1;
    }

    /** @return string[] every table of the scenario database */
    private function tables(Database $db): array
    {
        $sql = $db->driver() === 'mssql'
            ? "SELECT name FROM sys.tables ORDER BY name"
            : "SELECT table_name AS name FROM information_schema.tables WHERE table_schema = DATABASE() ORDER BY table_name";
        return array_map(static fn($r) => (string)array_values(array_change_key_case($r))[0], $db->rows($sql));
    }

    private function fixture(Database $db, string $name): array
    {
        $file = __DIR__ . '/fixtures/' . $name . '/' . ($name === 'legacy' ? $db->driver() . '.sql' : $db->driver() . '/install.sql');
        return SqlFile::statementsOf($file);
    }

    // ------------------------------------------------------------------ earlier plugin versions

    public function testUpgradeFromM1ToM4SchemaAddsLaterColumnsAndIndexesAndKeepsData(): void
    {
        $db = $this->fresh();
        $this->runAll($db, $this->fixture($db, 'm4'), 'M4 install');
        $this->assertFalse($this->hasColumn($db, self::P . 'user_badges', 'grant_seq'), 'fixture is the pre-M5 schema');
        $this->assertSame([], $this->installer($db)->check(), 'an earlier version of this schema is accepted');
        $this->assertNull($db->exec("INSERT INTO " . self::P . "badges (tenant_id, name) VALUES (NULL, 'Old badge')"));
        $badge = (int)$db->scalar('SELECT MAX(id) FROM ' . self::P . 'badges');
        $this->assertNull($db->exec("INSERT INTO " . self::P . "user_badges (tenant_id, user_id, badge_id) VALUES (NULL, 42, $badge)"));
        $this->assertNull($db->exec("UPDATE " . self::P . "settings SET setting_value = 'Points' WHERE tenant_id IS NULL AND setting_key = 'xp_plural'"));

        $this->installed($db, 'update from M4');
        $this->assertTrue($this->hasColumn($db, self::P . 'user_badges', 'grant_seq'));
        $this->assertTrue($this->hasColumn($db, self::P . 'user_badges', 'grant_key'));
        $this->assertTrue($this->hasColumn($db, self::P . 'processed_events', 'occurred_at'), 'M6 column');
        foreach ([['levels', 'gmf_levels_threshold'], ['user_badges', 'gmf_user_badges_tenant_seq'], ['user_badges', 'gmf_user_badges_key'], ['processed_events', 'gmf_processed_rule_time']] as [$table, $index]) {
            $this->assertTrue($this->hasIndex($db, $table, $index), "$index added");
        }
        $this->assertFalse($this->hasIndex($db, 'user_badges', 'gmf_user_badges_seq'), 'the tenant-blind key of a pre-M5 table is never created');
        $this->assertSame(1, (int)$db->scalar('SELECT grant_seq FROM ' . self::P . "user_badges WHERE badge_id = $badge AND user_id = 42"), 'existing grant becomes grant #1');
        $this->assertSame('Points', $db->scalar("SELECT setting_value FROM " . self::P . "settings WHERE tenant_id IS NULL AND setting_key = 'xp_plural'"), 'admin changes survive');
        $this->assertNotNull($db->exec("INSERT INTO " . self::P . "user_badges (tenant_id, user_id, badge_id, grant_seq) VALUES (NULL, 42, $badge, 1)"), 'uniqueness enforced after upgrade');
        $this->assertNotNull($db->exec("INSERT INTO " . self::P . "levels (tenant_id, level_number, name, min_xp) VALUES (NULL, 99, 'Dup threshold', 500)"), 'threshold uniqueness enforced after upgrade');

        // Later updates are no-ops.
        $this->installed($db, 'second update');
        $this->installed($db, 'reinstall');
        $this->assertSame(1, (int)$db->scalar('SELECT COUNT(*) FROM ' . self::P . 'user_badges'));
        $this->assertSame(5, (int)$db->scalar('SELECT COUNT(*) FROM ' . self::P . 'levels WHERE tenant_id IS NULL'));
    }

    public function testUpgradeFromM5SchemaAddsTheM6ColumnAndIndex(): void
    {
        $db = $this->fresh();
        $this->runAll($db, $this->fixture($db, 'm5'), 'M5 install');
        $this->assertFalse($this->hasColumn($db, self::P . 'processed_events', 'occurred_at'), 'fixture is the M5 schema');
        $this->assertSame([], $this->installer($db)->check());
        $this->assertNull($db->exec("INSERT INTO " . self::P . "processed_events (tenant_id, dedupe_hash, event_name, user_id, source_type, rule_id) VALUES (NULL, '" . str_repeat('a', 64) . "', 'course.completed', 42, 'rule', 7)"));
        $this->installed($db, 'update from M5');
        $this->assertTrue($this->hasColumn($db, self::P . 'processed_events', 'occurred_at'));
        $this->assertTrue($this->hasIndex($db, 'processed_events', 'gmf_processed_rule_time'));
        $this->assertSame(1, (int)$db->scalar('SELECT COUNT(*) FROM ' . self::P . 'processed_events'), 'receipts kept');
    }

    public function testUpgradeWidensTheQuizTitleAndAddsTheAttemptScoresKeepingData(): void
    {
        $db = $this->fresh();
        $this->runAll($db, $this->fixture($db, 'm5'), 'M5 install');
        $varchar = $db->driver() === 'mssql' ? 'nvarchar' : 'varchar';
        $this->assertSame($varchar . '(150)no', $this->columnType($db, 'quizzes', 'title'), 'fixture has the first-release title');
        $this->assertFalse($this->hasColumn($db, self::P . 'quiz_attempts', 'score'));
        $this->assertNull($db->exec("INSERT INTO " . self::P . "quizzes (tenant_id, title, attempts_allowed) VALUES (NULL, 'Kept quiz', 2)"));
        $quiz = (int)$db->scalar('SELECT MAX(id) FROM ' . self::P . 'quizzes');
        $this->assertNull($db->exec("INSERT INTO " . self::P . "quiz_attempts (tenant_id, quiz_id, user_id, attempt_number, score_pct) VALUES (NULL, $quiz, 42, 1, 80)"));

        $this->installed($db, 'update to the Phase 5C schema');
        $this->assertSame($varchar . '(255)no', $this->columnType($db, 'quizzes', 'title'), 'title widened to the builder limit');
        $this->assertTrue($this->hasColumn($db, self::P . 'quiz_attempts', 'score'));
        $this->assertTrue($this->hasColumn($db, self::P . 'quiz_attempts', 'max_score'));
        $this->assertTrue($this->hasIndex($db, 'quiz_attempts', 'gmf_quiz_attempts_score'));
        $this->assertSame('Kept quiz', $db->scalar('SELECT title FROM ' . self::P . "quizzes WHERE id = $quiz"), 'quiz kept');
        $this->assertSame(80, (int)$db->scalar('SELECT score_pct FROM ' . self::P . "quiz_attempts WHERE quiz_id = $quiz"), 'attempt kept');
        $this->assertNull($db->exec("INSERT INTO " . self::P . "quizzes (tenant_id, title) VALUES (NULL, '" . str_repeat('t', 255) . "')"), 'a 255-character title fits');
        $this->installed($db, 'second update is a no-op');
        $this->assertSame($varchar . '(255)no', $this->columnType($db, 'quizzes', 'title'));
    }

    private function columnType(Database $db, string $table, string $column): string
    {
        $sql = $db->driver() === 'mssql'
            ? "SELECT DATA_TYPE + '(' + CAST(CHARACTER_MAXIMUM_LENGTH AS VARCHAR(10)) + ')' + IS_NULLABLE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = '" . self::P . "$table' AND COLUMN_NAME = '$column'"
            : "SELECT CONCAT(DATA_TYPE, '(', CHARACTER_MAXIMUM_LENGTH, ')', IS_NULLABLE) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = '" . self::P . "$table' AND column_name = '$column'";
        return strtolower((string)$db->scalar($sql));
    }

    public function testHashKeysReleasedAsCharSeekOnSqlServerAfterTheUpdateAndKeepTheirData(): void
    {
        $db = $this->fresh();
        $this->runAll($db, $this->fixture($db, 'm5'), 'M5 install');
        $this->assertSame(['char(64)no', 'char(64)yes'], [$this->columnType($db, 'processed_events', 'dedupe_hash'), $this->columnType($db, 'user_badges', 'grant_key')], 'released as CHAR(64)');
        [$h1, $h2, $k1] = [str_repeat('a', 64), str_repeat('b', 64), str_repeat('c', 64)];
        $this->assertNull($db->exec("INSERT INTO " . self::P . "processed_events (tenant_id, dedupe_hash, event_name, user_id, source_type, rule_id) VALUES (NULL, '$h1', 'course.completed', 42, 'rule', 7)"));
        $this->assertNull($db->exec("INSERT INTO " . self::P . "processed_events (tenant_id, dedupe_hash, event_name, user_id, source_type, rule_id) VALUES (5, '$h2', 'course.completed', 43, 'rule', 7)"));
        $this->assertNull($db->exec("INSERT INTO " . self::P . "badges (tenant_id, name) VALUES (NULL, 'Kept')"));
        $badge = (int)$db->scalar('SELECT MAX(id) FROM ' . self::P . 'badges');
        $this->assertNull($db->exec("INSERT INTO " . self::P . "user_badges (tenant_id, user_id, badge_id, grant_seq, grant_key) VALUES (NULL, 42, $badge, 1, '$k1')"));
        $this->assertNull($db->exec("INSERT INTO " . self::P . "user_badges (tenant_id, user_id, badge_id, grant_seq, grant_key) VALUES (NULL, 42, $badge, 2, NULL)"));
        $this->assertSame([], $this->installer($db)->check(), 'the released type is accepted before the update');

        $this->installed($db, 'update from M5');
        $expected = $db->driver() === 'mssql' ? ['nvarchar(64)no', 'nvarchar(64)yes'] : ['char(64)no', 'char(64)yes'];
        $this->assertSame($expected, [$this->columnType($db, 'processed_events', 'dedupe_hash'), $this->columnType($db, 'user_badges', 'grant_key')], 'SQL Server: NVARCHAR(64), nullability kept; MySQL unchanged');
        $this->assertTrue($this->hasIndex($db, 'processed_events', 'gmf_processed_hash'));
        $this->assertTrue($this->hasIndex($db, 'user_badges', 'gmf_user_badges_key'));
        $this->assertSame([$h1, $h2], array_map('trim', array_column($db->rows('SELECT dedupe_hash FROM ' . self::P . 'processed_events ORDER BY dedupe_hash'), 'dedupe_hash')), 'receipts kept');
        $this->assertSame($k1, trim((string)$db->scalar('SELECT grant_key FROM ' . self::P . "user_badges WHERE grant_seq = 1")), 'grant identity kept');
        $this->assertNotNull($db->exec("INSERT INTO " . self::P . "processed_events (tenant_id, dedupe_hash, event_name, user_id, source_type, rule_id) VALUES (NULL, '$h1', 'course.completed', 42, 'rule', 7)"), 'receipt uniqueness still enforced');
        $this->assertNotNull($db->exec("INSERT INTO " . self::P . "user_badges (tenant_id, user_id, badge_id, grant_seq, grant_key) VALUES (NULL, 42, $badge, 3, '$k1')"), 'grant key uniqueness still enforced');
        $this->assertNull($db->exec("INSERT INTO " . self::P . "user_badges (tenant_id, user_id, badge_id, grant_seq, grant_key) VALUES (NULL, 42, $badge, 4, NULL)"), 'several manual (keyless) grants still allowed');
        $this->installed($db, 'second update: a no-op');
        $this->assertSame(2, (int)$db->scalar('SELECT COUNT(*) FROM ' . self::P . 'processed_events'));
    }

    // ------------------------------------------------------------------ a foreign schema (the failed real install)

    public function testAForeignSchemaIsRefusedBeforeAnythingRunsThenQuarantinedAndInstalled(): void
    {
        $db = $this->fresh();
        $this->runAll($db, $this->fixture($db, 'legacy'), 'legacy fixture');
        $before = $this->tables($db);
        $installer = $this->installer($db);

        $report = $installer->install();
        $this->assertFalse($report->ok);
        $this->assertSame([InstallReport::PREFLIGHT, 0], [$report->stage, $report->executed], 'nothing was executed');
        $this->assertSame($before, $this->tables($db), 'no table was created');
        $text = implode("\n", $report->problems);
        $this->assertStringContainsString(self::P . 'settings: column setting_value is missing', $text);
        $this->assertStringContainsString(self::P . 'levels: column level_number is missing', $text);
        $unsigned = $db->driver() === 'mysqli' ? ' UNSIGNED' : '';
        foreach (['settings', 'levels', 'badges', 'achievements', 'poll_responses', 'quiz_attempts'] as $short) {
            $this->assertStringContainsString(self::P . "$short: column id is BIGINT$unsigned, expected INT (signed)", $text, $short);
        }
        if ($db->driver() === 'mysqli') {
            $this->assertStringContainsString(self::P . 'levels: generated column tenant_uq', $text);
        }
        $messages = $report->messages();
        $this->assertStringContainsString('Nothing was changed', $messages[0]);
        $this->assertStringContainsString('tools/schema.php', end($messages));
        $this->assertSame(['Novice', 'Pro'], array_map(static fn($r) => (string)array_values($r)[0], $db->rows('SELECT name FROM ' . self::P . 'levels ORDER BY min_xp')), 'legacy data untouched');

        // The supported recovery: rename (never drop) the incompatible tables, then install.
        $incompatible = $installer->incompatibleTables();
        sort($incompatible);
        $this->assertSame(array_map(static fn($s) => self::P . $s, ['achievements', 'badges', 'levels', 'poll_responses', 'quiz_attempts', 'settings']), $incompatible);
        $renamed = $installer->quarantine($incompatible, '20260930120000');
        $this->assertSame('gmf_legacy_20260930120000_poll_responses', $renamed[self::P . 'poll_responses']);
        $this->installed($db, 'install after quarantine');
        $this->assertSame(['Novice', 'Pro'], array_map(static fn($r) => (string)array_values($r)[0], $db->rows('SELECT name FROM gmf_legacy_20260930120000_levels ORDER BY min_xp')), 'legacy data kept under the new name');
        $this->assertSame(5, (int)$db->scalar('SELECT COUNT(*) FROM ' . self::P . 'levels WHERE tenant_id IS NULL'), 'default ladder seeded');
        $this->assertSame(6, (int)$db->scalar('SELECT COUNT(*) FROM ' . self::P . "settings WHERE tenant_id IS NULL AND setting_key <> '_schema_verified'"), 'default settings seeded');
        $this->installed($db, 'second run');
    }

    public function testQuarantineOnlyRenamesExistingGamificationTables(): void
    {
        $db = $this->fresh();
        $installer = $this->installer($db);
        foreach ([['core_user'], [self::P . 'missing'], [self::P . "x'; DROP TABLE y"]] as $bad) {
            try {
                $installer->quarantine($bad, '20260930120000');
                $this->fail('accepted ' . json_encode($bad));
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('Not an existing Gamification table', $e->getMessage());
            }
        }
        $this->expectException(\InvalidArgumentException::class);
        $installer->quarantine([], 'now');
    }

    public function testVerifyReportsAMissingForeignKeyIndexOrSeed(): void
    {
        $db = $this->fresh();
        $this->installed($db, 'install');
        $mssql = $db->driver() === 'mssql';
        $this->assertNull($db->exec('ALTER TABLE ' . self::P . 'user_badges DROP ' . ($mssql ? 'CONSTRAINT' : 'FOREIGN KEY') . ' gmf_fk_user_badges_badge'));
        $this->assertNull($db->exec($mssql ? 'DROP INDEX gmf_rules_tenant ON ' . self::P . 'rules' : 'ALTER TABLE ' . self::P . 'rules DROP INDEX gmf_rules_tenant'));
        $this->assertNull($db->exec('DELETE FROM ' . self::P . "settings WHERE tenant_id IS NULL AND setting_key = 'xp_symbol'"));
        $problems = implode("\n", $this->installer($db)->verify());
        $this->assertStringContainsString('foreign key gmf_fk_user_badges_badge', $problems);
        $this->assertStringContainsString('index gmf_rules_tenant is missing', $problems);
        // Another run re-seeds the missing setting, but cannot recreate a key
        // removed from an existing table: it reports failure instead of success.
        $report = $this->installer($db)->install();
        $this->assertSame([false, InstallReport::VERIFY], [$report->ok, $report->stage]);
        $this->assertStringContainsString('gmf_fk_user_badges_badge', implode("\n", $report->problems));
        $this->assertSame(1, (int)$db->scalar('SELECT COUNT(*) FROM ' . self::P . "settings WHERE tenant_id IS NULL AND setting_key = 'xp_symbol'"), 'the seed is restored');
    }

    public function testVerifyReportsAMissingSeed(): void
    {
        $db = $this->fresh();
        $this->installed($db, 'install');
        $this->assertNull($db->exec('DELETE FROM ' . self::P . "settings WHERE tenant_id IS NULL AND setting_key = 'xp_symbol'"));
        $this->assertSame([self::P . 'settings: the Enterprise default "xp_symbol" is missing.'], $this->installer($db)->verify());
        $this->assertNull($db->exec('UPDATE ' . self::P . 'levels SET min_xp = min_xp + 1 WHERE tenant_id IS NULL'));
        $this->assertContains(self::P . 'levels: the Enterprise ladder has no starting level (min_xp 0).', $this->installer($db)->verify());
    }

    /** The classic INT vs INT UNSIGNED mismatch (same width, other sign) is refused on MySQL / MariaDB. */
    public function testASignednessMismatchIsRefused(): void
    {
        $db = $this->fresh();
        if ($db->driver() === 'mssql') {
            $this->markTestSkipped('SQL Server has no unsigned integers.');
        }
        $this->assertNull($db->exec('CREATE TABLE ' . self::P . 'rules (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id INT NULL, name VARCHAR(150) NOT NULL) ENGINE=InnoDB'));
        $problems = $this->installer($db)->check();
        $this->assertContains(self::P . 'rules: column id is INT UNSIGNED, expected INT (signed).', $problems);
        $this->assertSame([InstallReport::PREFLIGHT, 0], [($r = $this->installer($db)->install())->stage, $r->executed]);
    }

    // ------------------------------------------------------------------ runtime guard (no operation on an unverified schema)

    public function testTheRuntimeGuardOnlyAcceptsAVerifiedSchemaOfThisVersion(): void
    {
        $db = $this->fresh();
        $conn = $db->connection()->driver;
        SchemaGuard::reset();
        $this->assertFalse(SchemaGuard::ready($conn, $db->driver()), 'empty database');

        // A foreign schema, and the refused install over it: still not ready.
        $this->runAll($db, $this->fixture($db, 'legacy'), 'legacy fixture');
        $this->assertFalse($this->installer($db)->install()->ok);
        SchemaGuard::reset();
        $this->assertFalse(SchemaGuard::ready($conn, $db->driver()), 'refused install');

        // After a verified install: ready, with the marker of this version.
        $installer = $this->installer($db);
        $installer->quarantine($installer->incompatibleTables(), '20260930130000');
        $this->installed($db, 'install');
        $this->assertTrue(SchemaGuard::ready($conn, $db->driver()));
        $this->assertSame($installer->fingerprint(), $db->scalar('SELECT setting_value FROM ' . self::P . "settings WHERE tenant_id IS NULL AND setting_key = '_schema_verified'"));
        $this->assertSame(1, (int)$db->scalar('SELECT COUNT(*) FROM ' . self::P . "settings WHERE setting_key = '_schema_verified'"), 'one marker, updated in place on later runs');
        $this->installed($db, 'second run');
        $this->assertSame(1, (int)$db->scalar('SELECT COUNT(*) FROM ' . self::P . "settings WHERE setting_key = '_schema_verified'"));

        // Plugin code whose schema changed, before its update ran: not ready.
        $this->assertNull($db->exec('UPDATE ' . self::P . "settings SET setting_value = 'from-another-version' WHERE setting_key = '_schema_verified'"));
        SchemaGuard::reset();
        $this->assertFalse(SchemaGuard::ready($conn, $db->driver()));
        $this->installed($db, 'update');
        $this->assertTrue(SchemaGuard::ready($conn, $db->driver()));
        SchemaGuard::reset();
    }

    public function testAnIncompleteSchemaIsNeverMarkedVerified(): void
    {
        $db = $this->fresh();
        $this->installed($db, 'install');
        $this->assertNull($db->exec('ALTER TABLE ' . self::P . 'user_badges DROP ' . ($db->driver() === 'mssql' ? 'CONSTRAINT' : 'FOREIGN KEY') . ' gmf_fk_user_badges_badge'));
        $this->assertNull($db->exec('DELETE FROM ' . self::P . "settings WHERE setting_key = '_schema_verified'"));
        $this->assertFalse($this->installer($db)->install()->ok);
        SchemaGuard::reset();
        $this->assertFalse(SchemaGuard::ready($db->connection()->driver, $db->driver()), 'a failed verification records nothing');
        $this->assertSame(0, (int)$db->scalar('SELECT COUNT(*) FROM ' . self::P . "settings WHERE setting_key = '_schema_verified'"));
    }

    // ------------------------------------------------------------------ tenant-aware grant uniqueness

    /** @return array{unique: bool, columns: string[]}|null an index's key columns in order */
    private function indexDefinition(Database $db, string $table, string $index): ?array
    {
        $sql = $db->driver() === 'mssql'
            ? "SELECT c.name AS c, i.is_unique AS u FROM sys.indexes i JOIN sys.index_columns ic ON ic.object_id = i.object_id AND ic.index_id = i.index_id"
                . " JOIN sys.columns c ON c.object_id = ic.object_id AND c.column_id = ic.column_id WHERE i.object_id = OBJECT_ID('" . self::P . "$table') AND i.name = '$index' AND ic.key_ordinal > 0 ORDER BY ic.key_ordinal"
            : "SELECT column_name AS c, 1 - non_unique AS u FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = '" . self::P . "$table' AND index_name = '$index' ORDER BY seq_in_index";
        $rows = array_map(static fn($r) => array_change_key_case($r), $db->rows($sql));
        return $rows === [] ? null : ['unique' => (int)$rows[0]['u'] === 1, 'columns' => array_column($rows, 'c')];
    }

    private static function tenantColumn(Database $db): string
    {
        return $db->driver() === 'mssql' ? 'tenant_id' : 'tenant_uq';
    }

    /** Grant history as stored (every column except the generated tenant_uq), for before / after comparisons. */
    private function grantHistory(Database $db): array
    {
        $badges = $db->rows('SELECT id, tenant_id, user_id, badge_id, grant_seq, grant_key, revoked_at, ledger_id FROM ' . self::P . 'user_badges ORDER BY id');
        $goals = $db->rows('SELECT id, tenant_id, user_id, achievement_id, current_progress, unlocked_at, revoked_at FROM ' . self::P . 'user_achievements ORDER BY id');
        return [array_map(static fn($r) => array_change_key_case($r), $badges), array_map(static fn($r) => array_change_key_case($r), $goals)];
    }

    /**
     * Cross-Tenant release data: Enterprise and two Cloud tenants on the same
     * learner, a repeatable badge with a revoked grant, a progress row, an
     * unlock and a revoked unlock.
     *
     * @return array{0: int, 1: int} [badge id, achievement id]
     */
    private function seedReleasedGrants(Database $db): array
    {
        $this->assertNull($db->exec("INSERT INTO " . self::P . "badges (tenant_id, name, max_obtainable) VALUES (NULL, 'Repeatable', 5)"));
        $badge = (int)$db->scalar('SELECT MAX(id) FROM ' . self::P . 'badges');
        $this->assertNull($db->exec("INSERT INTO " . self::P . "achievements (tenant_id, name, progress_type) VALUES (NULL, 'Goal', 'xp_earned')"));
        $goal = (int)$db->scalar('SELECT MAX(id) FROM ' . self::P . 'achievements');
        $now = $db->driver() === 'mssql' ? 'GETDATE()' : 'CURRENT_TIMESTAMP';
        foreach (["(NULL, 42, $badge, 1, '" . str_repeat('c', 64) . "', NULL)", "(NULL, 42, $badge, 2, NULL, $now)", "(NULL, 42, $badge, 3, NULL, NULL)", "(31, 43, $badge, 1, NULL, NULL)", "(32, 44, $badge, 1, NULL, $now)"] as $values) {
            $this->assertNull($db->exec('INSERT INTO ' . self::P . "user_badges (tenant_id, user_id, badge_id, grant_seq, grant_key, revoked_at) VALUES $values"));
        }
        foreach (["(NULL, 42, $goal, 3, NULL, NULL)", "(31, 43, $goal, 1, $now, NULL)", "(32, 44, $goal, 1, $now, $now)"] as $values) {
            $this->assertNull($db->exec('INSERT INTO ' . self::P . "user_achievements (tenant_id, user_id, achievement_id, current_progress, unlocked_at, revoked_at) VALUES $values"));
        }
        return [$badge, $goal];
    }

    private function assertTenantAwareKeys(Database $db, string $what): void
    {
        $t = self::tenantColumn($db);
        $this->assertSame(['unique' => true, 'columns' => ['badge_id', 'user_id', 'grant_seq', $t]], $this->indexDefinition($db, 'user_badges', 'gmf_user_badges_tenant_seq'), $what);
        $this->assertSame(['unique' => true, 'columns' => ['achievement_id', 'user_id', $t]], $this->indexDefinition($db, 'user_achievements', 'gmf_user_ach_tenant_unique'), $what);
        $this->assertNull($this->indexDefinition($db, 'user_badges', 'gmf_user_badges_seq'), "$what: the tenant-blind badge key is gone");
        $this->assertNull($this->indexDefinition($db, 'user_achievements', 'gmf_user_ach_unique'), "$what: the tenant-blind achievement key is gone");
        $this->assertSame(['unique' => true, 'columns' => ['grant_key']], $this->indexDefinition($db, 'user_badges', 'gmf_user_badges_key'), "$what: grant_key stays globally unique");
        $this->assertSame(['unique' => true, 'columns' => ['user_id', 'activity_date', $t]], $this->indexDefinition($db, 'streak_log', 'gmf_streak_tenant_day'), "$what: streak days");
        $this->assertNull($this->indexDefinition($db, 'streak_log', 'gmf_streak_day'), "$what: the tenant-blind streak key is gone");
    }

    /** Streak day rows as stored (every column except the generated tenant_uq; categories once it exists). */
    private function streakHistory(Database $db): array
    {
        $categories = $this->hasColumn($db, self::P . 'streak_log', 'categories') ? ', categories' : '';
        $rows = $db->rows('SELECT id, tenant_id, user_id, activity_date, qualifying_event' . $categories . ' FROM ' . self::P . 'streak_log ORDER BY id');
        return array_map(static function ($r) {
            $r = array_change_key_case($r);
            $r['activity_date'] = substr((string)$r['activity_date'], 0, 10);
            unset($r['categories']);
            return $r;
        }, $rows);
    }

    /**
     * Released streak day rows (written by nothing in this plugin before
     * Streak Tracking, but never assumed empty): Enterprise and two Cloud
     * tenants, consecutive and separate days, one learner id in several
     * tenants on different days (the tenant-blind key forbade the same day).
     */
    private function seedReleasedStreakDays(Database $db): void
    {
        foreach (["(NULL, 42, '2026-10-01', 'lo.completed')", "(NULL, 42, '2026-10-02', NULL)", "(31, 43, '2026-10-01', 'user.login')",
            "(31, 42, '2026-10-03', 'quiz.completed')", "(32, 44, '2026-09-30', 'poll.completed')", "(32, 44, '2026-10-02', 'lo.completed')"] as $values) {
            $this->assertNull($db->exec('INSERT INTO ' . self::P . "streak_log (tenant_id, user_id, activity_date, qualifying_event) VALUES $values"));
        }
    }

    public function testUpgradeFromTheCrossTenantReleaseMakesGrantKeysTenantAwareAndKeepsData(): void
    {
        $db = $this->fresh();
        $this->runAll($db, $this->fixture($db, 'xt'), 'Cross-Tenant release install');
        $this->assertSame(['unique' => true, 'columns' => ['badge_id', 'user_id', 'grant_seq']], $this->indexDefinition($db, 'user_badges', 'gmf_user_badges_seq'), 'fixture: the released tenant-blind key');
        $this->assertFalse($this->hasColumn($db, self::P . 'user_badges', 'tenant_uq'), 'fixture: no tenant key yet');
        [$badge, $goal] = $this->seedReleasedGrants($db);
        $before = $this->grantHistory($db);
        $this->assertSame([], $this->installer($db)->check(), 'the released schema is accepted (tenant_uq is added by the update)');
        // The released key: a row of tenant 31 blocks tenant 32's legitimate grant (the defect).
        $this->assertNotNull($db->exec('INSERT INTO ' . self::P . "user_badges (tenant_id, user_id, badge_id, grant_seq) VALUES (32, 43, $badge, 1)"), 'fixture: tenant-blind before the update');

        $this->installed($db, 'update from the Cross-Tenant release');
        $this->assertTenantAwareKeys($db, 'after the update');
        $this->assertSame($before, $this->grantHistory($db), 'every grant and unlock kept, unchanged');
        $this->assertSame([], $this->installer($db)->verify());
        // Behaviour after the update.
        $ub = self::P . 'user_badges';
        $ua = self::P . 'user_achievements';
        $this->assertNull($db->exec("INSERT INTO $ub (tenant_id, user_id, badge_id, grant_seq) VALUES (32, 43, $badge, 1)"), 'tenant 32 no longer blocked by tenant 31');
        $this->assertNull($db->exec("INSERT INTO $ua (tenant_id, user_id, achievement_id) VALUES (32, 43, $goal)"), 'tenant 32 achievement no longer blocked by tenant 31');
        $this->assertNotNull($db->exec("INSERT INTO $ub (tenant_id, user_id, badge_id, grant_seq) VALUES (NULL, 42, $badge, 2)"), 'Enterprise: a revoked grant number is never reused');
        $this->assertNotNull($db->exec("INSERT INTO $ub (tenant_id, user_id, badge_id, grant_seq) VALUES (31, 43, $badge, 1)"), 'Cloud: same-tenant duplicate refused');
        $this->assertNotNull($db->exec("INSERT INTO $ua (tenant_id, user_id, achievement_id) VALUES (NULL, 42, $goal)"), 'Enterprise: one achievement row per learner');
        $this->assertNotNull($db->exec("INSERT INTO $ua (tenant_id, user_id, achievement_id) VALUES (32, 44, $goal)"), 'Cloud: the revoked unlock keeps its row - never a second one');
        $this->assertNull($db->exec("INSERT INTO $ub (tenant_id, user_id, badge_id, grant_seq) VALUES (NULL, 42, $badge, 4)"), 'repeatable badge: the next grant number');
        $this->assertNotNull($db->exec("INSERT INTO $ub (tenant_id, user_id, badge_id, grant_seq, grant_key) VALUES (31, 99, $badge, 1, '" . str_repeat('c', 64) . "')"), 'grant_key stays globally unique');
        $this->assertNotNull($db->exec("INSERT INTO $ub (tenant_id, user_id, badge_id, grant_seq) VALUES (31, 43, 999999, 2)"), 'foreign key on user_badges kept');
        $this->assertNotNull($db->exec("INSERT INTO $ua (tenant_id, user_id, achievement_id) VALUES (31, 99, 999999)"), 'foreign key on user_achievements kept');

        // Later updates are no-ops.
        $history = $this->grantHistory($db);
        $this->installed($db, 'second update');
        $this->installed($db, 'third update');
        $this->assertTenantAwareKeys($db, 'after re-running the update');
        $this->assertSame($history, $this->grantHistory($db));
    }

    /**
     * The update interrupted right after ANY tenant-key step (lost
     * connection, failing statement): what exists is accepted, nothing is
     * dropped early, and the next update finishes the job with the data
     * intact.
     */
    public function testAnUpgradeInterruptedAfterAnyTenantKeyStepIsCompletedByTheNextUpdate(): void
    {
        $probe = $this->fresh();
        $statements = $this->installer($probe)->statements();
        $cuts = [];
        foreach ($statements as $i => $sql) {
            if (preg_match('/ADD COLUMN tenant_uq|(CREATE UNIQUE INDEX|ADD UNIQUE KEY) gmf_(user_badges_tenant_seq|user_ach_tenant_unique|streak_tenant_day)\b|DROP INDEX gmf_(user_badges_seq|user_ach_unique|streak_day)\b/', $sql)) {
                $cuts[] = $probe->driver() === 'mssql' ? $i : $i + 3; // MySQL: after SET / PREPARE / EXECUTE / DEALLOCATE
            }
        }
        $this->assertCount($probe->driver() === 'mssql' ? 6 : 9, $cuts, 'every tenant-key step (grant keys, streak days)');
        foreach ($cuts as $n => $cut) {
            $db = $this->fresh();
            $this->runAll($db, $this->fixture($db, 'xt'), 'Cross-Tenant release install');
            $this->seedReleasedGrants($db);
            $this->seedReleasedStreakDays($db);
            $before = $this->grantHistory($db);
            $streak = $this->streakHistory($db);
            $this->runAll($db, array_slice($statements, 0, $cut + 1), "update stopped after tenant-key step $n");
            $this->assertSame([], $this->installer($db)->check(), "step $n: the partly updated schema is accepted");
            if ($n < count($cuts) - 1) {
                $this->assertNotSame([], $this->installer($db)->verify(), "step $n: and not yet complete");
            }
            $badgeKeys = (int)($this->indexDefinition($db, 'user_badges', 'gmf_user_badges_seq') !== null) + (int)($this->indexDefinition($db, 'user_badges', 'gmf_user_badges_tenant_seq') !== null);
            $goalKeys = (int)($this->indexDefinition($db, 'user_achievements', 'gmf_user_ach_unique') !== null) + (int)($this->indexDefinition($db, 'user_achievements', 'gmf_user_ach_tenant_unique') !== null);
            $this->assertGreaterThanOrEqual(1, $badgeKeys, "step $n: user_badges is never left without a unique key");
            $this->assertGreaterThanOrEqual(1, $goalKeys, "step $n: user_achievements is never left without a unique key");
            $dayKeys = (int)($this->indexDefinition($db, 'streak_log', 'gmf_streak_day') !== null) + (int)($this->indexDefinition($db, 'streak_log', 'gmf_streak_tenant_day') !== null);
            $this->assertGreaterThanOrEqual(1, $dayKeys, "step $n: streak_log is never left without a unique key");
            $this->installed($db, "update after the interruption at step $n");
            $this->assertTenantAwareKeys($db, "completed after step $n");
            $this->assertSame($before, $this->grantHistory($db), "step $n: data kept");
            $this->assertSame($streak, $this->streakHistory($db), "step $n: streak days kept");
        }
    }

    /**
     * Streak Tracking S1: the update from the previous release (Tenant-Aware
     * Grant Uniqueness, fixture "tu") keeps every released streak day row
     * unchanged, adds categories as 0 (no activity kind is invented for an
     * unverified row), makes the day key tenant-aware and stays a no-op when
     * rerun. Afterwards a day of another tenant never blocks a learner's
     * day, and duplicates within a tenant (Enterprise NULL included) are
     * refused.
     */
    public function testUpgradeFromThePreviousReleaseMakesStreakDaysTenantAwareAndKeepsHistory(): void
    {
        $db = $this->fresh();
        $this->runAll($db, $this->fixture($db, 'tu'), 'Tenant-Aware Grant Uniqueness release install');
        $this->assertSame(['unique' => true, 'columns' => ['user_id', 'activity_date']], $this->indexDefinition($db, 'streak_log', 'gmf_streak_day'), 'fixture: the released tenant-blind key');
        $this->assertFalse($this->hasColumn($db, self::P . 'streak_log', 'categories'), 'fixture: no categories yet');
        $this->seedReleasedStreakDays($db);
        $before = $this->streakHistory($db);
        $sl = self::P . 'streak_log';
        $this->assertNotNull($db->exec("INSERT INTO $sl (tenant_id, user_id, activity_date) VALUES (32, 42, '2026-10-03')"), 'fixture: tenant-blind before the update (tenant 31 owns that learner day)');
        $this->assertSame([], $this->installer($db)->check(), 'the released schema is accepted');

        $this->installed($db, 'update from the previous release');
        $this->assertTenantAwareKeys($db, 'after the update');
        $this->assertSame($before, $this->streakHistory($db), 'every released day row kept, unchanged');
        $this->assertSame(0, (int)$db->scalar("SELECT COUNT(*) FROM $sl WHERE categories <> 0"), 'released rows get no category: never counted as verified activity');
        $this->assertSame([], $this->installer($db)->verify());
        // Behaviour after the update.
        $this->assertNull($db->exec("INSERT INTO $sl (tenant_id, user_id, activity_date, categories) VALUES (32, 42, '2026-10-03', 1)"), 'another tenant\'s day no longer blocks');
        $this->assertNull($db->exec("INSERT INTO $sl (tenant_id, user_id, activity_date, categories) VALUES (31, 42, '2026-10-01', 1)"), 'Cloud: a new day');
        $this->assertNotNull($db->exec("INSERT INTO $sl (tenant_id, user_id, activity_date, categories) VALUES (31, 42, '2026-10-03', 2)"), 'Cloud: same-tenant duplicate day refused');
        $this->assertNotNull($db->exec("INSERT INTO $sl (tenant_id, user_id, activity_date, categories) VALUES (NULL, 42, '2026-10-01', 2)"), 'Enterprise: duplicate day refused');
        $this->assertNull($db->exec("INSERT INTO $sl (tenant_id, user_id, activity_date, categories) VALUES (NULL, 43, '2026-10-01', 4)"), 'Enterprise: the same day of a Cloud learner id is not a duplicate');
        // Reruns are no-ops.
        $history = $this->streakHistory($db);
        $this->installed($db, 'second update');
        $this->installed($db, 'third update');
        $this->assertTenantAwareKeys($db, 'after re-running the update');
        $this->assertSame($history, $this->streakHistory($db));
    }

    /**
     * Streak Tracking S2: the update adds the outbox actor columns to an
     * existing outbox; rows queued before it keep every value and get NULL
     * (unknown) - never a guessed actor. Reruns are no-ops.
     */
    public function testUpgradeAddsTheOutboxActorColumnsAndQueuedRowsStayUnknown(): void
    {
        $db = $this->fresh();
        $this->runAll($db, $this->fixture($db, 'tu'), 'previous release install');
        $this->assertFalse($this->hasColumn($db, self::P . 'event_outbox', 'actor_kind'), 'fixture: no actor columns yet');
        $ob = self::P . 'event_outbox';
        $this->assertNull($db->exec("INSERT INTO $ob (tenant_id, dedupe_hash, event_name, user_id, source_ref, occurrence, occurred_at, status, attempts, available_at, created_at)"
            . " VALUES (31, '" . str_repeat('d', 64) . "', 'lo.completed', 43, 'lo:9', 'track:7', '2026-10-14 09:00:00', 'pending', 0, '2026-10-14 09:00:00', '2026-10-14 09:00:00')"));
        $before = array_change_key_case($db->rows("SELECT id, tenant_id, dedupe_hash, event_name, user_id, source_ref, occurrence, occurred_at, status FROM $ob")[0]);
        $this->installed($db, 'update from the previous release');
        foreach (['actor_kind', 'actor_id'] as $column) {
            $this->assertTrue($this->hasColumn($db, $ob, $column), $column);
        }
        $after = array_change_key_case($db->rows("SELECT id, tenant_id, dedupe_hash, event_name, user_id, source_ref, occurrence, occurred_at, status, actor_kind, actor_id FROM $ob")[0]);
        $this->assertSame([null, null], [$after['actor_kind'], $after['actor_id']], 'a queued row gets no guessed actor');
        unset($after['actor_kind'], $after['actor_id']);
        $this->assertSame($before, $after, 'the queued row is otherwise unchanged');
        $this->installed($db, 'rerun');
        $this->assertSame([], $this->installer($db)->verify());
    }

    /**
     * Historical completion protection: the update from the seeder release
     * adds rules.active_since, achievements.active_since and
     * event_outbox.completed_at. Existing rules, achievements and queued
     * events keep every value and get NULL - legacy behaviour (no cutoff) and
     * "original time unknown" - never a guessed time. Reruns are no-ops, and
     * the previous release's code needs none of the new columns (rollback:
     * they are nullable and verify only reports missing objects).
     */
    public function testUpgradeAddsTheActivationAndCompletionColumnsAndKeepsEveryRowLegacy(): void
    {
        $db = $this->fresh();
        $this->runAll($db, $this->fixture($db, 'sd'), 'seeder release install');
        $rules = self::P . 'rules';
        $achievements = self::P . 'achievements';
        $ob = self::P . 'event_outbox';
        foreach ([[$rules, 'active_since'], [$achievements, 'active_since'], [$ob, 'completed_at']] as [$table, $column]) {
            $this->assertFalse($this->hasColumn($db, $table, $column), "fixture: no $table.$column yet");
        }
        $this->assertNull($db->exec("INSERT INTO $rules (tenant_id, name, trigger_event, status, created_at) VALUES (NULL, 'Existing rule', 'lo.completed', 'active', '2026-09-01 08:00:00')"));
        $this->assertNull($db->exec("INSERT INTO $achievements (tenant_id, name, progress_type, target, is_active, created_at) VALUES (32, 'Existing achievement', 'course_completion', 3, 1, '2026-09-01 08:00:00')"));
        $this->assertNull($db->exec("INSERT INTO $ob (tenant_id, dedupe_hash, event_name, user_id, source_ref, occurrence, occurred_at, status, attempts, available_at, created_at)"
            . " VALUES (31, '" . str_repeat('e', 64) . "', 'lo.completed', 43, 'lo:9', 'track:7', '2026-10-14 09:00:00', 'pending', 0, '2026-10-14 09:00:00', '2026-10-14 09:00:00')"));
        $snapshot = fn(): array => [
            array_change_key_case($db->rows("SELECT id, tenant_id, name, trigger_event, status, created_at FROM $rules")[0]),
            array_change_key_case($db->rows("SELECT id, tenant_id, name, progress_type, target, is_active, created_at FROM $achievements")[0]),
            array_change_key_case($db->rows("SELECT id, tenant_id, dedupe_hash, event_name, user_id, source_ref, occurrence, occurred_at, status FROM $ob")[0]),
        ];
        $before = $snapshot();
        $this->installed($db, 'update from the seeder release');
        foreach ([[$rules, 'active_since'], [$achievements, 'active_since'], [$ob, 'completed_at']] as [$table, $column]) {
            $this->assertTrue($this->hasColumn($db, $table, $column), "$table.$column");
            $this->assertNull($db->rows("SELECT $column FROM $table")[0][$column] ?? $db->rows("SELECT $column FROM $table")[0][strtoupper($column)] ?? null, "$table.$column stays NULL (legacy / unknown)");
        }
        $this->assertSame($before, $snapshot(), 'existing rows are otherwise unchanged');
        $this->installed($db, 'rerun');
        $this->assertSame([], $this->installer($db)->verify());
    }

    /**
     * The released key is dropped only behind a replacement with exactly the
     * canonical definition: an index of the new name that is not unique, or
     * misses the tenant, leaves the released key in place, and the
     * installer reports the schema unverified instead of passing it.
     */
    public function testTheReleasedKeyIsNeverDroppedBehindAWrongReplacement(): void
    {
        foreach (['non-unique' => 'CREATE INDEX', 'tenant-blind' => 'CREATE UNIQUE INDEX'] as $case => $create) {
            $db = $this->fresh();
            $this->runAll($db, $this->fixture($db, 'xt'), 'Cross-Tenant release install');
            $columns = $case === 'tenant-blind' ? 'badge_id, user_id, grant_seq' : 'badge_id, user_id, grant_seq, tenant_id';
            $this->assertNull($db->exec("$create gmf_user_badges_tenant_seq ON " . self::P . "user_badges ($columns)"), $case);
            $report = $this->installer($db)->install();
            $this->assertFalse($report->ok, "$case: never verified");
            $this->assertSame(InstallReport::VERIFY, $report->stage, $case);
            $this->assertNotNull($this->indexDefinition($db, 'user_badges', 'gmf_user_badges_seq'), "$case: the released key was kept");
            $this->assertStringContainsString('gmf_user_badges_seq is still present', implode("\n", $report->problems), $case);
            $this->assertNotNull($this->indexDefinition($db, 'user_achievements', 'gmf_user_ach_tenant_unique'), "$case: the other table was still upgraded");
            $this->assertNull($this->indexDefinition($db, 'user_achievements', 'gmf_user_ach_unique'), "$case: (its replacement is correct)");
        }
    }

    /** verify() names a tenant-aware key with the wrong definition. */
    public function testVerifyReportsAWrongTenantKeyDefinition(): void
    {
        $db = $this->fresh();
        $this->installed($db, 'fresh install');
        $t = self::tenantColumn($db);
        $table = self::P . 'user_achievements';
        $drop = $db->driver() === 'mssql' ? "DROP INDEX gmf_user_ach_tenant_unique ON $table" : "ALTER TABLE $table DROP INDEX gmf_user_ach_tenant_unique";
        $this->assertNull($db->exec("CREATE UNIQUE INDEX gmf_user_ach_keep ON $table (achievement_id, user_id, $t)"), 'something must still back the FK (MySQL)');
        $this->assertNull($db->exec($drop));
        $this->assertNull($db->exec("CREATE UNIQUE INDEX gmf_user_ach_tenant_unique ON $table ($t, achievement_id, user_id)"));
        $this->assertSame(["$table: index gmf_user_ach_tenant_unique must be UNIQUE (achievement_id, user_id, $t), found UNIQUE ($t, achievement_id, user_id)."], $this->installer($db)->verify());
    }

    /**
     * MySQL / MariaDB: tenant_uq must be exactly COALESCE(tenant_id, -1). A
     * column of the right name with another expression (here a sentinel that
     * merges Enterprise with tenant 0) is reported, never passed.
     */
    public function testVerifyReportsAWrongTenantKeyExpression(): void
    {
        $db = $this->fresh();
        if ($db->driver() === 'mssql') {
            $this->markTestSkipped('SQL Server keys use tenant_id itself (NULLs compare equal in a unique index).');
        }
        $this->installed($db, 'fresh install');
        $table = self::P . 'user_badges';
        $this->assertNull($db->exec("ALTER TABLE $table MODIFY COLUMN tenant_uq INT AS (COALESCE(tenant_id, 0)) VIRTUAL"));
        $this->assertSame(["$table: tenant_uq must be generated as COALESCE(tenant_id, -1)."], $this->installer($db)->verify());
    }

    // ------------------------------------------------------------------ interrupted installs

    public function testAnInterruptedInstallIsCompletedByRunningTheInstallerAgain(): void
    {
        $db = $this->fresh();
        $statements = $this->installer($db)->statements();
        // Stop part-way, inside the table definitions (as a lost connection or
        // a failing statement would): some tables exist, the rest do not.
        $this->runAll($db, array_slice($statements, 0, intdiv(count($statements), 3)), 'first third');
        $this->assertNotSame([], $this->installer($db)->verify(), 'the schema is incomplete');
        $this->assertSame([], $this->installer($db)->check(), 'what exists is this schema, so the installer may continue');
        $this->installed($db, 'second attempt');
    }

    public function testAFailingStatementStopsTheInstallAndIsReported(): void
    {
        $db = $this->fresh();
        $file = tempnam(sys_get_temp_dir(), 'gmf');
        $statements = $this->installer($db)->statements();
        // Break the 3rd statement: everything after it must not run.
        $statements[2] = 'CREATE TABLE learning_gamification_broken (id INT PRIMARY KEY, missing_type)';
        file_put_contents($file, implode(";\n", $statements) . ";\n");
        try {
            $report = (new SchemaInstaller($db->connection()->driver, $db->driver(), $file))->install();
        } finally {
            unlink($file);
        }
        $this->assertFalse($report->ok);
        $this->assertSame([InstallReport::STATEMENT, 2], [$report->stage, $report->executed]);
        $this->assertStringContainsString('Statement 3 failed (CREATE TABLE learning_gamification_broken)', $report->problems[0]);
        $this->assertCount(2, array_filter($this->tables($db), static fn($t) => str_starts_with($t, self::P)), 'nothing after the failure ran');
        $this->installed($db, 'the real schema after the failure');
    }
}
