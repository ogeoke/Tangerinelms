<?php
define('CORE', true);
define('IN_FORMA', true);
define('_deeppath_', '../../');
require_once dirname(__DIR__,3) . '/base.php';

// initialize
require_once _base_ . '/lib/lib.bootstrap.php';
Boot::init(BOOT_HOOKS);

require_once(__DIR__ . '/../Features/appLms/admin/models/CoursereminderAlms.php');

function sendCourseReminders() {
    $courseReminder = new CoursereminderAlms();
    $reminders = $courseReminder->getReminders('',true);

    foreach ($reminders as $reminder) {
        $reminderType = $reminder['reminder_type'];

        if ($reminderType === 'course_login') {
            handleCourseLoginReminder($reminder);
        } elseif ($reminderType === 'course_start') {
            handleCourseStartReminder($reminder);
        } elseif ($reminderType === 'course_end') {
            handleCourseEndReminder($reminder);
        }
    }
}

function calculateTotalMinutes($interval) {
    $days = (int)$interval['days'];
    $hours = (int)$interval['hours'];
    $mins = (int)$interval['mins'];

    return ($days * 24 * 60) + ($hours * 60) + $mins;
}

function calculatePeriod($courseDate) {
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

function getCourseReminderBaseDate() {
    return \FormaLms\lib\Get::sett('coursereminder_reminder_start_date','');
}

function handleCourseLoginReminder($reminder) {
    $excludedDates = ['1900-01-01 00:00:00', '0000-00-00 00:00:00'];
    $intervals = $reminder['intervals'];
    $baseDate = getCourseReminderBaseDate();

    $processed = [];

    if(!empty($intervals)){
        foreach($intervals as $interval){
            $totalMinutes = calculateTotalMinutes($interval);
            $intervalRef = "-{$interval['days']}-{$interval['hours']}-{$interval['mins']}";

            $query = "SELECT cu.idUser, u.email, CONCAT(u.firstname,' ',u.lastname) AS userName, c.idCourse, c.name As courseName, cu.date_inscr AS enrollmentDate, CONCAT('REM-',cu.idUser, '-',c.idCourse,'".$intervalRef."') AS reminderRef FROM core_user u JOIN learning_courseuser cu ON u.idst = cu.idUser JOIN learning_course c ON cu.idCourse = c.idCourse WHERE cu.date_inscr NOT IN ('".implode("','", $excludedDates)."') AND (cu.date_first_access IS NULL OR cu.date_first_access = '') AND TIMESTAMPDIFF(MINUTE, cu.date_inscr, NOW()) >= $totalMinutes AND c.reminders_enabled = 1 AND NOT EXISTS ( SELECT 1 FROM learning_course_reminder_sent rs WHERE rs.user_id = u.idst AND rs.course_id = c.idCourse AND rs.reminder_ref = CONCAT('REM-',cu.idUser, '-',c.idCourse,'".$intervalRef."') AND rs.reminder_type = '".$reminder['reminder_type']."') ";

            if(!empty($baseDate)){
                $query .= " AND cu.date_inscr >= '$baseDate' ";
            }

            $res = sql_query($query);
            if($res && sql_num_rows($res)>0){
                while($row = sql_fetch_assoc($res)){
                    $notificationData = $row;
                    $enrollmentDate = $row['enrollmentDate'];
                    $period = calculatePeriod($enrollmentDate);
                    $notificationData['period'] = $period;
                    $notificationData['message'] = $reminder['message'];
                    $notificationData['subject'] = $reminder['subject'];
                    $notificationData['reminderType'] = $reminder['reminder_type'];
                    $processId = "{$row['idUser']}::{$row['idCourse']}::{$reminder['reminder_type']}";

                    if(!in_array($processId, $processed)){
                        $processed[] = $processId;
                        sendNotification($notificationData);
                    }
                }
            }
        }
    }
}

function handleCourseStartReminder($reminder) {
    $excludedDates = ['1900-01-01 00:00:00', '0000-00-00 00:00:00'];
    $intervals = $reminder['intervals'];
    $baseDate = getCourseReminderBaseDate();

    $processed = [];

    if(!empty($intervals)){
        foreach($intervals as $interval){
            $totalMinutes = calculateTotalMinutes($interval);
            $intervalRef = "-{$interval['days']}-{$interval['hours']}-{$interval['mins']}";

            $query = "SELECT cu.idUser, u.email, CONCAT(u.firstname,' ',u.lastname) AS userName, c.idCourse, c.name As courseName, c.date_begin, CONCAT('REM-',cu.idUser, '-',c.idCourse,'".$intervalRef."') AS reminderRef FROM core_user u JOIN learning_courseuser cu ON u.idst = cu.idUser JOIN learning_course c ON cu.idCourse = c.idCourse WHERE c.date_begin NOT IN ('".implode("','", $excludedDates)."') AND c.date_begin IS NOT NULL AND c.date_begin != '' AND TIMESTAMPDIFF(MINUTE, NOW(), c.date_begin) <= $totalMinutes AND c.reminders_enabled = 1 AND NOT EXISTS ( SELECT 1 FROM learning_course_reminder_sent rs WHERE rs.user_id = u.idst AND rs.course_id = c.idCourse AND rs.reminder_ref = CONCAT('REM-',cu.idUser, '-',c.idCourse,'".$intervalRef."') AND rs.reminder_type = '".$reminder['reminder_type']."') ";

            if(!empty($baseDate)){
                $query .= " AND c.date_begin >= '$baseDate' ";
            }

            $res = sql_query($query);
            if($res && sql_num_rows($res)>0){
                while($row = sql_fetch_assoc($res)){
                    $notificationData = $row;
                    $dateBegin = $row['date_begin'];
                    $period = calculatePeriod($dateBegin);
                    $notificationData['period'] = $period;
                    $notificationData['message'] = $reminder['message'];
                    $notificationData['subject'] = $reminder['subject'];
                    $notificationData['reminderType'] = $reminder['reminder_type'];
                    $processId = "{$row['idUser']}::{$row['idCourse']}::{$reminder['reminder_type']}";

                    if(!in_array($processId, $processed)){
                        $processed[] = $processId;
                        sendNotification($notificationData);
                    }
                }
            }
        }
    }
}

function handleCourseEndReminder($reminder) {
    $excludedDates = ['1900-01-01 00:00:00', '0000-00-00 00:00:00'];
    $intervals = $reminder['intervals'];
    $baseDate = getCourseReminderBaseDate();

    $processed = [];

    if(!empty($intervals)){
        foreach($intervals as $interval){
            $totalMinutes = calculateTotalMinutes($interval);
            $intervalRef = "-{$interval['days']}-{$interval['hours']}-{$interval['mins']}";

            $query = "SELECT cu.idUser, u.email, CONCAT(u.firstname,' ',u.lastname) AS userName, c.idCourse, c.name As courseName, c.date_end, CONCAT('REM-',cu.idUser, '-',c.idCourse,'".$intervalRef."') AS reminderRef FROM core_user u JOIN learning_courseuser cu ON u.idst = cu.idUser JOIN learning_course c ON cu.idCourse = c.idCourse WHERE c.date_end NOT IN ('".implode("','", $excludedDates)."') AND c.date_end IS NOT NULL AND c.date_end != '' AND TIMESTAMPDIFF(MINUTE, NOW(), c.date_end) <= $totalMinutes AND cu.".sql_format_column('status')." !=2 AND c.reminders_enabled = 1 AND NOT EXISTS ( SELECT 1 FROM learning_course_reminder_sent rs WHERE rs.user_id = u.idst AND rs.course_id = c.idCourse AND rs.reminder_ref = CONCAT('REM-',cu.idUser, '-',c.idCourse,'".$intervalRef."') AND rs.reminder_type = '".$reminder['reminder_type']."') ";

            if(!empty($baseDate)){
                $query .= " AND c.date_end >= '$baseDate' ";
            }

            $res = sql_query($query);
            if($res && sql_num_rows($res)>0){
                while($row = sql_fetch_assoc($res)){
                    $notificationData = $row;
                    $dateEnd = $row['date_end'];
                    $period = calculatePeriod($dateEnd);
                    $notificationData['period'] = $period;
                    $notificationData['message'] = $reminder['message'];
                    $notificationData['subject'] = $reminder['subject'];
                    $notificationData['reminderType'] = $reminder['reminder_type'];
                    $processId = "{$row['idUser']}::{$row['idCourse']}::{$reminder['reminder_type']}";

                    if(!in_array($processId, $processed)){
                        $processed[] = $processId;
                        sendNotification($notificationData);
                    }
                }
            }
        }
    }
}

function sendNotification($notificationData) {
    $acl = \FormaLms\lib\Forma::getAcl();
    $acl_man = \FormaLms\lib\Forma::getAclManager();

    $placeholders = [
        '[user]' => $notificationData['userName'],
        '[period]' => $notificationData['period'],
        '[course]' => $notificationData['courseName']
    ];
    $mailBody = shortCodeReplacer($notificationData['message'], $placeholders);
    $subject = shortCodeReplacer($notificationData['subject'], $placeholders);

    $usermail = $notificationData['email'];

    $mailer = \FormaLms\lib\Mailer\FormaMailer::getInstance();
    $mailer->addReplyTo(strip_tags($usermail));

    if ($mailer->SendMail([$usermail], $subject, $mailBody)) {
        logReminderSent($notificationData);
    }
}

function logReminderSent($notificationData) {
    $query = "INSERT INTO learning_course_reminder_sent (user_id, course_id, reminder_type, reminder_ref) VALUES ('".$notificationData['idUser']."', '".$notificationData['idCourse']."', '".$notificationData['reminderType']."', '".$notificationData['reminderRef']."')";

    sql_query($query);
}

// Run the cron job
sendCourseReminders();
