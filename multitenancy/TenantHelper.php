<?php

class TenantRollback
{
    private static $rollbackActions = [];
    private static $isRollbackTriggered = false;

    public static function addRollbackAction(callable $action)
    {
        self::$rollbackActions[] = $action;
    }

    public static function executeRollback()
    {
        if (self::$isRollbackTriggered) {
            return;
        }

        self::$isRollbackTriggered = true;
        // Execute rollback actions in reverse order (LIFO)
        while (!empty(self::$rollbackActions)) {
            $action = array_pop(self::$rollbackActions);
            try {
                call_user_func($action);
            } catch (Exception $e) {
                logError("Rollback action failed: " . $e->getMessage());
            }
        }
    }

    public static function clearRollbackActions()
    {
        self::$rollbackActions = [];
        self::$isRollbackTriggered = false;
    }
}

class TenantHelper
{
    const DEFAULT_ADMIN_PROFILE = 'administrator'; //'sub-admin';
    const FIELD_LABELS = [
        'firstname' => 'First Name',
        'lastname' => 'Last Name',
        'username' => 'Username',
        'email' => 'Email Address',
        'password' => 'Password',
        'company_name' => 'Company Name',
        'domain' => 'Domain Name',
    ];

    const REQUIRED = [
        'firstname',
        'lastname',
        'username',
        'email',
        'password',
        'company_name',
        'domain',
    ];

    protected static $lo_types_cache = false;

    public static function validateRequiredFields(array $data)
    {
        foreach (self::REQUIRED as $field) {
            if (empty($data[$field])) {
                $label = self::FIELD_LABELS[$field] ?? ucfirst($field);
                throw new Exception("The {$label} field is required.");
            }
        }
    }

    public static function validateUsername(string $username)
    {
        $username = strtolower(trim($username));

        if (isUsernameBlacklisted($username)) {
            throw new Exception("This username is not allowed. Please choose a different one.");
        }

        if (strlen($username) < 4) {
            throw new Exception("Username must be at least 4 characters long.");
        }

        if (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
            throw new Exception("Username can only contain letters, numbers and underscores");
        }
    }

    public static function createTenantViaApi(array $data, bool $isApiRequest = true): array
    {
        try {
            self::validateRequiredFields($data);
            self::validateUsername($data['username']);

            $result = self::createTenant($data, $isApiRequest);
            $tenantData = self::getTenantDetails($result['orgId']);

            return [
                'success' => true,
                'data' => $tenantData,
                'message' => 'Tenant created successfully'
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
                'message' => 'Tenant creation failed: ' . $e->getMessage()
            ];
        }
    }

    public static function createTenant(array $data, bool $isApiRequest = false)
    {
        self::validateRequiredFields($data);
        self::validateUsername($data['username']);

        $company_name = self::sanitizeCompanyName(trim($data['company_name'])); // Ensure unwanted characters are removed
        $domain = nameToDomain(trim($data['domain']));
        $orgCode = self::getNextOrgCode();

        try {
            // Prevent duplicate node
            $res = sql_query("SELECT 1 FROM core_domain_configs WHERE domain = '" . self::removeUnwantedCharacters($domain) . "' OR title='" . self::removeUnwantedCharacters($company_name) . "' LIMIT 1");
            if (sql_num_rows($res) > 0) {
                throw new Exception("Domain name or Company name is already taken.");
            }

            // 1. Create the organization node
            $orgId = self::createNode(sanitizeData($company_name), $orgCode);
            if (!$orgId) {
                throw new Exception("Failed to create organization node.");
            }

            // Add rollback for node creation
            TenantRollback::addRollbackAction(function () use ($orgId) {
                if ($orgId) {
                    require_once _adm_ . '/models/UsermanagementAdm.php';
                    $adm = new UsermanagementAdm();
                    $adm->deleteFolder((int)$orgId);

                    // Clean up any orphaned records
                    sql_query("DELETE FROM core_org_chart_tree WHERE idOrg = " . (int)$orgId);
                    sql_query("DELETE FROM %adm_org_chart WHERE id_dir = " . (int)$orgId);
                }
            });

            // 2. Create domain configuration
            $domainres = self::saveDomainConfig($company_name, $domain, $orgId, $orgCode);
            if (!$domainres) {
                throw new Exception("Failed to create domain record.");
            }

            $orgData = self::getOrgDet($orgId);
            if (empty($orgData)) {
                throw new Exception("Failed to create domain.");
            }

            // Add rollback for domain config
            TenantRollback::addRollbackAction(function () use ($orgId) {
                sql_query("DELETE FROM core_domain_configs WHERE orgId = " . (int)$orgId);
            });

            // 3. Assign catalogue
            $catalogueResult = self::assignCatalogue($orgId, $company_name);
            if (!$catalogueResult['success']) {
                throw new Exception("Catalogue assignment failed: " . ($catalogueResult['message'] ?? ''));
            }

            // Add rollback for catalogue
            if (isset($catalogueResult['catalogue'])) {
                TenantRollback::addRollbackAction(function () use ($catalogueResult) {
                    sql_query("DELETE FROM learning_catalogue_entry WHERE idCatalogue = " . (int)$catalogueResult['catalogue']);
                    sql_query("DELETE FROM learning_catalogue_member WHERE idCatalogue = " . (int)$catalogueResult['catalogue']);
                    sql_query("DELETE FROM learning_catalogue WHERE idCatalogue = " . (int)$catalogueResult['catalogue']);
                });
            }

            // 4. Replicate settings
            $settRes = self::replicateSettingsForNewTenant($orgId, $company_name);
            if (!$settRes['success']) {
                $errorMessage = "Error replicating settings: " . implode("\n", $settRes['errors']);
                throw new Exception($errorMessage);
            }

            // Add rollback for settings
            TenantRollback::addRollbackAction(function () use ($orgId) {
                sql_query("DELETE FROM core_setting WHERE tenant_id = " . (int)$orgId);
            });

            // Optionally mark tenant as unmanaged (bypass package enforcement / full access)
            if (!empty($data['unmanaged'])) {
                // Only super-admins (or callers with isSuperAdmin privileges) may create unmanaged tenants
                if (!function_exists('isSuperAdmin') || !isSuperAdmin()) {
                    throw new Exception("Unauthorized to create unmanaged tenant.");
                }

                $now = date('Y-m-d H:i:s');
                $insertQuery = "INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info, tenant_id, created_at, updated_at) VALUES ('tenant_unmanaged', '1', 'string', 1, 'tenant_settings', 0, 0, 1, 1, '', " . (int)$orgId . ", '" . $now . "', '" . $now . "')";
                $ins = sql_query($insertQuery);
                if (!$ins) {
                    throw new Exception("Failed to set unmanaged flag for tenant.");
                }

                TenantRollback::addRollbackAction(function () use ($orgId) {
                    sql_query("DELETE FROM core_setting WHERE tenant_id = " . (int)$orgId . " AND param_name = 'tenant_unmanaged'");
                });
            }

            // 5. Clone global custom menus into tenant scope
            $menuCloneResult = self::cloneMenuCustomForTenant((int)$orgId);
            if (!$menuCloneResult['success']) {
                throw new Exception("Error cloning menu custom data: " . implode("\n", $menuCloneResult['errors']));
            }

            if (!empty($menuCloneResult['cloned_menu_ids'])) {
                $clonedMenuIds = array_map('intval', $menuCloneResult['cloned_menu_ids']);
                TenantRollback::addRollbackAction(function () use ($clonedMenuIds) {
                    $aclMan = \FormaLms\lib\Forma::getAclManager();
                    $levels = CourseLevel::getTranslatedLevels();

                    foreach ($clonedMenuIds as $clonedMenuId) {
                        foreach ($levels as $level => $levelName) {
                            $groupInfo = $aclMan->getGroup(false, '/lms/custom/' . $clonedMenuId . '/' . $level);
                            if ($groupInfo !== false && isset($groupInfo[ACL_INFO_IDST])) {
                                $aclMan->deleteGroup((int)$groupInfo[ACL_INFO_IDST]);
                            }
                        }
                    }

                    $ids = implode(',', $clonedMenuIds);
                    sql_query("DELETE FROM learning_menucustom_under WHERE idCustom IN ($ids)");
                    sql_query("DELETE FROM learning_menucustom_main WHERE idCustom IN ($ids)");
                    sql_query("DELETE FROM learning_menucustom WHERE idCustom IN ($ids)");
                });
            }

            // 6. Create admin profile
            $data['userid'] = $orgCode . '/' . $data['username'];
            $adminData = array_merge($data, [
                'role' => 'admin',
                'valid' => 1,
                'orgchart' => $orgData['orgPath'],
                'reg_code' => $orgData['orgCode'],
                'reg_code_type' => 'tree_man',
                'tenant_id' => $orgId
            ]);

            $result = self::createAdminProfile($adminData);
            if (!$result['success'] || !is_numeric($result['id_user'])) {
                throw new Exception("Admin creation failed: " . ($result['message'] ?? ''));
            }
            $userIdst = $result['id_user'];

            sql_query("UPDATE core_domain_configs SET admin_idst=$userIdst, is_active=1 WHERE orgId = '" . intval($orgId) . "'");

            // Add rollback for user creation
            TenantRollback::addRollbackAction(function () use ($userIdst) {
                $aclManager = new \FormaACLManager();
                $aclManager->deleteUser($userIdst);
            });

            // 7. Update tenant verification status - skip if API request
            $verificationStatus = $isApiRequest ? 1 : 0;
            sql_query("UPDATE core_domain_configs SET is_verified = $verificationStatus WHERE orgId = '" . intval($orgId) . "'");
            sql_query("UPDATE core_user SET email_verified = $verificationStatus, tenant_id ='" . intval($orgId) . "' WHERE idst='" . intval($userIdst) . "'");

            // 8. Assign admin profile
            $assignResult = self::assignAdminProfile($adminData['userid'], $adminData['email'], $orgId);
            if (!$assignResult['success']) {
                throw new Exception("Admin profile assignment failed: " . ($assignResult['message'] ?? ''));
            }

            // Add rollback for admin profile assignment
            TenantRollback::addRollbackAction(function () use ($userIdst) {
                $m = new AdminmanagerAdm();
                $m->removeAdminAssociation($userIdst);
            });

            $defaultMailSettingsResult = self::createDefaultMailSettingsForNewTenant((int)$orgId);
            if (!$defaultMailSettingsResult['success']) {
                throw new Exception("Error creating default mail settings: " . implode("\n", $defaultMailSettingsResult['errors']));
            }

            // Rollback default mail settings
            TenantRollback::addRollbackAction(function () use ($orgId) {
                self::rollbackDefaultMailSettingsForTenant((int)$orgId);
            });

            $defaultMailTemplatesResult = self::createDefaultMailTemplatesForNewTenant((int)$orgId);
            if (!$defaultMailTemplatesResult['success']) {
                throw new Exception("Error creating default mail templates: " . implode("\n", $defaultMailTemplatesResult['errors']));
            }

            // Rollback default mail templates
            TenantRollback::addRollbackAction(function () use ($orgId) {
                sql_query("DELETE FROM core_mail_templates WHERE tenant_id = " . (int)$orgId);
            });

            $defaultMobileAppSettingsResult = self::createDefaultMobileAppSettingsForNewTenant((int)$orgId, $company_name);
             if (!$defaultMobileAppSettingsResult['success']) {
                throw new Exception("Error creating default mobile app settings: " . implode("\n", $defaultMobileAppSettingsResult['errors']));
            }
            //rollback for default mobile app settings
            TenantRollback::addRollbackAction(function () use ($orgId) {
                sql_query("DELETE FROM core_appsettings WHERE tenant_id = " . (int)$orgId);
            });

            $clonedSystemVariablesResult = self::cloneSystemVariablesForTenant((int)$orgId);
            if (!$clonedSystemVariablesResult['success']) {
                throw new Exception("Error cloning system variables: " . implode("\n", $clonedSystemVariablesResult['errors']));
            }

            //rollback for cloned system variables
            TenantRollback::addRollbackAction(function () use ($orgId) {
                sql_query("DELETE FROM core_system_variables WHERE tenant_id = " . (int)$orgId);
            });

            if (!$isApiRequest) {
                // 9. Apply trial subscription if not an API request
                $subscriptionService = new MultitenancyAdm();
                $trialPackage = $subscriptionService->getTrialPackage();

                if ($trialPackage) {
                    $subscriptionService->applyTrial($orgId);

                    TenantRollback::addRollbackAction(function () use ($orgId) {
                        sql_query("DELETE FROM core_tenant_subscriptions WHERE tenant_id = " . (int)$orgId);
                    });
                }

                // 10. Send verification email - skip if API request
                self::sendVerificationEmail(
                    $userIdst,
                    $adminData['email'],
                    $adminData['firstname'] . ' ' . $adminData['lastname'],
                    $orgId
                );
            }

            // Clear rollback actions since everything succeeded
            TenantRollback::clearRollbackActions();

            return [
                'orgId' => $orgId,
                'domain' => $domain
            ];
        } catch (Exception $e) {
            // Roll back all operations
            TenantRollback::executeRollback();
            throw $e;
        }
    }

    public static function getNextOrgCode(string $prefix = "TAN", int $length = 6)
    {
        try {

            $query = 'SELECT MAX(path) FROM %adm_org_chart_tree';
            $res = sql_query($query);
            if ($res && sql_num_rows($res) > 0) {
                [$path] = sql_fetch_row($res);

                if (empty($path)) {
                    $next_index = 1;
                } else {
                    $pathArray = explode('/', $path);
                    $next_index = ((int)end($pathArray) + 1);
                }
            } else {
                $next_index = 1;
            }

            $length = ($length > 0) ? $length : 6;
            $nextID = str_pad((string)$next_index, $length, '0', STR_PAD_LEFT);

            return $prefix . $nextID;
        } catch (\Exception $e) {
            return $prefix . str_pad("1", $length, '0', STR_PAD_LEFT);
        }
    }

    public static function createNode($orgName, $orgCode)
    {
        // get array language
        $name = [];
        $q = 'select lang_code from %adm_lang_language';
        $r = sql_query($q);
        if ($r) {
            while ($row = sql_fetch_array($r)) {
                $name[$row[0]] = $orgName;
            }
        }

        require_once _adm_ . '/models/UsermanagementAdm.php';
        $adm = new UsermanagementAdm();
        $idOrg = $adm->addFolder(0, $name, $orgCode);

        return $idOrg;
    }

    public static function saveDomainConfig(string $title, string $domain, int $orgId, string $orgCode)
    {
        $currentDate = date('Y-m-d H:i:s');

        $query = "INSERT INTO core_domain_configs (title, domain, template, orgId, mailConfigId, orgCode, is_verified, created_at, updated_at)
         VALUES ('" . sanitizeData($title) . "', '" . sanitizeData($domain) . "', 'standard', $orgId, 1, '$orgCode', 0, '$currentDate', '$currentDate')";

        $res = sql_query($query);

        return $res;
    }

    private static function getOrgDet($orgID)
    {
        $orgdet = [];
        $query = "select idOrg as orgID,path as orgPath,code as orgCode from core_org_chart_tree where idOrg =" . (int)$orgID;

        $res = sql_query($query);
        if ($res) {
            $orgdet = sql_fetch_assoc($res);
        }

        return $orgdet;
    }

    public static function createAdminProfile($userdata)
    {
        $aclManager = new \FormaACLManager();

        if (empty($userdata['userid'])) {
            return [
                'success' => false,
                'message' => 'Missing userid'
            ];
        }

        $registerResponse = $aclManager->registerUser(
            $userdata['userid'],
            $userdata['firstname'] ?? '',
            $userdata['lastname'] ?? '',
            $userdata['password'] ?? '',
            $userdata['email'] ?? '',
            '',
            $userdata['signature'] ?? '',
            false,
            false,
            $userdata['pwd_expire_at'] ?? '',
            $userdata['force_change'] ?? 0,
            false, // facebook_id
            false, // twitter_id
            false, // linkedin_id
            false, // google_id
            $userdata['tenant_id'] ?? null,
            1,
            true // isAPI = true
        );

        // Validate structured API response
        if (!is_array($registerResponse) || empty($registerResponse['success']) || !$registerResponse['success']) {
            return [
                'success' => false,
                'message' => $registerResponse['message'] ?? 'User registration failed',
            ];
        }

        // Extract the idst (user id)
        $id_user = $registerResponse['idst'];

        // registration code handling
        if (!empty($userdata['reg_code']) && !empty($userdata['reg_code_type'])) {
            require_once \FormaLms\lib\Forma::inc(_base_ . '/lib/lib.usermanager.php');
            $user_manager = new UserManager();
            $uma = new UsermanagementAdm();

            $reg_code_res = $user_manager->_render->processRegistrationCode(
                $aclManager,
                $uma,
                $id_user,
                $userdata['reg_code'],
                $userdata['reg_code_type']
            );

            if (!$reg_code_res['success']) {
                return [
                    'success' => false,
                    'message' => 'Registration code processing failed'
                ];
            }
        }

        try {
            $level = ADMIN_GROUP_ADMIN;

            // Add to default admin and orgchart root groups
            foreach ([$level, '/oc_0', '/ocd_0'] as $groupKey) {
                $group = $aclManager->getGroupST($groupKey);
                if ($group) {
                    $aclManager->addToGroup($group, $id_user);
                }
            }

            $entities = [];

            // orgchart path-based assignment
            if (!empty($userdata['orgchart'])) {
                foreach (explode(';', $userdata['orgchart']) as $branch) {
                    $idOrg = self::_getBranch($branch);
                    if ($idOrg !== false) {
                        foreach (['/oc_', '/ocd_'] as $prefix) {
                            $group = $aclManager->getGroupST($prefix . $idOrg);
                            if ($group) {
                                $aclManager->addToGroup($group, $id_user);
                                $entities[$group] = $group;
                            }
                        }
                    }
                }
            }

            // orgchart code-based assignment + enroll rules
            if (!empty($userdata['orgchart_code'])) {
                $enrollrules = new EnrollrulesAlms();
                foreach (explode(';', $userdata['orgchart_code']) as $branch) {
                    $idOrg = self::_getBranchByCode($branch);
                    if ($idOrg !== false) {
                        foreach (['/oc_', '/ocd_'] as $prefix) {
                            $group = $aclManager->getGroupST($prefix . $idOrg);
                            if ($group) {
                                $aclManager->addToGroup($group, $id_user);
                                $entities[$group] = $group;
                            }
                        }
                        $enrollrules->applyRulesMultiLang('_LOG_USERS_TO_ORGCHART', [$id_user], $idOrg);
                    }
                }

                $enrollrules->newRules(
                    '_NEW_USER',
                    [$id_user],
                    $userdata['language'] ?? 'en',
                    0,
                    !empty($entities) ? $entities : false
                );
            }
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Error assigning user to groups or applying rules: ' . $e->getMessage()
            ];
        }

        return [
            'success' => true,
            'id_user' => $id_user,
            'userdata' => $registerResponse['userdata'] ?? null
        ];
    }

    private static function assignAdminProfile($userid, $email, $orgId)
    {
        $user = self::userExist($userid, $email);
        if (!$user || !isset($user['idst'])) {
            return [
                'success' => false,
                'message' => 'User not found or missing ID'
            ];
        }

        if (!self::isAdmin($user['idst'])) {
            return [
                'success' => false,
                'message' => 'User is not an admin'
            ];
        }

        $profile_id = self::getProfilebyName(self::DEFAULT_ADMIN_PROFILE);
        if (!$profile_id) {
            return [
                'success' => false,
                'message' => 'Admin profile not found'
            ];
        }

        $m = new AdminmanagerAdm();
        $res = $m->saveSingleAdminAssociation($profile_id, $user['idst']);

        //associate the admin with the node
        require_once _base_ . '/lib/lib.preference.php';
        $preference = new AdminPreference();

        $result = sql_query("SELECT idst_ocd FROM core_org_chart_tree WHERE idOrg=" . (int)$orgId);
        $idst_ocd = '';
        if ($result && sql_num_rows($result) > 0) {
            $idst_ocd = sql_fetch_assoc($result)['idst_ocd'];
        }

        $res2 = false;
        if ($idst_ocd) {
            $res2 = $preference->saveAdminTree($user['idst'], [$idst_ocd]);
            $preference->saveAdminCourse($user['idst'], [-1], [], []);
        }

        if ($res && $res2) {
            return [
                'success' => true,
                'message' => 'Admin profile assigned'
            ];
        }

        return [
            'success' => false,
            'message' => 'Failed to assign admin profile'
        ];
    }

    protected static function _getBranch($like, $parent = false, $lang_code = false)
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
        if (sql_num_rows($res) > 0) {
            list($output) = sql_fetch_row($res);

            return $output;
        } else {
            return false;
        }
    }

    protected static function _getBranchByCode($like, $parent = false, $lang_code = false)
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
        if (sql_num_rows($res) > 0) {
            list($output) = sql_fetch_row($res);

            return $output;
        } else {
            return false;
        }
    }

    public static function userExist($userid, $email)
    {
        $aclManager = new \FormaACLManager();
        $user = [];

        $query = 'SELECT idst, userid, firstname, lastname, pass, email, avatar, signature,'
            . ' level, lastenter, valid, pwd_expire_at, register_date, force_change,
					 facebook_id, twitter_id, linkedin_id, google_id, privacy_policy '
            . ' FROM ' . $aclManager->_getTableUser();
        $query .= " WHERE userid = '" . $aclManager->absoluteId($userid) . "' OR email='" . $email . "'";

        $res = sql_query($query);
        if ($res && sql_num_rows($res) > 0) {
            $user = sql_fetch_assoc($res);
        }


        return $user;
    }

    private static function getProfilebyName($profile_name)
    {
        $out = 0;
        $q = "SELECT idst from core_group where groupid = '/framework/adminrules/" . $profile_name . "'";
        $res = sql_query($q);
        if ($res) {
            list($out) = sql_fetch_row($res);
        }

        return $out;
    }

    public static function isAdmin($idst)
    {
        $out = 0;
        $q = 'SELECT count(*) as t from core_group_members where idst = 4 and idstMember =' . $idst;
        $res = sql_query($q);
        if ($res) {
            list($out) = sql_fetch_row($res);
        }

        return $out;
    }

    protected static function assignCatalogue($orgId, $orgName)
    {
        if (empty($orgId) || empty($orgName)) {
            return [
                'success' => false,
                'message' => 'Missing required data (orgName or orgId)',
            ];
        }

        // Sanitize organization name to remove unwanted characters
        $orgName = preg_replace('/[^a-zA-Z0-9\s]/', '', $orgName);
        $orgName = htmlspecialchars($orgName, ENT_QUOTES, 'UTF-8');
        $orgId = (int)$orgId;
        $catalogName = $orgName . "[" . $orgId . "] Catalogue";
        $description = "$orgName Catalogue";

        // Insert new catalogue if not exists
        $queryCatalogue = "INSERT INTO learning_catalogue (name, description, tenant_id) VALUES ('$catalogName', '$description', $orgId)";
        $res = sql_query($queryCatalogue);
        if (!$res) {
            return [
                'success' => false,
                'message' => "$orgName Catalogue creation failed (catalogue insert error)",
            ];
        }

        list($idCat) = sql_fetch_row(sql_query(sql_get_last_id()));
        if (empty($idCat)) {
            return [
                'success' => false,
                'message' => "$orgName Catalogue creation failed (no catalogue ID)",
            ];
        }

        //fetch and assign default course to catalogue
        //self::assignDefaultCoursesToCatalogue($idCat);
        self::cloneDefaultCoursesToTenant($idCat, $orgId);

        // Fetch org chart node
        $queryOrgChart = "SELECT idst_oc FROM core_org_chart_tree WHERE idOrg = $orgId";
        $idstRes = sql_query($queryOrgChart);
        if (!$idstRes || sql_num_rows($idstRes) <= 0) {
            return [
                'success' => false,
                'message' => "No matching organization chart found for orgId: $orgId",
            ];
        }

        $idstOc = sql_fetch_assoc($idstRes)['idst_oc'] ?? null;
        if (empty($idstOc)) {
            return [
                'success' => false,
                'message' => "Organization chart ID is missing for orgId: $orgId",
            ];
        }

        // Assign catalogue to node
        $queryAssignCatalogue = "INSERT INTO learning_catalogue_member (idCatalogue, idst_member) VALUES ($idCat, $idstOc)";
        $assignRes = sql_query($queryAssignCatalogue);
        if (!$assignRes) {
            return [
                'success' => false,
                'message' => "Failed to assign catalogue to organization",
            ];
        }

        //update catalogueid in the domain table
        if (sql_column_exists('core_domain_configs', 'catalogueId')) {
            sql_query("UPDATE core_domain_configs SET catalogueId={$idCat} WHERE orgId={$orgId}");
        }

        return [
            'success' => true,
            'message' => "$orgName Catalogue created and assigned successfully",
            'catalogue' => $idCat,
            'idst_oc' => $idstOc,
        ];
    }

    public static function assignDefaultCoursesToCatalogue(int $catalogueId): void
    {
        $catalogueId = (int)$catalogueId;
        $res = sql_query("SELECT idCourse FROM learning_course WHERE is_default_course = 1");

        while ($row = sql_fetch_assoc($res)) {
            $courseId = (int)$row['idCourse'];

            // Avoid duplicates
            $check = sql_query("SELECT 1 FROM learning_catalogue_entry WHERE idCatalogue = $catalogueId AND idEntry = $courseId AND type_of_entry='course'");
            if (sql_num_rows($check) <= 0) {
                sql_query("INSERT INTO learning_catalogue_entry (idCatalogue, idEntry, type_of_entry) VALUES ('$catalogueId', '$courseId', 'course')");
            }
        }
    }

    /**
     * @throws Throwable
     */
    public static function cloneDefaultCoursesToTenant(int $catalogueId, int $tenantId): void
    {
        $catalogueId = (int)$catalogueId;
        $tenantId = (int)$tenantId;

        // Start transaction
        sql_start_transaction();

        $localRollback = [];

        try {
            // 1. Fetch all default courses
            $res = sql_query("SELECT idCourse FROM learning_course WHERE is_default_course = 1");
            $defaultCourseIds = [];

            while ($row = sql_fetch_assoc($res)) {
                $defaultCourseIds[] = (int)$row['idCourse'];
            }

            if (empty($defaultCourseIds)) {
                sql_commit();
                return;
            }

            // 2. Duplicate them for the tenant
            $duplicationData = self::duplicateDefaultCoursesForTenant($defaultCourseIds, $tenantId);

            if (
                !is_array($duplicationData) ||
                !array_key_exists('success', $duplicationData) ||
                !array_key_exists('new_course_ids', $duplicationData)
            ) {
                throw new \RuntimeException("Failed to duplicate default courses: invalid response");
            }

            if (!$duplicationData['success'] || empty($duplicationData['new_course_ids'])) {
                throw new \RuntimeException("Failed to duplicate default courses");
            }

            // Store new course IDs for local rollback
            $newCourseIds = $duplicationData['new_course_ids'];
            $localRollback[] = function () use ($newCourseIds) {
                foreach ($newCourseIds as $courseId) {
                    $course = new CourseAlms($courseId);
                    $course->delCourse($courseId);
                }
            };

            // 3. Assign to tenant course catalogue
            $addedEntries = [];
            foreach ($newCourseIds as $newCourseId) {
                $check = sql_query("SELECT 1 FROM learning_catalogue_entry 
                           WHERE idCatalogue = $catalogueId 
                           AND idEntry = $newCourseId 
                           AND type_of_entry='course'");

                if (sql_num_rows($check) <= 0) {
                    sql_query("INSERT INTO learning_catalogue_entry 
                      (idCatalogue, idEntry, type_of_entry) 
                      VALUES ('$catalogueId', '$newCourseId', 'course')");
                    $addedEntries[] = $newCourseId;
                }
            }

            // Local rollback for catalogue entries
            if (!empty($addedEntries)) {
                $localRollback[] = function () use ($catalogueId, $addedEntries) {
                    $entriesList = implode(',', $addedEntries);
                    sql_query("DELETE FROM learning_catalogue_entry 
                          WHERE idCatalogue = $catalogueId 
                          AND idEntry IN ($entriesList)");
                };
            }

            sql_commit();
        } catch (\Throwable $e) {
            sql_rollback();

            foreach (array_reverse($localRollback) as $action) {
                try {
                    $action();
                } catch (\Throwable $inner) {
                    logError("Local rollback action failed: " . $inner->getMessage());
                }
            }

            throw $e;
        }
    }

    public static function cloneMenuCustomForTenant(int $tenantId): array
    {
        $result = [
            'success' => true,
            'cloned' => 0,
            'cloned_menu_ids' => [],
            'errors' => []
        ];

        $tenantId = (int)$tenantId;
        if ($tenantId <= 0) {
            return [
                'success' => false,
                'cloned' => 0,
                'cloned_menu_ids' => [],
                'errors' => ['Invalid tenant ID.']
            ];
        }

        try {
            require_once _lms_ . '/lib/lib.manmenu.php';

            // Clone only the default base custom menu.
            $sourceMenus = sql_query("SELECT idCustom, title, description FROM learning_menucustom WHERE tenant_id IS NULL AND idCustom = 1");
            if (!$sourceMenus || sql_num_rows($sourceMenus) <= 0) {
                return $result;
            }

            $aclMan = \FormaLms\lib\Forma::getAclManager();
            $levels = CourseLevel::getTranslatedLevels();

            while ($menu = sql_fetch_assoc($sourceMenus)) {
                $sourceMenuId = (int)$menu['idCustom'];
                $title = sanitizeData($menu['title']);
                $description = sanitizeData($menu['description'] ?? '');

                $exists = sql_query("SELECT idCustom FROM learning_menucustom WHERE tenant_id = $tenantId AND title = '$title' LIMIT 1");
                if ($exists && sql_num_rows($exists) > 0) {
                    continue;
                }

                $insertMenu = sql_query("INSERT INTO learning_menucustom (title, description, tenant_id) VALUES ('$title', '$description', $tenantId)");
                if (!$insertMenu) {
                    $result['success'] = false;
                    $result['errors'][] = "Failed to clone custom menu: " . ($menu['title'] ?? $sourceMenuId);
                    continue;
                }

                $newMenuId = (int)sql_insert_id();
                $result['cloned_menu_ids'][] = $newMenuId;

                $mainMap = [];
                $mainRows = sql_query("SELECT idMain, sequence, name, image FROM learning_menucustom_main WHERE idCustom = $sourceMenuId ORDER BY sequence ASC");
                while ($main = sql_fetch_assoc($mainRows)) {
                    $seq = (int)$main['sequence'];
                    $name = sanitizeData($main['name']);
                    $image = sanitizeData($main['image']);

                    $insertMain = sql_query("INSERT INTO learning_menucustom_main (idCustom, sequence, name, image, tenant_id) VALUES ($newMenuId, $seq, '$name', '$image', $tenantId)");
                    if (!$insertMain) {
                        continue;
                    }
                    $mainMap[(int)$main['idMain']] = (int)sql_insert_id();
                }

                $underRows = sql_query("SELECT idModule, idMain, sequence, my_name FROM learning_menucustom_under WHERE idCustom = $sourceMenuId ORDER BY sequence ASC");
                while ($under = sql_fetch_assoc($underRows)) {
                    $oldMainId = (int)$under['idMain'];
                    if (!isset($mainMap[$oldMainId])) {
                        continue;
                    }

                    $idModule = (int)$under['idModule'];
                    $newMainId = (int)$mainMap[$oldMainId];
                    $seq = (int)$under['sequence'];
                    $myName = sanitizeData($under['my_name']);

                    sql_query("INSERT INTO learning_menucustom_under (idCustom, idModule, idMain, sequence, my_name, tenant_id) VALUES ($newMenuId, $idModule, $newMainId, $seq, '$myName', $tenantId)");
                }

                $sourceGroups = getCustomLevelSt($sourceMenuId);
                $newGroupIdst = [];
                foreach ($levels as $level => $levelName) {
                    $newGroupIdst[$level] = $aclMan->registerGroup('/lms/custom/' . $newMenuId . '/' . $level, 'for custom lms menu', true);
                }

                $permForm = getAllModulesPermissionSt($sourceGroups);
                foreach ($levels as $level => $levelName) {
                    if (empty($permForm[$level]) || empty($newGroupIdst[$level])) {
                        continue;
                    }
                    foreach ($permForm[$level] as $idRole => $value) {
                        $aclMan->addToRole($idRole, $newGroupIdst[$level]);
                    }
                }

                $result['cloned']++;
            }
        } catch (Exception $e) {
            $result['success'] = false;
            $result['errors'][] = $e->getMessage();
        }

        return $result;
    }

    public static function sendVerificationEmail($userIdst, $email, $userName, $orgId)
    {
        $mailer = \FormaLms\lib\Mailer\FormaMailer::getInstance();
        $token = generateToken();
        $expiry = date('Y-m-d H:i:s', strtotime('+1 day'));
        $encryptedToken = self::encryptToken($email, $token, $orgId);
        $verificationLink = getSiteUrl() . "index.php?r=adm/homepage/verify_instance&token=" . $encryptedToken;

        $verificationLinkButton = renderEmailButton('Verify Email', $verificationLink);

        sql_query("DELETE FROM core_user_verification_tokens WHERE userid = '" . intval($userIdst) . "'");
        $res = sql_query("INSERT INTO core_user_verification_tokens (userid, email, token, expires_at) VALUES (
            '" . intval($userIdst) . "',
            '" . sanitizeData($email) . "',
            '" . sanitizeData($token) . "',
            '" . $expiry . "'
        )");
        if (!$res) {
            return false;
        }

        $subject = "E-mail verification";
        $message = "
            <p> Hello <b>" . $userName . "</b>, </p>
            <p> Thank you for signing up with Tangerine365. </p>
            <p>To complete your registration and activate your account, please click the button below to verify your email address.</p>

            <div style='width:100%;padding-bottom:10px;padding-top:20px;padding-left:16px;margin-bottom:10px;margin-top:10px;margin-left:auto;display:flex;justify-content:center;'>" . $verificationLinkButton . "</div>

            <p>If the button above doesn't work, copy and paste the following URL into your browser:</p>
            <p><a href='" . $verificationLink . "'>" . $verificationLink . "</a></p>
            <hr>
            <p style='font-size: 12px; color: #999;'>If you did not sign up for this service, you can safely ignore this email.</p>
            <div style='width:100%;text-align:left;margin-top:10px;'>
                <p>Best Regards,</p>
                <p>Tangerine365 team</p>
            </div>
        ";

        $resp = $mailer->SendMail([$email], $subject, $message);
        $isSent = $resp && $resp[$email] === true;

        return $isSent;
    }

    public static function encryptToken($email, $token, $orgId)
    {
        $tokenData = ['email' => $email, 'token' => $token, 'orgId' => $orgId];
        $data = is_array($tokenData) ? json_encode($tokenData) : $tokenData;
        $encodedData = urlencode(base64_encode($data));
        return $encodedData;
    }

    public static function decryptToken($encodedData)
    {
        $decoded = base64_decode(urldecode($encodedData), true);
        $data = json_decode($decoded, true);
        if (!is_array($data) || !isset($data['email'], $data['token'], $data['orgId'])) {
            return null;
        }
        return $data;
    }

    public static function verifyToken($tokenData)
    {
        $acl_man = \FormaLms\lib\Forma::getAclManager();
        $verified = false;
        $result = [
            'verified' => false,
            'redirect' => '/'
        ];

        if (empty($tokenData)) {
            return $result;
        }

        $decryptedToken = self::decryptToken($tokenData);
        if (!is_array($decryptedToken)) {
            return $result;
        }

        $email = $decryptedToken['email'];
        $orgId = $decryptedToken['orgId'];
        $token = $decryptedToken['token'];
        $user = getUserByEmail($email);
        $tenant = TenantContext::getTenantByOrgId($orgId);

        if (empty($user) || empty($tenant)) {
            return $result;
        }

        if (!empty($user['email_verified']) && $user['email_verified']) {
            $result['verified'] = true;
            $result['redirect'] = TenantContext::getTenantDomainUrl($tenant['domain']);
            return $result;
        }

        $res = sql_query("SELECT * FROM core_user_verification_tokens WHERE email='" . sanitizeData($email) . "' AND token='" . sanitizeData($token) . "'");

        if ($res && sql_num_rows($res) > 0) {
            $rec = sql_fetch_assoc($res);

            if (!empty($rec['token_expires_at']) && strtotime($rec['token_expires_at']) < time()) {
                sql_query("DELETE FROM core_user_verification_tokens WHERE email = '" . sanitizeData($email) . "'");
                return $result;
            }

            sql_query("UPDATE core_user SET email_verified = 1 WHERE idst = " . intval($user['idst']));
            sql_query("UPDATE core_domain_configs SET is_verified = 1 WHERE orgId = " . intval($orgId));


            if (!empty($tenant) && !empty($user)) {
                self::sendTenantActivationEmail($tenant, $user);
            }

            $result['verified'] = true;
        }
        sql_query("DELETE FROM core_user_verification_tokens WHERE email = '" . sanitizeData($email) . "'");

        $result['redirect'] = TenantContext::getTenantDomainUrl($tenant['domain']);

        return $result;
    }

    private static function sendTenantActivationEmail(array $tenant, array $adminUser)
    {
        $mailer = \FormaLms\lib\Mailer\FormaMailer::getInstance();
        $aclman = \FormaLms\lib\Forma::getAclManager();

        $subject = "Your Tangerine365 Account Has Been Activated";

        $message = "
        <p>Hello <b>{$adminUser['firstname']} {$adminUser['lastname']}</b>,</p>

        <p>Your account and tenant instance have been successfully verified and activated.</p>

        <h3 style='margin-bottom:0;'>Tenant Details</h3>
        <ul style='margin-top:0;'>
            <li><b>Org Code:</b> {$tenant['orgCode']}</li>
            <li><b>Tenant ID:</b> {$tenant['orgId']}</li>
            <li><b>Domain:</b> {$tenant['domain']}</li>
            <li><b>Tenant URL:</b> <a href='{$tenant['tenant_url']}'>{$tenant['tenant_url']}</a></li>
        </ul>

        <h3 style='margin-bottom:0;'>Admin Account Details</h3>
        <ul style='margin-top:0;'>
            <li><b>ID:</b> {$adminUser['idst']}</li>
            <li><b>Username:</b> {$aclman->relativeId($adminUser['userid'])}</li>
            <li><b>Email:</b> {$adminUser['email']}</li>
        </ul>

        <p>You can now log into your tenant and begin configuration.</p>
        <p>Regards,<br>Tangerine365 Team</p>
    ";

        return $mailer->SendMail([$adminUser['email']], $subject, $message);
    }

    public static function replicateSettingsForNewTenant(int $tenantId, string $company_name)
    {
        $result = [
            'success' => true,
            'replicated' => 0,
            'errors' => []
        ];

        $currentDateTime = date('Y-m-d H:i:s');

        try {
            if ($tenantId <= 0) {
                throw new InvalidArgumentException("Invalid tenant ID.");
            }

            sql_start_transaction();

            // Get all default settings (where tenant_id is NULL)
            $res = sql_query(" SELECT * FROM core_setting  WHERE regroup <= 15 AND tenant_id IS NULL ORDER BY id");

            if (!$res) {
                throw new Exception("Database error when fetching default settings.");
            }

            if (sql_num_rows($res) === 0) {
                throw new Exception("No default settings found to replicate.");
            }

            while ($setting = sql_fetch_assoc($res)) {
                unset($setting['id'], $setting['created_at'], $setting['updated_at'], $setting['tenant_id']);
                if (in_array(($setting['param_name'] ?? ''), ['page_title', 'title_organigram_chart'])) {
                    $setting['param_value'] = $company_name;
                }
                try {
                    $columns = array_keys($setting);
                    $values = array_values($setting);

                    $columns[] = 'tenant_id';
                    $columns[] = 'created_at';
                    $columns[] = 'updated_at';

                    $values[] = $tenantId;
                    $values[] = $currentDateTime;
                    $values[] = $currentDateTime;

                    $escapedValues = array_map(function ($val) {
                        return is_null($val) ? 'NULL' : "'" . sanitizeData($val) . "'";
                    }, $values);

                    $insertQuery = "INSERT INTO core_setting (" . implode(', ', $columns) . ") VALUES (" . implode(', ', $escapedValues) . ")";
                    $insertRes = sql_query($insertQuery);

                    if (!$insertRes) {
                        throw new Exception("Failed to replicate setting: " . ($setting['param_name'] ?? 'unknown'));
                    }

                    $result['replicated']++;
                } catch (Exception $e) {
                    $result['errors'][] = $e->getMessage();
                }
            }

            if (empty($result['errors'])) {
                sql_commit();
            } else {
                sql_rollBack();
                $result['success'] = false;
            }

        } catch (Exception $e) {
            sql_rollBack();
            $result['success'] = false;
            $result['errors'][] = $e->getMessage();
        }

        return $result;
    }

    private static function getTenantDetails(int $orgId): array
    {
        $tenantData = [];

        // Get basic tenant info
        $query = "SELECT orgId,orgCode,title,domain FROM core_domain_configs WHERE orgId = " . (int)$orgId;
        $res = sql_query($query);
        if ($res && sql_num_rows($res) > 0) {
            $tenantData = sql_fetch_assoc($res);
            $tenantData['tenant_url'] = TenantContext::getTenantDomainUrl($tenantData['domain']);
        }

        // Get admin user info
        $query = "SELECT idst, userid, firstname, lastname, email FROM core_user WHERE tenant_id = " . (int)$orgId . " LIMIT 1";
        $res = sql_query($query);
        if ($res && sql_num_rows($res) > 0) {
            $tenantData['admin_user'] = sql_fetch_assoc($res);
            $tenantData['admin_user']['username'] = \FormaLms\lib\Forma::getAclManager()->relativeId($tenantData['admin_user']['userid']);

        }

        // Get catalogue info
        $query = "SELECT idCatalogue, name FROM learning_catalogue WHERE tenant_id = " . (int)$orgId . " LIMIT 1";
        $res = sql_query($query);
        if ($res && sql_num_rows($res) > 0) {
            $tenantData['catalogue'] = sql_fetch_assoc($res);
        }

        return $tenantData;
    }

    private static function duplicateDefaultCoursesForTenant(array $courseIds, ?int $tenantId = null)
    {
        require_once _lms_ . '/lib/lib.courseduplicator.php';

        try {
            if (empty($courseIds)) {
                return [
                    'success' => false,
                    'message' => 'No course IDs provided',
                    'count' => 0,
                    'failed' => 0,
                    'new_course_ids' => []
                ];
            }

            $duplicator = new CourseDuplicator();
            $courseDataOverride = [
                'can_subscribe' => 1
            ];
            $result = $duplicator->duplicateCourses($courseIds, $tenantId, $courseDataOverride);

            if (ob_get_level()) {
                ob_clean();
            }
            return $result;
        } catch (Exception $e) {
            if (ob_get_level()) {
                ob_clean();
            }

            return [
                'success' => false,
                'message' => 'Exception occurred: ' . $e->getMessage(),
                'count' => 0,
                'failed' => count($courseIds),
                'new_course_ids' => [],
                'error' => $e->getMessage()
            ];
        }
    }

    private static function _createLO($objectType, $idResource = null)
    {
        if (self::$lo_types_cache === false) {
            self::$lo_types_cache = [];
            $query = 'SELECT objectType, className, fileName FROM %lms_lo_types';
            $rs = sql_query($query);
            while (list($type, $className, $fileName) = sql_fetch_row($rs)) {
                self::$lo_types_cache[$type] = [$className, $fileName];
            }
        }

        if (!isset(self::$lo_types_cache[$objectType])) {
            return null;
        }
        list($className, $fileName) = self::$lo_types_cache[$objectType];
        require_once \FormaLms\lib\Forma::inc(_lms_ . '/class.module/' . $fileName);
        $lo = new $className($idResource);

        return $lo;
    }

    private static function getLoIdList(int $idCourse, int $parentId = 0): array
    {
        $idOrgs = [];

        $query = "SELECT idOrg FROM %lms_organization WHERE idCourse = " . (int)$idCourse . " AND idParent = " . (int)$parentId . " ORDER BY path ASC";
        $result = sql_query($query);

        while ($row = sql_fetch_array($result)) {
            $idOrgs[] = $row['idOrg'];
            $idOrgs = array_merge($idOrgs, self::getLoIdList($idCourse, $row['idOrg']));
        }

        return $idOrgs;
    }

    private static function sanitizeCompanyName(string $companyName): string
    {
        // Remove unwanted characters and special characters
        return preg_replace('/[^a-zA-Z0-9\s]/', '', $companyName);
    }

    private static function removeUnwantedCharacters(string $input): string
    {
        // Remove unwanted characters and special characters
        return preg_replace('/[^a-zA-Z0-9_\-]/', '', $input);
    }

    public static function createDefaultMailSettingsForNewTenant(int $tenantId)
    {
        $result = [
            'success' => true,
            'errors' => []
        ];

        try {
            if ($tenantId <= 0) {
                throw new InvalidArgumentException("Invalid tenant ID.");
            }

            sql_start_transaction();

            $insertConfig = "INSERT INTO %adm_mail_configs (`title`, `system`, `tenant_id`)
                                VALUES ('DEFAULT', 1, " . (int)$tenantId . ")";

            if (!sql_query($insertConfig)) {
                throw new Exception("Failed to create default mail config.");
            }

            $mailConfigId = sql_insert_id();

            $defaultFields = [
                'useSmtpDatabase'        => 'on',
                'useSmtp'                => '',
                'smtpHost'               => 'localhost',
                'smtpPort'               => '',
                'smtpSecure'             => '',
                'smtpAutoTls'            => '',
                'smtpUser'               => '',
                'smtpPwd'                => '',
                'smtpDebug'              => '',
                'senderMailNotification' => '',
                'senderNameNotification' => '',
                'senderMailSystem'       => '',
                'senderNameSystem'       => '',
                'senderCcMails'          => '',
                'senderCcnMails'         => '',
                'helperDeskMail'         => '',
                'helperDeskSubject'      => '',
                'helperDeskName'         => '',
                'replytoName'            => '',
                'replytoMail'            => ''
            ];

            foreach ($defaultFields as $type => $value) {
                $insertField = "INSERT INTO %adm_mail_configs_fields (mailConfigId, type, value)
                                    VALUES (
                                        " . (int)$mailConfigId . ",
                                        '" . sanitizeData($type) . "',
                                        '" . sanitizeData($value) . "'
                                    )";

                if (!sql_query($insertField)) {
                    throw new Exception("Failed to create mail setting field: " . $type);
                }
            }

            sql_commit();
        } catch (Exception $e) {
            sql_rollBack();
            $result['success'] = false;
            $result['errors'][] = $e->getMessage();
        }

        return $result;
    }

    public static function createDefaultMailTemplatesForNewTenant(int $tenantId): array
    {
        $result = [
            'success' => true,
            'errors' => []
        ];

        try {
            if ($tenantId <= 0) {
                throw new InvalidArgumentException("Invalid tenant ID.");
            }

            $currentDateFunction = isMssql() ? 'GETDATE()' : 'NOW()';

            sql_start_transaction();

            $sql = "
                INSERT INTO core_mail_templates (
                    title,
                    emailCode,
                    subject,
                    body,
                    status,
                    tenant_id,
                    created_at,
                    updated_at
                )
                SELECT
                    mt.title,
                    mt.emailCode,
                    mt.subject,
                    mt.body,
                    mt.status,
                    " . (int)$tenantId . ",
                    {$currentDateFunction},
                    {$currentDateFunction}
                FROM core_mail_templates mt
                WHERE mt.tenant_id IS NULL
                AND NOT EXISTS (
                    SELECT 1
                    FROM core_mail_templates existing
                    WHERE existing.tenant_id = " . (int)$tenantId . "
                        AND existing.emailCode = mt.emailCode
                )
            ";

            if (!sql_query($sql)) {
                throw new Exception("Failed to create default mail templates.");
            }

            sql_commit();

        } catch (Exception $e) {
            sql_rollBack();

            $result['success'] = false;
            $result['errors'][] = $e->getMessage();
        }

        return $result;
    }

    public static function rollbackDefaultMailSettingsForTenant(int $tenantId): void
    {
        $res = sql_query("SELECT id FROM %adm_mail_configs WHERE tenant_id = " . (int)$tenantId);

        while ($row = sql_fetch_assoc($res)) {
            sql_query("DELETE FROM %adm_mail_configs_fields WHERE mailConfigId = " . (int)$row['id']);
        }

        sql_query("DELETE FROM %adm_mail_configs WHERE tenant_id = " . (int)$tenantId);
    }

    public static function createDefaultMobileAppSettingsForNewTenant(int $tenantId, string $company_name): array
    {
        $result = [
            'success' => true,
            'errors' => []
        ];

        try {
            if ($tenantId <= 0) {
                throw new InvalidArgumentException("Invalid tenant ID.");
            }
            $company_name = addslashes(trim($company_name));
            $currentDateFunction = isMssql() ? 'GETDATE()' : 'NOW()';

            sql_start_transaction();

            $sql = "
                INSERT INTO core_appsettings (
                    param_name,
                    param_value,
                    created_at,
                    updated_at,
                    tenant_id
                )
                SELECT
                    a.param_name,
                    CASE
                        WHEN a.param_name = 'app_name'
                        THEN '{$company_name}'
                        ELSE a.param_value
                    END AS param_value,
                    {$currentDateFunction},
                    {$currentDateFunction},
                    " . (int)$tenantId . "
                FROM core_appsettings a
                WHERE a.tenant_id IS NULL
                AND NOT EXISTS (
                    SELECT 1
                    FROM core_appsettings existing
                    WHERE existing.tenant_id = " . (int)$tenantId . "
                    AND existing.param_name = a.param_name
                )
            ";

            if (!sql_query($sql)) {
                throw new Exception("Failed to create default app settings.");
            }

            sql_commit();

        } catch (Exception $e) {
            sql_rollBack();

            $result['success'] = false;
            $result['errors'][] = $e->getMessage();
        }

        return $result;
    }

    public static function cloneSystemVariablesForTenant(int $tenantId): array
    {
        $result = [
            'success' => true,
            'cloned' => 0,
            'errors' => []
        ];

        $tenantId = (int)$tenantId;

        if ($tenantId <= 0) {
            return [
                'success' => false,
                'cloned' => 0,
                'errors' => ['Invalid tenant ID']
            ];
        }

        try {
            $parentMap = [];
            $parentRows = sql_query("SELECT * FROM core_system_variables WHERE parent_id = 0 AND tenant_id IS NULL ");
            if (!$parentRows || sql_num_rows($parentRows) <= 0) {
                return $result;
            }
            while ($parent = sql_fetch_assoc($parentRows)) {

                $code = sanitizeData($parent['code']);
                $description = sanitizeData($parent['description'] ?? '');

                $insertParent = sql_query("INSERT INTO core_system_variables (parent_id, code, description, tenant_id) VALUES (0, '$code', '$description',  $tenantId)");

                if (!$insertParent) {
                    $result['success'] = false;
                    $result['errors'][] = "Failed to clone this system variable: " . $code;
                    continue;
                }

                $newParentId = (int)sql_insert_id();
                $parentMap[(int)$parent['id']] = $newParentId;

                $result['cloned']++;
            }

            $childRows = sql_query("SELECT * FROM core_system_variables WHERE parent_id != 0 AND tenant_id IS NULL");

            while ($child = sql_fetch_assoc($childRows)) {

                $oldParentId = (int)$child['parent_id'];

                if (!isset($parentMap[$oldParentId])) {
                    continue;
                }

                $newParentId = (int)$parentMap[$oldParentId];

                $code = sanitizeData($child['code']);
                $description = sanitizeData($child['description'] ?? '');

                sql_query("
                    INSERT INTO core_system_variables (
                        parent_id, code, description, tenant_id) VALUES ($newParentId, '$code', '$description', $tenantId)");

                $result['cloned']++;
            }

        } catch (Exception $e) {
            $result['success'] = false;
            $result['errors'][] = $e->getMessage();
        }

        return $result;
    }
}
