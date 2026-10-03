<?php

namespace Plugin\Gamification\Tests\Schema;

use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Install\CanonicalSchema;
use Plugin\Gamification\Install\SchemaInstaller;
use Plugin\Gamification\Tests\Support\SqlFile;

/**
 * Static checks on db/{mysqli,mssql}/*.sql - no database needed.
 */
final class SchemaFilesTest extends TestCase
{
    private const DRIVERS = ['mysqli', 'mssql'];
    private const EXPECTED_TABLES = 28;

    public function testCoreImporterStillSplitsTheWayTheTestsAssume(): void
    {
        $core = (string)file_get_contents(dirname(__DIR__, 4) . '/appCore/models/PluginmanagerAdm.php');
        $this->assertStringContainsString("preg_replace('" . SqlFile::CORE_COMMENT_REGEX . "', '', \$content)", $core);
        $this->assertStringContainsString('preg_split("' . SqlFile::CORE_SPLIT_REGEX . '", $content)', $core);
        // SchemaInstaller splits schema.sql exactly like the core importer.
        $this->assertSame(SqlFile::CORE_COMMENT_REGEX, SchemaInstaller::COMMENT_REGEX);
        $this->assertSame(SqlFile::CORE_SPLIT_REGEX, SchemaInstaller::SPLIT_REGEX);
        foreach (self::DRIVERS as $driver) {
            $this->assertSame(SqlFile::statements($driver, 'schema'), (new SchemaInstaller(null, $driver))->statements());
        }
    }

    /** The Plugin Manager re-runs update.sql on every update, so it must equal the idempotent install.sql. */
    public function testUpdateScriptEqualsInstallScript(): void
    {
        foreach (self::DRIVERS as $driver) {
            $this->assertFileEquals(SqlFile::path($driver, 'install'), SqlFile::path($driver, 'update'), $driver);
        }
    }

    /**
     * None of the files the Plugin Manager imports executes anything:
     * uninstall / deactivate / activate never touch data (approved M0
     * decision 4), and install / update leave the schema to SchemaInstaller
     * (Plugin::install / update), because the core importer keeps going after
     * a failed statement.
     */
    public function testLifecycleScriptsHaveNoStatements(): void
    {
        foreach (self::DRIVERS as $driver) {
            $this->assertStringContainsString('intentionally executes NOTHING', (string)file_get_contents(SqlFile::path($driver, 'install')));
            foreach (['install', 'update', 'uninstall', 'deactivate', 'activate'] as $step) {
                $this->assertSame([], SqlFile::statements($driver, $step), "$driver/$step.sql must not execute anything");
            }
        }
    }

    /** The installer's canonical model (src/Install/CanonicalSchema.php) is the schema that schema.sql creates. */
    public function testCanonicalModelMatchesTheSchemaFiles(): void
    {
        $model = CanonicalSchema::TABLES;
        $this->assertCount(self::EXPECTED_TABLES, $model);
        foreach (['mysqli' => 0, 'mssql' => 1] as $driver => $i) {
            $tables = SqlFile::tables($driver);
            $types = SqlFile::columnTypes($driver);
            $this->assertSame(array_keys($tables), array_map(static fn($s) => CanonicalSchema::PREFIX . $s, array_keys($model)), $driver);
            $fks = [];
            foreach ($model as $short => $table) {
                $name = CanonicalSchema::PREFIX . $short;
                $this->assertSame(array_values(array_diff($tables[$name], ['tenant_uq'])), array_keys($table['columns']), "$driver $name columns");
                $this->assertSame($table['tenant_uq'], in_array('tenant_uq', $tables[$name], true) || ($driver === 'mssql' && $table['tenant_uq']), "$name tenant_uq");
                foreach ($table['columns'] as $column => $family) {
                    $declared = strtolower(preg_replace('/\(.*$/', '', $types[$name][$column]));
                    $expected = ['nvarchar' => 'nvarchar', 'varchar' => 'varchar', 'text' => 'text', 'char' => 'char', 'int' => 'int', 'bigint' => 'bigint', 'smallint' => 'smallint', 'date' => 'date', 'datetime' => 'datetime'][$family[$i]];
                    $this->assertSame($expected, $declared, "$driver $name.$column");
                }
                foreach ($table['foreign_keys'] as [$column, $parent]) {
                    $fks[] = "$name.$column -> " . CanonicalSchema::PREFIX . "$parent.id";
                    $this->assertSame($model[$parent]['columns']['id'][$i], $table['columns'][$column][$i], "$name.$column matches its parent id");
                }
            }
            sort($fks);
            $this->assertSame(SqlFile::foreignKeys($driver), $fks, $driver);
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

    /**
     * The two drivers describe the same logical model: the same foreign
     * keys, and every id / *_id / FK column has the same integer width
     * (INT vs BIGINT) on both. Each FK column has its parent's exact type.
     */
    public function testBothDriversDeclareTheSameKeysAndIntegerWidths(): void
    {
        $this->assertSame(SqlFile::foreignKeys('mysqli'), SqlFile::foreignKeys('mssql'));
        $this->assertCount(16, SqlFile::foreignKeys('mysqli')); // 16th: challenge_progress -> challenges (Phase 5A)
        $types = ['mysqli' => SqlFile::columnTypes('mysqli'), 'mssql' => SqlFile::columnTypes('mssql')];
        foreach ($types['mysqli'] as $table => $columns) {
            foreach ($columns as $column => $type) {
                if ($column === 'id') {
                    $this->assertContains($type, ['INT', 'BIGINT'], "$table.id");
                }
                if (($column === 'id' || str_ends_with($column, '_id')) && in_array($type, ['INT', 'BIGINT', 'SMALLINT'], true)) {
                    $this->assertSame($type, $types['mssql'][$table][$column] ?? null, "$table.$column has the same width on SQL Server");
                }
            }
        }
        foreach (['mysqli', 'mssql'] as $driver) {
            foreach (SqlFile::foreignKeys($driver) as $fk) {
                [$child, $parent] = explode(' -> ', $fk);
                [$ct, $cc] = explode('.', $child);
                [$pt, $pc] = explode('.', $parent);
                $this->assertSame($types[$driver][$pt][$pc], $types[$driver][$ct][$cc], "$driver: $fk");
            }
        }
    }

    public function testEveryTableIsTenantAwareWithNullableTenantId(): void
    {
        foreach (self::DRIVERS as $driver) {
            foreach (SqlFile::statements($driver, 'schema') as $sql) {
                if (!preg_match('/CREATE TABLE (?:IF NOT EXISTS )?(\w+)/', $sql, $m)) {
                    continue;
                }
                $this->assertStringStartsWith('learning_gamification_', $m[1]);
                $this->assertMatchesRegularExpression('/\btenant_id INT NULL,/', $sql, "$driver {$m[1]}: tenant_id must be INT NULL");
                $this->assertDoesNotMatchRegularExpression('/tenant_id INT (NOT NULL|NULL DEFAULT)/', $sql, "$driver {$m[1]}: tenant_id must have no default");
            }
            $all = implode("\n", SqlFile::statements($driver, 'schema'));
            $this->assertDoesNotMatchRegularExpression('/tenant_id\s*=\s*0\b/', $all, 'Enterprise is tenant_id IS NULL, never 0');
        }
    }

    /** Every statement is exactly one table, one seed, nothing split mid-statement. */
    public function testStatementsSplitCleanlyForTheCoreImporter(): void
    {
        foreach (self::DRIVERS as $driver) {
            $statements = SqlFile::statements($driver, 'schema');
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
            foreach (SqlFile::statements($driver, 'schema') as $sql) {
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
        $this->assertCount(56, $mysql, '14 guarded upgrades (M5: 5, M6: 2, Phase 5B: 3, Phase 5C: 3 + 1 widened column) x SET/PREPARE/EXECUTE/DEALLOCATE');
        foreach (array_chunk($mysql, 4) as [$set, $prepare, $execute, $deallocate]) {
            $this->assertMatchesRegularExpression("/^SET @gmf_sql = \\(SELECT IF\\(COUNT\\(\\*\\) = (0, 'ALTER TABLE learning_gamification_\\w+ ADD [^']+'|1, 'ALTER TABLE learning_gamification_\\w+ MODIFY COLUMN [^']+'), 'DO 0'\\) FROM information_schema\\.(columns|statistics) WHERE table_schema = DATABASE\\(\\) AND table_name = 'learning_gamification_\\w+' AND (column|index)_name = '\\w+'( AND character_maximum_length < \\d+)?\\)$/", $set);
            $this->assertSame(['PREPARE gmf_stmt FROM @gmf_sql', 'EXECUTE gmf_stmt', 'DEALLOCATE PREPARE gmf_stmt'], [$prepare, $execute, $deallocate]);
        }
        $mssql = self::upgradeStatements('mssql');
        $this->assertCount(16, $mssql, '13 added columns / indexes + 1 widened column + 2 CHAR(64) -> NVARCHAR(64) conversions');
        foreach ($mssql as $sql) {
            $this->assertMatchesRegularExpression("/^IF (COL_LENGTH\\('learning_gamification_\\w+', '\\w+'\\) (IS NULL|< \\d+) ALTER TABLE|NOT EXISTS \\(SELECT 1 FROM sys\\.indexes WHERE name = '\\w+' AND object_id = OBJECT_ID\\('learning_gamification_\\w+'\\)\\) CREATE (UNIQUE )?INDEX|EXISTS \\(SELECT 1 FROM sys\\.columns WHERE object_id = OBJECT_ID\\('learning_gamification_\\w+'\\) AND name = '\\w+' AND system_type_id = TYPE_ID\\('char'\\)\\)\\s+BEGIN\\b.*\\bEND$)/s", $sql);
        }
        // What the upgrades add must match the fresh CREATE TABLE.
        $this->assertContains('grant_seq', SqlFile::tables('mssql')['learning_gamification_user_badges']);
        $this->assertContains('grant_key', SqlFile::tables('mysqli')['learning_gamification_user_badges']);
        $this->assertContains('occurred_at', SqlFile::tables('mssql')['learning_gamification_processed_events']);
        $this->assertContains('rating_low_label', SqlFile::tables('mysqli')['learning_gamification_polls']);
        $this->assertContains('rating_high_label', SqlFile::tables('mssql')['learning_gamification_polls']);
        $this->assertContains('score', SqlFile::tables('mysqli')['learning_gamification_quiz_attempts']);
        $this->assertContains('max_score', SqlFile::tables('mssql')['learning_gamification_quiz_attempts']);
    }

    /** @return string[] */
    private static function upgradeStatements(string $driver): array
    {
        return array_values(array_filter(SqlFile::statements($driver, 'schema'), static fn($s) => (bool)preg_match('/^(SET @gmf_sql|PREPARE gmf_stmt|EXECUTE gmf_stmt|DEALLOCATE PREPARE|IF COL_LENGTH|IF NOT EXISTS \(SELECT 1 FROM sys\.indexes|IF EXISTS \(SELECT 1 FROM sys\.columns)/', $s)));
    }

    public function testMssqlUsesFilteredIndexesForNullableUniqueColumns(): void
    {
        $sql = implode("\n", SqlFile::statements('mssql', 'schema'));
        $this->assertStringContainsString('CREATE UNIQUE INDEX gmf_ledger_reversal ON learning_gamification_xp_ledger (reversal_of_id) WHERE reversal_of_id IS NOT NULL', $sql);
        $this->assertStringContainsString('CREATE UNIQUE INDEX gmf_participants_winner ON learning_gamification_challenge_participants (challenge_id, winner_rank) WHERE winner_rank IS NOT NULL', $sql);
        $this->assertStringContainsString('CREATE UNIQUE INDEX gmf_user_badges_key ON learning_gamification_user_badges (grant_key) WHERE grant_key IS NOT NULL', $sql);
    }

    /** Hash keys are compared with NVARCHAR literals on SQL Server: NVARCHAR(64) columns (seek), CHAR(64) on MySQL. */
    public function testHashKeysAreNvarcharOnSqlServerAndReleasedCharColumnsAreConverted(): void
    {
        $mssql = implode("\n", SqlFile::statements('mssql', 'schema'));
        foreach (['processed_events' => 'dedupe_hash NVARCHAR(64) NOT NULL', 'user_badges' => 'grant_key NVARCHAR(64) NULL', 'event_outbox' => 'dedupe_hash NVARCHAR(64) NOT NULL'] as $table => $column) {
            $this->assertMatchesRegularExpression('/CREATE TABLE learning_gamification_' . $table . ' \([^;]*' . preg_quote($column, '/') . '/s', $mssql);
        }
        $this->assertStringNotContainsString('CHAR(64)', str_replace('NVARCHAR(64)', '', $mssql), 'no CHAR(64) left on SQL Server');
        $this->assertSame(2, substr_count($mssql, "system_type_id = TYPE_ID('char')"), 'both released CHAR(64) columns are converted on upgrade');
        $mysql = implode("\n", SqlFile::statements('mysqli', 'schema'));
        $this->assertStringContainsString('dedupe_hash CHAR(64) NOT NULL', $mysql, 'MySQL unchanged');
        $this->assertStringContainsString('grant_key CHAR(64) NULL', $mysql);
    }

    public function testMysqlUsesGeneratedTenantKeyForPerTenantUniqueness(): void
    {
        $sql = implode("\n", SqlFile::statements('mysqli', 'schema'));
        $this->assertSame(2, substr_count($sql, 'tenant_uq INT AS (COALESCE(tenant_id, -1)) STORED'));
        $this->assertStringContainsString('UNIQUE KEY gmf_settings_key (tenant_uq, setting_key)', $sql);
        $this->assertStringContainsString('UNIQUE KEY gmf_levels_number (tenant_uq, level_number)', $sql);
        $this->assertStringContainsString('UNIQUE KEY gmf_levels_threshold (tenant_uq, min_xp)', $sql);
    }
}
