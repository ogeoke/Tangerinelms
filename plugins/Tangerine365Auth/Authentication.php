<?php
/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2022 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\Tangerine365Auth;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

use Auth\Controllers\RegisterController;
use Form;
use Lang;
use LMSRateLimiter;
use TenantContext;
use UserManager;
use UserManagerOption;

class Authentication extends \PluginAuthentication implements \PluginAuthenticationWithRedirectInterface
{
    public static function getLoginGUI($redirect = '')
    {
        $instance = strtolower(\EnvUtil::getEnv('APP_INSTANCE') ?: '');
        $excludedInstances = ['humanmanager', '1gov'];
        $isSingleDomain = isCloudInstance() && useSingleDomain() && !in_array($instance, $excludedInstances, true);

        $orgCodeField = '';
        if ($isSingleDomain) {
            $orgCodeField = '
            <div class="mb-3 text-start">
                <label for="org_code" class="form-label fw-semibold">Organization Domain / Organization ID</label>
                <input type="text" name="org_code" id="org_code" class="form-control" placeholder="e.g. acme123" autocomplete="off" />
                <small class="text-muted">Optional — leave blank if you are a base user.</small>
            </div>';
        }

        return [
            'name' => 'Tangerine365Auth',
            'type' => self::AUTH_TYPE_BASE,
            'form' => Form::openForm('login_confirm', \Tangerine365\lib\Get::rel_path('base') . '/index.php?r=' . _login_ . '&plugin=' . Plugin::getName() . $redirect, 'form-floating', false, '', ' autocomplete="off" data-encrypt="true" ')
                . $orgCodeField . '
        <div class="auth-page__input-container mb-4">
            <label class="fs-4">' . Lang::t("_USERNAME", "login") . '</label>
            <input type="text" id="login_userid" name="login_userid" maxlength="255" placeholder="' . Lang::t('_USERNAME', 'login') . '" required autocomplete="off"/>
          </div>
          <div class="auth-page__input-container mb-4">
            <label class="fs-4">' . Lang::t("_PASSWORD", "login") . '</label>
            <div class="auth-page__password_visibility">
              <input type="password" id="login_pwd" name="login_pwd" maxlength="255" placeholder="' . Lang::t('_PASSWORD', 'login') . '" required autocomplete="off"/>
              <i data-lucide="eye" title="Show Password" id="togglePassword"></i>
            </div>
          </div>'
                . (isset($_REQUEST['notuse_plugin']) ? Form::getHidden('notuse_plugin', 'notuse_plugin', 'true') : '')
                . (isset($_REQUEST['notuse_customscript']) ? Form::getHidden('notuse_customscript', 'notuse_customscript', 'true') : '')
                . (isset($_REQUEST['notuse_template']) ? Form::getHidden('notuse_template', 'notuse_template', 'true') : '')
                . '<input type="submit" id="login" name="login" value="Sign in" class="auth-page__btn"/>'
                . Form::closeForm()
                . '<script>
            document.getElementById("login_confirm").addEventListener("keypress", function(event) {
              if (event.key === "Enter") {
                event.preventDefault();
                document.getElementById("login").click();
              }
            });
            document.getElementById("login_confirm").addEventListener("submit", function(event) {
              event.preventDefault();
              
              const usernameField = document.getElementById("login_userid");
              const passwordField = document.getElementById("login_pwd");
              const orgField = document.getElementById("org_code");
              const loginBtn = document.getElementById("login");

              [usernameField, passwordField, orgField].forEach(f => { if(f) f.style.border = ""; });

              const username = usernameField.value.trim();
              const password = passwordField.value.trim();

              let valid = true;

              if (username === "") {
                LMSNotification.error("Please enter your Username.");
                usernameField.style.border = "1px solid red";
                usernameField.focus();
                valid = false;
              } else if(username.length < 3){
                LMSNotification.error("Please enter a valid Username.");
                usernameField.style.border = "1px solid red";
                usernameField.focus();
                valid = false;
              }

              if (password === "") {
                LMSNotification.error("Please enter your Password.");
                passwordField.style.border = "1px solid red";
                if (valid) passwordField.focus();
                valid = false;
              } else if(password.length < 3){
                LMSNotification.error("Please enter a valid Password.");
                passwordField.style.border = "1px solid red";
                if (valid) passwordField.focus();
                valid = false;
              }

              // form-utils.js (data-encrypt) also listens for submit and posts the
              // encrypted password; it must not post an invalid form, and this
              // handler must not post the cleartext one ahead of it.
              if (!valid) {
                event.stopImmediatePropagation();
                return false;
              }

              loginBtn.value = "Signing in...";
              loginBtn.disabled = true;
              if (!this.__encryptOnSubmitBound) {
                this.submit();
              }
            });

                ["login_userid", "login_pwd", "org_code"].forEach(id => {
                    const el = document.getElementById(id);
                    if (el) el.addEventListener("input", function() { this.style.border = ""; });
            });
          </script>',
        ];
    }

    public static function getUserFromLogin()
    {
        $login_data = self::_getLoginData();

        if (!$login_data['userid']) {
            return EMPTY_USERID;
        }

        if (!$login_data['allow_login']) {
            return LOGIN_NOT_ALLOWED;
        }

        $user = \Tangerine365\lib\Tangerine365User::createFormaUserFromLogin($login_data['userid'], $login_data['password'], 'public_area'); // XXX: ??? $login_data['lang'])
        if ($user === false) {
            self::_loginFailure($login_data['userid']);
            self::_auditLoginFailure($login_data['userid'], \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED, 'Invalid username or password');

            return ACCESS_FAILURE;
        } else if ($user === ACCOUNT_SUSPENDED) {
            self::_loginFailure($login_data['userid']);
            self::_auditLoginFailure($login_data['userid'], \Tangerine365\lib\Audit\AuditLog::RESULT_DENIED, 'Account suspended');

            // Same code as a bad password so the redirect URL doesn't reveal the account state;
            // the audit entry above records the real reason.
            return ACCESS_FAILURE;
        }

        // Only reveal "email not verified" once the password has been accepted,
        // otherwise this message leaks which usernames exist.
        if (!$login_data['email_verified']) {
            return EMAIL_NOT_VERIFIED;
        }

        // on a tenant's own address only that tenant's users sign in (same answer as a bad password)
        if (!userMayUseAddress($user)) {
            self::_auditLoginFailure($login_data['userid'], \Tangerine365\lib\Audit\AuditLog::RESULT_DENIED, 'Account belongs to another organization address');

            return ACCESS_FAILURE;
        }

        if(isCloudInstance() && $user->isTenantUser()){
            TenantContext::setTenantData($user->getTenantId());
            \Util::load_setting(
                \Tangerine365\lib\Get::cfg("prefix_fw") . "_setting",
                "framework",true
            );
        }

        return $user;
    }

    /**
     * Audits a rejected login. Only the submitted username is recorded.
     */
    private static function _auditLoginFailure($username, $result, $reason)
    {
        $username = mb_substr(trim((string)$username), 0, 100);
        \Tangerine365\lib\Audit\AuditLog::record($result === \Tangerine365\lib\Audit\AuditLog::RESULT_DENIED ? 'User Login Denied' : 'User Login Failed', [
            'summary' => 'Sign-in rejected: ' . $reason,
            'event_type' => $result === \Tangerine365\lib\Audit\AuditLog::RESULT_DENIED ? 'auth.login_denied' : 'auth.login_failed',
            'category' => 'security',
            'result' => $result,
            'severity' => 'warning',
            'context' => ['Attempted Username' => $username, 'Reason' => $reason],
            'userid' => $username !== '' ? $username : 'unknown',
        ]);
    }

    private static function _loginFailure($username)
    {
        new UserManager(); // TODO: rimuovere workaround
        $options = new UserManagerOption();

        $max_log_attempts = $options->getOption('max_log_attempt');

        if ($max_log_attempts) {
            $lmsRateLimiter = new LMSRateLimiter(LMSRateLimiter::LOGIN_LOCK_MINUTES, $max_log_attempts);
            $lmsRateLimiter->createRateLimitRecord('login');
            //self::_incrementSessionLoginFailuresNumber();
            //self::_logLoginFailure($username);
        }
    }

    private static function _incrementSessionLoginFailuresNumber()
    {
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $session->set('user_attempt_lasttime', time());

        if (!$session->get('user_attempt_number')) {
            $session->set('user_attempt_number', 1);
        } else {
            $session->set('user_attempt_number', $session->get('user_attempt_number') + 1);
        }

        $session->save();
    }

    private static function _logLoginFailure($username)
    {
        new UserManager(); // TODO: rimuovere workaround
        $options = new UserManagerOption();
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $save_log_attempts = $options->getOption('save_log_attempt');

        switch ($save_log_attempts) {
            case 'after_max':
                if ($session->get('user_attempt_number') > $options->getOption('max_log_attempt')) {
                    $save = true;
                } else {
                    $save = false;
                }
                break;
            case 'all':
                $save = true;
                break;
            default:
                $save = false;
                break;
        }

        if ($save) {
            $query = ' INSERT INTO %adm_user_log_attempt'
                . ' ( userid, attempt_at, attempt_number, user_ip )'
                . ' VALUES'
                . ' ('
                . "     '" . $username . "',"
                . "     '" . date('Y-m-d H:i:s') . "',"
                . "     '" . $session->get('user_attempt_number') . "',"
                . "     '" . $_SERVER['REMOTE_ADDR'] . "' )";

            sql_query($query);
        }
    }

    private static function _getLoginData()
    {
        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.usermanager.php');

        $user_manager = new UserManager();
        $login_data = $user_manager->getLoginInfo();
        $user_manager->saveUserLoginData();

        return $login_data;
    }
}
