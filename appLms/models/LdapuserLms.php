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

defined("IN_TANGERINE365") or exit("Direct access is forbidden.");

class LdapuserLms extends Model
{
    protected $db;
    protected $error;
    protected $pmodel;
    protected $acl;
    protected $aclmanager;
    private $lang;

    public function __construct()
    {
        $this->db = \Tangerine365\db\DbConn::getInstance();
        $this->error = false;
        parent::__construct();
        $this->aclmanager = \Tangerine365\lib\Tangerine365::getAclManager();
        $this->acl = \Tangerine365\lib\Tangerine365::getAcl();
        $this->lang = Tangerine365Language::createInstance(
            "register",
            \Tangerine365\lib\Get::cur_plat()
        );
    }

    public function firstTimeLdapUser()
    {
        $curUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();

        return $curUser->isFirstTimeLdapUser();
    }

    public function register($userData)
    {
        $response = [
            "success" => false,
            "message" => "An error occured while saving your data",
        ];
        if (empty($userData)) {
            $response["message"] = Lang::t("_SOME_MANDATORY_EMPTY", "register");
        } else {
            $userIdExist = $this->isUserIdExists($userData["userid"]);
            $emailExist = $this->isEmailExists($userData["email"]);

            if ($userIdExist) {
                $response["message"] =
                    "Username already exist please contact your administrator or try again";
            } elseif ($emailExist) {
                $response["message"] =
                    "User with specified Email already exist please contact your administrator or use a different email";
            } else {
                $userIdst = $this->aclmanager->registerUser(
                    $userData["userid"], // $userid
                    $userData["firstname"], // $firstname
                    $userData["lastname"], // $lastname
                    Tangerine365ACLManager::noLocalPassword(), // $pass: never taken from the form
                    $userData["email"], // $email
                    "", // $avatar
                    "", // $signature
                    true // $alredy_encripted
                );
                if ($userIdst) {
                    if(sql_column_exists('core_user','is_ldap')){
                        sql_query("UPDATE core_user SET is_ldap=1 WHERE idst=$userIdst");
                    }

                    $this->aclmanager->updateUser(
                        $userIdst,
                        false,
                        false,
                        false,
                        false,
                        false,
                        false,
                        false,
                        date("Y-m-d H:i:s")
                    );

                    updateUserSessionToken($userIdst);
                    $precompileLms = new PrecompileLms();
                    $policy_id = $precompileLms->getPrivacyPolicyId();
                    $precompileLms->setAcceptingPolicy($userIdst, $policy_id, true);

                    // subscribe to base group
                    $idst_usergroup = $this->aclmanager->getGroup(
                        false,
                        ADMIN_GROUP_USER
                    );
                    $idst_usergroup = $idst_usergroup[ACL_INFO_IDST];

                    $idst_oc = $this->aclmanager->getGroup(false, "/oc_0");
                    $idst_oc = $idst_oc[ACL_INFO_IDST];

                    $idst_ocd = $this->aclmanager->getGroup(false, "/ocd_0");
                    $idst_ocd = $idst_ocd[ACL_INFO_IDST];

                    $this->aclmanager->addToGroup($idst_usergroup, $userIdst);
                    $this->aclmanager->addToGroup($idst_oc, $userIdst);
                    $this->aclmanager->addToGroup($idst_ocd, $userIdst);

                    //  aggiunta notifica UserNewWaiting
                    require_once _base_ . "/lib/lib.eventmanager.php";

                    // set as recipients all who can approve a waiting user
                    $msg_c_new = new EventMessageComposer();

                    $msg_c_new->setSubjectLangText(
                        "email",
                        "_TO_NEW_USER_SBJ",
                        false
                    );
                    $msg_c_new->setBodyLangText("email", "_TO_NEW_USER_TEXT", [
                        "[url]" => Tangerine365\lib\Get::site_url(),
                    ]);
                    $idst_approve = $this->acl->getRoleST(
                        "/framework/admin/directory/approve_waiting_user"
                    );
                    $recipients = $this->aclmanager->getAllRoleMembers(
                        $idst_approve
                    );

                    if (!empty($recipients)) {
                        createNewAlert(
                            "UserNewWaiting",
                            "directory",
                            "edit",
                            "1",
                            "User waiting for approvation",
                            $recipients,
                            $msg_c_new
                        );
                    }
                    // end

                    $response = [
                        "success" => true,
                        "message" =>
                            "Your record has been updated successfully",
                    ];
                } else {
                    $response["message"] = "Sorry An error occured while saving your data please Try again";
                }
            }
        }
        return $response;
    }

    public function getLdapUserInfo($userid){
        $userInfo = [];
        if(empty($userid)){
            return [];
        }
        $userid = $this->aclmanager->absoluteId($userid);
        $query = "SELECT * FROM core_user WHERE userid ='$userid' LIMIT 1";
        $res = sql_query($query);
        if ($res && $this->db->num_rows($res) > 0) {
            $userInfo = $this->db->fetch_assoc($res);
        }

        return $userInfo;
    }

    public function isUserIdExists($userId)
    {
        $userId = $this->aclmanager->absoluteId($userId);
        $query = "SELECT userid FROM core_user WHERE userid ='$userId' LIMIT 1";
        $res = sql_query($query);
        if ($res) {
            return $this->db->num_rows($res) > 0;
        }

        return false;
    }
    public function isEmailExists($email)
    {
        $query = "SELECT email FROM core_user WHERE email ='$email' LIMIT 1";
        $res = sql_query($query);
        if ($res) {
            return $this->db->num_rows($res) > 0;
        }

        return false;
    }

    /**
     * Set if the user has accepted the privacy policy or not.
     *
     * @param int  $id_user  the idst of the user who is accepting/refusing privacy policy
     * @param bool $accepted true if the policy has been accepted by the user, false otherwise
     *
     * @return bool
     */
    public function setAcceptingPolicy($id_user, $id_policy, $accepted = true)
    {
        //check input values
        if ((int) $id_user <= 0) {
            return false;
        }

        //set value in DB - old method
        //$query = "UPDATE %adm_user SET privacy_policy = ".($accepted ? "1" : "0")
        //	." WHERE idst = ".(int)$id_user;
        //$res = sql_query($query);

        if ($accepted) {
            // set value in DB - new method
            $query =
                "INSERT INTO %adm_privacypolicy_user (id_policy, idst, accept_date) VALUES (" .
                (int) $id_policy .
                ", " .
                (int) $id_user .
                ", '" .
                date("Y-m-d H:i:s") .
                "' ) ";
            $res = sql_query($query);
        }

        // To be refactored
        return $res ? true : false;
    }

    /** Where to go once this step is done: the landing page every login uses (System Configuration) */
    public function getHomeUrl()
    {
        return Tangerine365\lib\Get::home_page_req();
    }
}
