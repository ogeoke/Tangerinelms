<?php

namespace Plugin\AtRiskNudges;

/** Who is at risk. No database here, so it can be tested on its own. The due date rule is the one of Report > Compliance. */
final class Rules
{
    public const OVERDUE = 'overdue';
    public const HIGH = 'high';
    public const MEDIUM = 'medium';
    public const WATCH = 'watch';

    public static function date($value): ?string
    {
        $value = trim((string)$value);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $value, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1]) || (int)$m[1] < 1971) {
            return null;
        }

        return $m[1] . '-' . $m[2] . '-' . $m[3];
    }

    /** the earliest of the enrolment expiry, the course end, and first access plus the course's days to complete */
    public static function dueDate(array $row): ?string
    {
        $dates = [];
        foreach (['date_expire_validity', 'date_end'] as $f) {
            if (($d = self::date($row[$f] ?? null)) !== null) {
                $dates[] = $d;
            }
        }
        $first = self::date($row['date_first_access'] ?? null);
        if ((int)($row['valid_time'] ?? 0) > 0 && $first !== null) {
            $dates[] = (new \DateTimeImmutable($first))->modify('+' . (int)$row['valid_time'] . ' days')->format('Y-m-d');
        }

        return $dates ? min($dates) : null;
    }

    public static function daysLeft(string $today, string $due): int
    {
        return (int)(new \DateTimeImmutable($today))->diff(new \DateTimeImmutable($due))->format('%r%a');
    }

    /**
     * @param int   $status 0 not started, 1 in progress, 2 completed
     * @param array $limits high_days, medium_days, watch_days, overdue_limit_days
     */
    public static function level(int $status, int $daysLeft, array $limits): ?string
    {
        if ($status !== 0 && $status !== 1) {
            return null;
        }
        if ($daysLeft < 0) {
            return -$daysLeft <= $limits['overdue_limit_days'] ? self::OVERDUE : null;
        }
        if ($status !== 0) {
            return null;
        }
        if ($daysLeft <= $limits['high_days']) {
            return self::HIGH;
        }
        if ($daysLeft <= $limits['medium_days']) {
            return self::MEDIUM;
        }

        return $daysLeft <= $limits['watch_days'] ? self::WATCH : null;
    }

    /** @return array{0:string,1:string} subject and message of the drafted reminder */
    public static function draft(string $firstname, string $course, string $due, int $daysLeft): array
    {
        $vars = ['{name}' => $firstname !== '' ? $firstname : Text::t('there'), '{course}' => $course, '{due}' => date('j F Y', strtotime($due)), '{n}' => abs($daysLeft)];
        if ($daysLeft < 0) {
            return [Text::t('Overdue: {course}', $vars), Text::t('Hello {name}, "{course}" was due on {due} and is not yet complete. Please finish it as soon as you can.', $vars)];
        }
        $when = $daysLeft === 0 ? Text::t('today') : ($daysLeft === 1 ? Text::t('tomorrow') : Text::t('in {n} days', $vars));

        return [Text::t('Due soon: {course}', $vars), Text::t('Hello {name}, "{course}" is due {when}, on {due}, and you have not started it yet. Please make time for it.', $vars + ['{when}' => $when])];
    }
}
