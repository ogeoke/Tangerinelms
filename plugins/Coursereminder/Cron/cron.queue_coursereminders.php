<?php
// Run by the Scheduler (Course Reminder Task), or on its own from an OS cron: only then does it boot the LMS
if (!defined('IN_TANGERINE365')) {
    ini_set('display_errors', 'off');
    error_reporting(0);

    define('CORE', true);
    define('IN_TANGERINE365', true);
    define('_deeppath_', '../../');
    require_once dirname(__DIR__,3) . '/base.php';
    // initialize
    require_once _base_ . '/lib/lib.bootstrap.php';
    Boot::init(BOOT_HOOKS);
}


require_once __DIR__ . '/../Features/appLms/admin/models/CoursereminderAlms.php';
require_once _lms_ . '/lib/lib.subscribe.php';

define('DEBUG_QUERY', false);

function debugQuery()
{
    if (DEBUG_QUERY) {
        return " AND cu.idUser = 123294 AND c.idCourse = 4027 ";
    }
    return "";
}

function calculateTotalMinutes($interval)
{
    $days = (int)$interval['days'];
    $hours = (int)$interval['hours'];
    $mins = (int)$interval['mins'];

    return ($days * 24 * 60) + ($hours * 60) + $mins;
}

function calculatePeriod($courseDate)
{
    $currentDate = new DateTime();

    $courseDate = new DateTime($courseDate);

    $interval = $courseDate->diff($currentDate);

    $days = $interval->days;
    $hours = $interval->h;
    $minutes = $interval->i;

    $period = "";
    if ($days > 0) {
        $period .= $days . " day" . ($days > 1 ? "s" : "");
    }
    if ($hours > 0) {
        $period .= ($days > 0 ? ", " : "") . $hours . " hour" . ($hours > 1 ? "s" : "");
    }
    if ($minutes > 0) {
        $period .= ($days > 0 || $hours > 0 ? " and " : "") . $minutes . " minute" . ($minutes > 1 ? "s" : "");
    }

    return $period;
}

/**
 * SQL for "minutes from now until the date and hour of a course" (negative when it is past). Hours are "HH:MM"; a course without an hour
 * (stored as -1 or empty) counts from $unsetMinutes after midnight. "Now" is counted the way the database counts the date (local time as if it were UTC).
 */
function minutesUntilCourseDate($dateColumn, $hourColumn, $unsetMinutes)
{
    $nowMinutes = intdiv(strtotime(date('Y-m-d H:i:s') . ' UTC'), 60);

    return "((" . sql_convert_date_to_minutes($dateColumn) . " + CASE WHEN $hourColumn LIKE '%:%' THEN " . sql_convert_time_string_to_minutes($hourColumn) . " ELSE $unsetMinutes END) - $nowMinutes)";
}

function getCourseReminderBaseDate()
{
    return \Tangerine365\lib\Get::sett('coursereminder_reminder_start_date', '');
}

/**
 * Same rule Tangerine365 uses in Man_Course::canEnterCourse(): users still waiting for approval
 * (waiting = 1) or in overbooking are not enrolled yet. Refused users have no courseuser row.
 */
function getApprovedEnrollmentQuery()
{
    return " AND cu.waiting = 0 AND cu." . sql_format_column('status') . " <> " . _CUS_OVERBOOKING . " ";
}

function getCommonQuery($reminder, $intervalRef)
{
    return getApprovedEnrollmentQuery() . " AND c.reminders_enabled = 1 AND NOT EXISTS ( SELECT 1 FROM learning_course_reminders_sent rs WHERE rs.user_id = u.idst AND rs.course_id = c.idCourse AND rs.reminder_ref = CONCAT('REM-',cu.idUser, '-',c.idCourse,'" . $intervalRef . "') AND rs.reminder_type = '" . $reminder['reminder_type'] . "') AND NOT EXISTS ( SELECT 1 FROM learning_course_reminders_queue rs WHERE rs.user_id = u.idst AND rs.course_id = c.idCourse AND rs.reminder_ref = CONCAT('REM-',cu.idUser, '-',c.idCourse,'" . $intervalRef . "') AND rs.reminder_type = '" . $reminder['reminder_type'] . "')  " . debugQuery();
}

function handleCourseLoginReminder($reminder, $intervals, $courseFilter)
{
    $baseDate = getCourseReminderBaseDate();
    $currentDateTime = date('Y-m-d H:i:s');

    if (!empty($intervals)) {
        foreach ($intervals as $interval) {
            $totalMinutes = calculateTotalMinutes($interval);
            $intervalRef = "-{$interval['days']}-{$interval['hours']}-{$interval['mins']}";

            $query = "SELECT cu.idUser, u.email, CONCAT(u.firstname,' ',u.lastname) AS userName, c.idCourse, c.name As courseName, cu.date_inscr AS enrollmentDate, CONCAT('REM-',cu.idUser, '-',c.idCourse,'" . $intervalRef . "') AS reminderRef FROM core_user u JOIN learning_courseuser cu ON u.idst = cu.idUser JOIN learning_course c ON cu.idCourse = c.idCourse WHERE cu.date_first_access IS NULL  AND " . sql_get_date_diff('MINUTE', 'cu.date_inscr', $currentDateTime) . " >= $totalMinutes " . $courseFilter . getCommonQuery($reminder, $intervalRef);

            if (!empty($baseDate)) {
                $query .= " AND cu.date_inscr >= '$baseDate' ";
            }

            $res = sql_query($query);
            if ($res && sql_num_rows($res) > 0) {
                while ($row = sql_fetch_assoc($res)) {
                    $notificationData = $row;
                    $enrollmentDate = $row['enrollmentDate'];
                    $period = calculatePeriod($enrollmentDate);
                    $notificationData['period'] = $period;

                    $notificationData['message'] = $reminder['message'];
                    $notificationData['subject'] = $reminder['subject'];
                    $notificationData['reminderType'] = $reminder['reminder_type'];
                    $notificationData['processId'] = "{$row['idUser']}::{$row['idCourse']}::{$reminder['reminder_type']}";

                    addReminderToQueue($notificationData);
                }
            }
        }
    }
}

function handleCourseStartReminder($reminder, $intervals, $courseFilter)
{
    $baseDate = getCourseReminderBaseDate();
    $currentDateTime = date('Y-m-d H:i:s');

    if (!empty($intervals)) {
        foreach ($intervals as $interval) {
            $totalMinutes = calculateTotalMinutes($interval);
            $intervalRef = "-{$interval['days']}-{$interval['hours']}-{$interval['mins']}";

            $query = "SELECT cu.idUser, u.email, CONCAT(u.firstname,' ',u.lastname) AS userName, c.idCourse, c.name As courseName, c.date_begin, CONCAT('REM-',cu.idUser, '-',c.idCourse,'" . $intervalRef . "') AS reminderRef FROM core_user u JOIN learning_courseuser cu ON u.idst = cu.idUser JOIN learning_course c ON cu.idCourse = c.idCourse WHERE c.date_begin IS NOT NULL AND " . minutesUntilCourseDate('c.date_begin', 'c.hour_begin', 0) . " BETWEEN 0 AND $totalMinutes " . $courseFilter . getCommonQuery($reminder, $intervalRef);

            if (!empty($baseDate)) {
                $query .= " AND c.date_begin >= '$baseDate' ";
            }

            $res = sql_query($query);
            if ($res && sql_num_rows($res) > 0) {
                while ($row = sql_fetch_assoc($res)) {
                    $notificationData = $row;
                    $dateBegin = $row['date_begin'];
                    $period = calculatePeriod($dateBegin);
                    $notificationData['period'] = $period;

                    $notificationData['message'] = $reminder['message'];
                    $notificationData['subject'] = $reminder['subject'];
                    $notificationData['reminderType'] = $reminder['reminder_type'];
                    $notificationData['processId'] = "{$row['idUser']}::{$row['idCourse']}::{$reminder['reminder_type']}";

                    addReminderToQueue($notificationData);
                }
            }
        }
    }
}

function handleCourseEndReminder($reminder, $intervals, $courseFilter)
{
    $baseDate = getCourseReminderBaseDate();
    $currentDateTime = date('Y-m-d H:i:s');

    if (!empty($intervals)) {
        foreach ($intervals as $interval) {
            $totalMinutes = calculateTotalMinutes($interval);
            $intervalRef = "-{$interval['days']}-{$interval['hours']}-{$interval['mins']}";

            $query = "SELECT cu.idUser, u.email, CONCAT(u.firstname,' ',u.lastname) AS userName, c.idCourse, c.name As courseName, c.date_end, CONCAT('REM-',cu.idUser, '-',c.idCourse,'" . $intervalRef . "') AS reminderRef FROM core_user u JOIN learning_courseuser cu ON u.idst = cu.idUser JOIN learning_course c ON cu.idCourse = c.idCourse WHERE c.date_end IS NOT NULL AND " . minutesUntilCourseDate('c.date_end', 'c.hour_end', 1439) . " BETWEEN 0 AND $totalMinutes AND cu." . sql_format_column('status') . " !=2 " . $courseFilter . getCommonQuery($reminder, $intervalRef);

            if (!empty($baseDate)) {
                $query .= " AND c.date_end >= '$baseDate' ";
            }

            $res = sql_query($query);
            if ($res && sql_num_rows($res) > 0) {
                while ($row = sql_fetch_assoc($res)) {
                    $notificationData = $row;
                    $dateEnd = $row['date_end'];
                    $period = calculatePeriod($dateEnd);
                    $notificationData['period'] = $period;

                    $notificationData['message'] = $reminder['message'];
                    $notificationData['subject'] = $reminder['subject'];
                    $notificationData['reminderType'] = $reminder['reminder_type'];
                    $notificationData['processId'] = "{$row['idUser']}::{$row['idCourse']}::{$reminder['reminder_type']}";

                    addReminderToQueue($notificationData);
                }
            }
        }
    }
}


function addReminderToQueue($notificationData) {
    $maxAttempt = (int)\Tangerine365\lib\Get::sett('coursereminder_reminder_max_attempt', '3');
    //$mailDataJson = json_encode($notificationData);
    $mailDataJson = serialize($notificationData);

    $query = "INSERT INTO learning_course_reminders_queue (user_id, course_id, reminder_type, reminder_ref,mail_data,max_attempts) VALUES ('" . $notificationData['idUser'] . "', '" . $notificationData['idCourse'] . "', '" . $notificationData['reminderType'] . "', '" . $notificationData['reminderRef'] . "','" . sanitizeData($mailDataJson) . "'," . $maxAttempt . " )";

    $res = sql_query($query);

    return $res ? true : false;
}

function runCourseReminder($reminder, $intervals, $courseFilter)
{
    switch ($reminder['reminder_type']) {
        case 'course_login':
            handleCourseLoginReminder($reminder, $intervals, $courseFilter);
            break;
        case 'course_start':
            handleCourseStartReminder($reminder, $intervals, $courseFilter);
            break;
        case 'course_end':
            handleCourseEndReminder($reminder, $intervals, $courseFilter);
            break;
    }
}

/**
 * The ids of the courses that have chosen their own intervals (and have reminders on).
 */
function getCoursesWithOwnIntervals()
{
    $ids = [];
    $res = sql_query('SELECT idCourse FROM learning_course WHERE reminders_custom = 1 AND reminders_enabled = 1');
    if ($res) {
        while ($row = sql_fetch_assoc($res)) {
            $ids[] = (int) $row['idCourse'];
        }
    }

    return $ids;
}

function queueCourseReminders() {
    $courseReminder = new CoursereminderAlms();
    $reminders = $courseReminder->getReminders('', true);
    $ownCourses = getCoursesWithOwnIntervals();

    foreach ($reminders as $reminder) {
        // courses that use the default intervals
        runCourseReminder($reminder, $reminder['intervals'], ' AND c.reminders_custom = 0 ');

        // courses with their own intervals: each one with its own list
        foreach ($ownCourses as $courseId) {
            $own = $courseReminder->getReminderInterval($reminder['reminder_type'], $courseId);
            if (!empty($own)) {
                runCourseReminder($reminder, $own, ' AND c.reminders_custom = 1 AND c.idCourse = ' . $courseId . ' ');
            }
        }
    }
}

if (get_included_files()[0] === __FILE__) { // run directly, not loaded by the scheduler
    queueCourseReminders();
}
