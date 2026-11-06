<?php

namespace Plugin\Gamification\Infrastructure;

/**
 * A typed value for a Db placeholder. Values are validated when they are
 * created and rendered by Db as driver-specific literals that contain no
 * quote, backslash, percent, question mark or colon:
 *
 *   int / bool     digits (bool is 1 / 0)
 *   NULL           NULL
 *   string         MySQL  _utf8mb4 X'<utf-8 hex>'
 *                  MSSQL  CAST(0x<utf-16le hex> AS NVARCHAR(n|MAX))
 *   date           MySQL  '2026-09-29'            MSSQL DATEFROMPARTS(2026, 9, 29)
 *   datetime       MySQL  '2026-09-29 10:15:00'   MSSQL DATETIMEFROMPARTS(2026, 9, 29, 10, 15, 0, 0)
 *
 * Hex-encoding strings is deliberate. Tangerine365's drivers rewrite the whole SQL
 * text before running it (Mysqli::translateQuery turns the word "bit" into
 * TINYINT(1) and drops "END;", Mssql::correctQuery rewrites NOW(), LIMIT and
 * ISNULL(, DbConn::parse_query replaces %lms_-style prefixes, and MSSQL runs
 * every statement through PDO::prepare). An escaped '...' literal would be
 * rewritten along with the SQL; a hex literal cannot be matched by any of
 * those rules, so user text is stored byte-for-byte and can never become SQL.
 */
final class SqlValue
{
    public const INT = 'int';
    public const STRING = 'string';
    public const BOOL = 'bool';
    public const DATE = 'date';
    public const DATETIME = 'datetime';
    public const NULL = 'null';
    public const INT_LIST = 'int_list';
    public const STRING_LIST = 'string_list';

    private const INT_MIN = -2147483648;
    private const INT_MAX = 2147483647;

    /** @var string one of the type constants */
    public $type;
    /** @var mixed normalised value: int, string, bool, list, or null */
    public $value;

    private function __construct(string $type, $value)
    {
        $this->type = $type;
        $this->value = $value;
    }

    /** An integer (SQL INT range). Numeric strings such as "42" are accepted; anything else is rejected. */
    public static function int($value): self
    {
        return new self(self::INT, self::toInt($value));
    }

    public static function nullableInt($value): self
    {
        return $value === null ? self::null() : self::int($value);
    }

    /**
     * A string. $maxLength is checked in characters and in UTF-16 code units
     * (SQL Server's NVARCHAR unit), because Tangerine365 runs MySQL with
     * sql_mode = '' where an over-long value would be silently truncated.
     */
    public static function string($value, ?int $maxLength = null): self
    {
        if (is_int($value)) {
            $value = (string)$value;
        }
        if (!is_string($value)) {
            throw new \InvalidArgumentException('Expected a string, got ' . get_debug_type($value) . '.');
        }
        if (!mb_check_encoding($value, 'UTF-8')) {
            throw new \InvalidArgumentException('String is not valid UTF-8.');
        }
        if ($maxLength !== null && self::lengthUnits($value) > $maxLength) {
            throw new \InvalidArgumentException('String is longer than ' . $maxLength . ' characters.');
        }
        return new self(self::STRING, $value);
    }

    public static function nullableString($value, ?int $maxLength = null): self
    {
        return $value === null ? self::null() : self::string($value, $maxLength);
    }

    /** A boolean flag (stored as SMALLINT 1 / 0). Only real booleans are accepted. */
    public static function bool($value): self
    {
        if (!is_bool($value)) {
            throw new \InvalidArgumentException('Expected a boolean, got ' . get_debug_type($value) . '.');
        }
        return new self(self::BOOL, $value);
    }

    /** A calendar date: DateTimeInterface or a valid "YYYY-MM-DD" string. */
    public static function date($value): self
    {
        return new self(self::DATE, self::toDateTime($value, 'Y-m-d')->format('Y-m-d'));
    }

    public static function nullableDate($value): self
    {
        return $value === null ? self::null() : self::date($value);
    }

    /** A date and time (second precision): DateTimeInterface or a valid "YYYY-MM-DD HH:MM:SS" string. */
    public static function dateTime($value): self
    {
        return new self(self::DATETIME, self::toDateTime($value, 'Y-m-d H:i:s')->format('Y-m-d H:i:s'));
    }

    public static function nullableDateTime($value): self
    {
        return $value === null ? self::null() : self::dateTime($value);
    }

    public static function null(): self
    {
        return new self(self::NULL, null);
    }

    /** A non-empty list of integers for IN (...). */
    public static function intList(array $values): self
    {
        if ($values === []) {
            throw new \InvalidArgumentException('An IN list cannot be empty; handle the empty case before querying.');
        }
        return new self(self::INT_LIST, array_values(array_map([self::class, 'toInt'], $values)));
    }

    /** A non-empty list of strings for IN (...). */
    public static function stringList(array $values, ?int $maxLength = null): self
    {
        if ($values === []) {
            throw new \InvalidArgumentException('An IN list cannot be empty; handle the empty case before querying.');
        }
        return new self(self::STRING_LIST, array_values(array_map(static fn($v) => self::string($v, $maxLength)->value, $values)));
    }

    /**
     * The value for a raw PHP argument: int, bool, null, string and
     * DateTimeInterface map to their type; anything else (floats, arrays,
     * objects) must be wrapped explicitly and is rejected here.
     */
    public static function from($value): self
    {
        if ($value instanceof self) {
            return $value;
        }
        if ($value === null) {
            return self::null();
        }
        if (is_int($value)) {
            return self::int($value);
        }
        if (is_bool($value)) {
            return self::bool($value);
        }
        if (is_string($value)) {
            return self::string($value);
        }
        if ($value instanceof \DateTimeInterface) {
            return self::dateTime($value);
        }
        throw new \InvalidArgumentException('Unsupported SQL parameter type ' . get_debug_type($value) . '; wrap it in a SqlValue.');
    }

    /** Length in the larger of characters and UTF-16 code units. */
    public static function lengthUnits(string $value): int
    {
        return max(mb_strlen($value, 'UTF-8'), intdiv(strlen(mb_convert_encoding($value, 'UTF-16LE', 'UTF-8')), 2));
    }

    private static function toInt($value): int
    {
        if (is_int($value)) {
            $int = $value;
        } elseif (is_string($value) && preg_match('/^-?(0|[1-9][0-9]{0,9})$/', $value)) {
            $int = (int)$value;
        } else {
            throw new \InvalidArgumentException('Expected an integer, got ' . (is_string($value) ? 'a non-integer string' : get_debug_type($value)) . '.');
        }
        if ($int < self::INT_MIN || $int > self::INT_MAX) {
            throw new \InvalidArgumentException('Integer out of range.');
        }
        return $int;
    }

    private static function toDateTime($value, string $format): \DateTimeImmutable
    {
        if ($value instanceof \DateTimeInterface) {
            return \DateTimeImmutable::createFromInterface($value);
        }
        if (is_string($value)) {
            $parsed = \DateTimeImmutable::createFromFormat('!' . $format, $value);
            if ($parsed !== false && $parsed->format($format) === $value && (int)$parsed->format('Y') >= 1753) {
                return $parsed;
            }
        }
        throw new \InvalidArgumentException('Expected a date in the format ' . $format . '.');
    }
}
