<?php

/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2023 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/**
 * Certificate and test figures shared by the report columns (User, Course and Data Aggregated reports).
 *
 * The LMS records when a certificate was issued (learning_certificate_assign.on_date) but has no validity period
 * of its own. A certificate counts as expiring or expired when the learner's enrolment validity date
 * (learning_courseuser.date_expire_validity) is near or past, which is how the LMS ends a course access.
 * Test figures come from learning_testtrack, linked to the course through the test learning object.
 */
class ReportStats
{
    const EXPIRING_DAYS = 90;

    const CERT_NONE = 'none';
    const CERT_VALID = 'valid';
    const CERT_EXPIRING = 'expiring';
    const CERT_EXPIRED = 'expired';

    /**
     * @param array|null $users   user ids, null = every user
     * @param array|null $courses course ids, null = every course
     */
    protected static function scope($userField, $courseField, $users, $courses)
    {
        return ($users === null ? '' : ' AND ' . $userField . ' IN (' . implode(',', array_map('intval', $users)) . ')')
            . ($courses === null ? '' : ' AND ' . $courseField . ' IN (' . implode(',', array_map('intval', $courses)) . ')');
    }

    /**
     * @return array "user_course" => timestamp of the latest certificate issued to that user for that course
     */
    public static function certificates($users, $courses)
    {
        if (($users !== null && empty($users)) || ($courses !== null && empty($courses))) {
            return [];
        }
        $query = 'SELECT id_user, id_course, MAX(on_date) FROM %lms_certificate_assign WHERE 1 = 1'
            . self::scope('id_user', 'id_course', $users, $courses) . ' GROUP BY id_user, id_course';
        $issued = [];
        $res = sql_query($query);
        while (list($id_u, $id_c, $date) = sql_fetch_row($res)) {
            $t = self::timestamp($date);
            $issued[$id_u . '_' . $id_c] = $t ?? 0;
        }

        return $issued;
    }

    /**
     * Test results per user and course, from the finished and graded tests.
     *
     * @return array "user_course" => scores (list of numbers), attempts, passed, failed
     */
    public static function tests($users, $courses)
    {
        if (($users !== null && empty($users)) || ($courses !== null && empty($courses))) {
            return [];
        }
        $query = 'SELECT tt.idUser, o.idCourse, tt.score, tt.bonus_score, tt.score_status, tt.number_of_attempt'
            . ' FROM %lms_testtrack tt JOIN %lms_organization o ON o.idOrg = tt.idReference'
            . " WHERE o.objectType = 'test'" . self::scope('tt.idUser', 'o.idCourse', $users, $courses);
        $tests = [];
        $res = sql_query($query);
        while (list($id_u, $id_c, $score, $bonus, $status, $attempts) = sql_fetch_row($res)) {
            $key = $id_u . '_' . $id_c;
            if (!isset($tests[$key])) {
                $tests[$key] = ['scores' => [], 'attempts' => 0, 'passed' => 0, 'failed' => 0];
            }
            $tests[$key]['attempts'] += (int) $attempts;
            $passed = in_array($status, ['passed', 'valid'], true);
            $failed = $status === 'not_passed';
            if ($passed) {
                ++$tests[$key]['passed'];
            } elseif ($failed) {
                ++$tests[$key]['failed'];
            }
            if (($passed || $failed) && $score !== null && $score !== '') {
                $tests[$key]['scores'][] = (float) $score + (float) $bonus;
            }
        }

        return $tests;
    }

    /**
     * @param int|null $issued timestamp the certificate was issued, null = none issued
     * @param int|null $expiry timestamp the enrolment validity ends, null = no end
     *
     * @return string CERT_*
     */
    public static function certificateStatus($issued, $expiry, $today)
    {
        if ($issued === null) {
            return self::CERT_NONE;
        }
        if ($expiry === null) {
            return self::CERT_VALID;
        }
        if ($expiry < $today) {
            return self::CERT_EXPIRED;
        }

        return $expiry <= strtotime('+' . self::EXPIRING_DAYS . ' days', $today) ? self::CERT_EXPIRING : self::CERT_VALID;
    }

    public static function certificateStatusLabel($status)
    {
        $labels = [
            self::CERT_NONE => Lang::t('_REPORT_CERT_NONE', 'report', [], false, 'None'),
            self::CERT_VALID => Lang::t('_REPORT_CERT_VALID', 'report', [], false, 'Valid'),
            self::CERT_EXPIRING => Lang::t('_REPORT_CERT_EXPIRING', 'report', [], false, 'Expiring soon'),
            self::CERT_EXPIRED => Lang::t('_REPORT_CERT_EXPIRED', 'report', [], false, 'Expired'),
        ];

        return $labels[$status] ?? '';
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

    /**
     * @return float|string average of the numbers, '' when there are none
     */
    public static function average(array $numbers, $decimals = 1)
    {
        return empty($numbers) ? '' : round(array_sum($numbers) / count($numbers), $decimals);
    }
}
