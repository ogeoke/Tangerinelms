<?php

namespace Plugin\AdminInsights\Report;

/**
 * When a course is due for a learner. The rule is the one Report > Compliance uses, written out here so this plugin does not
 * depend on that code: the due date is the earliest of the enrolment expiry date, the course end date, and the first access plus
 * the course's "days to complete". A course with none of them has no due date and is never overdue.
 */
final class Compliance
{
    /** @return string|null Y-m-d of the due date */
    public static function dueDate(array $row): ?string
    {
        $candidates = [];
        foreach (['date_expire_validity', 'date_end'] as $field) {
            if (($date = self::date($row[$field] ?? null)) !== null) {
                $candidates[] = $date;
            }
        }
        $first = self::date($row['date_first_access'] ?? null);
        if ((int)($row['valid_time'] ?? 0) > 0 && $first !== null) {
            $candidates[] = (new \DateTimeImmutable($first))->modify('+' . (int)$row['valid_time'] . ' days')->format('Y-m-d');
        }

        return $candidates ? min($candidates) : null;
    }

    /** @return int whole days from the first date to the second (Y-m-d): negative when the second is earlier */
    public static function daysBetween(string $from, string $to): int
    {
        return (int)(new \DateTimeImmutable($from))->diff(new \DateTimeImmutable($to))->format('%r%a');
    }

    /** @return string|null the Y-m-d of a date from the database; null for an empty date or the zero date */
    public static function date($value): ?string
    {
        $value = trim((string)$value);
        if ($value === '' || strpos($value, '0000-00-00') === 0 || !preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $value, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1]) || (int)$m[1] < 1971) {
            return null;
        }

        return $m[1] . '-' . $m[2] . '-' . $m[3];
    }
}
