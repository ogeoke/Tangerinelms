<?php

namespace Plugin\KnowledgeAssistant\Learner;

/**
 * A learner's own courses, deadlines, progress and certificates, worked out from plain rows. No database here, so
 * the rules can be tested on their own.
 *
 * A course is due on the earliest of: the enrolment expiry date, the course end date, and the first access plus the
 * course "days to complete". Without any of them it has no due date and is never overdue. This is the same rule as
 * Report > Compliance; it is repeated here so the assistant does not depend on that code.
 */
final class LearnerSnapshot
{
    public const STATE_OVERDUE = 'overdue';
    public const STATE_DUE_SOON = 'due_soon';
    public const STATE_IN_PROGRESS = 'in_progress';
    public const STATE_NOT_STARTED = 'not_started';
    public const STATE_COMPLETED = 'completed';

    public const DUE_SOON_DAYS = 14;

    /** enrolment status in the LMS (_CUS_BEGIN, _CUS_END) */
    public const STATUS_BEGIN = 1;
    public const STATUS_END = 2;

    /** urgency order of the states, most urgent first */
    private const ORDER = [
        self::STATE_OVERDUE => 0,
        self::STATE_DUE_SOON => 1,
        self::STATE_IN_PROGRESS => 2,
        self::STATE_NOT_STARTED => 3,
        self::STATE_COMPLETED => 4,
    ];

    /**
     * @param array  $rows         one per enrolment: idCourse, code, name, status, date_first_access, date_complete,
     *                             date_expire_validity, date_end, valid_time
     * @param array  $certificates one per certificate: idCourse, name, on_date
     * @param array  $progress     idCourse => [completed items, total items]
     * @param string $today        Y-m-d
     *
     * @return array courses (most urgent first), certificates (newest first), summary (count per state, total)
     */
    public static function build(array $rows, array $certificates, array $progress, string $today): array
    {
        $courses = [];
        foreach ($rows as $row) {
            $due = self::dueDate($row);
            $daysLeft = $due === null ? null : self::daysBetween($today, $due);
            $state = self::state((int)$row['status'], $daysLeft);
            $id = (int)$row['idCourse'];
            $courses[] = [
                'id' => $id,
                'name' => trim((string)$row['name']),
                'code' => trim((string)($row['code'] ?? '')),
                'state' => $state,
                'due' => $due,
                'days_left' => $state === self::STATE_COMPLETED ? null : $daysLeft,
                'completed_on' => $state === self::STATE_COMPLETED ? self::date($row['date_complete'] ?? null) : null,
                'progress' => self::percent($state, $progress[$id] ?? null),
                'url' => 'index.php?modname=course&op=aula&idCourse=' . $id,
            ];
        }
        usort($courses, static function (array $a, array $b): int {
            if ($a['state'] !== $b['state']) {
                return self::ORDER[$a['state']] <=> self::ORDER[$b['state']];
            }
            if ($a['state'] === self::STATE_COMPLETED) {
                return [$b['completed_on'] ?? '', $a['name']] <=> [$a['completed_on'] ?? '', $b['name']];
            }
            // soonest due first (most overdue first); no due date last
            return [$a['days_left'] === null ? 1 : 0, $a['days_left'] ?? 0, $a['name']] <=> [$b['days_left'] === null ? 1 : 0, $b['days_left'] ?? 0, $b['name']];
        });

        $summary = array_fill_keys(array_keys(self::ORDER), 0);
        foreach ($courses as $course) {
            ++$summary[$course['state']];
        }
        $summary['total'] = count($courses);

        $certs = [];
        foreach ($certificates as $certificate) {
            $certs[] = ['id' => (int)$certificate['idCourse'], 'name' => trim((string)$certificate['name']), 'issued_on' => self::date($certificate['on_date'] ?? null),
                'url' => 'index.php?r=lms/mycertificate/show'];
        }
        usort($certs, static function (array $a, array $b): int {
            return [$b['issued_on'] ?? '', $a['name']] <=> [$a['issued_on'] ?? '', $b['name']];
        });

        return ['today' => $today, 'courses' => $courses, 'certificates' => $certs, 'summary' => $summary];
    }

    /**
     * @return string|null Y-m-d of the due date
     */
    public static function dueDate(array $row): ?string
    {
        $candidates = [];
        foreach (['date_expire_validity', 'date_end'] as $field) {
            if (($d = self::date($row[$field] ?? null)) !== null) {
                $candidates[] = $d;
            }
        }
        $first = self::date($row['date_first_access'] ?? null);
        if ((int)($row['valid_time'] ?? 0) > 0 && $first !== null) {
            $candidates[] = (new \DateTimeImmutable($first))->modify('+' . (int)$row['valid_time'] . ' days')->format('Y-m-d');
        }

        return $candidates ? min($candidates) : null;
    }

    /**
     * @param int|null $daysLeft days from today to the due date (negative = overdue)
     */
    public static function state(int $status, ?int $daysLeft): string
    {
        if ($status === self::STATUS_END) {
            return self::STATE_COMPLETED;
        }
        if ($daysLeft !== null && $daysLeft < 0) {
            return self::STATE_OVERDUE;
        }
        if ($daysLeft !== null && $daysLeft <= self::DUE_SOON_DAYS) {
            return self::STATE_DUE_SOON;
        }

        return $status === self::STATUS_BEGIN ? self::STATE_IN_PROGRESS : self::STATE_NOT_STARTED;
    }

    /**
     * @param array|null $counts [completed items, total items]
     *
     * @return int|null percent done; 100 for a completed course; null when the course has no countable items
     */
    public static function percent(string $state, ?array $counts): ?int
    {
        if ($state === self::STATE_COMPLETED) {
            return 100;
        }
        if ($counts === null || (int)$counts[1] <= 0) {
            return null;
        }

        return (int)max(0, min(100, round((int)$counts[0] / (int)$counts[1] * 100)));
    }

    /**
     * Whole calendar days from one date to another (negative when $to is earlier). Calendar days, not seconds / 86400:
     * a day is 23 or 25 hours long when the clocks change.
     */
    public static function daysBetween(string $from, string $to): int
    {
        return (int)(new \DateTimeImmutable($from))->diff(new \DateTimeImmutable($to))->format('%r%a');
    }

    /**
     * @param mixed $value 'Y-m-d', 'Y-m-d H:i:s', a DateTime, or an empty/zero date
     *
     * @return string|null Y-m-d
     */
    public static function date($value): ?string
    {
        if ($value instanceof \DateTimeInterface) {
            $value = $value->format('Y-m-d');
        }
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})/', trim((string)$value), $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            return null;
        }
        $date = $m[1] . '-' . $m[2] . '-' . $m[3];

        return $date === '1900-01-01' ? null : $date;
    }
}
