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

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

ini_set('display_errors', 0);

class HelpdeskLmsController extends LmsController
{
    public function show()
    {
        refuseSupportFormOn1Gov();

        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        if (!$user->isLoggedIn()) {
            http_response_code(403);
            echo 'Please log in to contact the help desk';
            exit();
        }

        $sender = DomainHandler::getInstance()->getMailerField('helper_desk_mail') ?? DomainHandler::getInstance()->getMailerField('sender_mail_system');
        $sender_name = DomainHandler::getInstance()->getMailerField('helper_desk_name') ?? DomainHandler::getInstance()->getMailerField('sender_name_system');
        $prefix_subj = DomainHandler::getInstance()->getMailerField('helper_desk_subject');
        $ccn = Tangerine365\lib\Get::sett('send_ccn_for_system_emails');

        // never from the request: the form could otherwise be used to email anyone from this domain
        $sendto   = filter_var(trim((string) DomainHandler::getInstance()->getMailerField('helper_desk_mail')), FILTER_VALIDATE_EMAIL);
        $usermail = filter_var(trim((string) $user->getEmail()), FILTER_VALIDATE_EMAIL);
        $username = htmlspecialchars(\Tangerine365\lib\Tangerine365::getAclManager()->relativeId($user->getUserId()), ENT_QUOTES, 'UTF-8');
        $telefono = trim(strip_tags($_POST['telefono'] ?? ''));
        $oggetto  = trim(str_replace(["\r", "\n"], '', $_POST['oggetto'] ?? ''));
        $content  = nl2br(htmlspecialchars($_POST['msg'] ?? '', ENT_QUOTES, 'UTF-8'));
        $copia    = ($_POST['send_cc'] ?? '') === 'on';
        $priorita = ($_POST['priorita'] ?? '') === 'on';
        $help_req_resolution = trim(strip_tags($_POST['help_req_resolution'] ?? ''));

        $fields = [['telefono', 'phone', 'Phone number'], ['oggetto', 'plain_text', 'Subject'], ['msg', 'plain_text', 'Text']];
        foreach ($fields as [$field, $kind, $label]) {
            if (!Validator::isValidField($_POST[$field] ?? '', $kind)) {
                echo Validator::fieldError($label, $kind);
                exit();
            }
        }

        $error = Validator::supportRequestError(['Subject' => $oggetto, 'Message' => $_POST['msg'] ?? '']);
        if ($error !== null) {
            echo $error;
            exit();
        }
        if (!$sendto) {
            echo Lang::t('_NO_HELP_DESK', 'customer_help');
            exit();
        }


        $subject = $prefix_subj ? '[' . $prefix_subj . '] ' . $oggetto : $oggetto;

        $headers = "From: \"$sender_name\" <{$sender}>\r\n";

        $headers .= "MIME-Version: 1.0\r\n";
        $headers .= "Content-Type: text/html;charset=utf-8 \r\n";
        if ($copia && $usermail) {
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


        $attachments = [];
        $temp_files = [];

        if (isset($_FILES['screenshots']) && is_array($_FILES['screenshots']['name'])) {
            $num_files = count($_FILES['screenshots']['name']);
            for ($i = 0; $i < $num_files; $i++) {
                if ($_FILES['screenshots']['error'][$i] === UPLOAD_ERR_OK) {
                    $tmp_name = $_FILES['screenshots']['tmp_name'][$i];
                    $original_name = basename($_FILES['screenshots']['name'][$i]);
                    
                    $ext = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));
                    $allowed_exts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
                    
                    // the browser-sent type is not trusted: the content itself must be an image
                    if (in_array($ext, $allowed_exts) && Validator::uploadRejection($tmp_name, $original_name) === null) {
                        $sanitized_name = preg_replace('/[^a-zA-Z0-9_\-\.]/', '', $original_name);
                        $temp_dir = _files_ . '/tmp';
                        if (!is_dir($temp_dir)) {
                            @mkdir($temp_dir, 0777, true);
                        }
                        
                        $temp_path = $temp_dir . '/' . uniqid('helpdesk_', true) . '_' . $sanitized_name;
                        
                        if (@move_uploaded_file($tmp_name, $temp_path)) {
                            $attachments[] = $temp_path;
                            $temp_files[] = $temp_path;
                        }
                    }
                }
            }
        }

        $mailer = Tangerine365\lib\Mailer\Tangerine365Mailer::getInstance();
        if ($usermail) {
            $mailer->addReplyTo($usermail);
        }

        // SendMail returns [recipient => sent], so a failed send is still a non-empty array
        $mail_success = (bool) array_filter((array) $mailer->SendMail([$sendto], $subject, $msg, $sender, $attachments, [MAIL_HEADERS => $headers]));

        // Clean up temporary files
        foreach ($temp_files as $file) {
            if (is_file($file)) {
                \Tangerine365\lib\Helpers\SafeFile::delete($file);
            }
        }

        \Tangerine365\lib\Audit\AuditLog::record('Helpdesk Request Sent', [
            'summary' => $mail_success ? 'Helpdesk support request sent' : 'Helpdesk support request could not be sent',
            'event_type' => 'helpdesk.request_sent',
            'category' => 'support',
            'result' => $mail_success ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
            'resource' => \Tangerine365\lib\Audit\AuditLog::user(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt()),
            'related' => array_filter([\Tangerine365\lib\Audit\AuditLog::currentCourse()]),
            'related_label' => 'Course',
            'context' => ['Subject' => $oggetto, 'Attachments' => count($attachments)],
        ]);

        if ($mail_success) {
            // Auto-reply to the user
            $auto_reply_subject = "Support Request Received";
            $auto_reply_message = "<p>Dear $username,</p>";
            $auto_reply_message .= "<p>Thank you for reaching out to our support team. <br>We have received your request and will get back to you as soon as possible.</p>";
            $auto_reply_message .= "<p>Best regards,<br>$sender_name</p>";

            $auto_reply_headers = "From: \"$sender_name\" <$sender>\r\n";
            $auto_reply_headers .= "MIME-Version: 1.0\r\n";
            $auto_reply_headers .= "Content-Type: text/html;charset=utf-8 \r\n";

            if ($usermail) {
                $mailer->SendMail([$usermail], $auto_reply_subject, $auto_reply_message, $sender, [], [MAIL_HEADERS => $auto_reply_headers]);
            }

            echo 'true';
        } else {
            echo Lang::t('_NO_EMAIL_CONFIG', 'standard');
        }
        exit();
    }
}
