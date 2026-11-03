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

define('TIME_BEFORE_REACTIVE', 10 * 60); // reactive after 10 minutes

class HomepageAdm extends Model
{
    protected $authentication;
    protected $user_manager;
    protected $options;

    public function __construct()
    {
        $this->authentication = new AuthenticationManager();
        $this->user_manager = new UserManager();
        $this->options = new UserManagerOption();
        parent::__construct();
    }

    public function getLoginGUI()
    {
        $redirect = '';
        $loginRedirect = Tangerine365\lib\Get::req('login_redirect', DOTY_URL, null);
        if (!empty($loginRedirect)) {
            $loginRedirect = html_entity_decode($loginRedirect, ENT_QUOTES, 'UTF-8');
            $redirect = '&login_redirect=' . urlencode($loginRedirect);
        }

        return $this->authentication->getLoginGUI($redirect);
    }

    public function login($plugin)
    {
        return $this->authentication->login($plugin);
    }

    public function saveUser($user)
    {
        return $this->authentication->saveUser($user);
    }

    public function checkBrute()
    {
        $max_login_attempts = $this->options->getOption('max_log_attempt');

        if (!$max_login_attempts) {
            return false;
        }

        $time_before_reactive = TIME_BEFORE_REACTIVE;

        $last_attempt = $this->user_manager->getLastAttemptTime();
        $actual_attempts = $this->user_manager->getAttemptNumber();

        $now = time();

        $wait_for = 0;

        if ($actual_attempts > $max_login_attempts) {
            if (($last_attempt + $time_before_reactive) > $now) {
                $wait_for = (int) ((($last_attempt + $time_before_reactive) - $now) / 60);

                return [
                    'max_login_attempt' => $max_login_attempts,
                    'wait_for' => $wait_for,
                ];
            } else {
                $this->user_manager->resetAttemptNumber();
            }
        }

        return false;
    }

    public function isSelfRegistrationActive()
    {
        $registration_type = $this->options->getOption('register_type');

        $active_types = ['self', 'self_optin', 'moderate'];

        return in_array($registration_type, $active_types);
    }

    public function getRegisterForm()
    {
        return $this->user_manager->getRegister(Tangerine365\lib\Get::rel_path('base') . '/index.php?r=' . _signup_);
    }

    public function getConfirmRegister()
    {
        return $this->user_manager->confirmRegister();
    }

    public function getExternalPages()
    {
        $query = ' SELECT idPages, title'
            . ' FROM %lms_webpages'
            . " WHERE publish = '1'"
            . "     AND in_home='0'"
            . "     AND language = '" . Lang::get() . "'"
            . ' ORDER BY sequence ';
        $r = sql_query($query);

        $external_pages = [];
        while (list($id_page, $title) = sql_fetch_row($r)) {
            $external_pages[$id_page] = $title;
        }

        return $external_pages;
    }

    public function sendLostUserId($email)
    {
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $user_info = $acl_man->getUserByEmail($email);

        if (!$user_info) {
            return USER_NOT_FOUND;
        }

        $reg_code = null;
        $uma = new UsermanagementAdm();
        $nodes = $uma->getUserFolders($user_info[ACL_INFO_IDST]);
        if ($nodes) {
            $idst_oc = array_keys($nodes)[0];

            $query = sql_query("SELECT idOrg FROM %adm_org_chart_tree WHERE idst_oc = $idst_oc LIMIT 1");
            if ($query) {
                $reg_code = sql_fetch_object($query)->idOrg;
            }
        }

        $sender = DomainHandler::getInstance()->getMailerField('sender_mail_system');
        $recipients = $user_info[ACL_INFO_EMAIL];
        $subject = Lang::t('_LOST_USERID_TITLE', 'register', [], $acl_man->getSettingValueOfUsers('ui.language', [$user_info[ACL_INFO_IDST]])[$user_info[ACL_INFO_IDST]]);
        $body = Lang::t('_LOST_USERID_MAILTEXT', 'register', [
            '[date_request]' => date('d-m-Y'),
            '[url]' => Tangerine365\lib\Get::site_url(),
            '[dynamic_link]' => getCurrentDomain($reg_code) ?: Tangerine365\lib\Get::site_url(),
            '[userid]' => $acl_man->relativeId($user_info[ACL_INFO_USERID]),
        ], $acl_man->getSettingValueOfUsers('ui.language', [$user_info[ACL_INFO_IDST]])[$user_info[ACL_INFO_IDST]]);
        $params = [MAIL_SENDER_ACLNAME => DomainHandler::getInstance()->getMailerField('sender_name_system')];
        $mailer = Tangerine365\lib\Mailer\Tangerine365Mailer::getInstance();
        if ($mailer->SendMail([$recipients], $subject, $body, $sender, [], $params)) {
            return SUCCESS_SEND_LOST_PWD;
        } else {
            return FAILURE_SEND_LOST_PWD;
        }
    }

    public function sendLostPwd($userid)
    {
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $user_info = $acl_man->getUser(false, $acl_man->absoluteId($userid));

        if (!$user_info) {
            return USER_NOT_FOUND;
        }

        $code = bin2hex(random_bytes(16));

        $exist_code = $this->user_manager->getPwdRandomCode($user_info[ACL_INFO_IDST]);

        if ($exist_code === false) {
            if (!$this->user_manager->insertPwdRandomCode($user_info[ACL_INFO_IDST], $code)) {
                return FAILURE_SEND_LOST_PWD;
            }
        } else {
            if (!$this->user_manager->savePwdRandomCode($user_info[ACL_INFO_IDST], $code)) {
                return FAILURE_SEND_LOST_PWD;
            }
        }

        $reg_code = null;
        $uma = new UsermanagementAdm();
        $nodes = $uma->getUserFolders($user_info[ACL_INFO_IDST]);
        if ($nodes) {
            $idst_oc = array_keys($nodes)[0];

            $query = sql_query("SELECT idOrg FROM %adm_org_chart_tree WHERE idst_oc = $idst_oc LIMIT 1");
            if ($query) {
                $reg_code = sql_fetch_object($query)->idOrg;
            }
        }

        $url = getCurrentDomain($reg_code) ?: Tangerine365\lib\Get::site_url();

        $sender = DomainHandler::getInstance()->getMailerField('sender_mail_system');
        $sender_name = DomainHandler::getInstance()->getMailerField('sender_name_system');
        $recipients = $user_info[ACL_INFO_EMAIL];
        $subject = Lang::t('_LOST_PWD_TITLE', 'register', [], $acl_man->getSettingValueOfUsers('ui.language', [$user_info[ACL_INFO_IDST]])[$user_info[ACL_INFO_IDST]]);
        $body = Lang::t('_LOST_PWD_MAILTEXT', 'register', [
            '[link]' => Tangerine365\lib\Get::site_url() . 'index.php?r=' . _newpwd_ . '&code=' . $code,
            '[dynamic_link]' => $url . 'index.php?r=' . _newpwd_ . '&code=' . $code,
            '[userid]' => $acl_man->relativeId($user_info[ACL_INFO_USERID]),
        ], $acl_man->getSettingValueOfUsers('ui.language', [$user_info[ACL_INFO_IDST]])[$user_info[ACL_INFO_IDST]]);
        $params = [MAIL_SENDER_ACLNAME => $sender_name];

        $mailer = Tangerine365\lib\Mailer\Tangerine365Mailer::getInstance();

        $mailSent = $mailer->SendMail([$recipients], $subject, $body, $sender, [], $params);
        \Tangerine365\lib\Audit\AuditLog::record('User Password Reset Request', [
            'summary' => $mailSent ? 'Password reset link requested and emailed to the user' : 'Password reset link requested but the email could not be sent',
            'event_type' => 'user.password_reset_requested',
            'category' => 'security',
            'resource' => \Tangerine365\lib\Audit\AuditLog::user($user_info[ACL_INFO_IDST], null, false),
            'userid' => $acl_man->relativeId($user_info[ACL_INFO_USERID]),
            'result' => $mailSent ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
        ]);

        if ($mailSent) {
            return SUCCESS_SEND_LOST_PWD;
        } else {
            return FAILURE_SEND_LOST_PWD;
        }
    }

    public function checkCode($code)
    {
        if ($user = $this->user_manager->getPwdRandomCode(false, $code)) {
            $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
            $user_info = $acl_man->getUser($user['idst_user'], false);

            return $user_info;
        }

        return false;
    }

    public function getNewPwdOptions()
    {
        return [
            'pass_max_time_valid' => $this->options->getOption('pass_max_time_valid'),
            'pass_min_char' => $this->options->getOption('pass_min_char'),
            'pass_alfanumeric' => $this->options->getOption('pass_alfanumeric'),
        ];
    }

    public function checkNewPwdValidity($pwd, $retype)
    {
        if ($pwd !== $retype) {
            return PASSWORD_MISMATCHING;
        }
        if (strlen($pwd) < $this->options->getOption('pass_min_char')) {
            return PASSWORD_TOO_SHORT;
        }
        if (
            $this->options->getOption('pass_alfanumeric') == 'on' &&
            (!preg_match('/[a-z]/i', $pwd) || !preg_match('/[0-9]/', $pwd))
        ) {
            return PASSWORD_MUST_BE_ALPHA;
        }
    }

    public function setNewPwd($pwd, $user, $code)
    {
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

        if (!$this->user_manager->deletePwdRandomCode($user, $code)) {
            return false;
        }

        return $acl_man->updateUser($user, false, false, false, $pwd, false, false, false);
    }

    public function isUnderMaintenence()
    {
        return isset($GLOBALS['block_for_maintenance']) && $GLOBALS['block_for_maintenance'];
    }

    public static function staticIsCatalogToShow()
    {
        return Tangerine365\lib\Get::sett('course_block', 'on') == 'on';
    }

    public function isCatalogToShow()
    {
        return Tangerine365\lib\Get::sett('course_block', 'on') == 'on';
    }

    public function getWebPage($id_page = null)
    {
        $query = ' SELECT idPages, title, description'
            . ' FROM %lms_webpages'
            . " WHERE publish = '1'"
            . "     AND language = '" . Lang::get() . "'"
            . '     AND ' . ($id_page ? 'idPages = ' . $id_page : "in_home = '1'");

        return sql_fetch_row(sql_query($query));
    }

    public function getNewsItem($id_page = null)
    {
        // Get current news item
        $query = "SELECT idPages, title, description
              FROM %lms_webpages
              WHERE publish = '1'
                AND language = '" . Lang::get() . "'
                AND idPages = " . intval($id_page);
        $current = sql_fetch_assoc(sql_query($query));

        if (!$current) {
            return null;
        }

        // Get previous item (lower ID)
        $prevQuery = "SELECT idPages, title
                  FROM %lms_webpages
                  WHERE publish = '1'
                    AND language = '" . Lang::get() . "'
                    AND idPages < " . intval($id_page) . "
                  ORDER BY idPages DESC
                  LIMIT 1";
        $prev = sql_fetch_assoc(sql_query($prevQuery));

        // Get next item (higher ID)
        $nextQuery = "SELECT idPages, title
                  FROM %lms_webpages
                  WHERE publish = '1'
                    AND language = '" . Lang::get() . "'
                    AND idPages > " . intval($id_page) . "
                  ORDER BY idPages ASC
                  LIMIT 1";
        $next = sql_fetch_assoc(sql_query($nextQuery));

        return [
            'current' => $current,
            'prev' => $prev ?: null,
            'next' => $next ?: null
        ];
    }

    public function emailRateLimit(string $email, int $perIpLimit = 2, int $perFingerprintLimit = 2, int $minutes = 60){
        $this->createEmailRateLimitRecord($email);
        $row = $this->getEmailRateLimitRecord();

        if (!$row) {
            return [
                'allowed' => true,
                'reasons' => [],
                'counts' => [],
                'wait_for' => $minutes,
            ];
        }

        return $this->validateEmailRateLimit((array)$row, $perIpLimit, $perFingerprintLimit, $minutes);
    }

    private function createEmailRateLimitRecord(string $email): void
    {
        extract(computeEmailRateLimitData(), EXTR_SKIP);

        $query = getQuery("RateLimit", "insertEmailRateLimit", [
            'ip' => $ip,
            'fingerprint' => $fingerprint,
            'windowStart' => $windowStart,
            'email' => $email
        ]);
        sql_query($query);
    }

    private function getEmailRateLimitRecord(): array|null|false
    {
        extract(computeEmailRateLimitData(), EXTR_SKIP);

        $query = getQuery("RateLimit", "selectEmailRateLimit", [
            'ip' => $ip,
            'fingerprint' => $fingerprint,
            'windowStart' => $windowStart
        ]);
        return sql_fetch_assoc(sql_query($query));
    }

    private function validateEmailRateLimit(array $row, int $perIpLimit, int $perFingerprintLimit, int $minutes): array
    {
        $allowed = true;
        $reasons = [];

        // Check if we have data for the current window
        if ($row && isset($row['window_start'])) {
            $windowStartTime = strtotime($row['window_start']);
            $now = time();
            $windowSeconds = $minutes * 60;
            $windowExpired = ($now - $windowStartTime) > $windowSeconds;
            
            // Only apply rate limiting if the window is still active (not expired)
            if (!$windowExpired) {
                if ($row['ip_count'] > $perIpLimit) {
                    $allowed = false;
                    $reasons[] = 'ip_rate_limit_exceeded';
                }

                if ($row['fingerprint_count'] > $perFingerprintLimit) {
                    $allowed = false;
                    $reasons[] = 'fingerprint_rate_limit_exceeded';
                }
            }
        }

        return [
            'allowed' => $allowed,
            'reasons' => $reasons,
            'counts' => $row,
            'wait_for' => $minutes,
        ];

    }
}
