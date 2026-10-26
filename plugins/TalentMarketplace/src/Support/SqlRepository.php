<?php

namespace Plugin\TalentMarketplace\Support;

/** Small helpers for the plugin's own SQL. */
abstract class SqlRepository
{
    protected function q(?string $value): string
    {
        return $value === null ? 'NULL' : "'" . sql_escape_string(stripslashes($value)) . "'";
    }

    /** a date 'YYYY-MM-DD' for SQL, or NULL when it is empty or not a real date */
    protected function qDate(?string $value): string
    {
        $value = trim((string)$value);
        if ($value === '' || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            return 'NULL';
        }

        return "'" . $value . "'";
    }

    protected function now(): string
    {
        return sql_get_current_date();
    }

    protected function row(string $sql): ?array
    {
        $result = sql_query($sql);

        return $result && ($row = sql_fetch_assoc($result)) ? $row : null;
    }

    protected function rows(string $sql): array
    {
        $rows = [];
        $result = sql_query($sql);
        if ($result) {
            while ($row = sql_fetch_assoc($result)) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /** @return int the id of the row just inserted */
    protected function insert(string $sql): int
    {
        return sql_query($sql) ? (int)sql_insert_id() : 0;
    }

    protected function exec(string $sql): bool
    {
        return (bool)sql_query($sql);
    }

    /** the number of rows the last UPDATE or DELETE changed */
    protected function affected(): int
    {
        return (int)sql_affected_rows();
    }
}
