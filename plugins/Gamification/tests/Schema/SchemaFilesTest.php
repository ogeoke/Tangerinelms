<?php

namespace Plugin\Gamification\Tests\Schema;

use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Tests\Support\SqlFile;

/**
 * Static checks on db/{mysqli,mssql}/*.sql - no database needed.
 */
final class SchemaFilesTest extends TestCase
{
    private const DRIVERS = ['mysqli', 'mssql'];
    private const EXPECTED_TABLES = 26;

    public function testCoreImporterStillSplitsTheWayTheTestsAssume(): void
    {
        $core = (string)file_get_contents(dirname(__DIR__, 4) . '/appCore/models/PluginmanagerAdm.php');
        $this->assertStringContainsString("preg_replace('" . SqlFile::CORE_COMMENT_REGEX . "', '', \$content)", $core);
        $this->assertStringContainsString('preg_split("' . SqlFile::CORE_SPLIT_REGEX . '", $content)', $core);
    }

    /** The Plugin Manager re-runs update.sql on every update, so it must equal the idempotent install.sql. */
    public function testUpdateScriptEqualsInstallScript(): void
    {
        foreach (self::DRIVERS as $driver) {
            $this->assertFileEquals(SqlFile::path($driver, 'install'), SqlFile::path($driver, 'update'), $driver);
        }
    }

    /** Uninstall, deactivate and activate must never touch data (approved M0 decision 4). */
    public function testLifecycleScriptsHaveNoStatements(): void
    {
        foreach (self::DRIVERS as $driver) {
            foreach (['uninstall', 'deactivate', 'activate'] as $step) {
                $this->assertSame([], SqlFile::statements($driver, $step), "$driver/$step.sql must not execute anything");
            }
        }
    }

    public function testBothDriversDefineTheSameTablesAndColumns(): void
    {
        $mysql = SqlFile::tables('mysqli');
        $mssql = SqlFile::tables('mssql');
        $this->assertCount(self::EXPECTED_TABLES, $mysql);
        $this->assertSame(array_keys($mysql), array_keys($mssql), 'table list/order differs');
        foreach ($mysql as $table => $columns) {
            // tenant_uq is MySQL's index-only helper column (see install.sql header).
            $this->assertSame(array_values(array_diff($columns, ['tenant_uq'])), $mssql[$table], "columns differ in $table");
        }
    }

    public function testEveryTableIsTenantAwareWithNullableTenantId(): void
    {
        foreach (self::DRIVERS as $driver) {
            foreach (SqlFile::statements($driver, 'install') as $sql) {
                if (!preg_match('/CREATE TABLE (?:IF NOT EXISTS )?(\w+)/', $sql, $m)) {
                    continue;
                }
                $this->assertStringStartsWith('learning_gamification_', $m[1]);
                $this->assertMatchesRegularExpression('/\btenant_id INT NULL,/', $sql, "$driver {$m[1]}: tenant_id must be INT NULL");
                $this->assertDoesNotMatchRegularExpression('/tenant_id INT (NOT NULL|NULL DEFAULT)/', $sql, "$driver {$m[1]}: tenant_id must have no default");
            }
            $all = implode("\n", SqlFile::statements($driver, 'install'));
            $this->assertDoesNotMatchRegularExpression('/tenant_id\s*=\s*0\b/', $all, 'Enterprise is tenant_id IS NULL, never 0');
        }
    }

    /** Every statement is exactly one table, one seed, nothing split mid-statement. */
    public function testStatementsSplitCleanlyForTheCoreImporter(): void
    {
        foreach (self::DRIVERS as $driver) {
            $statements = SqlFile::statements($driver, 'install');
            $creates = array_filter($statements, static fn($s) => (bool)preg_match('/^(CREATE TABLE|IF OBJECT_ID)/', $s));
            $inserts = array_filter($statements, static fn($s) => str_starts_with($s, 'INSERT INTO'));
            $upgrades = self::upgradeStatements($driver);
            $this->assertCount(self::EXPECTED_TABLES, $creates, $driver);
            $this->assertCount(7, $inserts, "$driver: 6 setting seeds + 1 level seed");
            $this->assertCount(count($creates) + count($inserts) + count($upgrades), $statements, "$driver: unexpected statement fragments");
            if ($driver === 'mssql') {
                foreach ($creates as $sql) {
                    $this->assertMatchesRegularExpression('/^IF OBJECT_ID\(\'\w+\', \'U\'\) IS NULL\s+BEGIN\b.*\bEND$/s', $sql);
                }
            }
        }
    }

    /**
     * The MSSQL driver rewrites some MySQL-isms (Mssql::correctQuery) and runs
     * everything through PDO::prepare; none of that may touch the schema.
     */
    public function testNoDriverRewriteOrPlaceholderHazards(): void
    {
        foreach (self::DRIVERS as $driver) {
            foreach (SqlFile::statements($driver, 'install') as $sql) {
                foreach (['/ISNULL\(/i', '/WHERE\s+1\b/i', '/\bLIMIT\b/i', '/NOW\(\)/i', '/UNIX_TIMESTAMP|DATE_FORMAT|LAST_INSERT_ID/i', '/\?/', '/:\w/', '/%(adm|lms|cms|scs)_/'] as $hazard) {
                    $this->assertDoesNotMatchRegularExpression($hazard, $sql, "$driver hazard $hazard in:\n" . substr($sql, 0, 200));
                }
            }
        }
    }

    /**
     * M5 upgrades (columns / indexes added to tables an earlier version
     * created) are guarded so they run once and are no-ops afterwards: MySQL
     * builds the ALTER only when information_schema lacks the column / index
     * (SET + PREPARE / EXECUTE / DEALLOCATE, all four in step), SQL Server
     * checks COL_LENGTH / sys.indexes in the same statement.
     */
    public function testUpgradeStatementsAreGuarded(): void
    {
        $mysql = self::upgradeStatements('mysqli');
        $this->assertCount(28, $mysql, '7 guarded upgrades (M5: 5, M6: 2) x SET/PREPARE/EXECUTE/DEALLOCATE');
        foreach (array_chunk($mysql, 4) as [$set, $prepare, $execute, $deallocate]) {
            $this->assertMatchesRegularExpression("/^SET @gmf_sql = \\(SELECT IF\\(COUNT\\(\\*\\) = 0, 'ALTER TABLE learning_gamification_\\w+ ADD [^']+', 'DO 0'\\) FROM information_schema\\.(columns|statistics) WHERE table_schema = DATABASE\\(\\) AND table_name = 'learning_gamification_\\w+' AND (column|index)_name = '\\w+'\\)$/", $set);
            $this->assertSame(['PREPARE gmf_stmt FROM @gmf_sql', 'EXECUTE gmf_stmt', 'DEALLOCATE PREPARE gmf_stmt'], [$prepare, $execute, $deallocate]);
        }
        $mssql = self::upgradeStatements('mssql');
        $this->assertCount(7, $mssql);
        foreach ($mssql as $sql) {
            $this->assertMatchesRegularExpression("/^IF (COL_LENGTH\\('learning_gamification_\\w+', '\\w+'\\) IS NULL ALTER TABLE|NOT EXISTS \\(SELECT 1 FROM sys\\.indexes WHERE name = '\\w+' AND object_id = OBJECT_ID\\('learning_gamification_\\w+'\\)\\) CREATE (UNIQUE )?INDEX) /", $sql);
        }
        // What the upgrades add must match the fresh CREATE TABLE.
        $this->assertContains('grant_seq', SqlFile::tables('mssql')['learning_gamification_user_badges']);
        $this->assertContains('grant_key', SqlFile::tables('mysqli')['learning_gamification_user_badges']);
        $this->assertContains('occurred_at', SqlFile::tables('mssql')['learning_gamification_processed_events']);
    }

    /** @return string[] */
    private static function upgradeStatements(string $driver): array
    {
        return array_values(array_filter(SqlFile::statements($driver, 'install'), static fn($s) => (bool)preg_match('/^(SET @gmf_sql|PREPARE gmf_stmt|EXECUTE gmf_stmt|DEALLOCATE PREPARE|IF COL_LENGTH|IF NOT EXISTS \(SELECT 1 FROM sys\.indexes)/', $s)));
    }

    public function testMssqlUsesFilteredIndexesForNullableUniqueColumns(): void
    {
        $sql = implode("\n", SqlFile::statements('mssql', 'install'));
        $this->assertStringContainsString('CREATE UNIQUE INDEX gmf_ledger_reversal ON learning_gamification_xp_ledger (reversal_of_id) WHERE reversal_of_id IS NOT NULL', $sql);
        $this->assertStringContainsString('CREATE UNIQUE INDEX gmf_participants_winner ON learning_gamification_challenge_participants (challenge_id, winner_rank) WHERE winner_rank IS NOT NULL', $sql);
        $this->assertStringContainsString('CREATE UNIQUE INDEX gmf_user_badges_key ON learning_gamification_user_badges (grant_key) WHERE grant_key IS NOT NULL', $sql);
    }

    public function testMysqlUsesGeneratedTenantKeyForPerTenantUniqueness(): void
    {
        $sql = implode("\n", SqlFile::statements('mysqli', 'install'));
        $this->assertSame(2, substr_count($sql, 'tenant_uq INT AS (COALESCE(tenant_id, -1)) STORED'));
        $this->assertStringContainsString('UNIQUE KEY gmf_settings_key (tenant_uq, setting_key)', $sql);
        $this->assertStringContainsString('UNIQUE KEY gmf_levels_number (tenant_uq, level_number)', $sql);
        $this->assertStringContainsString('UNIQUE KEY gmf_levels_threshold (tenant_uq, min_xp)', $sql);
    }
}
