<?php

namespace Plugin\Gamification\Integration\Tangerine365;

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

    /**
     * A persisted Forma date as an occurrence part, verbatim: 'Y-m-d H:i:s' -> 'YmdHis'.
     * No timezone conversion - it identifies the stored value, it is not an instant
     * (Forma writes these with PHP date() or the database's NOW()).
     */
    public static function stamp(string $formaDateTime): string
    {
        return preg_replace('/\D/', '', substr($formaDateTime, 0, 19));
    }

    /**
     * A persisted Forma date ('Y-m-d H:i:s', LMS local time) as an instant -
     * the ORIGINAL time of an activity (NormalizedEvent::withCompletedAt).
     * null when Forma stored none (or an unusable value): never guessed.
     */
    public static function instant(?string $formaDateTime): ?\DateTimeImmutable
    {
        $value = $formaDateTime === null ? null : self::dateTime(substr(trim($formaDateTime), 0, 19));
        if ($value === null) {
            return null;
        }
        $at = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new \DateTimeZone(date_default_timezone_get()));
        return $at === false ? null : $at;
    }
}
