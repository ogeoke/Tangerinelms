<?php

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

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

define('USER_SAVED', 1);
define('PWD_ELAPSED', 2);
define('MANDATORY_FIELDS', 3);

define('INVALID_REQUEST', 101);
define('USER_CONCURRENCY', 102);
define('SESSION_EXPIRED', 103);
define('INCORRECT_IP', 104);

define('EMPTY_USERID', 'empty_userid');
define('ACCESS_FAILURE', 'access_failure');
define('ACCESS_DENIED', 'access_denied');
define('ACCOUNT_SUSPENDED', 'acount_suspended');
define('EMAIL_NOT_VERIFIED', 'email_not_verified');
define('LOGIN_NOT_ALLOWED', 'login_not_allowed');
define('DOMAIN_NOT_VERIFIED', 'domain_not_verified');

define('EMPTY_SOCIALID', 'empty_social_id');
define('UNKNOWN_SOCIAL_ERROR', 'unknown_social_error');

define('INVALID_CODE', 'invalide_code');
define('INVALID_OTP', 'invalide_otp');
define('OTP_ERROR', 'otp_error');
define('OTP_RESENT', 'otp_resent');
define('REQUIRE_OPERATOR_CODE', 'require_operator_code');
define('INVALID_OPERATOR_CODE', 'invalid_operator_code');
define('INVALID_OPERATOR_OTP', 'invalid_operator_otp');
define('OPERATOR_OTP_SENT', 'operator_otp_sent');
define('OPERATOR_OTP_ERROR', 'operator_otp_error');

define('LOGGED_OUT', 'logged_out');
define('LOST_PWD', 'lost_pwd');
define('NEW_PWD', 'new_pwd');

define('USER_NOT_FOUND', 11);
define('FAILURE_SEND_LOST_PWD', 12);
define('SUCCESS_SEND_LOST_PWD', 13);

define('PASSWORD_MISMATCHING', 14);
define('PASSWORD_TOO_SHORT', 15);
define('PASSWORD_MUST_BE_ALPHA', 16);

define('CANCEL_SOCIAL_LOGIN', 20);

define('FIRST_TIME_LDAP_USER',203);
define('REQUIRE_2FA',204);

class AuthenticationManager
{
    protected $plugin_manager;

    public function __construct()
    {
        $this->plugin_manager = new PluginManager('Authentication'); // TODO: nome categoria plugin come costante da plugin manager
    }

    public function getLoginGUI($redirect = '')
    {
        return $this->plugin_manager->run('getLoginGUI', [$redirect]);
    }

    public function login($plugin)
    {
        $user = $this->plugin_manager->run_plugin($plugin, 'getUserFromLogin');

        Events::trigger('core.user.logging_in', ['user' => $user]);

        if (!($user instanceof \Tangerine365\lib\Tangerine365User)) {
            return $user;
        }
        $lastEnter = $user->getLastEnter();
        $saveUser = $this->saveUser($user);

        Events::trigger('core.user.logged_in', [
            'user' => $user,
            // false while a second factor is still required (the OTP step raises the event again once verified)
            'authenticated' => !$user->required2FA(),
            'method' => is_string($plugin) && $plugin !== '' ? $plugin : 'password',
        ]);
        Events::trigger('core.tiga.user_login', ['userIdst' => $user->getIdSt(),'lastEnter' => $lastEnter]);

        // tell the user about a new device or network, but only once the sign-in is really complete
        if (!$user->required2FA() && !in_array($saveUser, [REQUIRE_OPERATOR_CODE, FIRST_TIME_LDAP_USER], true)) {
            \Tangerine365\lib\Auth\LoginDeviceNotifier::onSignIn((int)$user->getIdSt());
        }

        // User Login
        $userIdst = $user->getIdSt();
        $userid = \Tangerine365\lib\Tangerine365::getAclManager()->relativeId($user->getUserId());

        \Tangerine365\lib\Audit\AuditLog::record('User Logged in', [
            'summary' => 'User signed in',
            'event_type' => 'auth.login',
            'category' => 'security',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('user', $userIdst, $userid),
            'context' => ['Authentication Method' => $plugin],
            'userid' => $userid,
        ]);
        Events::trigger('core.tiga.userlogin');

        return $saveUser;
    }

    public static function logout($session = null)
    {
        // TODO: controllo isAnonymous prima del richiamo della funzione
        // TODO: lingua

        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        // User Logout (captured before the session is invalidated)
        $userIdst = (int)$user->getIdSt();
        $userid = \Tangerine365\lib\Tangerine365::getAclManager()->relativeId($user->getUserId());
        $isAnonymous = $user->isAnonymous();

        Events::trigger('core.user.logging_out', ['user' => $user]);

        require_once _lms_ . '/lib/lib.track_user.php';
        TrackUser::logoutSessionCourseTrack();

        \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->invalidate();
        setcookie('tenant_data', '', ['expires' => time() - 3600, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);

        if (!$isAnonymous) {
            \Tangerine365\lib\Audit\AuditLog::record('User LogOut', [
                'summary' => 'User signed out',
                'event_type' => 'auth.logout',
                'category' => 'security',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('user', $userIdst, $userid),
                'userid' => $userid,
            ]);
        }

        Events::trigger('core.user.logged_out', ['user' => $user]);
    }

    public function saveUser(\Tangerine365\lib\Tangerine365User $user)
    {
        //Tangerine365User::setupUser($user); // TODO: secondo me meglio tenere la funzione qui ma valutare
        //////////////////////////////////
        $user->loadUserSectionST();
        $user->saveInSession();
        \Tangerine365\lib\Tangerine365User::loadUserFromSession();
        resetTemplate();

        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $session->set('logged_in', true);
        $session->set('last_enter', $user->getLastEnter());
        $user->setLastEnter(date('Y-m-d H:i:s'));
        //////////////////////////////////

        // force_standard mode is a recovery switch for a broken plugin, template or script: only a godadmin
        // may keep it for the session, otherwise any learner could turn plugins like Proctoring off
        $canForceStandard = $user->getUserLevelId() == ADMIN_GROUP_GODADMIN;
        if ($canForceStandard && isset($_REQUEST['notuse_plugin'])) {
            $session->set('notuse_plugin', true);
        }
        if ($canForceStandard && isset($_REQUEST['notuse_customscript'])) {
            $session->set('notuse_customscript', true);
        }
        if ($canForceStandard && isset($_REQUEST['notuse_template'])) {
            $session->set('notuse_template', true);
        }

        if ($session->has('social')) {
            $plugin = $session->get('social')['plugin'];
            $id = $session->get('social')['data']['id'];
            $this->plugin_manager->run_plugin($plugin, 'setSocial', ['id' => $id]);
        }
        $session->save();
        updateUserSessionToken();
        if (\Tangerine365\lib\ServiceAccount\ServiceOperator::requiresOperator($user->getIdSt())) {
            return REQUIRE_OPERATOR_CODE;
        }
        if($user->isFirstTimeLdapUser()){
            return FIRST_TIME_LDAP_USER;
        }
        if($user->required2FA()){
            return REQUIRE_2FA;
        }
        if (self::_checkMandatoryFields()) {
            return MANDATORY_FIELDS;
        }
        if (self::_checkPwdElapsed()) {
            return PWD_ELAPSED;
        }

        return USER_SAVED;
    }

    private static function _checkPwdElapsed()
    {
        return \Tangerine365\lib\Tangerine365User::getCurrentUser()->isPasswordElapsed() > 0;
    }

    private static function _checkMandatoryFields()
    {
        $pcm = new PrecompileLms();

        return $pcm->compileRequired();
    }
}
