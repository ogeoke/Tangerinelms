<?php

use Tangerine365\lib\Domain\DomainHandler;

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2023 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

// run on its own (OS cron) it boots the LMS; from the scheduler the LMS is already booted
$report_cron_standalone = !defined('IN_TANGERINE365');
if ($report_cron_standalone) {
    define('CORE', true);
    define('IN_TANGERINE365', true);
    define('_deeppath_', '../');
    require dirname(__DIR__, 1) . '/base.php';

    // start buffer
    ob_start();

    // initialize
    require _base_ . '/lib/lib.bootstrap.php';
    Boot::init(BOOT_HOOKS);
}

if (!function_exists('report_log')) {
    function report_log($string)
    {
        if (ob_get_level() > 0) {
            ob_end_flush();
        }
        $curtime = date('d-m-Y G:i:s');
        echo "[$curtime] $string" . PHP_EOL . "\r\n" . "\n";
        ob_start();
    }
}

require_once _adm_ . '/lib/lib.permission.php';
require_once _base_ . '/lib/lib.pagewriter.php';
require_once _base_ . '/lib/lib.template.php';
require_once _lms_ . '/lib/lib.report.php';

//--- here the specific code ---------------------------------------------------
//#17598 - REPORT - CRON REPORT RICHIEDE UTENTE LOGGATO (patch)
$roleid = '/admin/view';
$GLOBALS['user_roles'][$roleid] = true;
$roleid = '/admin/view_all';
$GLOBALS['user_roles'][$roleid] = true;

Lang::set('english');

function getEmailForSchedule($schedule): array
{
    $recipients = [];
    $emails = [];
    $querySchedule = 'SELECT id_user FROM %lms_report_schedule_recipient WHERE id_report_schedule=' . $schedule['id_report_schedule'];
    $scheduleResult = sql_query($querySchedule);

    foreach ($scheduleResult as $recipientItem) {
        $recipients[] = $recipientItem['id_user']; //idst of the recipients
    }

    $recipients = \Tangerine365\lib\Tangerine365::getAclManager()->getAllUsersFromSelection($recipients);

    if (!empty($recipients)) {
        $queryEmails = "SELECT u.email as email, su.value as lang FROM %adm_user AS u 
				LEFT JOIN %adm_setting_user su ON su.id_user = u.idst AND su.path_name = 'ui.language'
				WHERE u.idst IN (" . implode(',', $recipients) . ") AND u.email <> '' AND u.valid = 1";
        $emailsResult = sql_query($queryEmails);
        foreach ($emailsResult as $emailItem) {
            $emails[] = ['email' => $emailItem['email'], 'language' => $emailItem['lang']];
        }
    }

    return $emails;
}

function getReportRecipients($id_rep)
{
    $output = [];
    $selected_schedules = [];
    $current_time = date('H:i');
    // date computed in PHP: CURDATE() is MySQL only
    $today = date('Y-m-d');

    //check for daily

    $qry = "
			SELECT * FROM %lms_report_schedule
			WHERE period LIKE '%day%'
			AND id_report_filter=$id_rep
			AND time < '$current_time'
			AND enabled = 1
			AND (last_execution is null OR last_execution < '$today')
		";

    $res = sql_query($qry);

    foreach ($res as $schedule) {
        $emails = getEmailForSchedule($schedule);

        if (count($emails) > 0) {
            array_push($output, ...$emails);
            $selected_schedules[] = [
                'id_report_schedule' => $schedule['id_report_schedule'],
                'period' => 'day',
            ];
        }
    }

    //cerca i report da eseguire prima possibile

    $qry = "
				SELECT * FROM %lms_report_schedule
				WHERE period LIKE '%now%'
				AND id_report_filter=$id_rep
				AND enabled = 1
			";
    $res = sql_query($qry);

    foreach ($res as $schedule) {
        $emails = getEmailForSchedule($schedule);
        if (count($emails) > 0) {
            array_push($output, ...$emails);
            // one shot schedule: deleted once sent
            $selected_schedules[] = [
                'id_report_schedule' => $schedule['id_report_schedule'],
                'period' => 'now',
            ];
        }
    }

    //check for weekly
    $daynumber = date('w');

    $qry = "
				SELECT * FROM %lms_report_schedule
				WHERE period LIKE '%week,$daynumber%'
				AND id_report_filter=$id_rep
				AND time < '$current_time'
				AND enabled = 1
				AND (last_execution is null OR last_execution < '$today')
			";
    $res = sql_query($qry);

    foreach ($res as $schedule) {
        $emails = getEmailForSchedule($schedule);
        if (count($emails) > 0) {
            array_push($output, ...$emails);
            $selected_schedules[] = [
                'id_report_schedule' => $schedule['id_report_schedule'],
                'period' => 'day',
            ];
        }
    }

    //check for monthly
    $monthdaynumber = date('j'); //today's day of the month, 1-31
    $monthdays = date('t'); //amount of days in current month 28-31

    $options = [];
    if ($monthdays < 31 && $monthdaynumber == $monthdays) { //if it's the last day of tehe month
        for ($i = 31; $i >= $monthdays; --$i) {
            $options[] = "'month,$i'";
        }
    } else {
        $options[] = "'month,$monthdaynumber'";
    }

    $qry = '
			SELECT * FROM %lms_report_schedule
			WHERE period IN (' . implode(',', $options) . ")
			AND id_report_filter=$id_rep
			AND time < '$current_time'
			AND enabled = 1
			AND (last_execution is null OR last_execution < '$today')
		";
    $res = sql_query($qry);

    foreach ($res as $schedule) {
        $emails = getEmailForSchedule($schedule);
        if (count($emails) > 0) {
            array_push($output, ...$emails);
            $selected_schedules[] = [
                'id_report_schedule' => $schedule['id_report_schedule'],
                'period' => 'day',
            ];
        }
    }

    return [
        // SORT_REGULAR: without it every recipient compares as "Array" and only the first one is kept
        'recipients' => array_values(array_unique($output, SORT_REGULAR)),
        'schedules' => $selected_schedules,
    ];
}

function adaptFileName($fname)
{
    return preg_replace('/[^A-Za-z0-9 ]/', '_', $fname) . '_' . date('Y-m-d_H-i-s');
}

/**
 * Recursively deletes a directory and all its content.
 *
 * @param string $dir Directory path to be deleted
 *
 * @return bool returns true if no errors
 */
function recursive_delete_directory($dir)
{
    if (!file_exists($dir)) {
        return true;
    }
    if (!is_dir($dir)) {
        return unlink($dir);
    }
    foreach (scandir($dir) as $item) {
        if ($item == '.' || $item == '..') {
            continue;
        }
        if (!recursive_delete_directory($dir . DIRECTORY_SEPARATOR . $item)) {
            return false;
        }
    }

    return rmdir($dir);
}

/**
 * Updates executed schedules: deletes one shot schedules and updates the value of last_execution for others.
 *
 * @param array $schedules array of schedule ids to be updated
 */
function update_schedules($schedules)
{
    foreach ($schedules as $schedule) {
        $id_report_schedule = $schedule['id_report_schedule'];
        $period = $schedule['period'];
        switch ($period) {
            case 'now':
                $qry = "DELETE FROM %lms_report_schedule WHERE id_report_schedule = $id_report_schedule";
                sql_query($qry);
                $qry = "DELETE FROM %lms_report_schedule_recipient WHERE id_report_schedule = $id_report_schedule";
                sql_query($qry);
                break;
            default:
                $qry = "UPDATE %lms_report_schedule SET last_execution = '" . date('Y-m-d H:i:s') . "' WHERE id_report_schedule = $id_report_schedule";
                sql_query($qry);
                break;
        }
    }
}

//******************************************************************************

/**
 * Sends the reports whose daily, weekly, monthly or one shot schedule is due.
 *
 * @return array scheduler task result: success and message
 */
function process_scheduled_reports(): array
{
    $sent = 0;
    $report_persistence_days = Tangerine365\lib\Get::sett('report_persistence_days', 30);
    // above this size the report is sent as a link instead of an attachment (not set: 10 MB, as the queued runs)
    $report_max_email_size = (float) Tangerine365\lib\Get::sett('report_max_email_size_MB', 0) ?: 10;
    $report_store_folder = Tangerine365\lib\Get::sett('report_storage_folder', '/' . _folder_files_ . '/common/report/');
    $base_url = getCurrentDomain(null, true);

    $report_uuid_prefix = 'uuid';

    /**preg match remove eventually cron/ */
    $base_url = preg_replace('/\/cron\//', '', $base_url);

    require_once _base_ . '/lib/lib.upload.php';
    require_once _lms_ . '/lib/lib.reportqueue.php';

$mailer = Tangerine365\lib\Mailer\Tangerine365Mailer::getInstance();

    require_once _base_ . '/lib/lib.json.php';
    $json = new Services_JSON();

    $path = _files_ . '/tmp/';
    $qry = 'SELECT * FROM %lms_report_filter';
    $res = sql_query($qry);

    sl_open_fileoperations();

    $log_opened = false;

    // one run at a time per installation, as the report queue: the built-in scheduler and an OS cron
    // must not both send the same scheduled reports (the old port lock was off unless CRON_SOCKET_SEMAPHORES was set)
    /** @var resource|bool $lock_stream */
    $lock_stream = @fopen(sys_get_temp_dir() . '/tangerine_scheduled_reports_' . md5(_base_) . '.lock', 'c');
    if (!$lock_stream) {
        report_log('The scheduled report lock file could not be created: running without a lock');
        $lock_stream = true;
    } elseif (!flock($lock_stream, LOCK_EX | LOCK_NB)) {
        fclose($lock_stream);
        $lock_stream = false;
    }

    if ($lock_stream) {
        foreach ($res as $row) {
            $recipients_data = getReportRecipients($row['id_filter']);

            $recipients = $recipients_data['recipients'];

            if (count($recipients) > 0) {
                if (!$log_opened) {
                    report_log('STARTING REPORT EXECUTION ...');
                    $log_opened = true;
                }

                $schedules = $recipients_data['schedules'];

                $tmpfile = adaptFileName($row['filter_name']) . '.xlsx';
                $start_time = microtime(true);
                try {
                    // the same generation as the queued runs: the report's tenant, a real workbook, a clean file when empty
                    $details = getReportDetails($row['id_filter']);
                    $xlsx_content = $details ? generateReportContent('xls', $details) : false;
                    if ($xlsx_content === false || $xlsx_content === '') {
                        throw new RuntimeException('The report could not be generated.');
                    }
                    if (file_put_contents($path . $tmpfile, $xlsx_content) === false) {
                        throw new RuntimeException('The report file could not be written.');
                    }
                } catch (Throwable $e) {
                    // one failing report must not stop the other schedules; it counts as run and waits for its next turn,
                    // so it is not retried on every tick (a one-time schedule is dropped)
                    report_log($row['filter_name'] . ': Report generation failed: ' . $e->getMessage());
                    @unlink($path . $tmpfile);
                    update_schedules($schedules);
                    continue;
                }
                $execution_time_secs = round(microtime(true) - $start_time, 0);
                $execution_time_secs = ltrim(sprintf('%02dh%02dm%02ds', floor($execution_time_secs / 3600), floor(($execution_time_secs / 60) % 60), ($execution_time_secs % 60)), '0hm');
                if ($execution_time_secs == 's') {
                    $execution_time_secs = '0s';
                }
                report_log($row['filter_name'] . ': Report generated in ' . $execution_time_secs);

                // how many e-mails of this report were sent and how many failed (counted below, written to the audit log once)
                $sent_ok = 0;
                $sent_failed = 0;
                $sent_as = '';

                //Gets XLS size in MB
                clearstatcache($path . $tmpfile);
                $report_size = filesize($path . $tmpfile);

                $sentBefore = $sent;
                $attachment = $path . $tmpfile;
                $attachmentName = $row['filter_name'] . '.xlsx';

                //Checks if report should be sent by link or attachment
                $sent_as = $report_size > $report_max_email_size * 1048576 ? 'Link' : 'Attachment';
                if ($report_size > $report_max_email_size * 1048576) {
                    $abs_report_folder = _base_ . $report_store_folder;
                    $report_url = trim($base_url, '/') . "/$report_store_folder";

                    //Create report storage folder if not exists
                    if (!file_exists($abs_report_folder) || !is_dir($abs_report_folder)) {
                        if (!mkdir($abs_report_folder, '0777', true) && !is_dir($abs_report_folder)) {
                            throw new \RuntimeException(sprintf('Directory "%s" was not created', $abs_report_folder));
                        }
                    }

                    //Cleans report storage folder from expired reports
                    $now = time();
                    $uuid_folders = glob($abs_report_folder . "$report_uuid_prefix*");
                    foreach ($uuid_folders as $uuid_folder) {
                        if (is_dir($uuid_folder)) {
                            $uuid_folder_time = filemtime($uuid_folder);
                            $creation_time = $now - $uuid_folder_time;
                            if ($creation_time > $report_persistence_days * 24 * 60 * 60) {
                                $rm_result = recursive_delete_directory($uuid_folder);
                            }
                        }
                    }

                    //Computes an unique progressive ID and a token
                    $uuid = uniqid($report_uuid_prefix . time(), true);
                    $token = uniqid('', true);

                    //Computes report filename
                    $abs_report_folder .= "$uuid/$token/";
                    $report_url .= "$uuid/$token/";
                    if (!mkdir($abs_report_folder, 0777, true) && !is_dir($abs_report_folder)) {
                        throw new \RuntimeException(sprintf('Directory "%s" was not created', $abs_report_folder));
                    }

                    $async_report = $abs_report_folder . $tmpfile;
                    $report_url .= rawurlencode($tmpfile);

                    copy($path . $tmpfile, $async_report);

                    //Sends an email containing the report link
                    foreach ($recipients as $recipient) {
                        //Sends an email containing the report link

                        $subject = str_replace('[name]', $row['filter_name'], Lang::t('_SCHEDULED_REPORT_SUBJECT_', 'email', [], $recipient['language']));
                        $body = str_replace('[report_url]', $report_url, Lang::t('_SCHEDULED_REPORT_BODY_', 'email', [], $recipient['language']));
                        $body = str_replace('[report_persistence_days]', $report_persistence_days, $body);

                        $response = $mailer->SendMail([$recipient['email']], //sender
                            $subject, //recipients
                            $body, //subject
                            DomainHandler::getInstance()->getMailerField('sender_mail_system'), //body,
                            [],
                            [
                                MAIL_REPLYTO => DomainHandler::getInstance()->getMailerField('replyto_mail'),
                                MAIL_SENDER_ACLNAME => DomainHandler::getInstance()->getMailerField('sender_name_system'),
                            ]
                        );

                        if (!$response[$recipient['email']]) {
                            ++$sent_failed;
                            report_log($row['filter_name'] . ': Error while sending mail.' . $mailer->ErrorInfo);
                        } else {
                            ++$sent_ok;
                            report_log($row['filter_name'] . ': Mail sent to ' . implode(',', $recipient));

                            update_schedules($schedules);
                            ++$sent;

                            report_log($row['filter_name'] . ': Schedule info updated');
                        }
                    }
                } else {
                    foreach ($recipients as $recipient) {
                        $subject = str_replace('[name]', $row['filter_name'], Lang::t('_SCHEDULED_REPORT_SUBJECT_', 'email', [], $recipient['language']));

                        $mailer->Subject = $subject;
                        $body = date('Y-m-d H:i:s');

                        $response = $mailer->SendMail([$recipient['email']], //sender
                            $subject, //recipients
                            $body, //subject
                            DomainHandler::getInstance()->getMailerField('sender_mail_system'), //body
                            [$path . $tmpfile, $row['filter_name'] . '.xlsx'],
                            [
                                MAIL_REPLYTO => DomainHandler::getInstance()->getMailerField('replyto_mail'),
                                MAIL_SENDER_ACLNAME => DomainHandler::getInstance()->getMailerField('sender_name_system'),
                            ]
                        );

                        if (!$response[$recipient['email']]) {
                            ++$sent_failed;
                            report_log($row['filter_name'] . ': Error while sending mail.' . $mailer->ErrorInfo);
                        } else {
                            ++$sent_ok;
                            report_log($row['filter_name'] . ': Mail sent to ' . implode(',', $recipient));

                            update_schedules($schedules);
                            ++$sent;

                            report_log($row['filter_name'] . ': Schedule info updated');
                        }
                    }
                }

                if ($sent_ok + $sent_failed > 0) {
                    // never the addresses: how many, and how they were sent
                    report_audit_event('Report Schedule Run', $sent_failed === 0 ? 'Scheduled report sent by e-mail' : 'Scheduled report sent by e-mail, some e-mails failed', 'report.schedule_sent', 'report', $row['id_filter'], $row['filter_name'], $sent_ok > 0,
                        ['E-mails sent' => $sent_ok, 'E-mails failed' => $sent_failed ?: '', 'Sent as' => $sent_as, 'Run by' => 'Scheduler'], [], [],
                        $sent_ok === 0 ? \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED : ($sent_failed > 0 ? \Tangerine365\lib\Audit\AuditLog::RESULT_PARTIAL : \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS), 'scheduler');
                }

                // built but no email went out (mail server down): the schedule is retried on the next tick
                if ($sent === $sentBefore) {
                    report_log($row['filter_name'] . ': The report was generated but could not be emailed');
                }

                //delete temp file
                unlink($path . $tmpfile . '');
            }
        }
    } else {
        report_log('There is an active lock, execution aborted');
    }
    sl_close_fileoperations();

    //Removes lock, if set
    if (is_resource($lock_stream)) {
        flock($lock_stream, LOCK_UN);
        fclose($lock_stream);
    }

    if (!$lock_stream) {
        return ['success' => true, 'message' => 'There is an active lock, execution skipped'];
    }

    return ['success' => true, 'message' => $sent . ' scheduled report(s) sent'];
}

if ($report_cron_standalone) {
    process_scheduled_reports();

    // finalize
    Boot::finalize();
}
