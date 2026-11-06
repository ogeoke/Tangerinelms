<?php
/** Inserts INVENTED rows through the raw connection, filling every NOT NULL column that has no default so the entity-built tables accept them. */
class Seed
{
    private static $cols = [];

    public static function conn()
    {
        $driver = get_class(\Tangerine365\db\DbConn::getInstance()) === 'OdbcMssql' ? \Tangerine365\db\drivers\Mssql::class : \Tangerine365\db\drivers\Mysqli::class;
        $ref = new ReflectionProperty($driver, 'conn');
        $ref->setAccessible(true);

        return $ref->getValue(\Tangerine365\db\DbConn::getInstance());
    }

    public static function mssql(): bool
    {
        return getDatabaseDriver() === 'mssql';
    }

    /** the plugin keeps running totals beside the detail rows; a test that changes the detail rows behind the plugin's back resets them */
    private static function resetTotals(string $table): void
    {
        if ($table === 'aicore_usage' && self::has('aicore_usage_month', 'tokens')) {
            self::run('DELETE FROM aicore_usage_month');
        }
    }

    public static function exec(string $sql)
    {
        if (preg_match('/^\s*DELETE\s+FROM\s+aicore_usage\b/i', $sql)) {
            self::resetTotals('aicore_usage');
        }

        return self::run($sql);
    }

    private static function run(string $sql)
    {
        $c = self::conn();
        if ($c instanceof PDO) {
            return $c->exec($sql);
        }
        $c->query($sql);

        return $c->affected_rows;
    }

    public static function all(string $sql): array
    {
        $c = self::conn();
        if ($c instanceof PDO) {
            return $c->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        }

        return $c->query($sql)->fetch_all(MYSQLI_ASSOC);
    }

    public static function columns(string $table): array
    {
        if (!isset(self::$cols[$table])) {
            $identity = self::mssql() ? ", COLUMNPROPERTY(OBJECT_ID('$table'), COLUMN_NAME, 'IsIdentity') AS ident" : ", CASE WHEN EXTRA LIKE '%auto_increment%' THEN 1 ELSE 0 END AS ident";
            $db = self::mssql() ? "TABLE_CATALOG = DB_NAME()" : "TABLE_SCHEMA = DATABASE()";
            $rows = self::all("SELECT COLUMN_NAME AS n, DATA_TYPE AS t, IS_NULLABLE AS nullable, COLUMN_DEFAULT AS d $identity FROM INFORMATION_SCHEMA.COLUMNS WHERE $db AND TABLE_NAME = '$table'");
            foreach ($rows as $r) {
                $r = array_change_key_case($r, CASE_LOWER);
                self::$cols[$table][$r['n']] = $r;
            }
        }

        return self::$cols[$table] ?? [];
    }

    public static function has(string $table, string $column): bool
    {
        return isset(self::columns($table)[$column]);
    }

    private static function lit($v): string
    {
        if ($v === null) {
            return 'NULL';
        }
        if (is_int($v) || is_float($v)) {
            return (string)$v;
        }

        return "'" . str_replace("'", "''", (string)$v) . "'";
    }

    /** @return int the generated identity value, or 0 */
    public static function insert(string $table, array $values): int
    {
        self::resetTotals($table);
        $cols = self::columns($table);
        if (!$cols) {
            throw new RuntimeException("no such table $table");
        }
        $row = [];
        $identity = null;
        foreach ($cols as $name => $c) {
            if ((int)$c['ident'] === 1) {
                $identity = $name;
                if (!array_key_exists($name, $values)) {
                    continue;
                }
            }
            if (array_key_exists($name, $values)) {
                $row[$name] = $values[$name];
            } elseif (strtoupper($c['nullable']) === 'NO' && $c['d'] === null) {
                $row[$name] = in_array($c['t'], ['int', 'bigint', 'smallint', 'tinyint', 'bit', 'decimal', 'numeric', 'float', 'double', 'real', 'mediumint'], true) ? 0
                    : (in_array($c['t'], ['datetime', 'datetime2', 'timestamp', 'date', 'smalldatetime'], true) ? '2000-01-01 00:00:00' : '');
            }
        }
        foreach (array_diff_key($values, $cols) as $k => $_) {
            throw new RuntimeException("table $table has no column $k");
        }
        $names = implode(',', array_map(function ($n) {
            return self::mssql() ? "[$n]" : "`$n`";
        }, array_keys($row)));
        $vals = implode(',', array_map([self::class, 'lit'], $row));
        $explicitIdentity = $identity !== null && array_key_exists($identity, $row);
        $out = self::mssql() && $identity && !$explicitIdentity ? " OUTPUT INSERTED.[$identity] AS id" : '';
        $sql = $row ? "INSERT INTO $table ($names)$out VALUES ($vals)" : (self::mssql() ? "INSERT INTO $table$out DEFAULT VALUES" : "INSERT INTO $table () VALUES ()");
        if (self::mssql() && $explicitIdentity) {
            self::exec("SET IDENTITY_INSERT $table ON; $sql; SET IDENTITY_INSERT $table OFF");

            return (int)$row[$identity];
        }
        $c = self::conn();
        if ($c instanceof PDO) {
            if ($identity) {
                return (int)$c->query($sql)->fetchColumn();
            }
            $c->exec($sql);

            return 0;
        }
        $c->query($sql);

        return (int)$c->insert_id;
    }
}
