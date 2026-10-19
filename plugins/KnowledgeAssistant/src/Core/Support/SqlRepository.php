<?php

namespace Plugin\KnowledgeAssistant\Core\Support;

/** Small helpers for the plugin's own SQL; the AI plugins build their repositories on it. */
abstract class SqlRepository
{
    protected function q(?string $value): string
    {
        return $value === null ? 'NULL' : "'" . sql_escape_string(stripslashes($value)) . "'";
    }

    /**
     * A JSON text for SQL. The backslashes in JSON are part of it (the line break is "\n", a quote is "\""), so unlike q() this does not take
     * slashes off: q() would turn every line break in the data into the letter n and make a quote break the JSON.
     */
    protected function qJson($data, int $flags = JSON_UNESCAPED_UNICODE): string
    {
        return JsonColumn::literal($data, $flags);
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
