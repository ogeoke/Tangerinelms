<?php

namespace Plugin\Marketplace\Support;

/**
 * A little SQL helper for the plugin's own tables: every value goes through q() (quoted, escaped) or int(), nothing is pasted into a statement as it came.
 */
final class Db
{
    /** @var object|null for tests: ->query(string $sql): array|int (rows for a SELECT, the new id for an INSERT, true otherwise) */
    public static $fake = null;

    public static function q($value): string
    {
        if ($value === null) {
            return 'NULL';
        }

        return "'" . sql_escape_string((string)$value) . "'";
    }

    public static function int($value): int
    {
        return (int)$value;
    }

    public static function now(): string
    {
        return date('Y-m-d H:i:s');
    }

    /** @return array[] */
    public static function rows(string $sql): array
    {
        if (self::$fake !== null) {
            return (array)self::$fake->query($sql);
        }
        $res = sql_query($sql);
        $rows = [];
        if ($res) {
            while ($row = sql_fetch_assoc($res)) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    public static function row(string $sql): ?array
    {
        $rows = self::rows($sql);

        return $rows[0] ?? null;
    }

    public static function exec(string $sql): bool
    {
        if (self::$fake !== null) {
            return (bool)self::$fake->query($sql);
        }

        return (bool)sql_query($sql);
    }

    /** Runs an INSERT and returns the new id (0 when it failed). */
    public static function insert(string $sql): int
    {
        if (self::$fake !== null) {
            return (int)self::$fake->query($sql);
        }
        if (!sql_query($sql)) {
            return 0;
        }

        return (int)sql_insert_id();
    }
}
