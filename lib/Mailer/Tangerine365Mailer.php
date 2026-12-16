<?php

namespace Tangerine365\lib\Mailer;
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

use Tangerine365\lib\Helpers\HelperTool;
use Tangerine365\lib\Mailer\Handlers\MailTemplateHandler;
use \PHPMailer\PHPMailer\PHPMailer;
use Tangerine365\lib\Mailer\Handlers\SmtpHandler;
use Tangerine365\lib\Mailer\Handlers\ApiHandler;
use Tangerine365\lib\Get;

require_once _base_ . '/lib/lib.aclmanager.php';
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

//require_once(_base_.'/addons/phpmailer/language/phpmailer.lang-en.php'); // not need for phpmailer 5.2.

//property name: multisending mode
define('MAIL_MULTIMODE', 'multimode');
//multisending properties
define('MAIL_SINGLE', 'single');
define('MAIL_CC', 'cc');
define('MAIL_BCC', 'bcc');

define('MAIL_RECIPIENTSCC', 'recipientscc');
define('MAIL_RECIPIENTSBCC', 'recipientsbcc');

define('MAIL_WORDWRAP', 'wordwrap');
define('MAIL_CHARSET', 'charset');
define('MAIL_HTML', 'is_html');

//property name: use or not acl names (taken from DB, slower if used)
define('MAIL_SENDER_ACLNAME', 'use_sender_aclname');
define('MAIL_RECIPIENT_ACLNAME', 'use_recipient_aclname');
define('MAIL_REPLYTO_ACLNAME', 'use_replyto_aclname');

//property name: reply to parameters
define('MAIL_REPLYTO', 'replyto');

define('MAIL_HEADERS', 'headers');

//skip the send_cc/send_ccn_for_system_emails copies: for emails that carry a personal code
define('MAIL_NO_SYSTEM_COPIES', 'no_system_copies');

//specify if class properties should be reset after sending
define('MAIL_RESET', 'reset');

class Tangerine365Mailer extends PHPMailer
{
    /** @var Tangerine365Mailer */

    private static $instance = null;

    private \Tangerine365ACLManager $aclManager;

    //default config for phpmailer, to set any time we send a mail, except for user-defined params
    private array $config;

    private string $mailTemplate = 'mail.html.twig';

    private $mailConfigId = null;

    protected ?SmtpHandler $handler = null;

    //the constructor
    public function __construct($mailConfigId = null, $templateName = null)
    {
        $this->aclManager = new \Tangerine365ACLManager();
        $this->mailConfigId = $mailConfigId;

        $this->config = [
            MAIL_MULTIMODE => MAIL_SINGLE,
            MAIL_RECIPIENT_ACLNAME => false,
            MAIL_REPLYTO_ACLNAME => false,
            MAIL_HTML => true,
            MAIL_WORDWRAP => 0,
            MAIL_CHARSET => 'Utf-8',
        ];
        //set initial default value
        $this->ResetToDefault();
        $this->addDefaultMailPaths($templateName);
        $this->handleSmtp($mailConfigId);
        parent::__construct();
    }

    /**
     * @return Tangerine365Mailer|mixed
     */
    public static function getInstance()
    {
        if (self::$instance === null) {
            self::$instance = new Tangerine365Mailer();
        }

        return self::$instance;
    }


    public function getFieldByKey($key)
    {
        $this->handler = new SmtpHandler($this->mailConfigId);

        $method = 'get' . ucfirst(HelperTool::snakeToCamelCase($key));
        if (method_exists($this->handler, ucfirst($method))) {
            return $this->handler->$method();
        }

        throw new \Exception("Undefined Mailer field");
    }

    public function setMailTemplate(string $mailTemplate): void
    {
        $this->mailTemplate = $mailTemplate;
    }

    public function handleSmtp(?int $mailConfigId): self
    {
        $this->handler = new SmtpHandler($mailConfigId);
        return $this;
    }

    public function getHandler()
    {
        return $this->handler;
    }

    private function addDefaultMailPaths($templateName)
    {
        $templatePath = $templateName ?? getTemplate();
        $defaultPaths = [
            _adm_ . '/views/mail',
            _lms_ . '/views/mail',
            _lms_ . '/admin/views/mail',
            _templates_ . '/' . $templatePath . '/layout/mail',
        ];


        if ($templatePath !== 'standard') {
            $defaultPaths[] = _templates_ . '/standard/layout/mail';
        }


        foreach ($defaultPaths as $path) {
            if (file_exists($path)) {
                \Tangerine365\appCore\Template\TwigManager::getInstance()->addPathInLoader($path);
            }
        }
    }

    //convert html into plain txt in utf-8 avoiding the bug
    private function ConvertToPlain_UTF8(&$html)
    {
        $allowedProtocols = ['http', 'https', 'ftp', 'mailto', 'color', 'background-color'];

        $config = \HTMLPurifier_Config::createDefault();
        $allowed_elements = [];
        $allowed_attributes = [];

        $config->set('HTML.AllowedElements', $allowed_elements);
        $config->set('HTML.AllowedAttributes', $allowed_attributes);
        if ($allowedProtocols !== null) {
            $config->set('URI.AllowedSchemes', $allowedProtocols);
        }
        $purifier = new \HTMLPurifier($config);
        $res = $purifier->purify($html);

        $res = str_replace('&amp;', '&', $res);

        return $res;
    }

    //restore default configuration after sending mail
    public function ResetToDefault()
    {
        $this->From = '';
        $this->FromName = '';
        $this->CharSet = $this->config[MAIL_CHARSET];
        $this->WordWrap = $this->config[MAIL_WORDWRAP];
        $this->IsHTML($this->config[MAIL_HTML]);
        $this->Subject = '';
        $this->Body = '';
        $this->AltBody = '';
        $this->msgHTML('');

        $this->ClearAddresses();
        $this->ClearCCs();
        $this->ClearBCCs();
        $this->ClearReplyTos();
        $this->ClearAllRecipients();
        $this->ClearAttachments();
        $this->ClearCustomHeaders();
    }

    /**
     * @return array|false
     *
     * @throws \PHPMailer\PHPMailer\Exception
     */
    public function SendMail(array $recipients, string $subject, string $body, ?string $sender = null, array $attachments = [], array $params = [], bool $queue = true)
    {
        $output = [];
        $driver = $this->getMailDriver();

        $pg = new \PluginManager('email');
        if ($queue && $pg::is_plugin_active("EmailQueue")) {
            $queueData = [
                'recipients' => $recipients,
                'sender' => $sender ?: $this->handler->getSenderMailSystem(),
                'subject' => $subject,
                'body' => $body,
                'attachments' => $attachments,
                'params' => $params,
            ];

            $pg->run_plugin('EmailQueue', 'queue', [$queueData]);

            return true;
        }


        if (\Tangerine365\lib\Get::cfg('demo_mode')) {
            $this->ResetToDefault();

            return false;
        }

        $params = array_merge($this->config, $params);

        // Auto switch to BCC if multiple recipients and SMTP driver
        if (
            count($recipients) > 1 &&
            $params[MAIL_MULTIMODE] === MAIL_SINGLE &&
            $driver !== 'api'
        ) {
            $params[MAIL_MULTIMODE] = MAIL_BCC;
        }

        //check each time because global configuration may have changed since last call
        if ($this->handler->isActive()) {
            $this->IsSMTP();
            $this->Hostname = $this->handler->getHost();
            $this->Host = $this->handler->getHost();
            if (!empty($this->handler->getPort())) {
                $this->Port = $this->handler->getPort();
            }
            $smtp_user = $this->handler->getUser();
            if (!empty($smtp_user)) {
                $this->Username = $smtp_user;
                $this->Password = $this->handler->getPassword();
                $this->SMTPAuth = true;
            } else {
                $this->SMTPAuth = false;
            }

            $this->Timeout = 30;
            $this->SMTPKeepAlive = false;
            $this->getSMTPInstance()->Timelimit = 10;

            $this->SMTPSecure = $this->handler->getSecure();    // secure: '' , 'ssl', 'tls'
            $this->SMTPAutoTLS = $this->handler->isAutoTls();
            $this->SMTPDebug = $this->handler->getDebug();    // debug level 0,1,2,3,...

            // Add To in mail header SMTP
            $this->SMTPOptions = [
                'ssl' => [
                    'verify_peer' => false,
                    'verify_peer_name' => false,
                    'allow_self_signed' => true
                ],
                'tls' => [
                    'verify_peer' => false,
                    'verify_peer_name' => false,
                    'allow_self_signed' => true
                ],
            ];
        } else {
            $this->IsMail();
        }

        //configure sending address
        //----------------------------------------------------------------------------
        $this->From = $sender ?: $this->handler->getSenderMailSystem();
        if (array_key_exists(MAIL_SENDER_ACLNAME, $params)) {
            $temp = $this->aclManager->getUserByEmail($sender);
            $this->FromName = $params[MAIL_SENDER_ACLNAME] !== true ? $params[MAIL_SENDER_ACLNAME] : $temp[ACL_INFO_FIRSTNAME] . ' ' . $temp[ACL_INFO_LASTNAME];
        }
        //----------------------------------------------------------------------------

        //configure attachments
        //----------------------------------------------------------------------------
        if (count($attachments) > 0) {
            foreach ($attachments as $value) {
                //maybe check if file exists, if necessary ...
                $this->addAttachment($value);
            }
        }

        //----------------------------------------------------------------------------

        //configure replyto(s)
        //----------------------------------------------------------------------------
        $replyTo = [];
        if (isset($params[MAIL_REPLYTO])) {
            //retrieve replyto(s) from params
            if (is_string($params[MAIL_REPLYTO])) {
                $replyTo[] = $params[MAIL_REPLYTO];
            } elseif (is_array($params[MAIL_REPLYTO])) {
                foreach ($params[MAIL_REPLYTO] as $value) {
                    $replyTo[] = $value;
                }
            }
        }
        foreach ($replyTo as $value) {
            if ($params[MAIL_REPLYTO_ACLNAME]) {
                $temp = $this->aclManager->getUserByEmail($value);
                $this->AddReplyTo($value, $temp[ACL_INFO_FIRSTNAME] . ' ' . $temp[ACL_INFO_LASTNAME]);
            } else {
                $this->AddReplyTo($value);
            }
        }
        //----------------------------------------------------------------------------

        if (isset($params[MAIL_CHARSET])) {
            $this->CharSet = $params[MAIL_CHARSET];
        }

        if (isset($params[MAIL_WORDWRAP])) {
            $this->WordWrap = $params[MAIL_WORDWRAP];
        }

        if (isset($params[MAIL_HTML])) {
            $this->IsHTML($params[MAIL_HTML]);
        }

        $this->Subject = $subject;
        $site_url = Get::site_url();
        $mail_footer = '';
        $mailTemplateHandler = new MailTemplateHandler();
        $mail_footer = $mailTemplateHandler->getTemplate("_EMAIL_FOOTER", 'body');
        $body = replaceButtonPlaceholders($body);

        // 1Gov mail carries the 1Gov logo and colours whoever triggers it. use1GovBranding() looks for the portal's
        // X-Source-System header, which API calls (Gov PMS) and cron jobs do not have, so they got the Tangerine logo.
        $sourceSystem = $_SERVER['HTTP_X_SOURCE_SYSTEM'] ?? null;
        if ($driver === 'api') {
            $_SERVER['HTTP_X_SOURCE_SYSTEM'] = '1Gov';
        }

        if (isset($params[MAIL_HTML])) {
            $eventResponse = \Events::trigger(
                'core.mail.template.rendering',
                [
                    'layout' => $this->mailTemplate,
                    'layoutPath' => '',
                    'subject' => $subject,
                    'body' => $body,
                    'otherParams' => [],
                    'site_url' => $site_url,
                    'footer' => $mail_footer
                ]
            );

            try {
                if (!empty($eventResponse['path'])) {
                    \Tangerine365\appCore\Template\TwigManager::getInstance()->addPathInLoader($eventResponse['layoutPath']);
                }

                $html = \Tangerine365\appCore\Template\TwigManager::getInstance()->render(
                    $eventResponse['layout'],
                    [
                        'subject' => $eventResponse['subject'],
                        'body' => $eventResponse['body'],
                        'otherParams' => $eventResponse['otherParams'],
                        'site_url' => $site_url,
                        'footer' => $mail_footer
                    ]
                );
            } catch (\Exception $exception) {
                $html = $body;
            }

            $eventResponse = \Events::trigger(
                'core.mail.template.rendered',
                [
                    'html' => $html,
                    'subject' => $subject,
                    'body' => $body,
                    'otherParams' => $eventResponse['otherParams'],
                    'site_url' => $site_url,
                    'footer' => $mail_footer
                ]
            );

            $this->msgHTML($eventResponse['html']);
        } else {
            $this->Body = $body;
            $this->AltBody = $this->ConvertToPlain_UTF8($body);
        }

        if ($sourceSystem === null) {
            unset($_SERVER['HTTP_X_SOURCE_SYSTEM']);
        } else {
            $_SERVER['HTTP_X_SOURCE_SYSTEM'] = $sourceSystem;
        }

        // MAIL_RECIPIENTSCC
        if (isset($params[MAIL_RECIPIENTSCC]) && $params[MAIL_RECIPIENTSCC] != '') {
            $arr_mail_recipientscc = explode(' ', $params[MAIL_RECIPIENTSCC]);
            foreach ($arr_mail_recipientscc as $user_mail_recipientscc) {
                try {
                    $this->addCC($user_mail_recipientscc);
                } catch (\PHPMailer\PHPMailer\Exception $e) {
                }
            }
        }

        // MAIL_RECIPIENTSBCC
        if (isset($params[MAIL_RECIPIENTSBCC]) && $params[MAIL_RECIPIENTSBCC] != '') {
            $arr_mail_recipientsbcc = explode(' ', $params[MAIL_RECIPIENTSBCC]);
            foreach ($arr_mail_recipientsbcc as $user_mail_recipientsbcc) {
                try {
                    $this->addBCC($user_mail_recipientsbcc);
                } catch (\PHPMailer\PHPMailer\Exception $e) {
                }
            }
        }

        // if(Tangerine365\lib\Get::sett('send_cc_for_system_emails', '') !== '' && filter_var(Tangerine365\lib\Get::sett('send_cc_for_system_emails'), FILTER_VALIDATE_EMAIL) !== false){
        $systemCopies = empty($params[MAIL_NO_SYSTEM_COPIES]);
        if ($systemCopies && \Tangerine365\lib\Get::sett('send_cc_for_system_emails', '') !== '') {
            $arr_cc_for_system_emails = $this->getEmailListFromString(\Tangerine365\lib\Get::sett('send_cc_for_system_emails'));
            foreach ($arr_cc_for_system_emails as $user_cc_for_system_emails) {
                try {
                    $this->addCC($user_cc_for_system_emails);
                } catch (\PHPMailer\PHPMailer\Exception $e) {
                }
            }
        }

        if ($systemCopies && \Tangerine365\lib\Get::sett('send_ccn_for_system_emails', '') !== '') {
            $arr_ccn_for_system_emails = $this->getEmailListFromString(\Tangerine365\lib\Get::sett('send_ccn_for_system_emails'));
            foreach ($arr_ccn_for_system_emails as $user_ccn_for_system_emails) {
                try {
                    $this->addBCC($user_ccn_for_system_emails);
                } catch (\PHPMailer\PHPMailer\Exception $e) {
                }
            }
        }
        //----------------------------------------------------------------------------

        $isBulkBcc = ($driver !== 'api' && $params[MAIL_MULTIMODE] == MAIL_BCC);

        if ($isBulkBcc) {

            // Add all BCC recipients
            foreach ($recipients as $recipient) {
                if ($params[MAIL_RECIPIENT_ACLNAME]) {
                    $temp = $this->aclManager->getUserByEmail($recipient);
                    $name = $temp[ACL_INFO_FIRSTNAME] . ' ' . $temp[ACL_INFO_LASTNAME];
                } else {
                    $name = $recipient;
                }

                $this->addBCC($recipient, $name);
            }

            try {
                $sent = $this->send();
            } catch (\PHPMailer\PHPMailer\Exception $e) {
                $sent = false;
                $errorMessage = $e->getMessage();

                // System log only once
                \Events::trigger('core.logger.systemlog', [
                    'action' => 'MAILER ERROR',
                    'details' => "Bulk email sending failed<br>" .
                        "Subject: " . $this->Subject . "<br>" .
                        "From: " . $this->From . "<br>" .
                        "Error: " . $errorMessage . "<br>",
                    'page_url' => $_SERVER['HTTP_REFERER'] ?? '',
                    'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 3), // never the mailer object: it holds the body and SMTP password
                    'exception' => $e
                ]);
            }

            // Log per recipient
            foreach ($recipients as $recipient) {

                $emailData = [
                    'recipient' => $recipient,
                    'sender' => $this->From,
                    'subject' => $subject,
                    'body' => $body,
                    'extra' => ['attachments' => $attachments, 'params' => $params],
                    'sent_at' => date('Y-m-d H:i:s'),
                    'status' => $sent ? 'success' : 'failed',
                    'error_message' => $sent ? '' : ($errorMessage ?? 'Bulk send failed')
                ];

                \Events::trigger('core.emaillogger.log', $emailData);

                if (!$sent) {
                    \Events::trigger('core.failmailslogger.log', [
                        'mail_data' => json_encode($emailData),
                        'failure_reason' => $emailData['error_message']
                    ]);
                }

                $output[$recipient] = $sent;
            }

        }
        else {

            // SINGLE / CC / API LOOP
            foreach ($recipients as $recipient) {
                if ($params[MAIL_RECIPIENT_ACLNAME]) {
                    $temp = $this->aclManager->getUserByEmail($recipient);
                    $name = $temp[ACL_INFO_FIRSTNAME] . ' ' . $temp[ACL_INFO_LASTNAME];
                } else {
                    $name = $recipient;
                }

                $sent = false;
                $errorMessage = '';

                try {

                    switch ($params[MAIL_MULTIMODE]) {
                        case MAIL_CC:
                            $this->addCC($recipient, $name);
                            break;
                        case MAIL_BCC:
                            $this->addBCC($recipient, $name);
                            break;
                        default:
                            $this->addAddress($recipient, $name);
                            break;
                    }

                    if ($driver === 'api') {
                        $sent = $this->sendViaApi($recipient, $subject, $body, $sender, $attachments);
                    } else {
                        $sent = $this->send();
                    }

                    if (!$sent) {
                        throw new \PHPMailer\PHPMailer\Exception($this->ErrorInfo);
                    }

                } catch (\PHPMailer\PHPMailer\Exception $e) {

                    $sent = false;
                    $errorMessage = $e->getMessage();

                    \Events::trigger('core.logger.systemlog', [
                        'action' => 'MAILER ERROR',
                        'details' => "An error occurred while sending email to: $recipient<br>" .
                            "Subject: " . $this->Subject . "<br>" .
                            "From: " . $this->From . "<br>" .
                            "Error: " . $errorMessage . "<br>",
                        'page_url' => $_SERVER['HTTP_REFERER'] ?? '',
                        'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 3), // never the mailer object: it holds the body and SMTP password
                        'exception' => $e
                    ]);
                }

                // Email log
                $emailData = [
                    'recipient' => $recipient,
                    'sender' => $this->From,
                    'subject' => $subject,
                    'body' => $body,
                    'extra' => ['attachments' => $attachments, 'params' => $params],
                    'sent_at' => date('Y-m-d H:i:s'),
                    'status' => $sent ? 'success' : 'failed',
                    'error_message' => $errorMessage
                ];

                \Events::trigger('core.emaillogger.log', $emailData);

                if (!$sent) {
                    \Events::trigger('core.failmailslogger.log', [
                        'mail_data' => json_encode($emailData),
                        'failure_reason' => $errorMessage
                    ]);
                }

                $output[$recipient] = $sent;
                $this->ClearAddresses();
            }
        }

        //reset the class
        $this->ResetToDefault();

        return $output;
    }

    /**
     * @return array|false
     *
     * @throws \PHPMailer\PHPMailer\Exception
     */
    public function testMail(array $recipients)
    {

        $sender = null;
        $subject = \Lang::t('_TESTMAIL_SUBJECT', 'mailconfig');
        $body = \Lang::t('_TESTMAIL_BODY', 'mailconfig');
        $body = replaceButtonPlaceholders($body);
        return $this->SendMail($recipients, $subject, $body, $sender);
    }


    private function getEmailListFromString($emails)
    {
        $delimiters = [' ', ',', '|'];

        $emails = str_replace($delimiters, $delimiters[0], $emails); // 'foo. bar. baz.'

        $emailsArray = explode($delimiters[0], $emails);
        if (is_array($emailsArray) && count($emailsArray) > 1) {
            return $emailsArray;
        }

        return $emailsArray ?: [];
    }

    private function getMailDriver()
    {
        return ApiHandler::resolveDriver(function_exists('is1Gov') && is1Gov(), \Tangerine365\lib\Get::cfg('mail_driver', 'smtp'));
    }

    private function sendViaApi($recipient, $subject, $body, $sender = null, $attachments = [])
    {
        $api = new ApiHandler(
            \Tangerine365\lib\Get::cfg('mail_api_url', ''),
            \Tangerine365\lib\Get::cfg('mail_api_sender', '')
        );
        // send the rendered message (template + footer), same content SMTP delivers
        $error = $api->send($recipient, $subject, $this->Body ?: $body, $attachments);
        $this->ErrorInfo = (string) $error;

        return $error === null;
    }
}
