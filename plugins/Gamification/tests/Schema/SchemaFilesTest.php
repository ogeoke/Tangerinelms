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
            $this->assertCount(self::EXPECTED_TABLES, $creates, $driver);
            $this->assertCount(7, $inserts, "$driver: 6 setting seeds + 1 level seed");
            $this->assertCount(count($creates) + count($inserts), $statements, "$driver: unexpected statement fragments");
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

    public function testMssqlUsesFilteredIndexesForNullableUniqueColumns(): void
    {
        $sql = implode("\n", SqlFile::statements('mssql', 'install'));
        $this->assertStringContainsString('CREATE UNIQUE INDEX gmf_ledger_reversal ON learning_gamification_xp_ledger (reversal_of_id) WHERE reversal_of_id IS NOT NULL', $sql);
        $this->assertStringContainsString('CREATE UNIQUE INDEX gmf_participants_winner ON learning_gamification_challenge_participants (challenge_id, winner_rank) WHERE winner_rank IS NOT NULL', $sql);
    }

    public function testMysqlUsesGeneratedTenantKeyForPerTenantUniqueness(): void
    {
        $sql = implode("\n", SqlFile::statements('mysqli', 'install'));
        $this->assertSame(2, substr_count($sql, 'tenant_uq INT AS (COALESCE(tenant_id, -1)) STORED'));
        $this->assertStringContainsString('UNIQUE KEY gmf_settings_key (tenant_uq, setting_key)', $sql);
        $this->assertStringContainsString('UNIQUE KEY gmf_levels_number (tenant_uq, level_number)', $sql);
    }
}
