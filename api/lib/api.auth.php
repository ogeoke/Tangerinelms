<?php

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

use FormaLms\lib\Get;

defined('IN_FORMA') or exit('Direct access is forbidden.');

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
        switch (FormaLms\lib\Get::sett('rest_auth_method')) {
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
                $token = md5(uniqid(rand(), true) . $username);

                $lifetime = FormaLms\lib\Get::sett('rest_auth_lifetime', 60) * 60;
                $expire = date('Y-m-d H:i:s', $timenow + $lifetime);

                // check if the user is already authenticate
                $query = 'SELECT * FROM %adm_rest_authentication WHERE id_user = ' . $row->idst;
                $res = sql_query($query);
                if ($this->db->num_rows($res) > 0) {
                    // update log table, if so, than re-authenticate it
                    $query = 'UPDATE %adm_rest_authentication ' .
                        " SET token='$token', generation_date='" . $now . "', last_enter_date=NULL, expiry_date='" . $expire . "' " .
                        ' WHERE id_user=' . $row->idst;
                    $res = sql_query($query);
                } else {
                    // set authentication in DB
                    $query = 'INSERT INTO %adm_rest_authentication ' .
                        '(id_user,user_level, token, generation_date, last_enter_date, expiry_date) VALUES ' .
                        "('" . $row->idst . "', '" . $level . "', '" . $token . "', '" . $now . "', NULL, '" . $expire . "')";
                    $res = sql_query($query);
                }
                $result = ['success' => true, 'token' => $token, 'expire_at' => $expire];
            } else {
                http_response_code(400);
                $result = ['success' => false, 'message' => 'Error: invalid credentials'];
            }
        } else {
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

        $auth_method = FormaLms\lib\Get::sett('rest_auth_method', 'none');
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
            $username = FormaLms\lib\Get::req('username', DOTY_STRING, false);
            $password = FormaLms\lib\Get::req('password', DOTY_STRING, false);
            $third_party = FormaLms\lib\Get::req('third_party', DOTY_STRING, false);
        }

        $orgId = isset($params['orgid']) ? $params['orgid'] : null;

        $username=TenantContext::formatUserId($username,$orgId);

        if (!$username || !$password) {
            //error: no login data provided
            http_response_code(400);
            return ['success' => false, 'message' => 'Error: invalid login data provided.'];
        }else {
//            \FormaLms\lib\FormaUser::createFormaUserFromLogin($username, $password, 'public_area');
            $res = $this->generateToken($username, $password, $third_party);
            if ($res['success']) {
                $output = [
                    'success' => true,
                    'message' => 'You are authenticated.',
                    'data' => $this->getUserDetails(['userid' => $username])['details'],
                    'token' => $res['token'],
                    'expire_at' => $res['expire_at'],
                ];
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
        $user = new FormaACLManager();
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
}