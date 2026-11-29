<?php

/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2023 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _lms_ . '/lib/lib.subscribe.php';

/**
 * When an enrolment is due and whether it is overdue: the due-date columns of the User and Course reports.
 *
 * An enrolment is due on the earliest of:
 * - the enrolment expiry date (courseuser.date_expire_validity),
 * - the course end date (course.date_end),
 * - the first access + the course "days to complete" (course.valid_time).
 * Without any of them it has no due date and is never overdue.
 */
class ComplianceRules
{
    const STATE_COMPLETED = 'completed';
    const STATE_OVERDUE = 'overdue';
    const STATE_DUE_SOON = 'due_soon';
    const STATE_IN_PROGRESS = 'in_progress';
    const STATE_NOT_STARTED = 'not_started';

    const DUE_SOON_DAYS = 14;

    /**
     * @param array $row date_expire_validity, date_end, valid_time, date_first_access
     *
     * @return int|null timestamp of the due date (start of day)
     */
    public static function dueDate(array $row)
    {
        $candidates = [];
        if (($t = self::timestamp($row['date_expire_validity'] ?? null)) !== null) {
            $candidates[] = $t;
        }
        if (($t = self::timestamp($row['date_end'] ?? null)) !== null) {
            $candidates[] = $t;
        }
        if ((int) ($row['valid_time'] ?? 0) > 0 && ($t = self::timestamp($row['date_first_access'] ?? null)) !== null) {
            $candidates[] = strtotime('+' . (int) $row['valid_time'] . ' days', $t);
        }

        return empty($candidates) ? null : strtotime('today', min($candidates));
    }

    /**
     * @param int      $status enrolment status (_CUS_*)
     * @param int|null $due    due date timestamp
     * @param int|null $today  start of today, for tests
     *
     * @return string one of STATE_*
     */
    public static function state($status, $due, $today = null)
    {
        $today = $today ?? strtotime('today');
        if ((int) $status === _CUS_END) {
            return self::STATE_COMPLETED;
        }
        if ($due !== null && $due < $today) {
            return self::STATE_OVERDUE;
        }
        if ($due !== null && $due <= strtotime('+' . self::DUE_SOON_DAYS . ' days', $today)) {
            return self::STATE_DUE_SOON;
        }

        return (int) $status === _CUS_BEGIN ? self::STATE_IN_PROGRESS : self::STATE_NOT_STARTED;
    }

    /** labels of the STATE_* values */
    public static function states()
    {
        return [
            self::STATE_OVERDUE => Lang::t('_COMPLIANCE_OVERDUE', 'report', [], false, 'Overdue'),
            self::STATE_DUE_SOON => Lang::t('_COMPLIANCE_DUE_SOON', 'report', [], false, 'Due soon'),
            self::STATE_IN_PROGRESS => Lang::t('_COMPLIANCE_IN_PROGRESS', 'report', [], false, 'In progress'),
            self::STATE_NOT_STARTED => Lang::t('_COMPLIANCE_NOT_STARTED', 'report', [], false, 'Not started'),
            self::STATE_COMPLETED => Lang::t('_COMPLIANCE_COMPLETED', 'report', [], false, 'Completed'),
        ];
    }

    /** whole calendar days from one timestamp to another (negative when $to is earlier) */
    public static function daysBetween($from, $to)
    {
        $tz = new \DateTimeZone(date_default_timezone_get());
        $a = (new \DateTimeImmutable('@' . (int) $from))->setTimezone($tz)->setTime(0, 0);
        $b = (new \DateTimeImmutable('@' . (int) $to))->setTimezone($tz)->setTime(0, 0);

        return (int) $a->diff($b)->format('%r%a');
    }

    /**
     * @return int|null timestamp, null for empty and zero dates
     */
    public static function timestamp($value)
    {
        $value = trim((string) $value);
        if ($value === '' || strpos($value, '0000-00-00') === 0 || strpos($value, '1900-01-01') === 0) {
            return null;
        }
        $t = strtotime($value);

        return $t === false ? null : $t;
    }
}
