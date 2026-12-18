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

require_once _lms_ . '/lib/lib.subscribe.php';

/**
 * Drop queued reminders whose enrollment is not (or no longer) approved: waiting for approval,
 * overbooking, or refused/unsubscribed (no courseuser row). Same rule as Man_Course::canEnterCourse().
 * Nothing is logged as sent, so the user is picked up again by the queue job once approved.
 */
function removeIneligibleCourseReminders() {
    $query = "DELETE FROM learning_course_reminders_queue WHERE NOT EXISTS ("
        . " SELECT 1 FROM learning_courseuser cu"
        . " WHERE cu.idUser = learning_course_reminders_queue.user_id"
        . " AND cu.idCourse = learning_course_reminders_queue.course_id"
        . " AND cu.waiting = 0 AND cu." . sql_format_column('status') . " <> " . _CUS_OVERBOOKING . ")";
    sql_query($query);
}

function processCourseRemindersQueue() {
    removeIneligibleCourseReminders();

    $batchSize = (int)\Tangerine365\lib\Get::sett('coursereminder_reminder_batch_size', '10');
    $mailer = \Tangerine365\lib\Mailer\Tangerine365Mailer::getInstance();

    $query = "SELECT * FROM learning_course_reminders_queue WHERE attempts < max_attempts LIMIT $batchSize";
    $res = sql_query($query);

    if ($res && sql_num_rows($res) > 0) {
        while ($reminder = sql_fetch_assoc($res)) {
            $queueId = $reminder['id'];
            //$mailDataJson = json_decode($reminder['mail_data'], true);
            $mailDataJson = unserialize($reminder['mail_data']);

            $placeholders = [
                '[user]' => $mailDataJson['userName'],
                '[period]' => $mailDataJson['period'],
                '[course]' => $mailDataJson['courseName']
            ];

            $subject = shortCodeReplacer($mailDataJson['subject'], $placeholders) ?? "Course Reminder";
            $message = shortCodeReplacer($mailDataJson['message'], $placeholders);
            $recipient = $mailDataJson['email'];

            $resp = $mailer->SendMail([$recipient], $subject, $message);
            $isSent = $resp && $resp[$recipient] === true;

            if ($isSent) {
                deleteCourseReminderQueue($queueId);
                logSentReminder($mailDataJson);
                Events::trigger('core.user.notified', ['users' => [(int) $mailDataJson['idUser']], 'class' => 'CourseReminder', 'subject' => $subject]);
            } else {
                updateCourseReminderQueue($queueId);
            }
        }
    }
}

function deleteCourseReminderQueue($queueId) {
    if (empty($queueId)) {
        return;
    }
    $query = "DELETE FROM learning_course_reminders_queue WHERE id=$queueId";
    sql_query($query);
}

function updateCourseReminderQueue($queueId) {
    if (empty($queueId)) {
        return;
    }
    $currentDateTime = date('Y-m-d H:i:s');
    $query = "UPDATE learning_course_reminders_queue SET sent_status='failed', attempts = attempts + 1, updated_at = '$currentDateTime' WHERE id=$queueId";
    sql_query($query);
}

function logSentReminder($notificationData) {
    $query = "INSERT INTO learning_course_reminders_sent (user_id, course_id, reminder_type, reminder_ref) VALUES ('{$notificationData['idUser']}', '{$notificationData['idCourse']}', '{$notificationData['reminderType']}', '{$notificationData['reminderRef']}')";
    sql_query($query);
}

if (get_included_files()[0] === __FILE__) { // run directly, not loaded by the scheduler
    processCourseRemindersQueue();
}
