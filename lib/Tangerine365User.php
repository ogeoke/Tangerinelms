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
namespace Tangerine365\lib;

use Tangerine365\lib\Serializer\Tangerine365Serializer;
use Tangerine365\lib\Helpers\HelperTool;

defined("IN_TANGERINE365") or exit("Direct access is forbidden.");

/**
 * Acl user class
 * This class is for manage user login, preferences, etc
 * It store acl's security tockens in user session
 * For a detailed check use Tangerine365ACL
 * To manage ACLs we must use Tangerine365ACLManager.
 *
 * @version  $Id: lib.user.php 977 2007-02-23 10:40:19Z fabio $
 *
 * @uses     UserPreference
 */
require_once _base_ . "/lib/lib.acl.php";

require_once _base_ . "/lib/lib.preference.php";

define("REFRESH_LAST_ACTIVITY", 120); // throttle persisted activity updates
define("ONLINE_USER_WINDOW", 600); // tolerate idle/background tabs before marking a user offline

define("USER_QUOTA_INHERIT", -1);
define("USER_QUOTA_UNLIMIT", 0);

define("_US_EMPTY", 0);
define("_NOT_DELETED", 0);

class Tangerine365User
{
    private static $hasLastActivityColumn = null;

    public static function hasLastActivityColumn(): bool
    {
        if (self::$hasLastActivityColumn === null) {
            self::$hasLastActivityColumn = sql_column_exists('core_user', 'last_activity_at');
        }

        return self::$hasLastActivityColumn;
    }

    public static function getOnlineUserField(): string
    {
        return self::hasLastActivityColumn() ? 'last_activity_at' : 'lastenter';
    }

    public static function getOnlineUserCutoff(): string
    {
        return date('Y-m-d H:i:s', time() - ONLINE_USER_WINDOW);
    }

    public static function isUserOnline($idst): bool
    {
        $idst = (int) $idst;
        if ($idst <= 0) {
            return false;
        }

        $cutoff = self::getOnlineUserCutoff();
        $activityField = self::getOnlineUserField();
        $result = sql_query(
            "SELECT COUNT(*) FROM core_user WHERE idst = {$idst} " .
            "AND {$activityField} >= '{$cutoff}'"
        );

        if (!$result) {
            return false;
        }

        $row = sql_fetch_row($result);

        return (int) ($row[0] ?? 0) > 0;
    }

    private static $currentUser = null;

    private $sprefix;
    private $userid;
    private $idst;
    private $arrst = [];
    private $userPreference;

    /* @var string */
    private $firstName;
    /* @var string */
    private $lastName;
    /* @var string */
    private $email;
    /* @var string */
    private $avatar;
    /* @var string */
    private $facebookId;
    /* @var string */
    private $twitterId;
    /* @var string */
    private $linkedinId;
    /* @var string */
    private $googleId;

    private $user_level = false;

    private array $userCourses;

    private $ldapUser = false;
    private $isFirstTimeLdapUser = false;

    private $required_2FA = false;

    private $tenant_id = null;
    private $is_tenant_user = false;

    public static function getCurrentUser(): Tangerine365User
    {
        if (!self::$currentUser) {
            self::loadUserFromSession();
        }

        return self::$currentUser;
    }

    public static function loadUserFromSession()
    {
        $sessionUser = \Tangerine365\lib\Session\SessionManager::getInstance()
            ->getSession()
            ->get("user");

        self::$currentUser =
            $sessionUser ?? self::createFormaUserFromSession("public_area");

        if (self::$currentUser instanceof self) {
            self::$currentUser->touchActivity();
        }
    }

    public static function setCurrentUser($user)
    {
        self::$currentUser = $user;
    }
    /**
     * create a FormaACLUtil for given user
     * and load all ST stored in session.
     **/
    public function __construct($userid, $sprefix = "public_area")
    {
        $this->userid = $userid;
        $this->sprefix = $sprefix;
        $session = Session\SessionManager::getInstance()->getSession();

        if ($session->has($sprefix . "_idst")) {
            $this->idst = $session->get($sprefix . "_idst");
        } else {
            $this->idst = \Tangerine365\lib\Tangerine365::getAcl()->getUserST($userid);
        }
        if ($session->has($sprefix . "_stlist")) {
            $data = $session->get($sprefix . "_stlist");
            $this->arrst = Tangerine365Serializer::getInstance()->decode(
                $data,
                "json"
            );
        }

        $user_manager = new \Tangerine365ACLManager();
        $userInfo = $user_manager->getUser($this->idst, false);

        if (is_array($userInfo)) {
            $this->firstName = $userInfo[ACL_INFO_FIRSTNAME];
            $this->lastName = $userInfo[ACL_INFO_LASTNAME];
            $this->email = $userInfo[ACL_INFO_EMAIL];
            $this->avatar = $userInfo[ACL_INFO_AVATAR];
            $this->facebookId = $userInfo[ACL_INFO_FACEBOOK_ID];
            $this->twitterId = $userInfo[ACL_INFO_TWITTER_ID];
            $this->linkedinId = $userInfo[ACL_INFO_LINKEDIN_ID];
            $this->googleId = $userInfo[ACL_INFO_GOOGLE_ID];
        }

        $this->userPreference = new \UserPreferences($this->idst);

        $this->load_user_role();

        $this->userCourses = $this->loadUserCourses();

        $this->initRole($this->arrst, $this->idst);

        $tenantId = \TenantContext::getTenantIdForUser($this->idst);

        if ($tenantId) {
            $this->setTenantId($tenantId);
            $this->setIsTenantUser(true);
        } else {
            $this->setIsTenantUser(false);
        }

    }

    public function initRole($preset, $idst)
    {
        $arr_levels_idst = [];
        $arr_levels_id = [];
        $aclManager = \Tangerine365\lib\Tangerine365::getAcl()->getACLManager();
        $adminLevels = $aclManager->getAdminLevels();
        if (count($adminLevels)) {
            $arr_levels_id = array_flip($aclManager->getAdminLevels());
            $arr_levels_idst = array_keys($arr_levels_id);
        }

        $level_st = array_intersect($arr_levels_idst, $preset);

        if (count($level_st) == 0) {
            $this->user_level = false;
            $lvl = current($level_st);
        }

        $query =
            "SELECT idst FROM %adm_group_members WHERE idstMember=" .
            (int) $idst .
            " AND idst IN (" .
            implode(",", $arr_levels_idst) .
            ")";
        $res = sql_query($query);
        if ($res && sql_num_rows($res) > 0) {
            [$lvl] = sql_fetch_row($res);
        }

        if (isset($arr_levels_id[$lvl])) {
            $this->user_level = $arr_levels_id[$lvl];
        } else {
            $this->user_level = array_search(ADMIN_GROUP_USER, $arr_levels_id);
        }
    }

    public function getUserCourses(): array
    {
        return $this->userCourses;
    }

    public function loadUserCourses()
    {
        $userCourses = [];
        // $this->idst = 11840;
        if(!empty($this->idst)){
            $userCoursesQuery =
            "SELECT idCourse,edition_id as idEdtition,level,date_inscr as subscriptionDate,date_first_access as firstAccess,status,waiting,date_complete as completedAt, date_begin_validity as dateBeginValidity, date_expire_validity as dateExpireValidity FROM %lms_courseuser WHERE iduser=" .
            $this->idst;

            $result = sql_query($userCoursesQuery);

            if ($result) {
                foreach ($result as $userCourse) {
                    $userCourses[$userCourse["idCourse"]] = $userCourse;
                }
            }
        }


        return $userCourses;
    }

    public function reloadUserCourses()
    {
        $this->userCourses = $this->loadUserCourses();
        $this->saveInSession();
    }

    public function load_user_role()
    {
        if (!empty($this->arrst)) {
            $temp = \Tangerine365\lib\Tangerine365::getAclManager()->getRoleFromArraySt(
                $this->arrst
            );
            $GLOBALS["user_roles"] = array_flip($temp);
        }
    }

    public function saveInSession()
    {
        $ip = isset($_SERVER["HTTP_X_FORWARDED_FOR"])
            ? $_SERVER["HTTP_X_FORWARDED_FOR"]
            : $_SERVER["REMOTE_ADDR"];
        if (strpos($ip, ",") !== false) {
            $ip = substr($ip, 0, strpos($ip, ","));
        }
        $session = Session\SessionManager::getInstance()->getSession();
        $session->set($this->sprefix . "_idst", $this->idst);
        $session->set($this->sprefix . "_username", $this->userid);
        $session->set(
            $this->sprefix . "_stlist",
            Tangerine365Serializer::getInstance()->encode($this->arrst, "json")
        );
        $session->set($this->sprefix . "_log_ip", $ip);
        $session->set("user", $this);
        $session->save();
    }

    public function isAnonymous()
    {
        return strcmp($this->userid, "/Anonymous") == 0;
    }

    public function isLoggedIn()
    {
        return strcmp($this->userid, "/Anonymous") != 0;
    }

    public function getLogIp()
    {
        return Session\SessionManager::getInstance()
            ->getSession()
            ->get($this->sprefix . "_log_ip");
    }

    public function getIdSt()
    {
        return $this->idst;
    }

    public function getId()
    {
        return $this->idst;
    }

    public function getArrSt()
    {
        return $this->arrst;
    }

    public function getUserId()
    {
        return $this->userid;
    }

    /**
     * @return string
     */
    public function getFirstName()
    {
        return $this->firstName;
    }

    /**
     * @return string
     */
    public function getLastName()
    {
        return $this->lastName;
    }

    /**
     * Get user's full name (First + Last)
     *
     * @return string
     */
    public function getFullName(): string
    {
        $first = trim($this->firstName ?? '');
        $last = trim($this->lastName ?? '');
        return trim($first . ' ' . $last);
    }

    /**
     * @return string
     */
    public function getEmail()
    {
        return $this->email;
    }

    public function hasAvatar()
    {
        return !empty($this->avatar);
    }

    /**
     * @return string
     */
    public function getAvatar(): string
    {
        $baseUrl  = \Tangerine365\lib\Get::sett('url');
        $basePath = \Tangerine365\lib\Get::rel_path('base');
        $photoPath = \Tangerine365\lib\Get::sett('pathphoto');
        // served by this installation itself: the 'url' setting can name another host (and ends in '/')
        $defaultAvatar = rtrim($basePath, '/') . '/templates/standard/images/standard/default-avatar.png';
        if (empty($this->avatar)) {
            return $defaultAvatar;
        }
        if(fsMethod()){
            $avatarUrl      = \Tangerine365\lib\Get::cfg("fsfilepath"). '/appCore/' . $photoPath . $this->avatar;
        }else{
            $avatarFilePath = $GLOBALS['where_files_relative'] . '/appCore/' . $photoPath . $this->avatar;
            $avatarUrl      = rtrim($baseUrl,'/') . '/' . _folder_files_ . '/appCore/' . $photoPath . $this->avatar;
            if (!file_exists($avatarFilePath)) {
                return $defaultAvatar;
            }
        }

        return $avatarUrl;
    }


    /**
     * @return string
     */
    public function getFacebookId()
    {
        return $this->facebookId;
    }

    /**
     * @return string
     */
    public function getTwitterId()
    {
        return $this->twitterId;
    }

    /**
     * @return string
     */
    public function getLinkedinId()
    {
        return $this->linkedinId;
    }

    /**
     * @return string
     */
    public function getGoogleId()
    {
        return $this->googleId;
    }

    /**
     * @return mixed|string
     */
    public function getSprefix()
    {
        return $this->sprefix;
    }

    /**
     * @return bool
     */
    public function isUserLevel(): bool
    {
        return $this->user_level;
    }

    /**
     * @param mixed|string $sprefix
     * @return Tangerine365User
     */
    public function setSprefix($sprefix)
    {
        $this->sprefix = $sprefix;
        return $this;
    }

    /**
     * @param mixed $userid
     * @return Tangerine365User
     */
    public function setUserid($userid)
    {
        $this->userid = $userid;
        return $this;
    }

    /**
     * @param false|mixed $idst
     * @return Tangerine365User
     */
    public function setIdst($idst)
    {
        $this->idst = $idst;
        return $this;
    }

    /**
     * @param array|mixed $arrst
     * @return Tangerine365User
     */
    public function setArrst($arrst)
    {
        $this->arrst = $arrst;
        return $this;
    }

    /**
     * @return mixed
     */
    public function getUserPreference()
    {
        return $this->userPreference;
    }

    /**
     * @param mixed $userPreference
     * @return Tangerine365User
     */
    public function setUserPreference($userPreference)
    {
        $this->userPreference = $userPreference;
        return $this;
    }

    /**
     * @param mixed|string $firstName
     * @return Tangerine365User
     */
    public function setFirstName($firstName)
    {
        $this->firstName = $firstName;
        return $this;
    }

    /**
     * @param mixed|string $lastName
     * @return Tangerine365User
     */
    public function setLastName($lastName)
    {
        $this->lastName = $lastName;
        return $this;
    }

    /**
     * @param mixed|string $email
     * @return Tangerine365User
     */
    public function setEmail($email)
    {
        $this->email = $email;
        return $this;
    }

    /**
     * @param mixed|string $avatar
     * @return Tangerine365User
     */
    public function setAvatar($avatar)
    {
        $this->avatar = $avatar;
        return $this;
    }

    /**
     * @param mixed|string $facebookId
     * @return Tangerine365User
     */
    public function setFacebookId($facebookId)
    {
        $this->facebookId = $facebookId;
        return $this;
    }

    /**
     * @param mixed|string $twitterId
     * @return Tangerine365User
     */
    public function setTwitterId($twitterId)
    {
        $this->twitterId = $twitterId;
        return $this;
    }

    /**
     * @param mixed|string $linkedinId
     * @return Tangerine365User
     */
    public function setLinkedinId($linkedinId)
    {
        $this->linkedinId = $linkedinId;
        return $this;
    }

    /**
     * @param mixed|string $googleId
     * @return Tangerine365User
     */
    public function setGoogleId($googleId)
    {
        $this->googleId = $googleId;
        return $this;
    }

    /**
     * @param bool $user_level
     * @return Tangerine365User
     */
    public function setUserLevel(bool $user_level): Tangerine365User
    {
        $this->user_level = $user_level;
        return $this;
    }

    /**
     * @param array $userCourses
     * @return Tangerine365User
     */
    public function setUserCourses(array $userCourses): Tangerine365User
    {
        $this->userCourses = $userCourses;
        return $this;
    }

    /**
     * @param bool $ldapUser
     * @return Tangerine365User
     */
    public function setLdapUser(bool $ldapUser): Tangerine365User
    {
        $this->ldapUser = $ldapUser;
        return $this;
    }

    /**
     * @param bool $ldapUser
     * @return Tangerine365User
     */
    public function isLdapUser(): bool
    {
        return $this->ldapUser || isLdapUser($this->idst);
    }

    /**
     * @param bool $isFirstTimeLdapUser
     * @return Tangerine365User
     */
    public function setIsFirstTimeLdapUser(bool $isFirstTimeLdapUser): Tangerine365User
    {
        $this->isFirstTimeLdapUser = $isFirstTimeLdapUser;
        return $this;
    }

    /**
     * @param bool $isFirstTimeLdapUser
     * @return Tangerine365User
     */
    public function isFirstTimeLdapUser()
    {
        return $this->isFirstTimeLdapUser;
    }

    /**
     * @param bool $required2FA
     * @return Tangerine365User
     */
    public function required2FA()
    {
        return $this->required_2FA;
    }

    /**
     * @param bool $required2FA
     * @return Tangerine365User
     */
    public function setRequired2FA(bool $required2FA): Tangerine365User
    {
        $this->required_2FA = $required2FA;
        return $this;
    }

    /**
     * Determine if the user belongs to a tenant
     */
    public function isTenantUser(): bool
    {
        return $this->is_tenant_user && !$this->inPlatformScope();
    }

    /**
     * Get the tenant ID associated with the user
     */
    public function getTenantId(): ?int
    {
        return $this->inPlatformScope() ? null : $this->tenant_id;
    }

    /** The signed-in user is a 1Gov Super Administrator working on the base site (see OneGovAuthService::switchScope()). */
    private function inPlatformScope(): bool
    {
        if (!$this->is_tenant_user) {
            return false;
        }
        $session = Session\SessionManager::getInstance()->getSession();

        return (int) $this->idst === (int) $session->get($this->sprefix . '_idst', 0) && \TenantContext::isPlatformScope();
    }

    /**
     * Set tenant ID and mark user as tenant
     */
    public function setTenantId(?int $tenantId): self
    {
        $this->tenant_id = $tenantId;
        $this->is_tenant_user = !is_null($tenantId);
        return $this;
    }

    /**
     * Manually set tenant user flag
     */
    public function setIsTenantUser(bool $flag): self
    {
        $this->is_tenant_user = $flag;
        return $this;
    }

    /**
     * static public function for load user from session.
     *
     * @param string $prefix optional prefix for session publiciables
     *
     * @return mixed Tangerine365User instance of logged in user if found user in session
     *               FALSE otherwise
     **/
    public static function &createFormaUserFromSession($prefix = "base")
    {
        $session = Session\SessionManager::getInstance()->getSession();
        if ($session->has("user_enter_time")) {
            $session->set("user_enter_time", date("Y-m-d H:i:s"));
        }

        if ($session->has($prefix . "_username")) {
            $du = new Tangerine365User($session->get($prefix . "_username"), $prefix);

            $session->save();

            return $du;
        } else {
            // rest auth
            if (Get::sett("use_rest_api") != "off") {
                require_once _base_ . "/api/lib/lib.rest.php";

                if (Get::sett("rest_auth_method") == _REST_AUTH_TOKEN) {
                    //require_once(_base_.'/lib/lib.utils.php');
                    $token = Get::req("auth", DOTY_ALPHANUM, "");

                    if ($token) {
                        $id_user = \RestAPI::getUserIdByToken($token);
                        if ($id_user) {
                            $user_manager = new \Tangerine365ACLManager();
                            $user_info = $user_manager->getUser(
                                $id_user,
                                false
                            );

                            if ($user_info != false) {
                                $username = $user_info[ACL_INFO_USERID];
                                $du = new Tangerine365User($username, $prefix);
                                $session->set(
                                    "last_enter",
                                    $user_info[ACL_INFO_LASTENTER]
                                );

                                $du->setLastEnter(date("Y-m-d H:i:s"));
                                $du->loadUserSectionST();
                                $du->saveInSession();
                                $session->save();

                                return $du;
                            }
                        }
                    }
                }
            }

            // kerberos and similar auth
            if (Get::sett("auth_kerberos") == "on") {
                if (isset($_SERVER["REMOTE_USER"])) {
                    // extract username
                    $username = addslashes(
                        substr(
                            $_SERVER["REMOTE_USER"],
                            0,
                            strpos($_SERVER["REMOTE_USER"], "@")
                        )
                    );
                    $user_manager = new \Tangerine365ACLManager();
                    $user_info = $user_manager->getUser(false, $username);
                    if ($user_info != false) {
                        $du = new Tangerine365User($username, $prefix);

                        $du->setLastEnter(date("Y-m-d H:i:s"));
                        $session->save();
                        $du->loadUserSectionST();
                        $du->saveInSession();

                        return $du;
                    }
                }
            }
            $du = new Tangerine365User("/Anonymous", $prefix);

            return $du;
        }
    }

    /**
     * static public function for load user from login e password.
     *
     * @param string $login    login of the user
     * @param string $password password of the user in clear text
     * @param string $prefix   optional prefix for session publiciables
     *
     * @return mixed Tangerine365User instance of logged in user if success in login
     *               FALSE otherwise
     **/
    public static function &createFormaUserFromLogin($login,$password,$prefix = "base",$new_lang = false) {
        if (empty($login) || empty($password)) {
            $false_public = false;

            return $false_public;
        }

        $user_manager = new \Tangerine365ACLManager();
        $user_info = null;
        $login = trim($login);

        $ldapuser = false;
        if (Get::sett("ldap_used") == "on") {
            if ($password == "") {
                $false_public = false;

                return $false_public;
            }

            $ldapuser = true;

            $user_info = $user_manager->getUser(false, $login);
            //connect to ldap server
            if (
                !($ldap_conn = @ldap_connect(
                    Get::sett("ldap_server"),
                    Get::sett("ldap_port", "389")
                ))
            ) {
                \Events::trigger('core.logger.systemlog', [
                    'action'    => 'LDAP CONNECTION ERROR',
                    'details'   => "Failed to connect to the LDAP server.<br>" .
                                   "LDAP Error Number: " . ldap_errno($ldap_conn) . "<br>" .
                                   "LDAP Error Message: " . ldap_error($ldap_conn) . "<br>",
                    'page_url'  => $_SERVER['HTTP_REFERER'] ?? '',
                    'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3)
                ]);
                exit("Could not connect to ldap server");
            }
            //set ldap protocol
            ldap_set_option($ldap_conn, LDAP_OPT_PROTOCOL_VERSION, 3);
            ldap_set_option($ldap_conn, LDAP_OPT_TIMELIMIT, 10);
            ldap_set_option($ldap_conn, LDAP_OPT_REFERRALS, 0);

            //bind on server
            // $ldap_user = preg_replace(
            //     '/\$user/',
            //     $login,
            //     Get::sett("ldap_user_string")
            // );

            $basedn = Get::sett("ldap_user_string");
            $ldap_bind_dn = Get::sett("ldap_bind_dn");
            $ldap_uid = Get::sett("ldap_uid");
            $ldap_bind_password = Get::sett("ldap_bind_password");

            ldap_bind($ldap_conn, $ldap_bind_dn, $ldap_bind_password);
            $ldapUsersrc = ldap_search($ldap_conn, $basedn, "$ldap_uid=$login");
            $ldapUserArr = [];
            $dn = '';
            if (!empty($ldapUsersrc) && ldap_count_entries($ldap_conn, $ldapUsersrc) > 0) {
                $ldapUserArr = ldap_get_entries($ldap_conn,$ldapUsersrc);
                $dn = ldap_get_dn($ldap_conn, ldap_first_entry($ldap_conn, $ldapUsersrc));
            }
            //for dev env//
            // if(\EnvUtil::getEnv('APP_ENV') == 'dev'){
            //     $dn = $basedn;
            //     $ldapUserArr = [];
            // }
            if (empty($dn) || !@ldap_bind($ldap_conn, $dn, $password)) {
                $ldapuser = false;
                $ldapFallback = Get::sett("ldap_alternate_check") == "on";
                \Tangerine365\lib\Audit\AuditLog::record('LDAP LOGIN ERROR', [
                    'summary' => $ldapFallback
                        ? 'LDAP authentication failed; falling back to local password check'
                        : 'LDAP authentication failed',
                    'event_type' => 'auth.ldap_failed',
                    'category' => 'security',
                    'result' => \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
                    'severity' => 'warning',
                    'context' => [
                        'Attempted Username' => $login,
                        'LDAP Error Number' => ldap_errno($ldap_conn),
                        'LDAP Error Message' => ldap_error($ldap_conn),
                        'Local Password Fallback' => $ldapFallback ? 'Yes' : 'No',
                    ],
                    'userid' => $login,
                ]);
                ldap_unbind($ldap_conn);
                if (Get::sett("ldap_alternate_check") == "on") {
                    $ldapuser = false;
                    if ($user_info && $user_info[ACL_INFO_VALID] != "1") {
                        return ACCOUNT_SUSPENDED;
                    }
                    if (
                        !$user_manager->password_verify_update(
                            $password,
                            $user_info[ACL_INFO_PASS],
                            $user_info[ACL_INFO_IDST]
                        )
                    ) {
                        return false;
                    }
                } else {
                    $false_public = false;

                    return $false_public;
                }
                // End edit
            }
            if (is_resource($ldap_conn)) {
                ldap_unbind($ldap_conn);
            }
        } else {
            $user_info = $user_manager->getUser(false, $login);
            // first login
            if ($user_info === false) {
                return false;
            }

            if ($user_info && $user_info[ACL_INFO_VALID] != "1") {
                return ACCOUNT_SUSPENDED;
            }

            if (
                !$user_manager->password_verify_update(
                    $password,
                    $user_info[ACL_INFO_PASS],
                    $user_info[ACL_INFO_IDST]
                )
            ) {
                return false;
            }
        }
        $session = Session\SessionManager::getInstance()->getSession();
        !is_null($user_info[ACL_INFO_LASTENTER]) ? setLastEnter($user_info[ACL_INFO_LASTENTER]) : setLastEnter(date("Y-m-d H:i:s"));
        $session->remove($prefix . "_idst");
        $du = new Tangerine365User($login, $prefix);
        $du = $du->setLdapUser($ldapuser);

        if ($ldapuser && empty($user_info)) {
            $du = $du->setUserid($login);
            $du = $du->setIsFirstTimeLdapUser(true);
            if (!empty($ldapUserArr)){
                $ldapUserData = self::extractUserInfoFromLdap($ldapUserArr);

                if(!empty($ldapUserData) && !empty($ldapUserData['userid'])  && !empty($ldapUserData['email'])  && !empty($ldapUserData['firstname'])  && !empty($ldapUserData['lastname'])){
                    $resp = $user_manager->registerLdapUser($ldapUserData);
                    $newUser = $user_manager->getUser(false, $login);
                    if ($newUser) {
                        self::syncLdapProfileFields($newUser[ACL_INFO_IDST], $ldapUserData);
                    }
                }
            }
        }else if($ldapuser && $user_info){
            sql_query("UPDATE core_user SET is_ldap=1 WHERE idst=".$user_info['idst']." AND (is_ldap <> 1 OR is_ldap IS NULL)");
            self::syncLdapProfileFields($user_info[ACL_INFO_IDST], self::extractUserInfoFromLdap($ldapUserArr));
        }

        //check if 2FA is enabled
        $du = $du->setRequired2FA(false);
        \Tangerine2FA::init();
        if (\Tangerine2FA::require2FAIfAllowed($login, $du->getUserLevelId())) {
            $du = $du->setRequired2FA(true);
        }
        if(in_array($du->getUserLevelId(),[ADMIN_GROUP_GODADMIN,ADMIN_GROUP_ADMIN]) || isSpecialUser($login)){
            $currentIp = $_SERVER['REMOTE_ADDR'];
            $lastLoginIp = $du->getLastLoginIp();

            if ($lastLoginIp !== $currentIp) {
                // only recorded here: the new-device notice is sent once the sign-in is complete (see LoginDeviceNotifier)
                $du->setLastLoginIp($currentIp);
            }
        }

        // \Language policy
        if (!$new_lang && $session->has("forced_lang")) {
            $new_lang = \Lang::get();
        }
        if ($new_lang) {
            $du->getUserPreference()->setLanguage($new_lang);
        } else {
            if (!Get::cfg("demo_mode", false)) {
                \Lang::set($du->getUserPreference()->getLanguage());
            }
        }

        Session\SessionManager::getInstance()->getSession()->migrate();
        return $du;
    }

    public static function &createFormaUserFromField(
        $field_name,
        $field_val,
        $prefix = "base"
    ) {
        $user_manager = new \Tangerine365ACLManager();
        $user_info = $user_manager->getUserInfoByField($field_name, $field_val);

        $ret_value = false;
        if ($user_info === false) {
            return $ret_value;
        }

        if ($user_info[ACL_INFO_VALID] != "1") {
            return $ret_value;
        }

        $login = $user_info[ACL_INFO_USERID];
        $du = new Tangerine365User($login, $prefix);

        return $du;
    }

    public static function setupUser($user)
    {
        $user->loadUserSectionST();
        $user->saveInSession();

        resetTemplate();

        $session = Session\SessionManager::getInstance()->getSession();

//        $session->set("last_enter", $user->getLastEnter());
        $session->save();
        $user->setLastEnter(date("Y-m-d H:i:s"));
        $user->touchActivity(true);

        $session = Session\SessionManager::getInstance()->getSession();
    }

    public function setLastEnter($lastenter)
    {
        if (!$this->isAnonymous()) {
            return \Tangerine365\lib\Tangerine365::getAclManager()->updateUser(
                $this->idst,
                false,
                false,
                false,
                false,
                false,
                false,
                false,
                $lastenter
            );
        } else {
            return true;
        }
    }

    /**
     * Persist recent authenticated activity without changing the last-login time.
     * Writes are throttled per session to avoid updating core_user on every request.
     */
    public function touchActivity(bool $force = false): bool
    {
        if ($this->isAnonymous()) {
            return true;
        }

        $session = Session\SessionManager::getInstance()->getSession();
        $now = time();
        $lastTouch = (int) $session->get('user_activity_mark', 0);

        if (!$force && $lastTouch > ($now - REFRESH_LAST_ACTIVITY)) {
            return true;
        }

        $activityAt = date('Y-m-d H:i:s', $now);
        if (self::hasLastActivityColumn()) {
            $updated = sql_query(
                "UPDATE core_user SET last_activity_at = '{$activityAt}' " .
                'WHERE idst = ' . (int) $this->idst
            );
        } else {
            // Backward compatibility for installations that have not run the
            // last_activity_at migration yet.
            $updated = $this->setLastEnter($activityAt);
        }

        if ($updated) {
            $session->set('user_activity_mark', $now);
            $session->save();
        }

        return (bool) $updated;
    }

    public function getLastEnter()
    {
        if (!$this->isAnonymous()) {
            $user_info = \Tangerine365\lib\Tangerine365::getAclManager()->getUser(
                $this->getIdSt(),
                false
            );
            return date('d-m-Y g:i A', strtotime(getLastEnter() ?? $user_info[ACL_INFO_LASTENTER]));
        } else {
            return false;
        }
    }

    /**
     * This method load all security tokens associated to a section (course),
     * test the match with user and save in user session positive ST.
     *
     * @param string $section the section to load
     **/
    public function loadUserSectionST($section = false)
    {
        $this->arrst = \Tangerine365\lib\Tangerine365::getAcl()->getUserAllST(
            $this->userid
        );
        $this->load_user_role();
    }

    /**
     * @return 0 if the user password is not elapsed, 1 if the password is elapsed or a force change is
     */
    public function isPasswordElapsed()
    {
        //if the password is managed by an external program jump this procedure
        if (Get::sett("ldap_used") == "on") {
            return 0;
        }

        //change password forced from admin or is the first login. When a new user is created
        // and the setting for a change at irst login is active this flag wil be turned on
        $user_data = \Tangerine365\lib\Tangerine365::getAclManager()->getUser(
            $this->idst,
            false
        );
        if ($user_data[ACL_INFO_FORCE_CHANGE] == 1) {
            return 2;
        }

        // password expiration?
        if (!$user_data[ACL_INFO_PWD_EXPIRE_AT]) {
            return 0;
        }
        if (Get::sett("pass_max_time_valid", "0") != "0") {
            $pwd_expire = fromDatetimeToTimestamp(
                $user_data[ACL_INFO_PWD_EXPIRE_AT]
            );
            if (time() > $pwd_expire) {
                return 1;
            }
        }

        return 0;
    }

    /**
     * This method load all security tokens associated to a section (course),
     * test the match with user and save in user session positive ST.
     *
     * @param string $section the section to load
     **/
    public function saveUserSectionSTInSession($section)
    {
        $sprefix = $this->sprefix;
        $session = Session\SessionManager::getInstance()->getSession();
        if ($session->has($sprefix . "_stlist")) {
            $this->loadUserSectionST($section);
            $this->saveInSession();
        }
    }

    /**
     * This method test if in user's loaded ST ther'is a given ST.
     *
     * @param int $st the security token to test
     *
     * @return bool TRUE, FALSE
     **/
    public function matchUserST($st)
    {
        return in_array($st, $this->arrst);
    }

    /**
     * This method test if user has a role.
     *
     * @param string $roleid the role to test
     *
     * @return bool TRUE, FALSE
     **/
    public function matchUserRole($roleid)
    {
        if($this->user_level != ADMIN_GROUP_GODADMIN && $roleid == "/lms/admin/aggregated_certificate/view"){
            $roleid = "/lms/admin/aggregatedcertificate/view";
        }
        if (!isset($GLOBALS["user_roles"])) {
            $this->load_user_role();
        }
        if (
            $this->user_level == ADMIN_GROUP_GODADMIN &&
            \Tangerine365\lib\Tangerine365::getAclManager()->getRole(false, $roleid) ===
                false
        ) {
            return true;
        }

        return isset($GLOBALS["user_roles"][$roleid]);
    }

    /**
     * This method test if user has one of given roles.
     *
     * @param array $roles the array of roles to test
     *
     * @return bool TRUE, FALSE
     **/
    public function matchUserRoles($roles)
    {
        if (!isset($GLOBALS["user_roles"])) {
            $this->load_user_role();
        }

        foreach ($roles as $r) {
            if ($this->matchUserRole($GLOBALS["user_roles"][$r])) {
                return true;
            }
        }

        return false;
    }

    /**
     * This method test if user has all passed roles.
     *
     * @param array $roles the array of roles to test
     *
     * @return bool TRUE, FALSE
     **/
    public function matchUserAllRoles($roles)
    {
        if (!isset($GLOBALS["user_roles"])) {
            $this->load_user_role();
        }

        foreach ($roles as $r) {
            if (!$this->matchUserRole($GLOBALS["user_roles"][$r])) {
                return false;
            }
        }

        return true;
    }

    public function getUserLevelId()
    {
        return $this->user_level;
    }

    /**
     * Get the user's level as a readable string
     *
     * @return string
     */
    public function getUserLevel(): string
    {
        $lang = \Tangerine365Language::createInstance('admin_directory', 'framework');
        $levelId = $this->getUserLevelId();

        switch ($levelId) {
            case ADMIN_GROUP_GODADMIN:
                return $lang->def('_DIRECTORY_' . ADMIN_GROUP_GODADMIN);
            case ADMIN_GROUP_ADMIN:
                return $lang->def('_DIRECTORY_' . ADMIN_GROUP_ADMIN);
            case ADMIN_GROUP_USER:
                return $lang->def('_DIRECTORY_' . ADMIN_GROUP_USER);
            default:
            return (string) $levelId ?: 'Unknown';
        }
    }

    /** Modifica per inversione cognome nome ... meglio nome cognome **/
    public function getUserName()
    {
        $userId = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        $user_info = \Tangerine365\lib\Tangerine365::getAclManager()->getUser(
            $userId,
            false
        );

        if (!$user_info) {
            return "";
        }

        $firstName = $user_info[ACL_INFO_FIRSTNAME] ?? "";
        $lastName = $user_info[ACL_INFO_LASTNAME] ?? "";

        return trim($firstName . " " . $lastName) ?:
            \Tangerine365\lib\Tangerine365::getAclManager()->relativeId(
                $user_info[ACL_INFO_USERID]
            );
    }

    public function getPreference($preference_path)
    {
        return $this->userPreference->getPreference($preference_path);
    }

    public function getQuotaLimit()
    {
        $user_quota = $this->userPreference->getPreference(
            "user_rules.user_quota"
        );
        if ($user_quota == USER_QUOTA_INHERIT) {
            $user_quota = Get::sett("user_quota");
        }

        return $user_quota;
    }

    public function getUsedQuota()
    {
        $user_quota = $this->userPreference->getPreference(
            "user_rules.user_quota_used"
        );

        return $user_quota;
    }

    /**
     * This public function return the myfile table.
     */
    public function getMyFilesTable()
    {
        return $GLOBALS["prefix_fw"] . "_user_myfiles";
    }

    /**
     * This public function return the setting user table.
     */
    public function getSettingUserTable()
    {
        return $GLOBALS["prefix_fw"] . "_setting_user";
    }

    /**
     * This public function update the used space of an user.
     *
     * @$id_user --> The idst of the user to update
     */
    public function updateUserUsedSpace($id_user)
    {
        $used_space = _US_EMPTY;

        $query =
            "SELECT SUM(size)
			FROM " .
            $this->getMyFilesTable() .
            '
			WHERE owner = "' .
            $id_user .
            '"';

        $myfile_size = sql_fetch_row(sql_query($query));

        if ($myfile_size[0]) {
            $used_space = $myfile_size[0];
        }

        $control_query =
            "SELECT *" .
            " FROM " .
            $this->getSettingUserTable() .
            "" .
            " WHERE id_user = '" .
            $id_user .
            "'" .
            " AND path_name = 'user_rules.user_quota_used'";

        $result = sql_fetch_row(sql_query($control_query));

        if ($result[0]) {
            $update_query =
                "UPDATE " .
                $this->getSettingUserTable() .
                "" .
                " SET value = '" .
                $used_space .
                "'" .
                " WHERE id_user = '" .
                $id_user .
                "'" .
                " AND path_name = 'user_rules.user_quota_used'";

            if ($result = sql_query($update_query)) {
                return true;
            }

            return false;
        } else {
            $insert_query =
                "INSERT INTO " .
                $this->getSettingUserTable() .
                "" .
                " (path_name, id_user, value)" .
                " VALUES ('user_rules.user_quota_used', '" .
                $id_user .
                "', '" .
                $used_space .
                "')";

            if ($result = sql_query($insert_query)) {
                return true;
            }

            return false;
        }
    }

    public static function extractUserInfoFromLdap_old($data){
        $userInfo = [
            'userid' => '',
            'email' => '',
            'firstname' => '',
            'lastname' => ''
        ];
        if(empty($data)){
            return [];
        }

        foreach ($data[0] as $key => $value) {
            switch ($key) {
                case 'sn':
                    $userInfo['lastname'] = $value['0'];
                    break;
                case 'givenname':
                    $userInfo['firstname'] = $value['0'];
                    break;
                case 'samaccountname':
                    $userInfo['userid'] = $value['0'];
                    break;
                case 'userprincipalname':
                    $userInfo['email'] = strtolower($value['0']);
                    break;
            }
        }

        return $userInfo;
    }

    public static function extractUserInfoFromLdap($data)
    {
        if (empty($data) || !isset($data[0]) || !is_array($data[0])) {
            return [];
        }

        $map = [
            'sn' => 'lastname',
            'givenname' => 'firstname',
            'samaccountname' => 'userid',
            'userprincipalname' => 'email',
            'displayname' => 'display_name',
            'title' => 'job_title',
            'employeeid' => 'employee_id',
            'employeenumber' => 'employee_id', // wins over employeeid when the entry has both
            'department' => 'department',
            'company' => 'company',
            'telephonenumber' => 'phone',
            'physicaldeliveryofficename' => 'office',
            'mail' => 'alternate_email',
        ];

        $userInfo = array_fill_keys(array_values($map), '');

        foreach ($map as $ldapKey => $infoKey) {
            if (!empty($data[0][$ldapKey][0])) {
                $value = $data[0][$ldapKey][0];
                $userInfo[$infoKey] = in_array($infoKey, ['email', 'alternate_email']) ? strtolower($value) : $value;
            }
        }

        return $userInfo;
    }

    /**
     * Sets the user's employee id, department and job role from the LDAP entry read at sign-in, so a change in the
     * directory carries over. An attribute the entry does not have is left as it is on the user (empty for a directory
     * that never has it).
     */
    public static function syncLdapProfileFields($idst, $ldapUserData)
    {
        if (empty($ldapUserData) || !sql_column_exists('core_user', 'employee_id')) {
            return;
        }
        foreach (['employee_id' => 'employee_id', 'department' => 'department', 'job_role' => 'job_title'] as $column => $key) {
            $value = trim((string) ($ldapUserData[$key] ?? ''));
            if ($value !== '') {
                $value = "'" . sql_escape_string(mb_substr($value, 0, 255)) . "'";
                sql_query("UPDATE core_user SET $column = $value WHERE idst = " . (int) $idst . " AND ($column IS NULL OR $column <> $value)");
            }
        }
    }


    public function setLastLoginIp($ip)
    {
        if (!$this->isAnonymous()) {
            return \Tangerine365\lib\Tangerine365::getAclManager()->updateUser(
                $this->idst,
                false,
                false,
                false,
                false,
                false,
                false,
                false,
                false,
                false,
                false,
                false,
                false,
                false,
                false,
                $ip
            );
        } else {
            return true;
        }
    }

    public function getLastLoginIp()
    {
        if (!$this->isAnonymous()) {
            $user_info = \Tangerine365\lib\Tangerine365::getAclManager()->getUser(
                $this->getIdSt(),
                false
            );
            return $user_info[ACL_INFO_LAST_LOGIN_IP];
        } else {
            return false;
        }
    }

    public function isAdmin(){
        $userLevel = $this->getUserLevelId();
        if (empty($userLevel) || !in_array($userLevel, [ADMIN_GROUP_GODADMIN, ADMIN_GROUP_ADMIN], true)) {
            return false;
        }
        return true;
    }

    public function isSuperAdmin(){
        $userLevel = $this->getUserLevelId();
        if (empty($userLevel) || !in_array($userLevel, [ADMIN_GROUP_GODADMIN], true)) {
            return false;
        }
        return true;
    }
}
