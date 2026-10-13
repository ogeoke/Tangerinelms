<?php

namespace Plugin\AiCore\Support;

/** Small helpers for the plugin's own SQL; the AI plugins build their repositories on it. */
abstract class SqlRepository
{
    protected function q(?string $value): string
    {
        return $value === null ? 'NULL' : "'" . sql_escape_string(stripslashes($value)) . "'";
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
}
