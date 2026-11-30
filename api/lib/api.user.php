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

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

use Tangerine365\lib\Encryption\SSLEncryption;
use Tangerine365\lib\Tangerine365User;
use Tangerine365\lib\Get;

require_once _base_ . '/api/lib/lib.api.php';
require_once _base_ . '/appLms/lib/lib.course.php';
require_once _base_ . '/appLms/lib/lib.date.php';
require_once _base_ . '/appLms/models/MycertificateLms.php';

class User_API extends API
{
    /** Route: GET|POST /api/user/profile. */
    public function profile($params)
    {
        try {
            $currentUser = Tangerine365User::getCurrentUser();
            if ($currentUser->isAnonymous()) {
                http_response_code(401);
                return ['success' => false, 'message' => 'User is not authenticated'];
            }

            return [
                'success' => true,
                'message' => 'Profile fetched successfully',
                'data' => $this->getFullProfileData((int)$currentUser->getIdSt()),
            ];
        } catch (\Throwable $e) {
            http_response_code(500);
            return ['success' => false, 'message' => 'An unexpected error occurred. Please try again later.'];
        }
    }

    private function getFullProfileData(int $idst): array
    {
        $userData = $this->aclManager->getUser($idst, false);
        if (!$userData) {
            return [];
        }

        $profileDetailDefaults = [
            'date_of_birth' => null,
            'marital_status' => null,
            'department' => null,
            'education_level' => null,
            'discipline' => null,
            'professional_cert' => null,
            'learning_interest' => null,
            'hobby' => null,
            'organization_grade' => null,
            'years_in_org' => null,
        ];
        $storedProfileDetail = $this->aclManager->getUserProfileDetail($idst);
        $profileDetail = array_merge($profileDetailDefaults, is_array($storedProfileDetail) ? $storedProfileDetail : []);
        unset($profileDetail['id'], $profileDetail['user_idst'], $profileDetail['created_at'], $profileDetail['updated_at']);

        $customFields = [];
        $details = $this->getUserDetails($idst);
        if (!empty($details['success']) && !empty($details['details']['custom_fields'])) {
            $customFields = $details['details']['custom_fields'];
        }

        $language = '';
        $languageCode = '';
        try {
            require_once _base_ . '/lib/lib.preference.php';
            $userPreferences = new UserPreferences($idst);
            $language = $userPreferences->getLanguage();
            $languageCode = $userPreferences->getLanguageCode();
        } catch (\Throwable $e) {
            $language = \Lang::get();
        }

        $avatarPath = $this->normalizeWebPath($userData[ACL_INFO_AVATAR] ?? '');

        return array_merge([
            'idst' => (int)$userData[ACL_INFO_IDST],
            'userid' => $this->aclManager->relativeId($userData[ACL_INFO_USERID]),
            'firstname' => $userData[ACL_INFO_FIRSTNAME],
            'lastname' => $userData[ACL_INFO_LASTNAME],
            'fullname' => trim($userData[ACL_INFO_FIRSTNAME] . ' ' . $userData[ACL_INFO_LASTNAME]),
            'email' => $userData[ACL_INFO_EMAIL],
            'avatar' => $this->normalizeWebUrl($avatarPath),
            'avatarPath' => $avatarPath,
            'valid' => (bool)($userData[ACL_INFO_VALID] ?? true),
            'register_date' => $userData[ACL_INFO_REGISTER_DATE] ?? null,
            'last_enter' => $userData[ACL_INFO_LASTENTER] ?? null,
            'language' => $language,
            'language_code' => $languageCode,
            'timezone' => Get::cfg('timezone', date_default_timezone_get()),
        ], $profileDetail, ['custom_fields' => $customFields]);
    }

    protected function _getBranch($like, $parent = false, $lang_code = false)
    {
        if (!$like) {
            return false;
        }
        $query = 'SELECT oct.idOrg FROM %adm_org_chart as oc JOIN %adm_org_chart_tree as oct '
            . " ON (oct.idOrg = oc.id_dir) WHERE oc.translation LIKE '" . addslashes($like) . "'";
        if ($lang_code !== false) { //TO DO: check if lang_code is valid
            $query .= " AND oc.lang_code = '" . $lang_code . "'";
        }
        if ($parent !== false) {
            $query .= ' AND oct.idParent = ' . (int)$parent;
        }
        $res = sql_query($query);
        if ($this->db->num_rows($res) > 0) {
            list($output) = $this->db->fetch_row($res);

            return $output;
        } else {
            return false;
        }
    }

    //  return idOrg using org chart code
    protected function _getBranchByCode($like, $parent = false, $lang_code = false)
    {
        if (!$like) {
            return false;
        }

        $query = 'SELECT oct.idOrg FROM %adm_org_chart as oc JOIN %adm_org_chart_tree as oct '
            . " ON (oct.idOrg = oc.id_dir) WHERE oct.code LIKE '" . addslashes($like) . "'";
        if ($lang_code !== false) { //TO DO: check if lang_code is valid
            $query .= " AND oc.lang_code = '" . $lang_code . "'";
        }
        if ($parent !== false) {
            $query .= ' AND oct.idParent = ' . (int)$parent;
        }

        $res = sql_query($query);
        if ($this->db->num_rows($res) > 0) {
            list($output) = $this->db->fetch_row($res);

            return $output;
        } else {
            return false;
        }
    }

    public function checkUserIdst($idst)
    {
        $output = false;
        if (is_numeric($idst)) {
            $res = sql_query('SELECT * FROM %adm_user WHERE idst=' . $idst);
            $output = ($this->db->num_rows($res) > 0);
        }

        return $output;
    }

    public function createUser($params, $userdata)
    {
        if (defined('_API_DEBUG') && _API_DEBUG) {
            file_put_contents('create_user.txt', "\n\n----------------\n\n" . print_r($params, true) . ' || ' . print_r($userdata, true), FILE_APPEND);
        }

        $set_idst = (isset($params['idst']) ? $params['idst'] : false);

        $userdata = (!isset($userdata['username']) && isset($params)) ? $params : $userdata;

        if (!isset($userdata['username'])) {
            return false;
        }

        if (!isset($userdata['sendmail']) || $userdata['sendmail'] == '') {
            $sendMailToUser = false;
        } else {
            $sendMailToUser = true;
        }

        if (!isset($userdata['password']) || $userdata['password'] == '') {
            $userdata['password'] = \Tangerine365\lib\Tangerine365::getAclManager()->random_password();
            $sendMailToUser = true;
        }

        $username = $userdata['username'];
        $orgId = (isset($userdata['orgid']) ? $userdata['orgid'] : null);
        $userid = TenantContext::formatUserId($username, $orgId);

        $output = $this->aclManager->registerUser(
            $userid,
            (isset($userdata['firstname']) ? $userdata['firstname'] : ''),
            (isset($userdata['lastname']) ? $userdata['lastname'] : ''),
            (isset($userdata['password']) ? $userdata['password'] : ''),
            (isset($userdata['email']) ? $userdata['email'] : ''),
            '',
            (isset($userdata['signature']) ? $userdata['signature'] : ''),
            false, // alredy_encripted
            $set_idst,
            (isset($userdata['pwd_expire_at']) ? $userdata['pwd_expire_at'] : ''),
            (isset($userdata['force_change']) ? $userdata['force_change'] : 0),
            '', '', '', '',
            (isset($userdata['orgid']) ? $userdata['orgid'] : null), 1, true
        );

        $id_user = $output['idst'];

        if (!$id_user) {
            if (defined('_API_DEBUG') && _API_DEBUG) {
                file_put_contents('create_user.txt', '?!: ' . var_export($id_user, true), FILE_APPEND);
            }
            return $output;
        }

        //TODO: EVT_OBJECT (§)
        //$event = new \appLms\Events\Api\ApiUserRegistrationEvent();
        //$event->setId($id_user);
        //TODO: EVT_LAUNCH (&)
        //\appCore\Events\DispatcherManager::dispatch(\appLms\Events\Api\ApiUserRegistrationEvent::EVENT_NAME, $event);

        // suspend
        if (isset($userdata['valid']) && $userdata['valid'] == '0') {
            $res = $this->aclManager->suspendUser($id_user);
        }

        // registration code:
        if ($id_user && !empty($userdata['reg_code']) && !empty($userdata['reg_code_type'])) {
            require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.usermanager.php');
            $user_manager = new UserManager();
            $uma = new UsermanagementAdm();
            $reg_code_res = $user_manager->_render->processRegistrationCode(
                $this->aclManager, $uma, $id_user, $userdata['reg_code'], $userdata['reg_code_type']
            );
            if ($reg_code_res['success'] == false) {
                $this->aclManager->deleteUser($id_user);
                http_response_code(400);
                $output = ['success' => false, 'message' => 'Registration Code Error: ' . $reg_code_res['msg']];
                $id_user = false;

                return $output;
            }
        }

        if ($id_user) {
            if (!isset($userdata['role'])) {
                $level = ADMIN_GROUP_USER;
            } else {
                switch ($userdata['role']) {
                    case 'godadmin':
                        $level = ADMIN_GROUP_GODADMIN;
                        break;
                    case 'admin':
                        $level = ADMIN_GROUP_ADMIN;
                        break;
                    default:
                        $level = ADMIN_GROUP_USER;
                        break;
                }
            }

            //subscribe to std groups
            $group = $this->aclManager->getGroupST($level); //'/framework/level/user');
            $this->aclManager->addToGroup($group, $id_user);
            $group = $this->aclManager->getGroupST('/oc_0');
            $this->aclManager->addToGroup($group, $id_user);
            $group = $this->aclManager->getGroupST('/ocd_0');
            $this->aclManager->addToGroup($group, $id_user);

            if (isset($userdata['language'])) {
                require_once _base_ . '/lib/lib.preference.php';
                $user_pref = new UserPreferences($id_user);
                $user_pref->setLanguage($userdata['language']);
            }

            //check if some additional fields have been set
            $okcustom = true;
            if (isset($userdata['_customfields'])) {
                require_once _adm_ . '/lib/lib.field.php';
                $fields = &$userdata['_customfields'];
                if (count($fields) > 0) {
                    $fl = new FieldList();
                    $okcustom = $fl->storeDirectFieldsForUser($id_user, $fields);
                }
            }

            $entities = [];

            if (isset($userdata['orgid']) && !empty($userdata['orgid'])) {
                $oc = $this->aclManager->getGroupST('/oc_' . $orgId);
                $ocd = $this->aclManager->getGroupST('/ocd_' . $orgId);
                $this->aclManager->addToGroup($oc, $id_user);
                $this->aclManager->addToGroup($ocd, $id_user);
                $entities[$oc] = $oc;
                $entities[$ocd] = $ocd;

            }

            if (isset($userdata['orgchart'])) {
                $branches = explode(';', $userdata['orgchart']);
                if (is_array($branches)) {
                    foreach ($branches as $branch) {
                        $idOrg = $this->_getBranch($branch);

                        if ($idOrg !== false) {
                            $oc = $this->aclManager->getGroupST('/oc_' . $idOrg);
                            $ocd = $this->aclManager->getGroupST('/ocd_' . $idOrg);
                            $this->aclManager->addToGroup($oc, $id_user);
                            $this->aclManager->addToGroup($ocd, $id_user);
                            $entities[$oc] = $oc;
                            $entities[$ocd] = $ocd;

                        }
                    }
                }
            }

            $enrollrules = new EnrollrulesAlms();
            if (isset($userdata['orgchart_code'])) {
                $branches = explode(';', $userdata['orgchart_code']);
                if (is_array($branches)) {
                    foreach ($branches as $branch) {
                        $idOrg = $this->_getBranchByCode($branch);

                        if ($idOrg !== false) {
                            $oc = $this->aclManager->getGroupST('/oc_' . $idOrg);
                            $ocd = $this->aclManager->getGroupST('/ocd_' . $idOrg);
                            $this->aclManager->addToGroup($oc, $id_user);
                            $this->aclManager->addToGroup($ocd, $id_user);
                            $entities[$oc] = $oc;
                            $entities[$ocd] = $ocd;
                            $enrollrules->applyRulesMultiLang('_LOG_USERS_TO_ORGCHART', [$id_user], $idOrg);
                        }
                    }
                }
            }


            $enrollrules->newRules('_NEW_USER',
                [$id_user],
                $userdata['language'],
                0, // idOrg
                (!empty($entities) ? $entities : false)
            );

            // save external user data:
            if ($params['ext_not_found'] && !empty($params['ext_user']) && !empty($params['ext_user_type'])) {
                $pref_path = 'ext.user.' . $params['ext_user_type'];
                $pref_val = 'ext_user_' . $params['ext_user_type'] . '_' . (int)$params['ext_user'];

                $pref = new UserPreferencesDb();
                $pref->assignUserValue($id_user, $pref_path, $pref_val);
                if (defined('_API_DEBUG') && _API_DEBUG) {
                    file_put_contents('create_user.txt', print_r($id_user, true) . ' || ' . print_r($pref_path, true) . ' || ' . print_r($pref_val, true), FILE_APPEND);
                }
            } else {
                if (defined('_API_DEBUG') && _API_DEBUG) {
                    file_put_contents('create_user.txt', "??: \n\n" . print_r($params, true), FILE_APPEND);
                }
            }
        }

        if ($sendMailToUser) {
            $reg_code = null;
            $uma = new UsermanagementAdm();
            $nodes = $uma->getUserFolders($id_user);
            if ($nodes) {
                $idst_oc = array_keys($nodes)[0];

                $query = sql_query("SELECT idOrg FROM %adm_org_chart_tree WHERE idst_oc = $idst_oc LIMIT 1");
                if ($query) {
                    $reg_code = sql_fetch_object($query)->idOrg;
                }
            }

            // Send Message
            require_once _base_ . '/lib/lib.eventmanager.php';

            $array_subst = [
                '[url]' => Tangerine365\lib\Get::site_url(),
                '[dynamic_link]' => getCurrentDomain($reg_code) ?: Tangerine365\lib\Get::site_url(),
                '[userid]' => $userdata['username'],
                '[password]' => $userdata['password'],
            ];

            $e_msg = new EventMessageComposer();
            $e_msg->setSubjectLangText('email', '_REGISTERED_USER_SBJ', false);
            $e_msg->setBodyLangText('email', '_REGISTERED_USER_TEXT', $array_subst);

            $recipients = [$id_user];

            if (!empty($recipients)) {
                createNewAlert('UserNewApi', 'directory', 'edit', '1', 'New user created API', $recipients, $e_msg);
            }
        }

        return $output;
    }

    public function createUsers($params, $postdata)
    {
        if (!isset($postdata['users']) || !is_array($postdata['users'])) {
            http_response_code(400);
            return [
                'success' => false,
                'message' => 'Missing or invalid users array. Use users[0][username], users[1][username], etc.'
            ];
        }

        $results = [];
        $successCount = 0;

        foreach ($postdata['users'] as $userdata) {
            $result = $this->createUser($params, $userdata);

            if (is_bool($result) && !$result) {
                $results[] = [
                    'success' => false,
                    'message' => 'Failed to create user.',
                    'username' => $userdata['username'] ?? null
                ];
            } elseif (is_array($result) && isset($result['success']) && !$result['success']) {
                $result['username'] = $userdata['username'] ?? null;
                $results[] = $result;
            } else {
                $results[] = [
                    'success' => true,
                    'idst' => $result['userdata']['idst'],
                    'username' => $userdata['username'],
                    'tenant_userid' => $result['userdata']['tenant_userid'],
                ];
                $successCount++;
            }
        }

        $allFailed = $successCount === 0;

        return [
            'success' => true,
            'message' => $allFailed
                ? 'All user creations failed.'
                : ($successCount === count($postdata['users'])
                    ? 'All users created successfully.'
                    : 'Some users were created successfully.'),
            'data' => $results
        ];
    }

    public function updateUser($id_user, $userdata)
    {

        $acl_man = new Tangerine365ACLManager();
        $output = array();

        $user_data = $this->aclManager->getUser($id_user, false);

        if (!$user_data) {
            return -1;

        }

        if (isset($userdata['valid']) && $userdata['valid'] == '1') {
            $res = $this->aclManager->recoverUser($id_user);
        } elseif (isset($userdata['valid']) && $userdata['valid'] == '0') {
            $res = $this->aclManager->suspendUser($id_user);
        }

        $res = $this->aclManager->updateUser(
            $id_user,
            (isset($userdata['userid']) ? $userdata['userid'] : false),
            (isset($userdata['firstname']) ? $userdata['firstname'] : false),
            (isset($userdata['lastname']) ? $userdata['lastname'] : false),
            (isset($userdata['password']) ? $userdata['password'] : false),
            (isset($userdata['email']) ? $userdata['email'] : false),
            false,
            (isset($userdata['signature']) ? $userdata['signature'] : false),
            (isset($userdata['lastenter']) ? $userdata['lastenter'] : false),
            false
        );

        if (!empty($userdata['orgchart'])) {
            $branches = explode(";", $userdata['orgchart']);
            if (is_array($branches)) {
                $this->aclManager->removeUserFromNonBaseGroups($id_user);
                foreach ($branches as $branch) {
                    $idOrg = $this->_getBranch($branch);

                    if ($idOrg !== false) {
                        $oc = $this->aclManager->getGroupST('/oc_' . $idOrg);
                        $ocd = $this->aclManager->getGroupST('/ocd_' . $idOrg);
                        $this->aclManager->addToGroup($oc, $id_user);
                        $this->aclManager->addToGroup($ocd, $id_user);
                        $entities[$oc] = $oc;
                        $entities[$ocd] = $ocd;
                    }
                }
            }
        }

        if (!empty($userdata['orgchart_code'])) {
            $branches = explode(";", $userdata['orgchart_code']);
            if (is_array($branches)) {
                $this->aclManager->removeUserFromNonBaseGroups($id_user);
                foreach ($branches as $branch) {
                    $idOrg = $this->_getBranchByCode($branch);

                    if ($idOrg !== false) {
                        $oc = $this->aclManager->getGroupST('/oc_' . $idOrg);
                        $ocd = $this->aclManager->getGroupST('/ocd_' . $idOrg);
                        $this->aclManager->addToGroup($oc, $id_user);
                        $this->aclManager->addToGroup($ocd, $id_user);
                        $entities[$oc] = $oc;
                        $entities[$ocd] = $ocd;
                    }
                }
            }
        }

        //additional fields
        $okcustom = true;
        if (isset($userdata['_customfields']) && $res) {
            require_once _adm_ . '/lib/lib.field.php';
            $fields =& $userdata['_customfields'];
            if (count($fields) > 0) {
                $fl = new FieldList();
                $okcustom = $fl->storeDirectFieldsForUser($id_user, $fields);
            }
        }
        return $id_user;
    }

    public function getCustomFields($lang_code = false, $indexes = false)
    {
        require_once _adm_ . '/lib/lib.field.php';
        $output = [];
        $fl = new FieldList();
        $fields = $fl->getFlatAllFields(false, false, $lang_code);
        foreach ($fields as $key => $val) {
            if ($indexes) {
                $output[$key] = $val;
            } else {
                $output[] = ['id' => $key, 'name' => $val];
            }
        }

        return $output;
    }

    /**
     * Return all the info about the user.
     *
     * @param <int> $id_user the idst of the user
     */
    private function getUserDetails($id_user)
    {
        require_once _adm_ . '/lib/lib.field.php';

        $user_data = $this->aclManager->getUser($id_user, false);
        $output = [];
        if (!$user_data) {
            $output['success'] = false;
            $output['message'] = 'Invalid user ID: ' . $id_user . '.';
            $output['details'] = false;
        } else {
            $user_details = [
                'idst' => $user_data[ACL_INFO_IDST],
                'userid' => $this->aclManager->relativeId($user_data[ACL_INFO_USERID]),
                'firstname' => $user_data[ACL_INFO_FIRSTNAME],
                'lastname' => $user_data[ACL_INFO_LASTNAME],
                'avatar' => $user_data[ACL_INFO_AVATAR],
                'email' => $user_data[ACL_INFO_EMAIL],
                'signature' => $user_data[ACL_INFO_SIGNATURE],
                'valid' => $user_data[ACL_INFO_VALID],
                'pwd_expire_at' => $user_data[ACL_INFO_PWD_EXPIRE_AT],
                'register_date' => $user_data[ACL_INFO_REGISTER_DATE],
                'last_enter' => $user_data[ACL_INFO_LASTENTER],
                'tenant_id' => $user_data['tenant_id']
            ];

            $field_man = new FieldList();
            $field_data = $field_man->getFieldsAndValueFromUser($id_user, false, true);

            $fields = [];
            foreach ($field_data as $field_id => $value) {
                $fields[] = ['id' => $field_id, 'name' => $value[0], 'value' => $value[1]];
            }

            $user_details['custom_fields'] = $fields;

            $output['success'] = true;
            $output['message'] = 'User details fetched successfully';
            $output['details'] = $user_details;
        }

        return $output;
    }

    /**
     * @param type $params
     *                     - userid
     *                     - password
     *                     - password encoded: if true, it will consider the password as MD5 encoded string; else as plain text
     *
     * @return array
     */
    private function getUserDetailsFromCredentials($params)
    {
        $output = [];

        if (empty($params['userid']) || empty($params['password'])) {
            $output['success'] = false;
            $output['message'] = 'Invalid parameters.';
            $output['details'] = $params;
        } else {
            $userIdst = '';
            if (!empty($params['password_encoded'])) {
                $password = $params['password_encoded'];

                $qtxt = "SELECT idst FROM %adm_user WHERE
					userid = '" . $this->aclManager->absoluteId($params['userid']) . "' AND
					pass='" . $password . "'";

                $q = sql_query($qtxt);

                if ($q && $this->db->num_rows($q) > 0) {
                    $row = $this->db->fetch_obj($q);

                    $userIdst = $row->idst;
                }
            } else {
                $password = $params['password'];

                $query = 'SELECT * FROM %adm_user WHERE '
                    . " userid = '" . $this->aclManager->absoluteId($params['userid']) . "'";
                $res = sql_query($query);

                if ($this->db->num_rows($res) > 0) {
                    $row = $this->db->fetch_obj($res);
                    if ($this->aclManager->password_verify_update($password, $row->pass, $row->idst)) {
                        $userIdst = $row->idst;
                    }
                }
            }

            if (!empty($userIdst)) {
                $output = $this->getUserDetails($userIdst);
            } else {
                $output['success'] = false;
                $output['message'] = 'Invalid credentials specified for user: ' . $params['userid'] . '.';
                $output['details'] = false;
            }
        }

        return $output;
    }

    /**
     * Return the complete user list.
     */
    private function getUsersList()
    {
        $output = [];
        $query = 'SELECT idst, userid, firstname, lastname FROM %adm_user WHERE idst<>' . $this->aclManager->getAnonymousId() . ' ORDER BY userid';
        $res = sql_query($query);
        if ($res) {
            $output['success'] = true;
            $output['users_list'] = [];
            while ($row = $this->db->fetch_assoc($res)) {
                $output['users_list'][] = [
                    'userid' => $this->aclManager->relativeId($row['userid']),
                    'idst' => $row['idst'],
                    'firstname' => $row['firstname'],
                    'lastname' => $row['lastname'],
                ];
            }
        } else {
            $output['success'] = false;
        }

        return $output;
    }

    /**
     * Delete a user.
     *
     * @param <type> $id_user delete the user
     */
    private function deleteUser($id_user)
    {
        $output = [];
        if ($this->aclManager->deleteUser($id_user)) {
            $output = ['success' => true, 'message' => 'User #' . $id_user . ' has been deleted.'];
        } else {
            http_response_code(500);
            $output = ['success' => false, 'message' => 'Error: unable to delete user #' . $id_user . '.'];
        }

        return $output;
    }

    public function getMyCourses($id_user, $params = false)
    {
        require_once \Tangerine365\lib\Tangerine365::include(_lms_ . '/lib/', 'lib.course.php');
        require_once \Tangerine365\lib\Tangerine365::include(_lms_ . '/lib/', 'lib.date.php');
        $output = [];

        $currentUser = Tangerine365User::getCurrentUser();
        if ((int)$currentUser->getIdSt() === (int)$id_user) {
            $currentUser->reloadUserCourses();
        }

        $output['success'] = true;
        $output['courses'] = [];

        $search = ['cu.iduser = :id_user'];
        $search_params = [':id_user' => $id_user];

        if (!empty($params['filter'])) {
            switch ($params['filter']) {
                case 'completed':
                    $search[] = 'cu.status = :status';
                    $search_params[':status'] = _CUS_END;
                    break;
                case 'notcompleted':
                    $search[] = 'cu.status >= :status_from';
                    $search_params[':status_from'] = _CUS_SUBSCRIBED;
                    $search[] = 'cu.status < :status_to';
                    $search_params[':status_to'] = _CUS_END;
                    break;
                case 'notstarted':
                    $search[] = 'cu.status = :status';
                    $search_params[':status'] = _CUS_SUBSCRIBED;
                    break;
            }
        }

        if (isset($params['category']) && !empty($params['category'])) {
            $id_category = (int)$params['category'];
            $search[] = 'c.idCategory = :idCategory';
            $search_params[':idCategory'] = $id_category;
        }

        $model = new CourseLms();
        $course_list = $model->findAll($search, $search_params);

        //check courses accessibility
        foreach ($course_list as $key => $value) {
            $courseForAccess = $course_list[$key];
            $courseForAccess['status'] = $courseForAccess['course_status'];
            $course_list[$key]['can_enter'] = Man_Course::canEnterCourse($courseForAccess);
            if ((int)$course_list[$key]['show_rules'] === 3) {
                unset($course_list[$key]);
            }
        }

        //$output['log'] = $course_list;

        foreach ($course_list as $key => $course_info) {
            $dates = [];

            switch ($course_info['course_type']) {
                case 'classroom':
                    $classroomManager = new DateManager();
                    $courseDates = $classroomManager->getCourseDate($course_info['idCourse']);

                    foreach ($courseDates as $courseDate) {
                        $userStatus = $classroomManager->getCourseEditionUserStatus($id_user, $course_info['idCourse'], $courseDate['id_date']);
                        if (!empty($userStatus)) {
                            $dates[] = $userStatus;
                        }
                    }
                    break;
                default:
                    break;
            }

            $courseImage = $course_info['img_course'] ?? '';
            $course_image = getCourseImage($courseImage);

            $output['courses'][]['course_info'] = [
                'code' => $course_info['code'],
                'course_id' => $course_info['idCourse'],
                'course_type' => $course_info['course_type'],
                'course_name' => str_replace('&', '&amp;', $course_info['name']),
                'course_image' => $course_image,
                'course_description' => str_replace('&', '&amp;', $course_info['box_description']),
                'course_full_description' => str_replace('&', '&amp;', $course_info['description']),
                'course_link' => $this->buildCourseLink($course_info['idCourse']),
                'user_status' => (int)$course_info['user_status'],
                'waiting' => (int)$course_info['waiting'],
                'enrolled' => $course_info['enrolled'],
                'date_end' => $course_info['date_end'],
                'can_enter' => $course_info['can_enter'],
                'date_subscribed' => $course_info['date_inscr'],
                'date_first_access' => $course_info['date_first_access'],
                'course_stats' => $this->_getUserCourseStats($course_info['idCourse'], $id_user),
                'dates' => $dates,
            ];
        }
        return $output;
    }

    /**
     * Get user stats or info for the course.
     *
     * @param int $id_course course_id.
     * @param int $id_user user_id.
     * @return array Course stat for user.
     *
     * @author Semeton Balogun
     * @date 01-08-2024
     */
    private function _getUserCourseStats($id_course, $id_user)
    {
        $courseStats = new CoursestatsLms();
        $stats = $courseStats->getUserCourseInfo($id_course, $id_user);
        if ($stats) {
            return $stats;
        }
        return [];
    }

    private function buildCourseLink($courseId): string
    {
        try {
            $ssoLink = $this->generateCourseSSOLink($courseId);
            if (!empty($ssoLink)) {
                return $ssoLink;
            }
        } catch (\Throwable $e) {
        }

        $courseLink = Tangerine365\lib\Get::site_url() . _folder_lms_ . '/index.php?modname=course&amp;op=aula&amp;idCourse=' . $courseId;
        $token = (string)$this->request->get('auth');

        if (!empty($token)) {
            $courseLink .= '&amp;auth=' . rawurlencode($token);
        }

        return $courseLink;
    }

    private function generateCourseSSOLink($courseId): ?string
    {
        try {
            $auth = (string)$this->request->get('auth');
            if (empty($auth)) {
                return null;
            }

            $id_user = \RestAPI::getUserIdByToken($auth);
            if (!$id_user) {
                return null;
            }

            $userManager = new \Tangerine365ACLManager();
            $user_info = $userManager->getUser($id_user, false);

            if (!$user_info) {
                return null;
            }

            $username = $user_info[ACL_INFO_USERID];
            $tenant_id = isset($user_info['tenant_id']) ? $user_info['tenant_id'] : '';

            $generateParams = [
                'userid' => $userManager->relativeId($username),
                'id_course' => (int)$courseId
            ];

            if (!empty($tenant_id)) {
                $generateParams['tenant_id'] = $tenant_id;
            }

            $ssoResponse = generateSSO($generateParams);

            if (is_array($ssoResponse) && !empty($ssoResponse['success']) && !empty($ssoResponse['sso_url'])) {
                return $ssoResponse['sso_url'];
            }

            return null;
        } catch (\Throwable $e) {
            logError('[COURSE SSO ERROR] ' . $e->getMessage());
            return null;
        }
    }

    public function userCourseList($idst, $params = [])
    {
        if (empty($idst)) {
            http_response_code(400);
            return ['success' => false, 'message' => 'Missing idst'];
        }
        try {
            $assignedCourseId = $this->assignedCourseIds($idst);
            $coursesForSelfEnrollment = $this->_getCoursesForSelfEnrollment($idst, $assignedCourseId, $params);
            $coursesForAdminApproval = $this->_getCoursesForAdminApproval($idst, $assignedCourseId, $params);
            return [
                'success' => true,
                'coursesForSelfEnrollment' => $coursesForSelfEnrollment,
                'coursesForAdminApproval' => $coursesForAdminApproval,
            ];
        } catch (\Exception $exception) {
            http_response_code($exception->getCode() ?? 500);
            return ['success' => false, 'message' => $exception->getMessage()];
        }
    }

    private function assignedCourseIds(int $userId): array
    {
        $ids = [];
        $query = "SELECT idCourse FROM %lms_courseuser WHERE idUser = $userId";
        $res = sql_query($query);
        while ($row = sql_fetch_assoc($res)) {
            if (empty($row['img_course'])) {
                $row['img_course'] = Tangerine365\lib\Get::site_url() . _folder_files_ . "/appLms/course/course_nologo.png";
            }
            $ids[] = $row['idCourse'];
        }
        return $ids;
    }

    private function _getCoursesForSelfEnrollment(
        int   $userId,
        array $userCourseIds,
        array $params = []
    ): array
    {
        $fields = $this->_fileds();

        require_once _lms_ . '/lib/lib.catalogue.php';
        $cat_man = new Catalogue_Manager();

        $user_catalogue = $cat_man->getUserAllCatalogueId($userId);

        $hiddenCategoryList = $this->_getHiddenCategoryIds();
        $hiddenCategoryFilter = empty($hiddenCategoryList)
            ? ''
            : ' AND idCategory NOT IN (' . implode(',', $hiddenCategoryList) . ') ';

        $catalogCourseIds = [];
        foreach ($user_catalogue as $id_cat) {
            $catalogCourseIds = array_merge(
                $catalogCourseIds,
                $cat_man->getCatalogueCourse($id_cat)
            );
        }

        $catalogCourseIds = array_values(array_unique(array_map('intval', $catalogCourseIds)));

        $cfilter = !empty($catalogCourseIds)
            ? ' AND idCourse IN (' . implode(',', $catalogCourseIds) . ')'
            : '';

        $other_where = '';
        if (!empty($userCourseIds)) {
            $other_where .= ' AND idCourse NOT IN (' . implode(',', array_map('intval', $userCourseIds)) . ')';
        }

        if (!empty($params['category'])) {
            $other_where .= ' AND idCategory = ' . (int)$params['category'];
        }

        $query = "
        SELECT $fields
        FROM %lms_course
        WHERE subscribe_method = 2
          AND status IN (1,2)
          AND show_rules != 3
          $other_where
          $cfilter
          $hiddenCategoryFilter
    ";

        $query .= getTenantQuery('learning_course');

        $query .= ' ORDER BY name';


        $res = sql_query($query);
        $courses = [];
        while ($row = sql_fetch_assoc($res)) {
            $row['img_course'] = getCourseImage($row['img_course']);
            $courses[] = $row;
        }
        return $courses;
    }

    private function _getCoursesForAdminApproval(
        int   $userId,
        array $userCourseIds,
        array $params = []
    ): array
    {
        $fields = $this->_fileds();

        $hiddenCategoryList = $this->_getHiddenCategoryIds();
        $hiddenCategoryFilter = empty($hiddenCategoryList)
            ? ''
            : ' AND idCategory NOT IN (' . implode(',', $hiddenCategoryList) . ') ';

        $other_where = '';
        if (!empty($userCourseIds)) {
            $other_where .= ' AND idCourse NOT IN (' . implode(',', array_map('intval', $userCourseIds)) . ')';
        }

        if (!empty($params['category'])) {
            $other_where .= ' AND idCategory = ' . (int)$params['category'];
        }

        $query = "
        SELECT $fields
        FROM %lms_course
        WHERE subscribe_method = 1
          AND status IN (1,2)
          AND show_rules != 3
          $other_where
          $hiddenCategoryFilter
    ";

        $query .= getTenantQuery('learning_course');
        $query .= ' ORDER BY name';

        $res = sql_query($query);

        $courses = [];
        while ($row = sql_fetch_assoc($res)) {
            $row['img_course'] = getCourseImage($row['img_course']);
            $courses[] = $row;
        }
        return $courses;
    }

    private function _getHiddenCategoryIds()
    {
        $query = getQuery('CatalogLms', 'getHiddenCategoryIds');

        $res = [];

        $records = sql_query($query);

        if (!empty($records) && $records !== false) {
            foreach ($records as $row) {
                $res[] = $row['idCategory'];
            }
        }

        return $res;
    }

    private function _fileds()
    {
        return 'idCourse, idCategory, code, name, box_description, description, lang_code, status, level_show_user, subscribe_method, auto_unsubscribe, img_course, img_material, course_demo, difficult, date_begin, date_end, hour_begin, hour_end, course_type, create_date, can_subscribe, autoregistration_code';
    }

    /**
     * Get recently viewed for user.
     *
     * @param array $params input parameter from request.
     *              idst - user int idst
     * @return array Recently viewed course for user.
     *
     * @author Semeton Balogun
     * @date 01-08-2024
     */
    public function getRecentlyViewCourses($params)
    {
        $output['success'] = true;
        $output['courses'] = [];
        if (empty($params['idst'])) {
            $output['success'] = false;
            $output['message'] = 'Missing userid';

            return $output;
        }
        $elearn = new ElearningLmsController();
        foreach ($elearn->getRecentlyViewedCourses($params['idst']) as $value) {
            $value['img_course'] = Tangerine365\lib\Get::site_url() . substr($value['img_course'], 3);
            $output['courses'][] = $value;
        }

        return $output;
    }

    /**
     * Get course recommendation for user.
     *
     * @param array $params input parameter from request.
     * @return array Course recommendation for user.
     *
     * @author Semeton Balogun
     * @date 01-08-2024
     */
    public function getRecommendedCourses(array $params)
    {
        $output['success'] = true;
        if (empty($params['idst'])) {
            $output['success'] = false;
            $output['message'] = 'Missing userid';
            return $output;
        }

        $output['enrollment'] = $this->recommendedCourses($params['idst'], 'enrollment');
        $output['completed'] = $this->recommendedCourses($params['idst'], 'completed');

        if (empty($output['enrollment']['courselist']) && empty($output['completed']['courselist'])) {
            $output['recommended'] = $this->recommendedCourses($params['idst'], 'subscribed_users');
        }

        // new key: courses matched to the user's profile (skills to develop, interests, career goals)
        $output['profile'] = $this->profileRecommendedCourses((int) $params['idst']);

        return $output;
    }

    private function profileRecommendedCourses(int $idst): array
    {
        try {
            $rows = \Tangerine365\lib\CvImport\ProfileRecommender::recommend($idst, 4);
        } catch (\Throwable $e) {
            return ['courselist' => []];
        }

        $reasons = [];
        foreach ($rows as $row) {
            $reasons[$row['idCourse']] = $row['recommend_reason'];
        }
        $courselist = [];
        foreach ($this->filterAndLimitCourses($rows, 4) as $course) {
            $course['recommend_reason'] = $reasons[$course['idCourse']] ?? '';
            $courselist[] = $course;
        }

        return ['courselist' => $courselist];
    }

    private function recommendedCourses($idst, $basedOn)
    {
        $model = new ElearningLms();
        $courselimit = 4;
        $conditions = [];

        if ($basedOn == 'subscribed_users') {
            $courselimit = 8;
            $recommended_course_ids = $model->getMostSubscribedCourses($courselimit);
            $conditions[] = "idCourse IN (" . implode(", ", $recommended_course_ids) . ")";
        } else {
            $user_courses = $this->getUserCourses($idst, $basedOn);
            if (empty($user_courses)) {
                return [];
            }

            $selected_course = $user_courses[array_rand($user_courses)];
            $this->constructConditions($conditions, $selected_course);
        }

        $allcourselist = $model->getCourseList($conditions, $courselimit);
        $courselist = $this->filterAndLimitCourses($allcourselist, $courselimit);

        return [
            'recommend_by_course_name' => $selected_course['name'],
            'recommend_by_course_id' => $selected_course['idCourse'],
            'courselist' => $courselist
        ];
    }

    private function getUserCourses($idst, $basedOn)
    {
        $model = new ElearningLms();
        switch ($basedOn) {
            case 'enrollment':
                return $model->getNewlyEnrolledCourses($idst);
            case 'completed':
                return $model->getCompletedCourses($idst);
            default:
                return [];
        }
    }

    private function constructConditions(&$conditions, $selected_course)
    {
        $keywords = $this->getKeywords($selected_course);
        $keyword_conditions = $this->getKeywordConditions($keywords);
        $category_condition = $this->getCategoryCondition($selected_course);
        $coursetype_condition = $this->getCourseTypeCondition($selected_course);

        $conditions[] = "idCourse != " . $selected_course['idCourse'];
        $conditions = array_merge($conditions, $keyword_conditions, $category_condition, $coursetype_condition);
    }

    private function getKeywords($selected_course)
    {
        return array_unique(array_merge(
            tokenizeWords($selected_course['name'], 4),
            tokenizeWords($selected_course['description'], 4)
        ));
    }

    private function getKeywordConditions($keywords)
    {
        return array_map(fn($keyword) => "name LIKE '%$keyword%'", $keywords);
    }

    private function getCategoryCondition($selected_course)
    {
        return ["idCategory='" . $selected_course['idCategory'] . "'"];
    }

    private function getCourseTypeCondition($selected_course)
    {
        return ["course_type='" . $selected_course['course_type'] . "'"];
    }

    private function filterAndLimitCourses($allcourselist, $courselimit)
    {
        $courselist = [];
        $course_ids = [];
        foreach ($allcourselist as $k => $course_array) {
            if (!in_array($course_array['idCourse'], $course_ids)) {
                $course = CourseLms::getCourseParsedData($course_array);
                $course['img_course'] = Tangerine365\lib\Get::site_url() . substr($course['img_course'], 3);
                $course['courseBoxEnabled'] = CourseLms::isBoxEnabledForElearningAndClassroomInElearning($course);
                $courselist[$k] = $course;
                $course_ids[] = $course['idCourse'];
            }
        }
        return array_slice($courselist, 0, $courselimit);
    }

    /**
     * Get user system statistics.
     *
     * @param array $params input parameter from request.
     *              idst - user int idst
     * @return array User system statistics.
     *
     * @author Semeton Balogun
     * @date 02-08-2024
     */
    public function getUserStats(array $params): array
    {
        if (empty($params['idst'])) {
            $output['success'] = false;
            $output['message'] = 'Missing userid';
            return $output;
        }

        if (empty($userInfo = $this->getUserInfo($params['idst']))) {
            $output['success'] = false;
            $output['message'] = 'User not found';
            return $output;
        }

        $certificate = new MycertificateLms($params['idst']);
        list($firstname, $lastname, $last_login, $register_date) = $userInfo;
        $certificates = $certificate->countMyCertificates() + $certificate->countMyMetaCertificates();
        list($competencies) = $this->getUserCompetenceCount($params['idst']);
        $memberSince = $register_date;
        $assessmentScores = $this->getAssessmentScoreStats((int)$params['idst']);


        return [
            'success' => true,
            'data' => [
                'general' => [
                    'name' => $firstname . ' ' . $lastname,
                    'user_type' => 'Student',
                    'member_since' => $memberSince,
                ],
                'course_attendance' => $this->getUserCourseAttendance($params['idst']),
                'competencies_attained' => (int)$competencies,
                'certificates_attained' => (int)$certificates,
                'last_login' => $last_login,
                'time_spent_minutes' => $this->getLearningTimeMinutes((int)$params['idst']),
                'avg_assessment_score' => $assessmentScores['average'],
                'learning_streak_days' => $this->getLearningStreakDays((int)$params['idst']),
                'recent_assessment_scores' => $assessmentScores['recent'],
                'weekly_activity' => $this->getWeeklyActivity((int)$params['idst']),
            ]];
    }

    private function getWeeklyActivity(int $idst): array
    {
        $chartData = getWeeklyTimeChartData($idst);
        $secondsByDay = $chartData['seconds_by_day'] ?? [];

        return [
            'mon' => intdiv(max(0, (int)($secondsByDay['Mon'] ?? 0)), 60),
            'tue' => intdiv(max(0, (int)($secondsByDay['Tue'] ?? 0)), 60),
            'wed' => intdiv(max(0, (int)($secondsByDay['Wed'] ?? 0)), 60),
            'thu' => intdiv(max(0, (int)($secondsByDay['Thu'] ?? 0)), 60),
            'fri' => intdiv(max(0, (int)($secondsByDay['Fri'] ?? 0)), 60),
            'sat' => intdiv(max(0, (int)($secondsByDay['Sat'] ?? 0)), 60),
            'sun' => intdiv(max(0, (int)($secondsByDay['Sun'] ?? 0)), 60),
        ];
    }

    private function getLearningTimeMinutes(int $idst): int
    {
        $duration = sql_gettime_difference('enterTime', 'lastTime');
        $query = 'SELECT COALESCE(SUM(CASE WHEN lastTime>enterTime THEN ' . $duration
            . ' ELSE 0 END), 0) AS total_seconds FROM %lms_tracksession WHERE idUser=' . $idst;
        $result = sql_query($query);
        $row = $result ? sql_fetch_assoc($result) : false;

        return intdiv(max(0, (int)($row['total_seconds'] ?? 0)), 60);
    }

    private function getAssessmentScoreStats(int $idst): array
    {
        $query = 'SELECT score, bonus_score, date_end_attempt FROM %lms_testtrack WHERE idUser=' . $idst
            . " AND score_status IN ('valid','passed','not_passed')"
            . ' AND score IS NOT NULL AND date_end_attempt IS NOT NULL'
            . ' ORDER BY date_end_attempt DESC';
        $result = sql_query($query);
        $scores = [];
        while ($result && ($row = sql_fetch_assoc($result))) {
            $score = (float)$row['score'] + (float)($row['bonus_score'] ?? 0);
            $scores[] = max(0.0, min(100.0, $score));
        }

        $recent = array_map(static function (float $score) {
            $rounded = round($score, 2);
            return floor($rounded) == $rounded ? (int)$rounded : $rounded;
        }, array_slice($scores, 0, 5));

        return [
            'average' => $scores ? round(array_sum($scores) / count($scores), 2) : null,
            'recent' => $recent,
        ];
    }

    private function getLearningStreakDays(int $idst): int
    {
        $query = 'SELECT DISTINCT CAST(enterTime AS DATE) AS activity_date FROM %lms_tracksession'
            . ' WHERE idUser=' . $idst . ' AND lastTime>enterTime ORDER BY activity_date DESC';
        $result = sql_query($query);
        $activityDates = [];
        while ($result && ($row = sql_fetch_assoc($result))) {
            $activityDates[(string)$row['activity_date']] = true;
        }
        if (!$activityDates) {
            return 0;
        }

        $timezoneName = (string)Get::cfg('timezone', date_default_timezone_get());
        try {
            $timezone = new \DateTimeZone($timezoneName);
        } catch (\Throwable $e) {
            $timezone = new \DateTimeZone(date_default_timezone_get());
        }
        $cursor = new \DateTimeImmutable('today', $timezone);
        if (!isset($activityDates[$cursor->format('Y-m-d')])) {
            $cursor = $cursor->modify('-1 day');
        }
        if (!isset($activityDates[$cursor->format('Y-m-d')])) {
            return 0;
        }

        $streak = 0;
        while (isset($activityDates[$cursor->format('Y-m-d')])) {
            ++$streak;
            $cursor = $cursor->modify('-1 day');
        }

        return $streak;
    }

    private function getUserInfo(int $idst): array
    {
        $query = "SELECT TOP 1 firstname, lastname, lastenter, register_date FROM core_user WHERE idst = $idst";
        $result = sql_query($query);
        $row = $result ? sql_fetch_row($result) : false;
        return $row ?: [];
    }

    private function getUserCompetenceCount(int $idst): array
    {
        $query = "SELECT count(id_user) AS total FROM learning_competence_user WHERE id_user = $idst";
        return sql_fetch_row(sql_query($query));
    }

    private function getUserCourseAttendance(int $idst): array
    {
        $query = getQuery('ApiUser', 'getUserCourseAttendance', ['idst' => $idst]);

        $res = sql_query($query);

        $stats = [
            "waiting" => 0,
            "subscription_to_confirm" => 0,
            "not-started" => 0,
            "subscribed" => 0,
            "in-progress" => 0,
            "completed" => 0,
            "suspended" => 0,
            "overbooking" => 0,
            "others" => 0
        ];
        while ($result = sql_fetch_assoc($res)) {
            $key = $this->processArrayKey($result['status']);
            if (array_key_exists($key, $stats)) {
                $stats[$key] += $result['cnt'];
            } else {
                $stats[$key] = (int)$result['cnt'];
            }
        }
        $stats['total_courses'] = array_sum($stats);
        return $stats;
    }

    private function processArrayKey(int $key): string
    {
        switch ($key) {
            case -2:
                return 'waiting';
            case -1:
                return 'subscription_to_confirm';
            case 0:
                return 'not-started';
            case 1:
                return 'in-progress';
            case 2:
                return 'completed';
            case 3:
                return 'suspended';
            case 4:
                return 'overbooking';
            default:
                return 'others';
        }
    }

    public function KbSearch($id_user, $params): array
    {
        require_once _lms_ . '/lib/lib.course.php';
        $output = [];

        $output['success'] = true;

        $filter_text = (!empty($params['search']) ? $params['search'] : '');
        $course_filter = (!empty($params['course_filter']) ? (int)$params['course_filter'] : -1);
        $start_index = (!empty($params['start_index']) ? (int)$params['start_index'] : false);
        $results = (!empty($params['results']) ? (int)$params['results'] : false);

        //TODO: call getSearchFilter()

        $kb_model = new KbAlms();
        $sf = $kb_model->getSearchFilter($id_user, $filter_text, $course_filter);

        $res_arr = $kb_model->getResources(0, $start_index, $results, false,
            false, $sf['where'], $sf['search'], false, true, $sf['show_what']);

        foreach ($res_arr['data'] as $key => $content_info) {
            $output[]['content_info'] = $content_info;
        }

        return $output;
    }

    public function importExternalUsers($userdata, $from_email = false)
    {
        $output = ['success' => true];

        $i = 0;
        foreach ($userdata as $user_info) {
            $pref_path = 'ext.user.' . $user_info['ext_user_type'];
            $pref_val = 'ext_user_' . $user_info['ext_user_type'] . '_' . (int)$user_info['ext_user'];

            $users = $this->aclManager->getUsersBySetting($pref_path, $pref_val);

            // if the user is not yet in sync..
            if (count($users) <= 0) {
                if (!$from_email) {
                    // we search for the user from the userid:
                    $user = $this->aclManager->getUser(false, $user_info['userid']);
                } else { // we search for the user from e-mail:
                    $user = $this->aclManager->getUserByEmail($user_info['email']);
                }
                // if found, we link the account to the external one:
                if ($user) {
                    $pref = new UserPreferencesDb();
                    $pref->assignUserValue($user[ACL_INFO_IDST], $pref_path, $pref_val);
                    $output['sync_' . $i] = $user_info['userid'];
                    ++$i;
                }
            }
        }

        return $output;
    }

    public function importExternalUsersFromEmail($userdata)
    {
        return $this->importExternalUsers($userdata, true);
    }

    /**
     * Count the users of this Tangerine365 installation.
     *
     * @param array $params parameters:
     *                      - status: filter by "active", "suspended", "all"
     *
     * @return array
     */
    public function countUsers($params)
    {
        $output = ['success' => true];

        $status = (!empty($params['status']) ? $params['status'] : 'all');

        $qtxt = "SELECT COUNT(*) AS tot FROM %adm_user WHERE
			userid != '/Anonymous' ";

        switch ($status) {
            case 'active':
                $qtxt .= 'AND valid=1';
                break;
            case 'suspended':
                $qtxt .= 'AND valid=0';
                break;
        }

        $q = sql_query($qtxt);
        if ($q) {
            list($tot) = $this->db->fetch_row($q);
            $output['users_count'] = $tot;
        } else {
            $output['success'] = false;
        }

        return $output;
    }

    public function checkRegistrationCode($params)
    {
        $output = ['success' => true];

        $registration_code_type = $params['reg_code_type'];
        $code = $params['reg_code'];

        if (empty($registration_code_type) || empty($code)) {
            $output['success'] = false;
        } else {
            require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.usermanager.php');
            $user_manager = new UserManager();

            $res = $user_manager->checkRegistrationCode($code, $registration_code_type);
            if (!$res) {
                $output['success'] = false;
            }
        }

        return $output;
    }

    /**
     * Check if a user exists by its username (userid)
     * or its email if also_check_as_email is true.
     *
     * @param type $params
     *                     - userid
     *                     - also_check_as_email
     *
     * @return bool
     */
    public function checkUsername(array $params): array
    {
        // var_dump($params); exit;
        $userid = $params['userid'];
        $query = 'SELECT idst, userid, firstname, lastname, pass, email, avatar, signature,'
            . ' level, lastenter, valid, pwd_expire_at, register_date, force_change,
					 facebook_id, twitter_id, linkedin_id, google_id, privacy_policy '
            . ' FROM ' . $this->aclManager->_getTableUser();
        $query .= " WHERE userid = '" . $this->aclManager->absoluteId($userid) . "'";

        if ($params['also_check_as_email']) {
            $query .= " OR email='" . $params['also_check_as_email'] . "'";
        }

        $q = $this->aclManager->_executeQuery($query);
        if (sql_num_rows($q) > 0) {
            $res = sql_fetch_row($q);
        } else {
            $res = false;
        }

        if (!$res) {
            http_response_code(400);
            $output = [
                'success' => false,
                'message' => 'User not found',
            ];
        } else {
            $output['idst'] = (int)$res[ACL_INFO_IDST];
            $output['success'] = true;
            $output['message'] = ($res[ACL_INFO_VALID] == 0) ? '_DISABLED' : '';
        }

        return $output;
    }

    /**
     * Get the ID related to a profile name.
     *
     * @param string $profile_name
     *
     * @return int
     */
    private function getProfilebyName($profile_name)
    {
        $out = 0;
        $q = "SELECT idst from core_group where groupid = '/framework/adminrules/" . $profile_name . "'";
        $res = sql_query($q);
        if ($res) {
            list($out) = $this->db->fetch_row($res);
        }

        return $out;
    }

    private function hasAdminProfile($userid)
    {
        $out = false;
        $m = new AdminmanagerAdm();
        $out = $m->getProfileAssociatedToAdmin($userid);

        return $out;
    }

    private function isAdmin($idst)
    {
        $out = 0;
        $q = 'SELECT count(*) as t from core_group_members where idst = 4 and idstMember =' . $idst;
        $res = sql_query($q);
        if ($res) {
            list($out) = $this->db->fetch_row($res);
        }

        return $out;
    }

    /**
     * Assign an Admin Profile for a given username or email.
     *
     * @param $params
     * - profile name
     * - username  or user email
     *
     * @return bool
     */
    public function assignProfile($params)
    {
        $idst = $this->checkUsername($params);
        if (!array_key_exists('idst', $idst)) {
            http_response_code(404);
            $output = ['success' => false, 'message' => 'Id user not found'];
        } else {
            if (!$this->isAdmin($idst['idst'])) {
                http_response_code(403);
                $output = ['success' => false, 'message' => 'User is not admin'];
            } else {
                $profile_id = $this->getProfilebyName($params['profile_name']);
                if (!$profile_id) {
                    http_response_code(404);
                    $output = ['success' => false, 'message' => 'Input profile does not exist'];
                } else {
                    $m = new AdminmanagerAdm();
                    $r = $m->saveSingleAdminAssociation($profile_id, $idst['idst']);
                    http_response_code(400);
                    $output = ($r) ? ['success' => true, 'message' => 'Profile assigned'] : ['success' => false, 'message' => 'Profile not assigned'];
                }
            }
        }

        return $output;
    }

    /**
     * Assign or revoke user to an admin profile.
     *
     * @param $params
     *          username: or  user email
     *          gorup_name: string the name of a group
     *          orgchart_name: string the name of an org_chart
     *          orgchart_code: the code of an org_chart
     */
    public function admin_assignUsers($params, $op)
    {
        $output = ['success' => false, 'message' => $op . ' user failed'];
        $selected_group = 0;
        // select group ID
        if (array_key_exists('group_name', $params)) {
            $q = "SELECT idst FROM core_group WHERE core_group.groupid = '/" . $params['group_name'] . "'";
            $rs = sql_query($q);
            if ($rs) {
                list($selected_group) = $this->db->fetch_row($rs);
            }
        }

        // select users in org chart by code
        if (array_key_exists('orgchart_code', $params)) {
            $q = "SELECT idst_ocd FROM core_org_chart_tree WHERE code = '" . $params['orgchart_code'] . "'";
            $rs = sql_query($q);
            if ($rs) {
                list($selected_group) = $this->db->fetch_row($rs);
            }
        }

        // select users in org chart by name
        if (array_key_exists('orgchart_name', $params)) {
            $q = "SELECT id_dir FROM core_org_chart WHERE translation = '" . $params['orgchart_name'] . "' LIMIT 1";
            $rs = sql_query($q);
            if ($rs) {
                list($id_org) = $this->db->fetch_row($rs);
                $q = 'SELECT idst_ocd FROM core_org_chart_tree WHERE idOrg = ' . intval($id_org);
                $rs = sql_query($q);
                if ($rs) {
                    list($selected_group) = $this->db->fetch_row($rs);
                }
            }
        }

        // select single user to admin
        if (array_key_exists('single_user', $params)) {
            $q = "SELECT idst FROM core_user WHERE userid = '/" . $params['single_user'] . "'";
            $rs = sql_query($q);
            if ($rs) {
                list($selected_group) = $this->db->fetch_row($rs);
            }
        }

        // associates users to admin
        if (array_key_exists('userid', $params) && $selected_group > 0) {
            $idst = $this->checkUsername($params);
            if ($this->isAdmin($idst['idst'])) {   // check admin
                $id_admin = intval($idst['idst']);
                if ($this->hasAdminProfile($id_admin)) {
                    if ($op == 'assign') {
                        $q = 'INSERT INTO core_admin_tree (idst, idstAdmin) VALUES (' . $selected_group . ',' . $id_admin . ')';
                    } else {
                        $q = 'DELETE FROM core_admin_tree WHERE idst=' . $selected_group . ' and idstAdmin=' . $id_admin;
                    }
                    $r = sql_query($q);
                    \Tangerine365\lib\Audit\AuditLog::record($op == 'assign' ? 'Administrator Users Scope Assignment' : 'Administrator Users Scope Revocation', [
                        'summary' => $op == 'assign' ? 'Users scope assigned to administrator (REST API)' : 'Users scope revoked from administrator (REST API)',
                        'event_type' => 'administration.scope_changed',
                        'category' => 'administration',
                        'result' => $r ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
                        'resource' => \Tangerine365\lib\Audit\AuditLog::user($id_admin),
                        'context' => ['Source' => 'REST API', 'Group / node ID' => $selected_group],
                    ]);
                    if ($r) {
                        $output = ['success' => true, 'message' => $op . ' user success'];
                    }
                } else {
                    $output = ['success' => false, 'message' => $op . ' user has not an admin profile'];
                }
            } else {
                $output = ['success' => false, 'message' => $op . ' user is not an admin'];
            }
        }

        return $output;
    }

    private function getCatalogueID($catalogue_name)
    {
        $cat_str = implode("','", array_map('sanitizeData', (array) $catalogue_name));
        $q = "select idCatalogue from learning_catalogue where name in ('" . $cat_str . "')";
        $r = sql_query($q);
        if ($r) {
            while ($row = $this->db->fetch_array($r)) {
                $selected_cat[] = $row[0];
            }

            return $selected_cat;
        }

        return '';
    }

    private function getCoursePathID($coursepath_name)
    {
        $cat_str = implode("','", array_map('sanitizeData', (array) $coursepath_name));
        $q = "select id_path from learning_coursepath where path_name in ('" . $cat_str . "')" . getTenantQuery('learning_coursepath');
        $r = sql_query($q);
        if ($r) {
            while ($row = $this->db->fetch_array($r)) {
                $selected_course_path[] = $row[0];
            }

            return $selected_course_path;
        }

        return '';
    }

    /**
     *  Assign catalogues or coursepath to an admin.
     *
     * @param $params
     *          userid: string
     *          also_check_as_email: user's email
     *          coursepath_names: course paths name array
     *          catalogue_names: catalogues name array
     */
    public function admin_assignCourses($params)
    {
        $idst = $this->checkUsername($params);
        $admin = intval($idst['idst']);
        if ($this->isAdmin($admin) && $this->hasAdminProfile($admin)) {
            $coursepath = isset($params['coursepath_names']) ? $this->getCoursePathID($params['coursepath_names']) : '';
            $catalogue = isset($params['catalogue_names']) ? $this->getCatalogueID($params['catalogue_names']) : '';
            $m = new AdminmanagerAdm();
            $r = $m->saveCoursesAssociation($admin, '', $coursepath, $catalogue);
            if ($r) {
                $output = ['success' => true, 'message' => 'courses associated to admin'];
            } else {
                $output = ['success' => false, 'message' => 'courses not associated to admin'];
            }
        } else {
            $output = ['success' => false, 'message' => 'user is not an admin or has not ad admin profile'];
        }

        return $output;
    }

    private function getIdOrgByCode($code)
    {
        $idParent = 0;
        $query = "select idOrg from core_org_chart_tree where code like '" . $code . "' ";

        $rs = sql_query($query);
        if ($rs) {
            list($idParent) = $this->db->fetch_row($rs);
        }

        return $idParent;
    }

    //GRIFO LRZ: new org user
    public function newOrg($orgData)
    {
        // get array language
        $name = [];
        $q = 'select lang_code from %adm_lang_language';
        $r = sql_query($q);
        if ($r) {
            while ($row = $this->db->fetch_array($r)) {
                $name[$row[0]] = $orgData['name_org'];
            }
        }

        // calcola idParent by code
        $output = [];

        $idParent = $orgData['parent_org'];

        if (empty($orgData['parent_org'])) {
            $idParent = 0;
        }

        include_once _adm_ . '/models/UsermanagementAdm.php';
        $adm = new UsermanagementAdm();
        $idOrg = $adm->addFolder($idParent, $name, $orgData['code']);
        if ($idOrg) {
            $output = ['success' => true, 'message' => $idOrg, 'name' => $name];
        } else {
            $output = ['success' => false, 'message' => "Organizzazione:$name; idParent:$idParent; code:" . $orgData['code']];
        }

        return $output;
    }

    public function moveOrg($orgData)
    {
        $name = ['italian' => $orgData['name']];

        $output = [];
        $output['success'] = true;

        if (empty($orgData['code'])) {
            $output['success'] = false;
            $output['message'] = 'Missing Code org Source ' . $orgData['code'];

            return $output;
        }

        if (empty($orgData['parent_org_new'])) {
            $output['success'] = false;
            $output['message'] = 'Missing Code org Destination ' . $orgData['parent_org_new'];

            return $output;
        }

        $idSrcFolder = $this->getIdOrgByCode($orgData['code']);
        $idParentNew = $this->getIdOrgByCode($orgData['parent_org_new']);

        include_once _adm_ . '/models/UsermanagementAdm.php';
        $adm = new UsermanagementAdm();
        $idOrg = $adm->moveFolder($idSrcFolder, $idParentNew);
        if ($idOrg) {
            $output = ['success' => true, 'message' => $idOrg];
        } else {
            $output = ['success' => false, 'message' => "Organizzazione:$name; idParent:$idParentNew; code:" . $orgData['code']];
        }

        $output['id_org'] = $idSrcFolder;

        return $output;
    }

    // associa utente ad organigramma
    public function moveUserInOrg($params)
    {
        $output = [];
        $output['message'] = '';
        $id_user = $params['id_user'];

        $branches = explode(';', $params['code_new_org']);
        if (is_array($branches)) {
            foreach ($branches as $branch) {
                $idOrg = $this->_getBranchByCode($branch);

                if ($idOrg !== false) {
                    $oc = $this->aclManager->getGroupST('/oc_' . $idOrg);
                    $ocd = $this->aclManager->getGroupST('/ocd_' . $idOrg);
                    $this->aclManager->addToGroup($oc, $id_user);
                    $this->aclManager->addToGroup($ocd, $id_user);
                    $entities[$oc] = $oc;
                    $entities[$ocd] = $ocd;

                    $output['id_user'] = $id_user;
                    $output['orgchart'] = $idOrg;
                    $output['success'] = true;
                } else {
                    $output['id_user'] = $id_user;
                    $output['orgchart'] = $idOrg;
                    $output['success'] = false;
                }
            }
        }

        \Tangerine365\lib\Audit\AuditLog::record('User Assignment to Node', [
            'summary' => !empty($output['success']) ? 'User assigned to organization node (REST API)' : 'User could not be assigned to organization node (REST API)',
            'event_type' => 'org_node.user_assigned',
            'category' => 'organization',
            'result' => !empty($output['success']) ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
            'resource' => \Tangerine365\lib\Audit\AuditLog::user((int) $id_user),
            'context' => ['Source' => 'REST API', 'Organization code(s)' => $params['code_new_org'] ?? ''],
        ]);

        return $output;
    }

    public function removeUserFromOrg($params)
    {
        $output = [];
        $output['message'] = ' ' . $params['id_user'] . ' - ' . $params['code_org'];

        $id_user = $params['id_user'];
        $code_org = $params['code_org'];

        if (empty($id_user)) {
            $output['success'] = false;
            $output['message'] = 'Missing User ID' . $params['id_user'];

            return $output;
        }

        if (empty($code_org)) {
            $output['success'] = false;
            $output['message'] = 'Missing Code ORG' . $params['code_org'];

            return $output;
        }

        $id_org = $this->_getBranchByCode($code_org);

        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

        $idst_org = $acl_man->getGroupST('oc_' . $id_org);
        $idst_orgd = $acl_man->getGroupST('ocd_' . $id_org);

        //cancel from group
        $acl_man->removeFromGroup($idst_org, $id_user);
        $acl_man->removeFromGroup($idst_orgd, $id_user);
        $output['success'] = true;

        \Tangerine365\lib\Audit\AuditLog::record('User Removed from Node', [
            'summary' => 'User removed from organization node (REST API)',
            'event_type' => 'org_node.user_removed',
            'category' => 'organization',
            'resource' => \Tangerine365\lib\Audit\AuditLog::user((int) $id_user),
            'context' => ['Source' => 'REST API', 'Organization code' => $code_org, 'Organization ID' => $id_org],
        ]);

        return $output;
    }

    public function renameOrg($params)
    {
        $lang_code = 'italian';
        $id_org = $params['id_org'];
        $code_org = $params['code_org'];
        $name_org = $params['name_org'];

        $output = [];
        $output['message'] = 'rename org: ' . $params['id_org'] . ' - ' . $params['code_org'] . ' - ' . $params['name_org'] . ' - ' . !empty($name_org);

        $output['success'] = true;

        if (empty($id_org)) {
            $output['success'] = false;
            $output['message'] = 'Missing ORG ID' . $params['id_org'];

            return $output;
        }

        if (!empty($name_org)) {
            $query = "UPDATE core_org_chart SET translation = '" . $name_org . "' WHERE lang_code='" . $lang_code . "' AND id_dir=" . $id_org;
            $res = sql_query($query);
            $output['message_name'] = 'Nome organigramma modificato con successo';
        }

        if (!empty($code_org)) {
            $query = "UPDATE core_org_chart_tree SET code = '" . $code_org . "' WHERE idOrg=" . $id_org;
            $res = sql_query($query);
            $output['message_code'] = 'Codice organigramma modificato con successo';
        }

        \Tangerine365\lib\Audit\AuditLog::record('Organization Node Rename', [
            'summary' => 'Organization node renamed / recoded (REST API)',
            'event_type' => 'org_node.updated',
            'category' => 'organization',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('org_node', $id_org, $name_org ?: null, ['label' => 'Organization Node']),
            'context' => array_filter(['Source' => 'REST API', 'New code' => $code_org]),
        ]);

        return $output;
    }

    public function removeOrg($params)
    {
        $id_org = $params['id_org'];

        $output = [];
        $output['message'] = 'remove org: ' . $id_org;

        $output['success'] = true;

        if (empty($id_org)) {
            $output['success'] = false;
            $output['message'] = 'Missing ORG ID' . $params['id_org'];

            return $output;
        }

        // conta quanti figli ha il nodo corrente
        $query = 'SELECT count(*) AS c FROM core_org_chart_tree WHERE idParent=' . $id_org;

        $rs = sql_query($query);
        if ($rs) {
            list($numChild) = $this->db->fetch_row($rs);
        }

        if ($numChild > 0) {
            $output['success'] = false;
            $output['message'] = 'ORG ID' . $params['id_org'] . ' has child nodes, delete child nodes first to delete the current node';

            return $output;
        }

        require_once _adm_ . '/models/UsermanagementAdm.php';
        $classUser = new UsermanagementAdm();
        $res = $classUser->deleteFolder($id_org);

        if ($res) {
            $output['success'] = true;
            $output['message'] = 'Remove ORG ID' . $params['id_org'];
        } else {
            $output['success'] = false;
            $output['message'] = 'Errore in Remove ORG ID' . $params['id_org'];
        }

        return $output;
    }

    public function downloadCertificate()
    {
        $downloadParts = explode('/', (string)$this->request->get('q'));
        $downloadString = end($downloadParts);

        if (empty($downloadString)) {
            http_response_code(400);
            exit();
        }

        $fileName = basename((string) SSLEncryption::decryptDownloadUrl($downloadString));
        $baseUrl = $_SERVER['DOCUMENT_ROOT'] . '/files/appLms/certificate/';
        $fileUrl = $baseUrl . $fileName;

        if (empty($fileName) || !is_file($fileUrl)) {
            http_response_code(404);
            exit();
        }

        header('Content-Type: application/octet-stream');
        header('Content-Transfer-Encoding: Binary');
        header('Content-disposition: attachment; filename="' . $fileName . '"');
        readfile($fileUrl);
        exit(); // end process to prevent any problems.
    }

    public function generateSSO($params)
    {
        $output = [
            'success' => false,
            'message' => 'An error occurred'
        ];

        try {
            $id_user = \RestAPI::getUserIdByToken($params['auth']);

            if (!$id_user) {
                throw new \Exception('Invalid authentication token');
            }

            $userManager = new \Tangerine365ACLManager();
            $user_info = $userManager->getUser($id_user, false);

            if (!$user_info) {
                throw new \Exception('Authenticated user not found');
            }

            $username = $user_info[ACL_INFO_USERID];
            $currentUser = new \Tangerine365\lib\Tangerine365User($username);

            $currentUserid = $currentUser->getUserId();
            $isAdmin = $currentUser->isAdmin();

            $relativeCurrentUserid = $userManager->relativeId($currentUserid);

            $id_course = isset($params['id_course']) ? (int)$params['id_course'] : null;
            $tenant_id = isset($params['tenant_id']) ? (int)$params['tenant_id'] : null;
            $userid = isset($params['userid']) ? $params['userid'] : $relativeCurrentUserid;
            $userid = TenantContext::formatUserId($userid, $tenant_id);

            if (!$isAdmin && $userid !== $relativeCurrentUserid) {
                http_response_code(403);
                throw new \Exception('Forbidden: you can only generate SSO for your own account.');
            }

            $ssoConfig = \Tangerine365\lib\Get::getSSOConfig();
            $secret = $ssoConfig['sso_secret'] ?? null;
            $ssoEnabled = $ssoConfig['sso_enabled'] ?? false;

            $user = $this->aclManager->getUser(false, $userid);

            if (empty($secret)) {
                throw new \Exception('SSO secret is not configured');
            }

            if (!$ssoEnabled) {
                throw new \Exception('SSO is disabled');
            }

            if (!$user) {
                throw new \Exception('User not found');
            }

            // a tenant's admin only gets links for its own tenant's users; the base site's admins for any user
            $callerTenant = TenantContext::getTenantIdForUser((int)$id_user);
            if ($callerTenant
                && ((int)TenantContext::getTenantIdForUser((int)$user[ACL_INFO_IDST]) !== (int)$callerTenant
                    || (!empty($tenant_id) && $tenant_id !== (int)$callerTenant))) {
                http_response_code(403);
                throw new \Exception('Forbidden: this user belongs to another organization.');
            }

            $timestamp = time();
            $tokenHash = hash_hmac(
                'sha256',
                "{$userid},{$timestamp}",
                $secret
            );

            $payload = [
                'login_user' => $userid,
                'time' => $timestamp,
                'token' => $tokenHash,
                'tenant_id' => $tenant_id
            ];

            if (!empty($id_course)) {
                $payload['id_course'] = $id_course;
            }

            $jsonData = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if ($jsonData === false) {
                throw new \Exception('Failed to encode SSO payload');
            }

            $cipher = 'AES-256-CBC';
            $encryptionKey = hash('sha256', $secret, true);
            $ivLength = openssl_cipher_iv_length($cipher);
            if ($ivLength === false) {
                throw new \Exception('Unable to determine IV length');
            }

            $iv = random_bytes($ivLength);

            $encrypted = openssl_encrypt(
                $jsonData,
                $cipher,
                $encryptionKey,
                OPENSSL_RAW_DATA,
                $iv
            );

            if ($encrypted === false) {
                throw new \Exception('Encryption failed');
            }

            $hmac = hash_hmac(
                'sha256',
                $iv . $encrypted,
                $secret,
                true
            );

            /**
             * Final token format:
             * [IV][HMAC][ENCRYPTED_DATA]
             */
            $encoded = base64_encode(
                $iv . $hmac . $encrypted
            );

            $siteUrl = rtrim(getCurrentSiteUrl($tenant_id), '/') . '/';
            $ssoUrl = $siteUrl
                . 'index.php?r=adm/homepage/sso&token='
                . urlencode($encoded);

            \Tangerine365\lib\Audit\AuditLog::record('SSO Link Generated', [
                'summary' => 'Single sign-on link generated (REST API)',
                'event_type' => 'security.sso_link_generated',
                'category' => 'security',
                'resource' => \Tangerine365\lib\Audit\AuditLog::user((int) ($user[ACL_INFO_IDST] ?? 0), is_array($user) ? $user : null),
                'context' => array_filter(['Source' => 'REST API', 'Tenant ID' => $tenant_id, 'Course ID' => $id_course]),
            ]);

            return [
                'success' => true,
                'message' => 'success',
                'userid' => $userid,
                'tenant_id' => $tenant_id,
                'sso_url' => $ssoUrl,
                'timestamp' => $timestamp
            ];

        } catch (\Throwable $e) {
            http_response_code(500);

            $output['message'] = $e->getMessage();
            logError('[SSO ERROR] ' . $e->getMessage());
        }

        return $output;
    }


    public function suspendUsers($postdata)
    {
        $userIds = $this->resolveUserIds($postdata);

        if (empty($userIds)) {
            http_response_code(400);
            return ['success' => false, 'message' => 'No valid users specified.'];
        }

        require_once _adm_ . '/models/UsermanagementAdm.php';
        $userClass = new UsermanagementAdm();

        $result = $userClass->suspendUsers($userIds);

        return [
            'success' => $result,
            'message' => $result ? 'User(s) suspended successfully.' : 'Failed to suspend user(s).'
        ];
    }

    public function unsuspendUsers($postdata)
    {
        $userIds = $this->resolveUserIds($postdata);

        if (empty($userIds)) {
            http_response_code(400);
            return ['success' => false, 'message' => 'No valid users specified.'];
        }

        require_once _adm_ . '/models/UsermanagementAdm.php';
        $userClass = new UsermanagementAdm();

        $result = $userClass->unsuspendUsers($userIds);

        return [
            'success' => $result,
            'message' => $result ? 'User(s) unsuspended successfully.' : 'Failed to unsuspend user(s).'
        ];
    }

    private function resolveUserIds($postdata)
    {
        $useridsts = [];
        $orgId = (isset($postdata['orgid']) ? $postdata['orgid'] : null);

        if (!empty($postdata['useridst'])) {
            if (is_string($postdata['useridst'])) {
                $useridsts = array_map('trim', explode(',', $postdata['useridst']));
            } elseif (is_array($postdata['useridst'])) {
                $useridsts = $postdata['useridst'];
            }
        }

        if (!empty($postdata['usernames'])) {
            $usernames = [];

            if (is_string($postdata['usernames'])) {
                $usernames = array_map('trim', explode(',', $postdata['usernames']));
            } elseif (is_array($postdata['usernames'])) {
                $usernames = $postdata['usernames'];
            }

            foreach ($usernames as $username) {
                $username = TenantContext::formatUserId($username, $orgId);
                $user = $this->aclManager->getUser(false, $username, true);
                if ($user && isset($user['idst'])) {
                    $useridsts[] = (int)$user['idst'];
                }
            }
        }

        return array_filter(array_unique(array_map('intval', $useridsts)));
    }


    // ---------------------------------------------------------------------------

    public function call($name, $params)
    {
        $output = false;

        if (!empty($params[0]) && !isset($params['idst'])) {
            $params['idst'] = $params[0]; //params[0] should contain user idst
        }

        //Modification by Ebenezer on 24-01-2024 added this $_POST = $this->cleandata($_POST);
        $_POST = $this->cleandata($_POST);
        if (empty($params['idst']) && !empty($_POST['idst'])) {
            $params['idst'] = sanitizeInt($_POST['idst']);
        }

        // Restrict certain actions to admin users only.
        // If the requested action is in the admin-only list, verify the caller is an admin.
        $adminOnlyActions = [
            'assignprofile', 'assignprofile',
            'admin_assignusers', 'admin_revokeusers', 'admin_assigncourses',
            'neworg', 'moveorg', 'moveorguser', 'removeuserfromorg', 'renameorg', 'removeorg',
            'suspenduser', 'suspendusers', 'unsuspenduser', 'unsuspendusers',
            'delete', 'deleteuser'
        ];

        $actionLower = strtolower($name);
        if (in_array($actionLower, $adminOnlyActions, true)) {

            if (!\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAdmin()) {
                http_response_code(403);
                return ['success' => false, 'message' => 'Forbidden: admin privileges required for this action.'];
            }
        }

        switch ($name) {
            case 'listUsers':
            case 'userslist':
                $list = $this->getUsersList();
                if ($list['success']) {
                    $output = ['success' => true, 'list' => $list['users_list']];
                } else {
                    http_response_code(400);
                    $output = ['success' => false];
                }
                break;


            case 'userdetails':
                if (count($params) > 0 && !isset($params['ext_not_found'])) { //params[0] should contain user id
                    if (is_numeric($params['idst'])) {
                        $res = $this->getUserDetails($params['idst']);
                        if (!$res) {
                            http_response_code(400);
                            $output = ['success' => false, 'message' => 'Error: unable to retrieve user details.'];
                        } else {
                            $output = ['success' => true, 'details' => $res['details']];
                        }
                    } else {
                        http_response_code(400);
                        $output = ['success' => false, 'message' => 'Invalid passed parameter.'];
                    }
                } else {
                    http_response_code(400);
                    $output = ['success' => false, 'message' => 'No parameter provided.'];
                }
                break;

            case 'customfields':
                $tmp_lang = false; //if not specified, use default language
                if (isset($params['language'])) {
                    $tmp_lang = $params['language'];
                } //check if a language has been specified
                $res = $this->getCustomFields($tmp_lang);
                if ($res != false) {
                    $output = ['success' => true, 'custom_fields' => $res];
                } else {
                    http_response_code(400);
                    $output = ['success' => false, 'message' => 'Error: unable to retrieve custom fields.'];
                }
                break;

            case 'create':
            case 'createuser':
                $res = $this->createUser($params, $_POST);
                if (is_array($res)) {
                    $output = $res;
                } elseif ($res > 0) {
                    $output = ['success' => true, 'idst' => $res];
                } else {
                    http_response_code(400);
                    $output = ['success' => false, 'message' => 'Error: unable to create new user.'];
                }
                break;
            case 'createusers':
                return $this->createUsers($params, $_POST);
                break;

            case 'edit':
            case 'updateuser':
                if (count($params) > 0 && !isset($params['ext_not_found'])) { //params[0] should contain user id
                    $res = $this->updateUser($params['idst'], $_POST);

                    if ($res > 0) {
                        $output = ['success' => true];
                    } elseif ($res < 0) {
                        http_response_code(400);
                        $output = ['success' => false, 'message' => 'Error: incorrect param idst.'];
                    }
                } else {
                    http_response_code(400);
                    $output = ['success' => false, 'message' => 'Error: user id to update has not been specified.'];
                }
                break;

            case 'delete':
            case 'deleteuser':
                if (count($params) > 0 && !isset($params['ext_not_found'])) { //params[0] should contain user id
                    $output = $this->deleteUser($params['idst'], $_POST);
                } else {
                    http_response_code(400);
                    $output = ['success' => false, 'message' => 'Error: user id to update has not been specified.'];
                }
                break;

            case 'userdetailsbyuserid':
                if (empty($params['userid'])) {
                    http_response_code(400);
                    $output = ['success' => false, 'message' => 'The userid parameter is required.'];
                    break;
                }
                $acl_man = new Tangerine365ACLManager();
                $idst = $acl_man->getUserST($params['userid']);
                if (!$idst) {
                    http_response_code(404);
                    $output = ['success' => false, 'message' => 'User not found.'];
                } else {
                    $profileData = $this->getFullProfileData((int)$idst);
                    $output = [
                        'success' => true,
                        'message' => 'User details fetched successfully',
                        'data' => $profileData,
                        // Retained for backward compatibility with existing API consumers.
                        'details' => $profileData,
                    ];
                }
                break;

            case 'userdetailsfromcredentials':
                if (!isset($params['ext_not_found'])) {
                    $output = $this->getUserDetailsFromCredentials($_POST);
                }
                break;

            case 'updateuserbyuserid':
                if (count($params) > 0) { //params[0] should contain user id
                    $acl_man = new Tangerine365ACLManager();
                    $idst = $acl_man->getUserST($params['userid']);
                    if (!$idst) {
                        http_response_code(404);
                        $output = ['success' => false, 'message' => 'Error: invalid userid: ' . $params['userid'] . '.'];
                    } else {
                        $res = $this->updateUser($idst, $_POST);
                        $output = ['success' => true];
                    }
                } else {
                    http_response_code(400);
                    $output = ['success' => false, 'message' => 'Error: user id to update has not been specified.'];
                }
                break;

            case 'userCourses':
            case 'mycourses':
                if (!isset($params['ext_not_found'])) {
                    $output = $this->getMyCourses($params['idst'], $_POST);
                }
                break;

            case 'userCourseList':
            case 'myCourseList':
                if (!isset($params['ext_not_found'])) {
                    $output = $this->userCourseList($params['idst'], $_POST);
                }
                break;

            case 'recentlyViewed':
                $list = $this->getRecentlyViewCourses($params);
                if ($list['success']) {
                    $output = ['success' => true, 'courses' => $list['courses']];
                } else {
                    http_response_code(400);
                    $output = ['success' => false, 'message' => $list['message']];
                }
                break;

            case 'recommended':
                $list = $this->getRecommendedCourses($params);
                if ($list['success']) {
                    $output = ['success' => true, 'enrollment' => $list['enrollment'], 'completed' => $list['completed'], 'recommended' => $list['recommended']];
                } else {
                    http_response_code(400);
                    $output = ['success' => false, 'message' => $list['message']];
                }
                break;

            case 'userStats':
            case 'userstats':
                $params['idst'] = (int)Tangerine365User::getCurrentUser()->getIdSt();
                $list = $this->getUserStats($params);
                if ($list['success']) {
                    $output = ['status' => 'success', 'success' => true, 'data' => $list['data']];
                } else {
                    http_response_code(400);
                    $output = ['success' => false, 'message' => $list['message']];
                }
                break;

            case 'kbsearch':
                if (!isset($params['ext_not_found'])) {
                    $output = $this->KbSearch($params['idst'], $_POST);
                }
                break;

            case 'importextusers':
                $output = $this->importExternalUsers($_POST);
                break;

            case 'importextusersfromemail':
                $output = $this->importExternalUsersFromEmail($_POST);
                break;

            case 'countusers':
                $output = $this->countUsers($_POST);
                break;

            case 'checkregcode':
                $output = $this->checkRegistrationCode($_POST);
                break;

            case 'checkUsername':
            case 'checkusername':
                $output = $this->checkUsername($_POST);
                break;

            case 'assignprofile':
            case 'assignProfile':
                $output = $this->assignProfile($_POST);
                break;

            case 'admin_assignUsers':
            case 'admin_assignusers':
                $output = $this->admin_assignUsers($_POST, 'assign');
                break;

            case 'admin_revokeUsers':
            case 'admin_revokeusers':
                $output = $this->admin_assignUsers($_POST, 'revoke');
                break;

            case 'admin_assignCourses':
            case 'admin_assigncourses':
                $output = $this->admin_assignCourses($_POST);
                break;

// LRZ
            case 'newOrg':
            case 'neworg':
            case 'addorg':
                $output = $this->newOrg($_POST);

                break;

            case 'moveOrg':
            case 'moveorg':
                $output = $this->moveOrg($_POST);

                break;

            case 'moveOrgUser':
            case 'moveorguser':
                $output = $this->moveUserInOrg($_POST);
                break;

            case 'removeUserFromOrg':
            case 'removeuserfromorg':
                $output = $this->removeUserFromOrg($_POST);
                break;

            case 'renameOrg':
            case 'renameorg':
                $output = $this->renameOrg($_POST);
                break;

            case 'removeOrg':
            case 'removeorg':
                $output = $this->removeOrg($_POST);
                break;

            case 'downloadCertificate':
                $this->downloadCertificate();
                break;
            case 'generate-sso':
                $output = $this->generateSSO($params);
                break;
            case 'suspenduser':
            case 'suspendusers':
                $output = $this->suspendUsers($params);
                break;
            case 'unsuspenduser':
            case 'unsuspendusers':
                $output = $this->unsuspendUsers($params);
                break;
            default:
                $output = parent::call($name, $_POST);
        }

        return $output;
    }

    /**
     * Cleans the given data by removing the 'amp;' prefix from the keys.
     *
     * @param array $data The data to be cleaned.
     * @return array The cleaned data.
     *
     * @author Ebenezer Ogidiolu
     * @date 24-01-2024
     */
    private function cleandata($data)
    {
        $newData = array();
        foreach ($data as $key => $value) {
            $newKey = str_replace('amp;', '', $key);
            $newData[$newKey] = $value;
        }
        return $newData;
    }

}
