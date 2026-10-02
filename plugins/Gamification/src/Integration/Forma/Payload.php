<?php

namespace Plugin\Gamification\Integration\Forma;

/** Small, strict readers for Forma event payload values (untyped arrays). */
final class Payload
{
    /** A positive id from an int or a digit string; 0 when absent or anything else. */
    public static function id($value): int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : 0;
        }
        if (is_string($value) && preg_match('/^\s*\d{1,10}\s*$/', $value)) {
            $id = (int)$value;
            return $id > 0 && $id <= 2147483647 ? $id : 0;
        }
        return 0;
    }

    /** @return list<int> ids from a scalar id or a list of ids, de-duplicated, order kept */
    public static function ids($value): array
    {
        $ids = [];
        foreach (is_array($value) ? $value : [$value] as $v) {
            $id = self::id($v);
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        return array_values($ids);
    }

    /** 'Y-m-d H:i:s' or null. */
    public static function dateTime($value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value) && strncmp($value, '0000', 4) !== 0 ? $value : null;
    }

    /** A Forma 'Y-m-d H:i:s' (LMS server time, PHP's default timezone) as a point in time. */
    public static function at(string $formaDateTime): \DateTimeImmutable
    {
        return new \DateTimeImmutable($formaDateTime, new \DateTimeZone(date_default_timezone_get()));
    }

    /** A Forma date as an occurrence part: 'YmdHis'. */
    public static function stamp(string $formaDateTime): string
    {
        return self::at($formaDateTime)->format('YmdHis');
    }
}
