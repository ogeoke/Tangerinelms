<?php

namespace Plugin\Gamification\Tests\Support;

/**
 * Reads a plugin SQL file the way the LMS Plugin Manager does
 * (PluginmanagerAdm::importSqlFile): strip "--" comments, then split on a
 * semicolon followed by whitespace and a line break. The two expressions
 * are copied verbatim from core; SchemaFilesTest fails if core changes them,
 * so the tests always exercise the statements the real installer would run.
 */
final class SqlFile
{
    public const CORE_COMMENT_REGEX = '/--(.*)[^$]/';
    public const CORE_SPLIT_REGEX = "/;([\\s]*)[\\n\\r]/";

    public static function path(string $driver, string $step): string
    {
        return dirname(__DIR__, 2) . '/db/' . $driver . '/' . $step . '.sql';
    }

    /** @return string[] the executable statements, in order */
    public static function statements(string $driver, string $step): array
    {
        return self::statementsOf(self::path($driver, $step));
    }

    /** @return string[] the executable statements of any SQL file, split like the Plugin Manager does */
    public static function statementsOf(string $file): array
    {
        $content = (string)file_get_contents($file);
        $content = preg_replace(self::CORE_COMMENT_REGEX, '', $content);
        $out = [];
        foreach (preg_split(self::CORE_SPLIT_REGEX, $content) as $sql) {
            $sql = trim($sql);
            if ($sql !== '') {
                $out[] = $sql;
            }
        }
        return $out;
    }

    /**
     * Table name => ordered list of column names, parsed from the CREATE TABLE
     * statements of install.sql (columns only; keys and constraints skipped).
     *
     * @return array<string, string[]>
     */
    public static function tables(string $driver): array
    {
        $tables = [];
        foreach (self::statements($driver, 'schema') as $sql) {
            if (!preg_match('/CREATE TABLE (?:IF NOT EXISTS )?(\w+) \((.*?)\n\s*\)/s', $sql, $m)) {
                continue;
            }
            $columns = [];
            foreach (preg_split('/,\s*\n/', $m[2]) as $line) {
                $line = trim($line);
                if (preg_match('/^(UNIQUE KEY|KEY|CONSTRAINT|PRIMARY KEY)\b/', $line)) {
                    continue;
                }
                $columns[] = strtok($line, ' ');
            }
            $tables[$m[1]] = $columns;
        }
        return $tables;
    }

    /**
     * Table => column => declared base type (upper case, without length),
     * parsed like tables().
     *
     * @return array<string, array<string, string>>
     */
    public static function columnTypes(string $driver): array
    {
        $out = [];
        foreach (self::statements($driver, 'schema') as $sql) {
            if (!preg_match('/CREATE TABLE (?:IF NOT EXISTS )?(\w+) \((.*?)\n\s*\)/s', $sql, $m)) {
                continue;
            }
            foreach (preg_split('/,\s*\n/', $m[2]) as $line) {
                $line = trim($line);
                if (preg_match('/^(UNIQUE KEY|KEY|CONSTRAINT|PRIMARY KEY)\b/', $line) || !preg_match('/^(\w+)\s+([A-Za-z0-9]+)/', $line, $c)) {
                    continue;
                }
                $out[$m[1]][$c[1]] = strtoupper($c[2]);
            }
        }
        return $out;
    }

    /**
     * Every FOREIGN KEY of install.sql as "child.column -> parent.column".
     *
     * @return string[]
     */
    public static function foreignKeys(string $driver): array
    {
        $out = [];
        foreach (self::statements($driver, 'schema') as $sql) {
            if (!preg_match('/CREATE TABLE (?:IF NOT EXISTS )?(\w+) \(/', $sql, $t)) {
                continue;
            }
            preg_match_all('/FOREIGN KEY \((\w+)\) REFERENCES (\w+) ?\((\w+)\)/', $sql, $m, PREG_SET_ORDER);
            foreach ($m as $fk) {
                $out[] = $t[1] . '.' . $fk[1] . ' -> ' . $fk[2] . '.' . $fk[3];
            }
        }
        sort($out);
        return $out;
    }
}
