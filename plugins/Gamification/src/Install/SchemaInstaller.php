<?php

namespace Plugin\Gamification\Install;

/**
 * Applies and verifies the Gamification schema (db/<driver>/schema.sql) for
 * Plugin::install() and Plugin::update().
 *
 * Why not the Plugin Manager's importer: PluginmanagerAdm::importSqlFile()
 * runs every statement even after one fails, and CREATE TABLE IF NOT EXISTS
 * keeps a table that already exists whatever its structure. A database that
 * already held learning_gamification_* tables from another schema therefore
 * produced FK "incompatible" errors, missing-column seed errors and a
 * cascade of "table doesn't exist" errors, and a half-installed plugin.
 *
 *   1. check()    before anything runs: every learning_gamification_* table
 *                 that already exists must be a version of THIS schema -
 *                 same column types (signed INT / BIGINT ids, no UNSIGNED),
 *                 every column except those added by later versions, and on
 *                 MySQL the tenant_uq generated key. Otherwise nothing is
 *                 executed and each difference is reported.
 *   2. run        the statements, split exactly like importSqlFile() (same
 *                 two expressions, same driver, so the same query rewriting),
 *                 stopping at the first failure.
 *   3. verify()   every table, column, type, foreign key and index exists,
 *                 the tenant-aware unique keys have exactly their canonical
 *                 definition (unique, columns in order, unfiltered), the
 *                 tenant-blind keys they replace are gone, MySQL's tenant_uq
 *                 is the generated COALESCE(tenant_id, -1), and the
 *                 Enterprise defaults are seeded.
 *
 * Nothing here drops or rewrites data. quarantine() (used by
 * tools/schema.php) only RENAMES incompatible tables out of the way.
 */
final class SchemaInstaller
{
    /** Copied verbatim from PluginmanagerAdm::importSqlFile() (tests assert they still match). */
    public const COMMENT_REGEX = '/--(.*)[^$]/';
    public const SPLIT_REGEX = "/;([\\s]*)[\\n\\r]/";

    /** Enterprise settings row recording the verified schema version (see SchemaGuard). */
    public const MARKER = '_schema_verified';

    /** @var object Tangerine365 driver (Tangerine365\db\drivers\Mysqli|Mssql) */
    private $conn;
    private string $driver;
    private string $schemaFile;

    /**
     * @param object $conn   Tangerine365's DbConn driver
     * @param string $driver 'mysqli' or 'mssql' (the db/<driver> folder)
     */
    public function __construct($conn, string $driver, ?string $schemaFile = null)
    {
        if (!in_array($driver, ['mysqli', 'mssql'], true)) {
            throw new \InvalidArgumentException('Unknown database driver "' . $driver . '".');
        }
        $this->conn = $conn;
        $this->driver = $driver;
        $this->schemaFile = $schemaFile ?? dirname(__DIR__, 2) . '/db/' . $driver . '/schema.sql';
    }

    /** The installer for the LMS connection of the current request. */
    public static function forLms(): self
    {
        $conn = \Tangerine365\db\DbConn::getInstance();
        return new self($conn, $conn instanceof \Tangerine365\db\drivers\Mssql ? 'mssql' : 'mysqli');
    }

    /** @return string[] the executable statements, in order */
    public function statements(): array
    {
        $content = (string)file_get_contents($this->schemaFile);
        $content = (string)preg_replace(self::COMMENT_REGEX, '', $content);
        $out = [];
        foreach (preg_split(self::SPLIT_REGEX, $content) as $sql) {
            $sql = trim($sql);
            if ($sql !== '') {
                $out[] = $sql;
            }
        }
        return $out;
    }

    /** Check, apply and verify. Never throws for database problems: they are in the report. */
    public function install(): InstallReport
    {
        try {
            $problems = $this->check();
        } catch (\Throwable $e) {
            return InstallReport::failed(InstallReport::PREFLIGHT, ['Could not inspect the existing Gamification tables: ' . $e->getMessage()]);
        }
        if ($problems !== []) {
            return InstallReport::failed(InstallReport::PREFLIGHT, $problems);
        }
        $executed = 0;
        foreach ($this->statements() as $sql) {
            $error = $this->exec($sql);
            if ($error !== null) {
                return InstallReport::failed(InstallReport::STATEMENT, ['Statement ' . ($executed + 1) . ' failed (' . self::describe($sql) . '): ' . $error], $executed);
            }
            $executed++;
        }
        try {
            $problems = $this->verify();
        } catch (\Throwable $e) {
            $problems = ['Could not verify the installed schema: ' . $e->getMessage()];
        }
        if ($problems !== []) {
            return InstallReport::failed(InstallReport::VERIFY, $problems, $executed);
        }
        try {
            $this->recordVerified();
        } catch (\Throwable $e) {
            return InstallReport::failed(InstallReport::VERIFY, ['Could not record the verified schema version: ' . $e->getMessage()], $executed);
        }
        return InstallReport::succeeded($executed);
    }

    /**
     * Identifies the schema this plugin version expects: a hash of the
     * executable statements of schema.sql (comments do not count).
     */
    public function fingerprint(): string
    {
        return substr(hash('sha256', implode("\n", $this->statements())), 0, 16);
    }

    /**
     * Records that the database holds the verified schema of this version.
     * Only call after verify() returned no problems.
     */
    public function recordVerified(): void
    {
        $table = CanonicalSchema::PREFIX . 'settings';
        $marker = self::MARKER;
        $fp = $this->fingerprint();
        $where = "tenant_id IS NULL AND setting_key = '$marker'";
        $sql = (int)$this->value("SELECT COUNT(*) AS n FROM $table WHERE $where") > 0
            ? "UPDATE $table SET setting_value = '$fp' WHERE $where"
            : "INSERT INTO $table (tenant_id, setting_key, setting_value) VALUES (NULL, '$marker', '$fp')";
        if (($error = $this->exec($sql)) !== null) {
            throw new \RuntimeException($error);
        }
        SchemaGuard::reset();
    }

    /**
     * Whether installing now is a FIRST installation of Gamification on this
     * database - call it before install(). True only when
     *   - no learning_gamification_* table exists, or
     *   - a previous first installation was interrupted: the schema was never
     *     verified (no _schema_verified row) and the tables hold nothing beyond
     *     schema.sql's own defaults (the six seeded Enterprise settings, never
     *     saved, and the 5-level Enterprise ladder).
     * A reinstallation over preserved data (the schema was verified once) or
     * any table holding other rows is never a first installation.
     */
    public function isFirstInstallation(): bool
    {
        $tables = $this->existingTables();
        if ($tables === []) {
            return true;
        }
        $settings = CanonicalSchema::PREFIX . 'settings';
        $levels = CanonicalSchema::PREFIX . 'levels';
        foreach ($tables as $table) {
            if (!preg_match('/^learning_gamification_[a-z_]+$/', $table)) {
                return false;
            }
            if ($table === $settings) {
                $seeded = "'" . implode("', '", CanonicalSchema::SEEDED_SETTINGS) . "'";
                if ((int)$this->value("SELECT COUNT(*) AS n FROM $settings WHERE NOT (tenant_id IS NULL AND updated_at IS NULL AND setting_key IN ($seeded))") > 0) {
                    return false; // the verified-schema marker, a saved value, a tenant's row, a seeder marker...
                }
            } elseif ($table === $levels) {
                $names = "'" . implode("', '", array_column(DefaultCatalogue::BASE_LADDER, 'name')) . "'";
                $all = (int)$this->value("SELECT COUNT(*) AS n FROM $levels");
                $base = (int)$this->value("SELECT COUNT(*) AS n FROM $levels WHERE tenant_id IS NULL AND name IN ($names)");
                if ($all !== $base || $all > count(DefaultCatalogue::BASE_LADDER)) {
                    return false;
                }
            } elseif ((int)$this->value("SELECT COUNT(*) AS n FROM $table") > 0) {
                return false;
            }
        }
        return true;
    }

    /** Whether the recorded verified schema is this version's (one indexed query; see SchemaGuard). */
    public function markerMatches(): bool
    {
        $table = CanonicalSchema::PREFIX . 'settings';
        $marker = self::MARKER;
        return $this->value("SELECT setting_value AS v FROM $table WHERE tenant_id IS NULL AND setting_key = '$marker'") === $this->fingerprint();
    }

    /**
     * Differences that make an EXISTING table unusable as a Gamification
     * table. Missing tables are fine (they will be created); so are columns
     * a later version adds.
     *
     * @return string[] one message per problem, empty when every existing table is compatible
     */
    public function check(): array
    {
        return $this->compare(false);
    }

    /**
     * Differences between the database and the complete canonical schema
     * (after install / update).
     *
     * @return string[]
     */
    public function verify(): array
    {
        $problems = $this->compare(true);
        $names = $this->constraintAndIndexNames();
        foreach (CanonicalSchema::TABLES as $short => $table) {
            $name = CanonicalSchema::PREFIX . $short;
            foreach ($table['foreign_keys'] as $fk => [$column, $parent]) {
                if (!isset($names['fk'][$fk])) {
                    $problems[] = "$name: foreign key $fk ($column -> " . CanonicalSchema::PREFIX . "$parent.id) is missing.";
                }
            }
            foreach ($table['indexes'] as $index) {
                if (!isset($names['index'][$name][$index])) {
                    $problems[] = "$name: index $index is missing.";
                }
            }
            foreach ($table['retired_indexes'] as $index) {
                if (isset($names['index'][$name][$index])) {
                    $problems[] = "$name: the tenant-blind unique index $index is still present (the update replaces it).";
                }
            }
        }
        if ($problems !== []) {
            return $problems;
        }
        $problems = array_merge($this->uniqueKeyProblems(), $this->tenantKeyProblems());
        if ($problems !== []) {
            return $problems;
        }
        $settings = CanonicalSchema::PREFIX . 'settings';
        foreach (CanonicalSchema::SEEDED_SETTINGS as $key) {
            if ((int)$this->value("SELECT COUNT(*) AS n FROM $settings WHERE tenant_id IS NULL AND setting_key = '$key'") !== 1) {
                $problems[] = "$settings: the Enterprise default \"$key\" is missing.";
            }
        }
        $levels = CanonicalSchema::PREFIX . 'levels';
        if ((int)$this->value("SELECT COUNT(*) AS n FROM $levels WHERE tenant_id IS NULL AND min_xp = 0") < 1) {
            $problems[] = "$levels: the Enterprise ladder has no starting level (min_xp 0).";
        }
        return $problems;
    }

    /**
     * Existing Gamification tables that check() rejects.
     *
     * @return string[] full table names
     */
    public function incompatibleTables(): array
    {
        $out = [];
        foreach ($this->check() as $problem) {
            if (preg_match('/^(' . CanonicalSchema::PREFIX . '\w+):/', $problem, $m)) {
                $out[$m[1]] = true;
            }
        }
        return array_keys($out);
    }

    /**
     * Renames tables out of the way (never drops them), e.g. before
     * reinstalling over an incompatible pre-existing schema. The new name is
     * "gmf_legacy_<stamp>_<short>", which fits MySQL's 64-character limit.
     *
     * @param string[] $tables full names of learning_gamification_* tables
     * @return array<string, string> old name => new name
     */
    public function quarantine(array $tables, string $stamp): array
    {
        if (!preg_match('/^\d{8,14}$/', $stamp)) {
            throw new \InvalidArgumentException('The stamp is a date/time such as 20260930104500.');
        }
        $existing = array_flip($this->existingTables());
        $renamed = [];
        foreach ($tables as $table) {
            if (!is_string($table) || !str_starts_with($table, CanonicalSchema::PREFIX) || !preg_match('/^\w+$/', $table) || !isset($existing[$table])) {
                throw new \InvalidArgumentException('Not an existing Gamification table: ' . json_encode($table));
            }
            $new = 'gmf_legacy_' . $stamp . '_' . substr($table, strlen(CanonicalSchema::PREFIX));
            $error = $this->exec($this->driver === 'mssql' ? "EXEC sp_rename '$table', '$new'" : "RENAME TABLE $table TO $new");
            if ($error !== null) {
                throw new \RuntimeException("Could not rename $table: $error");
            }
            $renamed[$table] = $new;
        }
        return $renamed;
    }

    /** @return string[] learning_gamification_* tables present in the database */
    public function existingTables(): array
    {
        return array_keys($this->columns());
    }

    // ------------------------------------------------------------------ internals

    /** @return string[] */
    private function compare(bool $complete): array
    {
        $actual = $this->columns();
        $typeIndex = $this->driver === 'mssql' ? 1 : 0;
        $problems = [];
        foreach (CanonicalSchema::TABLES as $short => $table) {
            $name = CanonicalSchema::PREFIX . $short;
            if (!isset($actual[$name])) {
                if ($complete) {
                    $problems[] = "$name: the table is missing.";
                }
                continue;
            }
            $have = $actual[$name];
            foreach ($table['columns'] as $column => $types) {
                $expected = $types[$typeIndex];
                if (!isset($have[$column])) {
                    if ($complete || !in_array($column, $table['added'], true)) {
                        $problems[] = "$name: column $column is missing (expected " . strtoupper($expected) . ').';
                    }
                    continue;
                }
                [$type, $unsigned] = $have[$column];
                // An earlier release's type that the update converts (CanonicalSchema 'retyped'): fine before, not after.
                $legacy = $table['retyped'][$column][$typeIndex] ?? null;
                if (!$complete && $legacy !== null && $type === $legacy && !$unsigned) {
                    continue;
                }
                if ($type !== $expected || $unsigned) {
                    $problems[] = "$name: column $column is " . strtoupper($type) . ($unsigned ? ' UNSIGNED' : '') . ', expected ' . strtoupper($expected)
                        . (in_array($expected, ['int', 'bigint'], true) ? ' (signed)' : '') . '.';
                }
            }
            // A table released before its tenant key (tenant_uq_added) gets it from the update.
            if ($this->driver === 'mysqli' && $table['tenant_uq'] && !isset($have['tenant_uq']) && ($complete || !$table['tenant_uq_added'])) {
                $problems[] = "$name: generated column tenant_uq (COALESCE(tenant_id, -1), used by the per-tenant unique keys) is missing.";
            }
        }
        return $problems;
    }

    /**
     * Columns of every learning_gamification_* table.
     *
     * @return array<string, array<string, array{0: string, 1: bool}>> table => column => [data type, unsigned]
     */
    private function columns(): array
    {
        $prefix = CanonicalSchema::PREFIX;
        $sql = $this->driver === 'mssql'
            ? "SELECT TABLE_NAME AS t, COLUMN_NAME AS c, DATA_TYPE AS d, DATA_TYPE AS ct FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = SCHEMA_NAME() AND LEFT(TABLE_NAME, " . strlen($prefix) . ") = '$prefix'"
            : "SELECT TABLE_NAME AS t, COLUMN_NAME AS c, DATA_TYPE AS d, COLUMN_TYPE AS ct FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND LEFT(TABLE_NAME, " . strlen($prefix) . ") = '$prefix'";
        $out = [];
        foreach ($this->rows($sql) as $r) {
            $out[(string)$r['t']][(string)$r['c']] = [strtolower((string)$r['d']), stripos((string)$r['ct'], 'unsigned') !== false];
        }
        return $out;
    }

    /** @return array{fk: array<string, true>, index: array<string, array<string, true>>} */
    private function constraintAndIndexNames(): array
    {
        $prefix = CanonicalSchema::PREFIX;
        $len = strlen($prefix);
        if ($this->driver === 'mssql') {
            $fks = "SELECT name AS n FROM sys.foreign_keys WHERE LEFT(OBJECT_NAME(parent_object_id), $len) = '$prefix'";
            $idx = "SELECT OBJECT_NAME(object_id) AS t, name AS n FROM sys.indexes WHERE name IS NOT NULL AND LEFT(OBJECT_NAME(object_id), $len) = '$prefix'";
        } else {
            $fks = "SELECT CONSTRAINT_NAME AS n FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_TYPE = 'FOREIGN KEY' AND LEFT(TABLE_NAME, $len) = '$prefix'";
            $idx = "SELECT DISTINCT TABLE_NAME AS t, INDEX_NAME AS n FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND LEFT(TABLE_NAME, $len) = '$prefix'";
        }
        $out = ['fk' => [], 'index' => []];
        foreach ($this->rows($fks) as $r) {
            $out['fk'][(string)$r['n']] = true;
        }
        foreach ($this->rows($idx) as $r) {
            $out['index'][(string)$r['t']][(string)$r['n']] = true;
        }
        return $out;
    }

    /**
     * Every tenant-aware unique key (CanonicalSchema unique_keys) must be
     * unique, unfiltered and made of exactly its columns, in order: the
     * schema relies on the first column backing the foreign key and on the
     * last one carrying the tenant.
     *
     * @return string[]
     */
    private function uniqueKeyProblems(): array
    {
        $prefix = CanonicalSchema::PREFIX;
        $len = strlen($prefix);
        $sql = $this->driver === 'mssql'
            ? "SELECT OBJECT_NAME(i.object_id) AS t, i.name AS n, ic.key_ordinal AS s, c.name AS c, i.is_unique AS u, i.has_filter AS f FROM sys.indexes i"
                . " JOIN sys.index_columns ic ON ic.object_id = i.object_id AND ic.index_id = i.index_id JOIN sys.columns c ON c.object_id = ic.object_id AND c.column_id = ic.column_id"
                . " WHERE ic.key_ordinal > 0 AND LEFT(OBJECT_NAME(i.object_id), $len) = '$prefix'"
            : "SELECT TABLE_NAME AS t, INDEX_NAME AS n, SEQ_IN_INDEX AS s, COLUMN_NAME AS c, 1 - NON_UNIQUE AS u, 0 AS f FROM information_schema.STATISTICS"
                . " WHERE TABLE_SCHEMA = DATABASE() AND LEFT(TABLE_NAME, $len) = '$prefix'";
        $actual = [];
        foreach ($this->rows($sql) as $r) {
            $key = $r['t'] . '.' . $r['n'];
            $actual[$key]['columns'][(int)$r['s']] = (string)$r['c'];
            $actual[$key]['unique'] = (int)$r['u'] === 1;
            $actual[$key]['filtered'] = (int)$r['f'] === 1;
        }
        $problems = [];
        $typeIndex = $this->driver === 'mssql' ? 1 : 0;
        foreach (CanonicalSchema::TABLES as $short => $table) {
            foreach ($table['unique_keys'] as $index => $definitions) {
                $expected = $definitions[$typeIndex];
                $have = $actual[$prefix . $short . '.' . $index] ?? null;
                if ($have === null) {
                    continue; // reported as a missing index
                }
                ksort($have['columns']);
                if (!$have['unique'] || $have['filtered'] || array_values($have['columns']) !== $expected) {
                    $problems[] = "$prefix$short: index $index must be UNIQUE (" . implode(', ', $expected) . '), found ' . ($have['unique'] ? 'UNIQUE' : 'non-unique')
                        . ($have['filtered'] ? ' filtered' : '') . ' (' . implode(', ', $have['columns']) . ').';
                }
            }
        }
        return $problems;
    }

    /**
     * MySQL / MariaDB: tenant_uq is the generated COALESCE(tenant_id, -1)
     * (an ordinary column would let NULL-tenant duplicates through, or hold
     * whatever was written to it).
     *
     * @return string[]
     */
    private function tenantKeyProblems(): array
    {
        if ($this->driver !== 'mysqli') {
            return [];
        }
        $prefix = CanonicalSchema::PREFIX;
        $len = strlen($prefix);
        $expressions = [];
        foreach ($this->rows("SELECT TABLE_NAME AS t, GENERATION_EXPRESSION AS g FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'tenant_uq' AND LEFT(TABLE_NAME, $len) = '$prefix'") as $r) {
            // MySQL reports coalesce(`tenant_id`,-(1)), MariaDB coalesce(`tenant_id`,-1).
            $expressions[(string)$r['t']] = str_replace('-(1)', '-1', strtolower(preg_replace('/[\s`]+/', '', (string)$r['g'])));
        }
        $problems = [];
        foreach (CanonicalSchema::TABLES as $short => $table) {
            $expression = $expressions[$prefix . $short] ?? null;
            if ($table['tenant_uq'] && $expression !== null && $expression !== 'coalesce(tenant_id,-1)') {
                $problems[] = "$prefix$short: tenant_uq must be generated as COALESCE(tenant_id, -1).";
            }
        }
        return $problems;
    }

    /** Runs one statement; null on success, else the database error. */
    private function exec(string $sql): ?string
    {
        if ($this->conn->query($sql) !== false) {
            return null;
        }
        $error = '';
        try {
            $error = (string)$this->conn->error();
        } catch (\Throwable $ignored) {
            // Some drivers cannot report the error of a failed statement.
        }
        return $error !== '' ? $error : 'the database rejected the statement';
    }

    /** @return array<int, array<string, mixed>> */
    private function rows(string $sql): array
    {
        $result = $this->conn->query($sql);
        if ($result === false) {
            throw new \RuntimeException('Query failed: ' . ($this->conn->error() ?: $sql));
        }
        $out = [];
        while (($row = $this->conn->fetch_assoc($result)) !== false && $row !== null) {
            $out[] = array_change_key_case($row, CASE_LOWER);
        }
        return $out;
    }

    private function value(string $sql)
    {
        $rows = $this->rows($sql);
        return $rows === [] ? null : reset($rows[0]);
    }

    /** A short label for a statement in an error message ("CREATE TABLE learning_gamification_levels"). */
    private static function describe(string $sql): string
    {
        $one = preg_replace('/\s+/', ' ', $sql);
        if (preg_match('/\b(CREATE TABLE(?: IF NOT EXISTS)?|ALTER TABLE|INSERT INTO|CREATE (?:UNIQUE )?INDEX \w+ ON)\s+(\w+)/i', $one, $m)) {
            return strtoupper(preg_replace('/ IF NOT EXISTS/i', '', $m[1])) . ' ' . $m[2];
        }
        return substr($one, 0, 80);
    }
}
