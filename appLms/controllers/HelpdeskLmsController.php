<?php

use FormaLms\lib\Domain\DomainHandler;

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

defined('IN_FORMA') or exit('Direct access is forbidden.');

ini_set('display_errors', 0);

class HelpdeskLmsController extends LmsController
{
    public function show()
    {
        $sender = DomainHandler::getInstance()->getMailerField('helper_desk_mail') ?? DomainHandler::getInstance()->getMailerField('sender_mail_system');
        $sender_name = DomainHandler::getInstance()->getMailerField('helper_desk_name') ?? DomainHandler::getInstance()->getMailerField('sender_name_system');
        $prefix_subj = DomainHandler::getInstance()->getMailerField('helper_desk_subject');
        $ccn = FormaLms\lib\Get::sett('send_ccn_for_system_emails');

        $sendto   = filter_input(INPUT_POST, 'sendto', FILTER_VALIDATE_EMAIL);
        $usermail = filter_input(INPUT_POST, 'email', FILTER_VALIDATE_EMAIL);
        $username = trim(strip_tags($_POST['username'] ?? ''));
        $telefono = trim(strip_tags($_POST['telefono'] ?? ''));
        $oggetto  = trim(str_replace(["\r", "\n"], '', $_POST['oggetto'] ?? ''));
        $content  = nl2br(htmlspecialchars($_POST['msg'] ?? '', ENT_QUOTES, 'UTF-8'));
        $copia    = ($_POST['send_cc'] ?? '') === 'on';
        $priorita = ($_POST['priorita'] ?? '') === 'on';
        $help_req_resolution = trim(strip_tags($_POST['help_req_resolution'] ?? ''));


        $subject = $prefix_subj ? '[' . $prefix_subj . '] ' . $oggetto : $oggetto;

        $headers = "From: \"$sender_name\" <{$sender}>\r\n";

        $headers .= "MIME-Version: 1.0\r\n";
        $headers .= "Content-Type: text/html;charset=utf-8 \r\n";
        if ($copia) {
            $headers .= 'Cc: ' . $usermail . "\r\n";
        }
        $headers .= 'Ccn: ' . $ccn . "\r\n";
        if (!$priorita) {
            //SET EMAIL PRIORITY
            $headers .= "X-Priority: 1 (Highest)\n";
            $headers .= "X-MSMail-Priority: High\n";
            $headers .= "Importance: High\n";
        }

        $br_char = '<br>';

        $msg = "<h2 style='font-weight:bold;border-bottom:1px dotted #ccc;'>" . $sender_name . "</h2>\r\n";
        $msg .= '<p><strong>' . Lang::t('_USER', 'standard') . ':</strong> ' . $username . "</p>\r\n";
        $msg .= '<p><strong>' . Lang::t('_EMAIL', 'menu') . ':</strong> ' . $usermail . "</p>\r\n";
        if ($telefono) {
            $msg .= '<p><strong>' . Lang::t('_PHONE', 'classroom') . ':</strong> ' . $telefono . "</p>\r\n";
        }
        $msg .= '<p><strong>' . Lang::t('_TEXTOF', 'menu') . ':</strong> ' . $content . "</p>\r\n";

        $id_course = $this->session->get('idCourse');
        if ($id_course) {
            $sql = "SELECT c.code, c.name FROM %lms_course AS c WHERE c.idCourse = $id_course";
            $query = sql_query($sql);

            if ($row = sql_fetch_object($query)) {
                $msg .= '<p><strong>' . Lang::t('_COURSE', 'standard') . ':</strong> [' . $row->code . '] - ' . $row->name . "</p>\r\n";
            }
        }

        $msg .= $br_char . '---------- CLIENT INFO -----------' . $br_char;
        $msg .= 'USER AGENT: ' . $_SERVER['HTTP_USER_AGENT'] . $br_char;
        $msg .= 'RESOLUTION: ' . $help_req_resolution . $br_char;


        $mailer = FormaLms\lib\Mailer\FormaMailer::getInstance();
        $mailer->addReplyTo(strip_tags($usermail));

        if ($mailer->SendMail([$sendto], $subject, $msg, $sender, [], [MAIL_HEADERS => $headers])) {
            // Auto-reply to the user
            $auto_reply_subject = "Support Request Received";
            $auto_reply_message = "<p>Dear $username,</p>";
            $auto_reply_message .= "<p>Thank you for reaching out to our support team. <br>We have received your request and will get back to you as soon as possible.</p>";
            $auto_reply_message .= "<p>Best regards,<br>$sender_name</p>";

            $auto_reply_headers = "From: \"$sender_name\" <$sender>\r\n";
            $auto_reply_headers .= "MIME-Version: 1.0\r\n";
            $auto_reply_headers .= "Content-Type: text/html;charset=utf-8 \r\n";

            $mailer->SendMail([$usermail], $auto_reply_subject, $auto_reply_message, $sender, [], [MAIL_HEADERS => $auto_reply_headers]);

            echo 'true';
        } else {
            echo Lang::t('_NO_EMAIL_CONFIG', 'standard');
        }
        exit();
    }
}
