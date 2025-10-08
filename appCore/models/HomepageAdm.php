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
        $loginRedirect = FormaLms\lib\Get::req('login_redirect', DOTY_MIXED, null);
        if (!is_null($loginRedirect)) {
            $redirect = '&login_redirect=' . $loginRedirect;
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
        return $this->user_manager->getRegister(FormaLms\lib\Get::rel_path('base') . '/index.php?r=' . _signup_);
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
        $acl_man = \FormaLms\lib\Forma::getAclManager();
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
            '[url]' => FormaLms\lib\Get::site_url(),
            '[dynamic_link]' => getCurrentDomain($reg_code) ?: FormaLms\lib\Get::site_url(),
            '[userid]' => $acl_man->relativeId($user_info[ACL_INFO_USERID]),
        ], $acl_man->getSettingValueOfUsers('ui.language', [$user_info[ACL_INFO_IDST]])[$user_info[ACL_INFO_IDST]]);
        $params = [MAIL_SENDER_ACLNAME => DomainHandler::getInstance()->getMailerField('sender_name_system')];
        $mailer = FormaLms\lib\Mailer\FormaMailer::getInstance();
        if ($mailer->SendMail([$recipients], $subject, $body, $sender, [], $params)) {
            return SUCCESS_SEND_LOST_PWD;
        } else {
            return FAILURE_SEND_LOST_PWD;
        }
    }

    public function sendLostPwd($userid)
    {
        $acl_man = \FormaLms\lib\Forma::getAclManager();
        $user_info = $acl_man->getUser(false, $acl_man->absoluteId($userid));

        if (!$user_info) {
            return USER_NOT_FOUND;
        }

        $code = md5(mt_rand() . mt_rand());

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

        $url = getCurrentDomain($reg_code) ?: FormaLms\lib\Get::site_url();

        $sender = DomainHandler::getInstance()->getMailerField('sender_mail_system');
        $sender_name = DomainHandler::getInstance()->getMailerField('sender_name_system');
        $recipients = $user_info[ACL_INFO_EMAIL];
        $subject = Lang::t('_LOST_PWD_TITLE', 'register', [], $acl_man->getSettingValueOfUsers('ui.language', [$user_info[ACL_INFO_IDST]])[$user_info[ACL_INFO_IDST]]);
        $body = Lang::t('_LOST_PWD_MAILTEXT', 'register', [
            '[link]' => FormaLms\lib\Get::site_url() . 'index.php?r=' . _newpwd_ . '&code=' . $code,
            '[dynamic_link]' => $url . 'index.php?r=' . _newpwd_ . '&code=' . $code,
            '[userid]' => $acl_man->relativeId($user_info[ACL_INFO_USERID]),
        ], $acl_man->getSettingValueOfUsers('ui.language', [$user_info[ACL_INFO_IDST]])[$user_info[ACL_INFO_IDST]]);
        $params = [MAIL_SENDER_ACLNAME => $sender_name];

        $mailer = FormaLms\lib\Mailer\FormaMailer::getInstance();

        if ($mailer->SendMail([$recipients], $subject, $body, $sender, [], $params)) {
            return SUCCESS_SEND_LOST_PWD;
        } else {
            return FAILURE_SEND_LOST_PWD;
        }
    }

    public function checkCode($code)
    {
        if ($user = $this->user_manager->getPwdRandomCode(false, $code)) {
            $acl_man = \FormaLms\lib\Forma::getAclManager();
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
        $acl_man = \FormaLms\lib\Forma::getAclManager();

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
        return FormaLms\lib\Get::sett('course_block', 'on') == 'on';
    }

    public function isCatalogToShow()
    {
        return FormaLms\lib\Get::sett('course_block', 'on') == 'on';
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

    public function email_rate_limit($email, $limit = 2, $minutes = 10){
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ip = trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
        } elseif (!empty($_SERVER['HTTP_CLIENT_IP'])) {
            $ip = $_SERVER['HTTP_CLIENT_IP'];
        } else {
            $ip = $_SERVER['REMOTE_ADDR'];
        }
        $ip = sanitizeData($ip);
        $email = sanitizeData($email);
        $now = date('Y-m-d H:i:s');
        $last_sent_interval = date('Y-m-d H:i:s', strtotime("-{$minutes} minutes"));
        $query = "SELECT * FROM core_email_rate_limit WHERE ip_address = '" . $ip . "' AND email = '" . $email . "'";
        $row = sql_fetch_assoc(sql_query($query));
        if ($row) {
            if ($row['last_sent'] >= $last_sent_interval) {
                if ($row['send_count'] >= $limit) {
                    return false;
                } else {
                    $update_query = "UPDATE core_email_rate_limit SET send_count = send_count + 1, last_sent = '$now' WHERE ip_address = '" . $ip . "' AND email = '" . $email . "'";
                    sql_query($update_query);
                    return true;
                }
            } else {
                $reset_query = " UPDATE core_email_rate_limit SET send_count = 1, last_sent = '$now' WHERE ip_address = '" . $ip . "' AND email = '" . $email . "'";
                sql_query($reset_query);
                return true;
            }
        }else {
            $insert_query = "INSERT INTO core_email_rate_limit (ip_address, email, last_sent, send_count)
                                VALUES ('" . $ip . "', '" . $email . "', '$now', 1)";
            sql_query($insert_query);
            return true;
        }
    }

}
