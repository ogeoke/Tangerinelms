<?php

require_once \FormaLms\lib\Forma::inc(_plugins_ . '/Coursereminder/Features/appLms/admin/models/CoursereminderAlms.php');

// logDebugData($courseReminder->getReminders('',true));

function sendCourseReminders() {
    $courseReminder = new CoursereminderAlms();
    $reminders = $courseReminder->getReminders('',true);

    foreach ($reminders as $reminder) {
        $reminderType = $reminder['reminder_type'];
        $message = $reminder['message'];

        $intervals = $reminder['intervals'];

        if ($reminderType === 'course_login') {
            handleCourseLoginReminder($intervals, $message);
        } elseif ($reminderType === 'course_start') {
            handleCourseStartReminder($intervals, $message);
        } elseif ($reminderType === 'course_end') {
            handleCourseEndReminder($intervals, $message);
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
        $period .= ($days > 0 ? " and " : "") . $hours . " hour" . ($hours > 1 ? "s" : "");
    }
    if ($minutes > 0) {
        $period .= ($days > 0 || $hours > 0 ? " and " : "") . $minutes . " minute" . ($minutes > 1 ? "s" : "");
    }

    return $period;
}

logDebugData(calculatePeriod("2024-09-02 10:22:01"));
// logDebugData(calculatePeriod("2024-09-25 10:00:00"));

function handleCourseLoginReminder($intervals, $message) {
    $excludedDates = ['1900-01-01 00:00:00', '0000-00-00 00:00:00'];

    $processed = [];

    if(!empty($intervals)){
        foreach($intervals as $interval){
            // Get total interval in minutes
            $totalMinutes = calculateTotalMinutes($interval);
            $reminderRef = "REM-{$interval['days']}-{$interval['hours']}-{$interval['mins']}";

            //fetch all courses that is subscribed and user has not login
            $query = "SELECT cu.idUser, CONCAT(u.firstname,' ',u.lastname) AS userName, c.idCourse, c.name As courseName, cu.date_inscr AS enrollmentDate
            FROM core_user u
            JOIN learning_courseuser cu ON u.idst = cu.idUser
            JOIN learning_course c ON cu.idCourse = c.idCourse
            WHERE cu.date_inscr NOT IN ('".implode("','", $excludedDates)."') AND (cu.date_first_access IS NULL OR cu.date_first_access = '') AND TIMESTAMPDIFF(MINUTE, cu.date_inscr, NOW()) >= $totalMinutes
            AND NOT EXISTS (
                SELECT 1 FROM learning_course_reminder_sent rs
                WHERE rs.user_id = u.idst
                AND rs.course_id = c.idCourse
                AND rs.reminder_ref = '$reminderRef'
                AND rs.reminder_type = 'course_login'
            )";

            $res = sql_query($query);
            if($res && sql_num_rows($res)>0){
                while($row = sql_fetch_assoc($res)){
                    $userData = $row;
                    $enrollmentDate = $row['enrollmentq5Date'];
                    $userData['reminderRef'] = $reminderRef;
                    $period = calculatePeriod($enrollmentDate);
                    $userData['period'] = $period;

                    sendNotification($userData, $message);
                }
            }
        }
    }
}

function handleCourseStartReminder($intervals, $message) {

}

function handleCourseEndReminder($intervals, $message) {

}

function sendNotification($userData, $message) {
    $acl = \FormaLms\lib\Forma::getAcl();
    $acl_man = \FormaLms\lib\Forma::getAclManager();

    $placeholders = [
        '[user]' => $userData['userName'],
        '[period]' => $userData['period'],
        '[course]' => $userData['courseName']
    ];
    $mailBody = shortCodeReplacer($message, $placeholders);

    $usermail = $userData['email'];

    $mailer = \FormaLms\lib\Mailer\FormaMailer::getInstance();
    $mailer->addReplyTo(strip_tags($usermail));

    if ($mailer->SendMail($adminEmails, $subject, $body)) {

    }
}

// Run the cron job
sendCourseReminders();

