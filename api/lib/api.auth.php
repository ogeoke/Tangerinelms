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

use Tangerine365\lib\Get;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _base_ . '/api/lib/lib.api.php';
require_once _base_ . '/api/lib/api.user.php';

/**
 * Manage token authentication.
 */
class Auth_API extends API
{
    public function __construct()
    {
        //do not request auth code or won't log user at beginning
        parent::__construct();
        $this->needAuthentication = false;
    }

    /**
     * Get information about the authetication mode.
     */
    final protected function getAuthenticationMethod()
    {
        $result = '';
        switch (Tangerine365\lib\Get::sett('rest_auth_method')) {
            case _AUTH_UCODE:  $result = _AUTH_UCODE_DESC; break;
            case _AUTH_TOKEN:  $result = _AUTH_TOKEN_DESC; break;
            case _AUTH_SECRET_KEY:  $result = _AUTH_SECRET_KEY_DESC; break;
        }
        $mode = ['success' => ($result != ''), 'method' => $result];

        return $mode;
    }

    /**
     * Log user and generate a token.
     *
     * @param string $username username of the user that we want to authenticate
     * @param string $password password of the user that we want to authenticate
     *
     * @return <array> the auth token for the session
     */
    /**
     * Audit event for sign-in attempts made through the REST / mobile API.
     */
    private function auditApiLogin($username, $ok, $idst = null, $context = [])
    {
        $plain = ltrim((string) $username, '/');
        \Tangerine365\lib\Audit\AuditLog::record($ok ? 'User Logged in' : 'User Login Failed', [
            'summary' => $ok ? 'User signed in (REST API)' : 'Sign-in rejected: invalid credentials (REST API)',
            'event_type' => $ok ? 'auth.login' : 'auth.login_failed',
            'category' => 'security',
            'result' => $ok ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
            'severity' => $ok ? 'info' : 'warning',
            'resource' => $ok ? \Tangerine365\lib\Audit\AuditLog::resource('user', $idst, $plain) : null,
            'context' => ($ok ? ['Authentication Method' => 'REST API token'] : ['Attempted Username' => $plain, 'Reason' => 'Invalid credentials']) + $context,
            'userid' => $plain !== '' ? $plain : 'unknown',
        ]);
    }

    protected function generateToken($username, $password, $third_party = false)
    {
        $query = 'SELECT * FROM %adm_user WHERE '
            . " userid = '" . $this->aclManager->absoluteId($username) . "'";
        $res = sql_query($query);

        $result = false;
        if ($this->db->num_rows($res) > 0) {
            $row = $this->db->fetch_obj($res);
            if ($this->aclManager->password_verify_update($password, $row->pass, $row->idst) || $this->authenticateLdap($username, $password)) {
                if ($third_party != false) {
                    $query = 'SELECT * FROM %adm_user WHERE '
                        . " userid = '" . $this->aclManager->absoluteId($third_party) . "'";
                    $res = sql_query($query);
                }

                $timenow = time();
                $now = date('Y-m-d H:i:s', $timenow);
                $level = $this->aclManager->getUserLevelId($row->idst);
                $token = bin2hex(random_bytes(16));

                // Determine whether the globally configured 2FA applies to this user,
                // but only enforce it on the mobile API login when the ENABLE_API_2FA
                // env gate is turned on (rollout gate for clients on the old mobile app).
                // If so, the token is flagged as pending 2FA verification and gated
                // by API::checkAuthentication until verify2fa succeeds.
                $requires2fa = Tangerine2FA::isApi2FAEnabled() && Tangerine2FA::require2FAIfAllowed($row->userid, $level);
                $twofaVerified = $requires2fa ? 0 : 1;

                $lifetime = Tangerine365\lib\Get::sett('rest_auth_lifetime', 60) * 60;
                $expire = date('Y-m-d H:i:s', $timenow + $lifetime);

                // check if the user is already authenticate
                $query = 'SELECT * FROM %adm_rest_authentication WHERE id_user = ' . $row->idst;
                $res = sql_query($query);
                if ($this->db->num_rows($res) > 0) {
                    // update log table, if so, than re-authenticate it
                    $query = 'UPDATE %adm_rest_authentication ' .
                        " SET token='$token', generation_date='" . $now . "', last_enter_date=NULL, expiry_date='" . $expire . "', twofa_verified=" . $twofaVerified . ' ' .
                        ' WHERE id_user=' . $row->idst;
                    $res = sql_query($query);
                } else {
                    // set authentication in DB
                    $query = 'INSERT INTO %adm_rest_authentication ' .
                        '(id_user,user_level, token, generation_date, last_enter_date, expiry_date, twofa_verified) VALUES ' .
                        "('" . $row->idst . "', '" . $level . "', '" . $token . "', '" . $now . "', NULL, '" . $expire . "', " . $twofaVerified . ')';
                    $res = sql_query($query);
                }
                $this->auditApiLogin($row->userid, true, $row->idst, $requires2fa ? ['Second factor' => 'Pending verification'] : []);
                $result = [
                    'success' => true,
                    'token' => $token,
                    'expire_at' => $expire,
                    'requires_2fa' => (bool)$requires2fa,
                    'idst' => (int)$row->idst,
                    'userid' => $row->userid,
                ];
            } else {
                $this->auditApiLogin($username, false);
                http_response_code(400);
                $result = ['success' => false, 'message' => 'Error: invalid credentials'];
            }
        } else {
            $this->auditApiLogin($username, false);
            http_response_code(400);
            $result = ['success' => false, 'message' => 'Error: invalid credentials'];
        }

        return $result;
    }

    private function authenticateLdap($username, $password)
    {
        if (
            !($ldap_conn = @ldap_connect(
                Get::sett("ldap_server"),
                Get::sett("ldap_port", "389")
            ))
        ) {
            exit("Could not connect to ldap server");
        }
        //set ldap protocol
        ldap_set_option($ldap_conn, LDAP_OPT_PROTOCOL_VERSION, 3);
        ldap_set_option($ldap_conn, LDAP_OPT_TIMELIMIT, 10);
        ldap_set_option($ldap_conn, LDAP_OPT_REFERRALS, 0);

        $basedn = Get::sett("ldap_user_string");
        $ldap_bind_dn = Get::sett("ldap_bind_dn");
        $ldap_uid = Get::sett("ldap_uid");
        $ldap_bind_password = Get::sett("ldap_bind_password");

        ldap_bind($ldap_conn, $ldap_bind_dn, $ldap_bind_password);
        $ldapUsersrc = ldap_search($ldap_conn, $basedn, "$ldap_uid=$username");
        $ldapUserArr = [];
        $dn = '';
        if (!empty($ldapUsersrc) && ldap_count_entries($ldap_conn, $ldapUsersrc) > 0) {
            $ldapUserArr = ldap_get_entries($ldap_conn,$ldapUsersrc);
            $dn = ldap_get_dn($ldap_conn, ldap_first_entry($ldap_conn, $ldapUsersrc));
        }
//        for dev env//
        if(\EnvUtil::getEnv('APP_ENV') == 'dev'){
            $dn = $basedn;
            $ldapUserArr = [];
        }
        if (empty($dn) || !@ldap_bind($ldap_conn, $dn, $password)) {
            ldap_unbind($ldap_conn);
            return false;
        }
        if (is_resource($ldap_conn)) {
            ldap_unbind($ldap_conn);
        }
        return true;
    }

    public function getauthmethod($params)
    {
        return $this->getAuthenticationMethod();
    }

    public function authenticate($params)
    {
        TenantContext::clearTenantData();

        $auth_method = Tangerine365\lib\Get::sett('rest_auth_method', 'none');
        if ($auth_method != _REST_AUTH_TOKEN && $auth_method != _REST_AUTH_CODE) {
            http_response_code(400);
            return ['success' => false, 'message' => 'Error: Tokens are not used on this installation.'];
        }

        //** BUG 2466 FIXED - SOAP  AUTHENTICATION ERROR WITH GENERATED TOKEN **
        if (isset($params['username']) && isset($params['password'])) {
            $username = $params['username']; //params[0] should contain username
            $password = $params['password'];
            $third_party = $params['third_party'];
        } else {
            $username = Tangerine365\lib\Get::req('username', DOTY_STRING, false);
            $password = Tangerine365\lib\Get::req('password', DOTY_STRING, false);
            $third_party = Tangerine365\lib\Get::req('third_party', DOTY_STRING, false);
        }

        $orgId = isset($params['orgid']) ? $params['orgid'] : null;

        $username=TenantContext::formatUserId($username,$orgId);

        if (!$username || !$password) {
            //error: no login data provided
            http_response_code(400);
            return ['success' => false, 'message' => 'Error: invalid login data provided.'];
        }else {
//            \Tangerine365\lib\Tangerine365User::createFormaUserFromLogin($username, $password, 'public_area');
            $res = $this->generateToken($username, $password, $third_party);
            if ($res['success']) {
                $output = [
                    'success' => true,
                    'message' => 'You are authenticated.',
                    'data' => $this->getUserDetails(['userid' => $username])['details'],
                    'token' => $res['token'],
                    'expire_at' => $res['expire_at'],
                ];

                // If the globally configured 2FA applies to this user, initialize the
                // challenge (email OTP / authenticator) right from the authenticate call.
                // The token stays hard-gated until verify2fa succeeds.
                if (!empty($res['requires_2fa'])) {
                    $output['requires_2fa'] = true;
                    $twofaInit = $this->initialize2faForUser((int)$res['idst']);
                    $initMessage = $twofaInit['message'] ?? '2FA verification required';
                    unset($twofaInit['success']);
                    $output = array_merge($output, $twofaInit);
                    $output['message'] = 'You are authenticated. ' . $initMessage;
                }
            } else {
                http_response_code(400);
                $output = ['success' => false, 'message' => 'Error: invalid credentials'];
            }

            return $output;
        }
    }

    private function isAdmin(string $userid)
    {
        $idst = $this->getUserDetails(['userid' => $userid])['details']['idst'];
        $user = new Tangerine365ACLManager();
        if($user->getUserLevelId($idst) === ADMIN_GROUP_USER){
            return false;
        }
        return true;
    }

    private function getUserDetails($params)
    {
        $user = new User_API();
        $userDetails = $user->call('userdetailsbyuserid', $params);
        if($userDetails['success']){
            return $userDetails;
        } else {
            return [];
        }

    }

    public function lostPassword($params)
    {
        // Support both 'username' and 'userid' keys (normalized in populateParams)
        $userid = $params["userid"] ?? $params["username"] ?? null;
        if(!isset($userid) || empty($userid)){
            http_response_code(400);
            return ["success" => false, "message" => "Username not given"];
        }

        $userid = '/' . $userid;
        try {
            $query = "SELECT * FROM %adm_user WHERE userid = '$userid'";
            $res = sql_query($query);

            if(sql_fetch_row($res) > 0){
                $homepage = new HomepageAdm();
                $status = $homepage->sendLostPwd($userid);
                $messages = [
                    12 => "Failed to send password reset link",
                    13 => "Password reset link sent successfully"
                ];
            return ["success" => true, "message" => $messages[$status]];
            } else {
                http_response_code(404);
                return ["success" => false, "message" => "User not found"];
            }
        } catch (\Exception $e) {
            http_response_code(500);
            return ["success" => false, "message" => $e->getMessage()];

        }
    }

    public function sendSupport($params){
        // Support both 'username' and 'userid' keys (normalized in populateParams)
        $username = $params["userid"] ?? $params["username"] ?? null;

        $requiredFields = [
            "useremail" => "useremail field cannot be empty",
            "content" => "content field cannot be empty"
        ];

        if (empty($username)) {
            http_response_code(400);
            return ["success" => false, "message" => "username field cannot be empty"];
        }

        foreach ($requiredFields as $field => $errorMessage) {
            if (empty($params[$field])) {
                http_response_code(400);
                return ["success" => false, "message" => $errorMessage];
            }
        }


        $sanitizedUsername = Validator::sanitizeInput($username);
        $sanitizedContent = Validator::sanitizeInput($params["content"]);
        $sanitizedEmail = Validator::sanitizeInput($params["useremail"]);

        $idst = $this->getUserDetails(['userid' => $sanitizedUsername])['details']['idst'];

        if(!$idst){
            http_response_code(400);
            return ["success" => false, "message" => "You are not a registered user"];
        }

        if (!Validator::isSafeInput($sanitizedContent)) {
            http_response_code(400);
            return ["success" => false, "message" => "Error sending request. Invalid input detected."];
        }

        if (!Validator::validateEmail($sanitizedEmail) || !Validator::isSafeInput($sanitizedEmail)) {
            http_response_code(400);
            return ["success" => false, "message" => "Error sending request. Invalid email entered."];
        }

        $homepage = new HomepageAdmController();
        try{
            $homepage->sendsupport($sanitizedUsername, $params['useremail'], $params['content']);
            return ["success" => true, "message" => "Support request sent successfully"];
        } catch (\Exception $e) {
            http_response_code(500);
            return ["success" => false, "message" => $e->getMessage()];
        }
    }

    /**
     * Initialize the globally configured 2FA challenge for a freshly authenticated user.
     *
     * Mirrors Twofa_API::init2fa but works with the idst resolved during
     * password login (no session/Tangerine365User context is available yet in the API).
     *
     * @param int $idst user idst
     * @return array 2FA challenge payload (method, OTP/QR info, message).
     *               When both methods are enabled, no OTP code is generated until
     *               the user picks a method (method_selection_required). If the
     *               authenticator still needs setup, its details are included.
     */
    private function initialize2faForUser($idst)
    {
        $useremail = '';
        $userInfo = $this->aclManager->getUser($idst, null);
        if ($userInfo) {
            $useremail = $userInfo[ACL_INFO_EMAIL];
        }

        Tangerine2FA::init();
        $config = Tangerine2FA::get2FAConfig($idst);

        if (empty($config['twofa_enabled'])) {
            return ['requires_2fa' => false];
        }

        $method = $config['twofa_method'];

        switch ($method) {
            case 'email':
                $otpResult = Tangerine2FA::generateAndSendOtp($idst);
                return [
                    'method' => 'email',
                    'twofa_expiry_time' => $config['twofa_expiry_time'],
                    'message' => $otpResult['success']
                        ? 'OTP has been sent to your email'
                        : 'Failed to send OTP: ' . $otpResult['message'],
                ];

            case 'authenticator':
                if (empty($config['twofa_secret'])) {
                    $authDetails = Tangerine2FA::getQRCode($idst, $useremail);
                    return [
                        'method' => 'authenticator',
                        'requires_setup' => true,
                        'message' => 'Authenticator app setup required.',
                        'secret' => $authDetails['secret'],
                        'qr_code' => $authDetails['qrCode'],
                        'manual_entry_key' => $authDetails['secret'],
                    ];
                }
                return [
                    'method' => 'authenticator',
                    'message' => 'Please enter the 6-digit code from your authenticator app',
                ];

            case 'both':
                // Both methods are enabled: let the user choose before generating any
                // verification code. No OTP is generated/sent here - the email flow is
                // only triggered through the twofa API (resend2fa + verify2fa) once
                // the user picks it. If the authenticator app is not configured yet,
                // the setup details are included right away so the user can scan them
                // while deciding.
                $response = [
                    'method' => 'both',
                    'method_selection_required' => true,
                    'available_methods' => ['email', 'authenticator'],
                    'authenticator_setup_required' => empty($config['twofa_secret']),
                    'twofa_expiry_time' => $config['twofa_expiry_time'],
                    'message' => 'Multiple 2FA methods are available. '
                        . 'Please choose whether you want to receive a code by email or use your authenticator app.',
                ];

                if (!empty($response['authenticator_setup_required'])) {
                    $authDetails = Tangerine2FA::getQRCode($idst, $useremail);
                    $response['secret'] = $authDetails['secret'];
                    $response['qr_code'] = $authDetails['qrCode'];
                    $response['manual_entry_key'] = $authDetails['secret'];
                }

                return $response;

            default:
                return ['message' => 'Invalid 2FA configuration'];
        }
    }
}
