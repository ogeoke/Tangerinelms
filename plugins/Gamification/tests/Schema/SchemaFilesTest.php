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
    private const EXPECTED_TABLES = 36; // 34th: badge_shares (badge sharing); 35th-36th: ob_keys, ob_credentials (Open Badges 3.0)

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
        $this->assertCount(23, SqlFile::foreignKeys('mysqli')); // +4 reward tables (redemptions, gift awards x2, operations); 16th: challenge_progress -> challenges (Phase 5A); 21st: badge_shares -> user_badges; 22nd-23rd: ob_credentials -> user_badges, ob_keys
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
        $this->assertCount(120, $mysql, '30 guarded upgrades (reward schema: 2 columns, M5: 4, M6: 2, Phase 5B: 3, Phase 5C: 3 + 1 widened column, Streak S1: 1 column, Streak S2: 2 outbox actor columns, tenant-aware keys: 3 tables x 3 steps, historical completion protection: 3 columns) x SET/PREPARE/EXECUTE/DEALLOCATE');
        $drops = 0;
        foreach (array_chunk($mysql, 4) as [$set, $prepare, $execute, $deallocate]) {
            if (str_contains($set, ' DROP INDEX ')) {
                // The tenant-blind key is dropped only behind the new key's exact definition (TENANT_KEYS).
                $this->assertMatchesRegularExpression("/^SET @gmf_sql = \\(SELECT IF\\(COUNT\\(\\*\\) = \\d AND MAX\\(non_unique\\) = 0 AND \\(SELECT COUNT\\(\\*\\) FROM information_schema\\.statistics WHERE .+? AND index_name = 'gmf_\\w+'\\) = \\d AND \\(SELECT COUNT\\(\\*\\) FROM information_schema\\.statistics WHERE .+? AND index_name = 'gmf_\\w+'\\) > 0, 'ALTER TABLE learning_gamification_\\w+ DROP INDEX gmf_\\w+', 'DO 0'\\) FROM information_schema\\.statistics WHERE .* AND \\(\\(seq_in_index = 1 AND .*\\)\\)\\)$/", $set);
                $drops++;
                $this->assertSame(['PREPARE gmf_stmt FROM @gmf_sql', 'EXECUTE gmf_stmt', 'DEALLOCATE PREPARE gmf_stmt'], [$prepare, $execute, $deallocate]);
                continue;
            }
            $this->assertMatchesRegularExpression("/^SET @gmf_sql = \\(SELECT IF\\(COUNT\\(\\*\\) = (0, 'ALTER TABLE learning_gamification_\\w+ ADD [^']+'|1, 'ALTER TABLE learning_gamification_\\w+ MODIFY COLUMN [^']+'), 'DO 0'\\) FROM information_schema\\.(columns|statistics) WHERE table_schema = DATABASE\\(\\) AND table_name = 'learning_gamification_\\w+' AND (column|index)_name = '\\w+'( AND character_maximum_length < \\d+)?\\)$/", $set);
            $this->assertSame(['PREPARE gmf_stmt FROM @gmf_sql', 'EXECUTE gmf_stmt', 'DEALLOCATE PREPARE gmf_stmt'], [$prepare, $execute, $deallocate]);
        }
        $this->assertSame(3, $drops, 'one guarded drop per tenant-blind key (two grant tables, the streak day log)');
        $mssql = self::upgradeStatements('mssql');
        $this->assertCount(29, $mssql, '20 added columns / indexes (3 for historical completion protection) + 1 widened column + 2 CHAR(64) -> NVARCHAR(64) conversions + 3 tenant-aware keys x (create, guarded drop)');
        foreach ($mssql as $sql) {
            if (str_starts_with($sql, 'IF EXISTS (SELECT 1 FROM sys.indexes')) {
                $this->assertMatchesRegularExpression("/^IF EXISTS \\(SELECT 1 FROM sys\\.indexes WHERE name = 'gmf_\\w+' AND object_id = OBJECT_ID\\('learning_gamification_\\w+'\\)\\) AND \\(SELECT COUNT\\(\\*\\) FROM .* i\\.is_unique = 1 AND i\\.has_filter = 0 AND .*\\) = \\d AND \\(SELECT COUNT\\(\\*\\) FROM .* ic\\.key_ordinal > 0\\) = \\d DROP INDEX gmf_\\w+ ON learning_gamification_\\w+$/s", $sql);
                continue;
            }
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
        $this->assertContains('categories', SqlFile::tables('mysqli')['learning_gamification_streak_log']);
        $this->assertContains('categories', SqlFile::tables('mssql')['learning_gamification_streak_log']);
        foreach (['mysqli', 'mssql'] as $driver) {
            $this->assertContains('actor_kind', SqlFile::tables($driver)['learning_gamification_event_outbox'], $driver);
            $this->assertContains('actor_id', SqlFile::tables($driver)['learning_gamification_event_outbox'], $driver);
            // Historical completion protection: nullable, so an upgrade keeps every existing row as it was (NULL = legacy / unknown).
            $this->assertContains('completed_at', SqlFile::tables($driver)['learning_gamification_event_outbox'], $driver);
            $this->assertContains('active_since', SqlFile::tables($driver)['learning_gamification_rules'], $driver);
            $this->assertContains('active_since', SqlFile::tables($driver)['learning_gamification_achievements'], $driver);
        }
    }

    /** @return string[] */
    private static function upgradeStatements(string $driver): array
    {
        return array_values(array_filter(SqlFile::statements($driver, 'schema'), static fn($s) => (bool)preg_match('/^(SET @gmf_sql|PREPARE gmf_stmt|EXECUTE gmf_stmt|DEALLOCATE PREPARE|IF COL_LENGTH|IF NOT EXISTS \(SELECT 1 FROM sys\.indexes|IF EXISTS \(SELECT 1 FROM sys\.(columns|indexes))/', $s)));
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

    /**
     * Tenant-aware grant uniqueness: the grant history keys start with the
     * foreign-key column (MySQL needs that index for the FK) and end with
     * the tenant - MySQL / MariaDB a VIRTUAL generated tenant_uq, SQL Server
     * tenant_id (NULLs equal). The tenant-blind released keys exist only as
     * the target of the guarded drop; grant_key stays globally unique.
     */
    public function testGrantHistoryKeysAreTenantAwareAndBackTheForeignKeys(): void
    {
        $mysql = implode("\n", SqlFile::statements('mysqli', 'schema'));
        $this->assertSame(3, substr_count($mysql, 'tenant_uq INT AS (COALESCE(tenant_id, -1)) VIRTUAL,'), 'fresh CREATE TABLE of both grant tables and the streak day log');
        $this->assertStringContainsString('UNIQUE KEY gmf_user_badges_tenant_seq (badge_id, user_id, grant_seq, tenant_uq)', $mysql);
        $this->assertStringContainsString('UNIQUE KEY gmf_user_ach_tenant_unique (achievement_id, user_id, tenant_uq)', $mysql);
        $this->assertStringContainsString('UNIQUE KEY gmf_user_badges_key (grant_key)', $mysql);
        $mssql = implode("\n", SqlFile::statements('mssql', 'schema'));
        $this->assertStringContainsString('CREATE UNIQUE INDEX gmf_user_badges_tenant_seq ON learning_gamification_user_badges (badge_id, user_id, grant_seq, tenant_id)', $mssql);
        $this->assertStringContainsString('CREATE UNIQUE INDEX gmf_user_ach_tenant_unique ON learning_gamification_user_achievements (achievement_id, user_id, tenant_id)', $mssql);
        foreach (['mysqli' => $mysql, 'mssql' => $mssql] as $driver => $sql) {
            foreach (['gmf_user_badges_seq', 'gmf_user_ach_unique'] as $old) {
                $this->assertDoesNotMatchRegularExpression('/(UNIQUE KEY|CREATE UNIQUE INDEX) ' . $old . '\\b/', $sql, "$driver: $old is never created again");
                $this->assertMatchesRegularExpression('/DROP INDEX ' . $old . '\\b/', $sql, "$driver: $old is dropped by the update");
            }
            // Order: the new key is created before the released key is dropped.
            $this->assertLessThan(strpos($sql, 'DROP INDEX gmf_user_badges_seq'), strpos($sql, 'gmf_user_badges_tenant_seq ('), $driver);
            $this->assertLessThan(strpos($sql, 'DROP INDEX gmf_user_ach_unique'), strpos($sql, 'gmf_user_ach_tenant_unique ('), $driver);
        }
        foreach (['user_badges' => 'gmf_user_badges_tenant_seq', 'user_achievements' => 'gmf_user_ach_tenant_unique'] as $short => $index) {
            $table = CanonicalSchema::TABLES[$short];
            $this->assertTrue($table['tenant_uq'] && $table['tenant_uq_added'], $short);
            $this->assertContains($index, $table['indexes'], $short);
            $this->assertSame(['badge_id', 'achievement_id'][$short === 'user_badges' ? 0 : 1], $table['unique_keys'][$index][0][0], "$short: the key starts with the FK column");
            $this->assertSame(['tenant_uq', 'tenant_id'], [end($table['unique_keys'][$index][0]), end($table['unique_keys'][$index][1])], "$short: the key ends with the tenant");
        }
    }

    /**
     * Streak Tracking S1: one authoritative day row per (learner, day,
     * tenant) - MySQL / MariaDB through the VIRTUAL tenant_uq, SQL Server
     * through tenant_id (NULLs equal). The released tenant-blind
     * gmf_streak_day is never created again, only dropped behind the new key.
     */
    public function testStreakDaysAreUniquePerLearnerDayAndTenant(): void
    {
        $mysql = implode("\n", SqlFile::statements('mysqli', 'schema'));
        $mssql = implode("\n", SqlFile::statements('mssql', 'schema'));
        $this->assertStringContainsString('UNIQUE KEY gmf_streak_tenant_day (user_id, activity_date, tenant_uq)', $mysql);
        $this->assertStringContainsString('CREATE UNIQUE INDEX gmf_streak_tenant_day ON learning_gamification_streak_log (user_id, activity_date, tenant_id)', $mssql);
        $this->assertMatchesRegularExpression('/categories INT NOT NULL DEFAULT 0/', $mysql);
        $this->assertMatchesRegularExpression('/categories INT NOT NULL DEFAULT 0/', $mssql);
        foreach (['mysqli' => $mysql, 'mssql' => $mssql] as $driver => $sql) {
            $this->assertDoesNotMatchRegularExpression('/(UNIQUE KEY|CREATE UNIQUE INDEX) gmf_streak_day\\b/', $sql, "$driver: the tenant-blind key is never created again");
            $this->assertMatchesRegularExpression('/DROP INDEX gmf_streak_day\\b/', $sql, "$driver: it is dropped by the update");
            $this->assertLessThan(strpos($sql, 'DROP INDEX gmf_streak_day'), strpos($sql, 'gmf_streak_tenant_day ('), "$driver: created before the old key is dropped");
        }
        $table = CanonicalSchema::TABLES['streak_log'];
        $this->assertTrue($table['tenant_uq'] && $table['tenant_uq_added']);
        $this->assertSame(['categories'], $table['added']);
        $this->assertSame([['user_id', 'activity_date', 'tenant_uq'], ['user_id', 'activity_date', 'tenant_id']], $table['unique_keys']['gmf_streak_tenant_day']);
        $this->assertSame(['gmf_streak_day'], $table['retired_indexes']);
    }
}
