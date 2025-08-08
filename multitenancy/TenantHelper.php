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
        'firstname'     => 'First Name',
        'lastname'      => 'Last Name',
        'username'      => 'Username',
        'email'         => 'Email Address',
        'password'      => 'Password',
        'company_name'  => 'Company Name',
        'domain'        => 'Domain Name',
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

        if(isUsernameBlacklisted($username)){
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

        $company_name = trim($data['company_name']);
        $domain = nameToDomain(trim($data['domain']));
        $orgCode = self::getNextOrgCode();

        try {
            // Prevent duplicate node
            $res = sql_query("SELECT 1 FROM core_domain_configs WHERE domain = '" . sanitizeData($domain) . "' OR title='" . sanitizeData($company_name) . "' LIMIT 1");
            if (sql_num_rows($res) > 0) {
                throw new Exception("Domain name or Company name is already taken.");
            }

            // 1. Create the organization node
            $orgId = self::createNode($company_name, $orgCode);
            if (!$orgId) {
                throw new Exception("Failed to create organization node.");
            }

            // Add rollback for node creation
            TenantRollback::addRollbackAction(function() use ($orgId) {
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
            TenantRollback::addRollbackAction(function() use ($orgId) {
                sql_query("DELETE FROM core_domain_configs WHERE orgId = " . (int)$orgId);
            });

            // 3. Assign catalogue
            $catalogueResult = self::assignCatalogue($orgId, $company_name);
            if (!$catalogueResult['success']) {
                throw new Exception("Catalogue assignment failed: " . ($catalogueResult['message'] ?? ''));
            }

            // Add rollback for catalogue
            if (isset($catalogueResult['catalogue'])) {
                TenantRollback::addRollbackAction(function() use ($catalogueResult) {
                    sql_query("DELETE FROM learning_catalogue_entry WHERE idCatalogue = " . (int)$catalogueResult['catalogue']);
                    sql_query("DELETE FROM learning_catalogue_member WHERE idCatalogue = " . (int)$catalogueResult['catalogue']);
                    sql_query("DELETE FROM learning_catalogue WHERE idCatalogue = " . (int)$catalogueResult['catalogue']);
                });
            }

            // 4. Replicate settings
            $settRes = self::replicateSettingsForNewTenant($orgId);
            if (!$settRes['success']) {
                $errorMessage = "Error replicating settings: " . implode("\n", $settRes['errors']);
                throw new Exception($errorMessage);
            }

            // Add rollback for settings
            TenantRollback::addRollbackAction(function() use ($orgId) {
                sql_query("DELETE FROM core_setting WHERE tenant_id = " . (int)$orgId);
            });

            // 5. Create admin profile
            $data['userid'] = $orgCode . '/' . $data['username'];
            $adminData = array_merge($data, [
                'role'          => 'admin',
                'valid'         => 1,
                'orgchart'      => $orgData['orgPath'],
                'reg_code'      => $orgData['orgCode'],
                'reg_code_type' => 'tree_man',
                'tenant_id'     => $orgId
            ]);

            $result = self::createAdminProfile($adminData);
            if (!$result['success'] || !is_numeric($result['id_user'])) {
                throw new Exception("Admin creation failed: " . ($result['message'] ?? ''));
            }
            $userIdst = $result['id_user'];

            sql_query("UPDATE core_domain_configs SET admin_idst=$userIdst, is_active=1 WHERE orgId = '" . intval($orgId) . "'");

            // Add rollback for user creation
            TenantRollback::addRollbackAction(function() use ($userIdst) {
                $aclManager = new \FormaACLManager();
                $aclManager->deleteUser($userIdst);
            });

            // 6. Update tenant verification status - skip if API request
            $verificationStatus = $isApiRequest ? 1 : 0;
            sql_query("UPDATE core_domain_configs SET is_verified = $verificationStatus WHERE orgId = '" . intval($orgId) . "'");
            sql_query("UPDATE core_user SET email_verified = $verificationStatus, tenant_id ='" . intval($orgId) . "' WHERE idst='" . intval($userIdst) . "'");

            // 7. Assign admin profile
            $assignResult = self::assignAdminProfile($adminData['userid'], $adminData['email'], $orgId);
            if (!$assignResult['success']) {
                throw new Exception("Admin profile assignment failed: " . ($assignResult['message'] ?? ''));
            }

            // Add rollback for admin profile assignment
            TenantRollback::addRollbackAction(function() use ($userIdst) {
                $m = new AdminmanagerAdm();
                $m->removeAdminAssociation($userIdst);
            });

            if (!$isApiRequest) {
                // 8. Apply trial subscription if not an API request
                $subscriptionService = new MultitenancyAdm();
                $trialPackage = $subscriptionService->getTrialPackage();

                if ($trialPackage) {
                    $subscriptionService->applyTrial($orgId);

                    TenantRollback::addRollbackAction(function() use ($orgId) {
                        sql_query("DELETE FROM core_tenant_subscriptions WHERE tenant_id = " . (int)$orgId);
                    });
                }

                // 9. Send verification email - skip if API request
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
                'orgId'  => $orgId,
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

        $id_user = $aclManager->registerUser(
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
            $userdata['force_change'] ?? 0
        );

        if (!$id_user) {
            return [
                'success' => false,
                'message' => 'User registration failed'
            ];
        }

        // registration code:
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
            'id_user' => $id_user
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

        $profile_id = self::getProfilebyName('sub-admin');
        if (!$profile_id) {
            return [
                'success' => false,
                'message' => 'Sub-admin profile not found'
            ];
        }

        $m = new AdminmanagerAdm();
        $res = $m->saveSingleAdminAssociation($profile_id, $user['idst']);

        //associate the admin with the node
        require_once _base_ . '/lib/lib.preference.php';
        $preference = new AdminPreference();

        $result = sql_query("SELECT idst_ocd FROM core_org_chart_tree WHERE idOrg=". (int)$orgId);
        $idst_ocd = '';
        if($result && sql_num_rows($result)>0){
            $idst_ocd = sql_fetch_assoc($result)['idst_ocd'];
        }

        $res2 = false;
        if($idst_ocd){
            $res2 = $preference->saveAdminTree($user['idst'], [$idst_ocd]);
            $preference->saveAdminCourse($user['idst'], [-1],[],[]);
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
            $query .= ' AND oct.idParent = ' . (int) $parent;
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
            $query .= ' AND oct.idParent = ' . (int) $parent;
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

    public static function cloneDefaultCoursesToTenant(int $catalogueId, int $tenantId): void
    {
        $catalogueId = (int)$catalogueId;
        $tenantId = (int)$tenantId;

    // Start transaction
    sql_start_transaction();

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
        $duplicationResult = self::duplicateDefaultCoursesForTenant($defaultCourseIds, $tenantId);
        $duplicationData = json_decode($duplicationResult, true);

        if (!$duplicationData['success'] || empty($duplicationData['new_course_ids'])) {
            throw new Exception("Failed to duplicate default courses");
        }

        // Store new course IDs for potential rollback
        $newCourseIds = $duplicationData['new_course_ids'];
        TenantRollback::addRollbackAction(function() use ($newCourseIds) {
            // Delete all duplicated courses if rollback is needed
            foreach ($newCourseIds as $courseId) {
                $course = new CourseAlms($courseId);
                $course->delCourse($courseId);
            }
        });

        // 3. Assign to tenant course catalogue
        $addedEntries = [];
        foreach ($newCourseIds as $newCourseId) {
            // Avoid duplicates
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

        // Add rollback for catalogue entries
        TenantRollback::addRollbackAction(function() use ($catalogueId, $addedEntries) {
            if (!empty($addedEntries)) {
                $entriesList = implode(',', $addedEntries);
                sql_query("DELETE FROM learning_catalogue_entry 
                          WHERE idCatalogue = $catalogueId 
                          AND idEntry IN ($entriesList)");
            }
        });

        sql_commit();
    } catch (Exception $e) {
        sql_rollback();
        TenantRollback::executeRollback();
        throw $e;
    } finally {
        TenantRollback::clearRollbackActions();
    }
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
        $domainData = getDomainByOrgId($orgId);

        if (empty($user) || empty($domainData)) {
            return $result;
        }

        if (!empty($user['email_verified']) && $user['email_verified']) {
            $result['verified'] = true;
            $result['redirect'] = getTenantDomainUrl($domainData['domain']);
            return $result;
        }

        $res = sql_query("SELECT * FROM core_user_verification_tokens WHERE email='" . sanitizeData($email) . "' AND token='" . sanitizeData($token) . "'");

        if ($res && sql_num_rows($res) > 0) {
            $rec =  sql_fetch_assoc($res);

            if (!empty($rec['token_expires_at']) && strtotime($rec['token_expires_at']) < time()) {
                sql_query("DELETE FROM core_user_verification_tokens WHERE email = '" . sanitizeData($email) . "'");
                return $result;
            }

            sql_query("UPDATE core_user SET email_verified = 1 WHERE idst = " . intval($user['idst']));
            sql_query("UPDATE core_domain_configs SET is_verified = 1 WHERE orgId = " . intval($orgId));
            $result['verified'] = true;
        }
        sql_query("DELETE FROM core_user_verification_tokens WHERE email = '" . sanitizeData($email) . "'");

        $result['redirect'] = getTenantDomainUrl($domainData['domain']);

        return $result;
    }

    public static function replicateSettingsForNewTenant(int $tenantId)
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
                try{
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
                }
                catch (Exception $e) {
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
            $tenantData['tenant_url'] = getTenantDomainUrl($tenantData['domain']);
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
        $idCoursesToDuplicate = $courseIds;

        if (!is_array($courseIds)) {
            $idCoursesToDuplicate = [$courseIds];
        }

        $successCount = 0;
        $failedCount = 0;
        $newCourseIds = [];

        foreach ($idCoursesToDuplicate as $idCourseToDuplicate) {
            $idCourseToDuplicate = (int)$idCourseToDuplicate;
            if ($idCourseToDuplicate <= 0) {
                $failedCount++;
                continue;
            }

            try {
                // read the old course info
                $query = "SELECT * FROM %lms_course WHERE idCourse = '" . $idCourseToDuplicate . "' ";
                $result = sql_query($query);
                $courseData = sql_fetch_assoc($result);

                if (!$courseData) {
                    $failedCount++;
                    continue;
                }

                foreach ($courseData as $k => $v) {
                    $courseData[$k] = sql_escape_string($v);
                }

                $newCourseFileData = [];

                if (!empty($courseData['imgSponsor'])) {
                    $newFileNameArray = explode('_', str_replace('course_sponsor_logo_', '', $courseData['imgSponsor']));
                    if (is_array($newFileNameArray) && count($newFileNameArray) >= 2) {
                        $filename = 'course_sponsor_logo_' . random_int(0, 100) . '_' . time() . '_' . str_replace('course_sponsor_logo_' . $newFileNameArray[0] . '_' . $newFileNameArray[1] . '_', '', $courseData['imgSponsor']);

                        $newCourseFileData[0]['old'] = $courseData['imgSponsor'];
                        $newCourseFileData[0]['new'] = $filename;
                        $courseData['imgSponsor'] = $filename;
                    }
                }

                if (!empty($courseData['img_course'])) {
                    $newFileNameArray = explode('_', str_replace('course_logo_', '', $courseData['img_course']));

                    if (is_array($newFileNameArray) && count($newFileNameArray) >= 2) {
                        $filename = 'course_logo_' . random_int(0, 100) . '_' . time() . '_' . str_replace('course_logo_' . $newFileNameArray[0] . '_' . $newFileNameArray[1] . '_', '', $courseData['img_course']);

                        $newCourseFileData[1]['old'] = $courseData['img_course'];
                        $newCourseFileData[1]['new'] = $filename;
                        $courseData['img_course'] = $filename;
                    }
                }

                if (!empty($courseData['img_material'])) {
                    $newFileNameArray = explode('_', str_replace('course_user_material_', '', $courseData['img_material']));
                    if (is_array($newFileNameArray) && count($newFileNameArray) >= 2) {
                        $filename = 'course_user_material_' . random_int(0, 100) . '_' . time() . '_' . str_replace('course_user_material_' . $newFileNameArray[0] . '_' . $newFileNameArray[1] . '_', '', $courseData['img_material']);

                        $newCourseFileData[2]['old'] = $courseData['img_material'];
                        $newCourseFileData[2]['new'] = $filename;
                        $courseData['img_material'] = $filename;
                    }
                }

                if (!empty($courseData['img_othermaterial'])) {
                    $newFileNameArray = explode('_', str_replace('course_otheruser_material_', '', $courseData['img_othermaterial']));
                    if (is_array($newFileNameArray) && count($newFileNameArray) >= 2) {
                        $filename = 'course_otheruser_material_' . random_int(0, 100) . '_' . time() . '_' . str_replace('course_otheruser_material_' . $newFileNameArray[0] . '_' . $newFileNameArray[1] . '_', '', $courseData['img_othermaterial']);

                        $newCourseFileData[3]['old'] = $courseData['img_othermaterial'];
                        $newCourseFileData[3]['new'] = $filename;
                        $courseData['img_othermaterial'] = $filename;
                    }
                }

                if (!empty($courseData['course_demo'])) {
                    $newFileNameArray = explode('_', str_replace('course_demo_', '', $courseData['course_demo']));
                    if (is_array($newFileNameArray) && count($newFileNameArray) >= 2) {
                        $filename = 'course_demo_' . random_int(0, 100) . '_' . time() . '_' . str_replace('course_demo_' . $newFileNameArray[0] . '_' . $newFileNameArray[1] . '_', '', $courseData['course_demo']);

                        $newCourseFileData[4]['old'] = $courseData['course_demo'];
                        $newCourseFileData[4]['new'] = $filename;
                        $courseData['course_demo'] = $filename;
                    }
                }

                // duplicate the entry of learning_course
                $insertQuery = getQuery('CourseAlms', 'dupcourse', [
                    'courseData' => $courseData,
                    'new_name' => $courseData['name'],
                    'tenant_id' => $tenantId
                ]);

                $insertResult = sql_query($insertQuery);

                if (!$insertResult) {
                    $failedCount++;
                    continue;
                }

                // the id of the new course created
                $newCourseId = sql_insert_id();
                $newCourseIds[] = $newCourseId;

                $duplicateImages = 1;
                //Create the new course file
                if (!empty($duplicateImages)) {
                    $path = FormaLms\lib\Get::sett('pathcourse');
                    $path = '/appLms/' . FormaLms\lib\Get::sett('pathcourse') . (substr($path, -1) != '/' && substr($path, -1) != '\\' ? '/' : '');

                    require_once _base_ . '/lib/lib.upload.php';

                    sl_open_fileoperations();

                    foreach ($newCourseFileData as $fileInfo) {
                        sl_copy($path . $fileInfo['old'], $path . $fileInfo['new']);
                    }

                    sl_close_fileoperations();
                }

                //--- copy menu data -----------------------------------------------------

                // copy the old course menu into the new one
                $menuSequence = [];
                $query = "SELECT * FROM %lms_menucourse_main WHERE idCourse = '" . $idCourseToDuplicate . "' ";
                $menuResult = sql_query($query);
                foreach ($menuResult as $courseDatamen) {
                    $query = 'INSERT INTO %lms_menucourse_main ' .
                        ' (idCourse, sequence, name, image) ' .
                        ' VALUES ' .
                        " ( '" . $newCourseId . "', '" . $courseDatamen['sequence'] . "', '" . $courseDatamen['name'] . "', '" . $courseDatamen['image'] . "' )";
                    $result = sql_query($query);
                    $menuSequence[$courseDatamen['idMain']] = sql_insert_id();
                }

                $insertQueryList = [];
                $query = "SELECT * FROM %lms_menucourse_under WHERE idCourse = '" . $idCourseToDuplicate . "' ";
                $menuUnderResult = sql_query($query);
                foreach ($menuUnderResult as $menuUnderRow) {
                    $idMain = $menuSequence[$menuUnderRow['idMain']];
                    $insertQueryList[] = "('" . $idMain . "', '" . $newCourseId . "', '" . $menuUnderRow['sequence'] . "', '" . $menuUnderRow['idModule'] . "', '" . $menuUnderRow['my_name'] . "')";
                }
                $menuDuplicated = true;
                if (!empty($insertQueryList)) {
                    $query = 'INSERT INTO %lms_menucourse_under
					(idMain, idCourse, sequence, idModule, my_name)
					VALUES ' . implode(',', $insertQueryList);
                    $menuDuplicated = sql_query($query);
                }

                //--- end menu -----------------------------------------------------------

                require_once _lms_ . '/lib/lib.course.php';
                require_once _lms_ . '/lib/lib.manmenu.php';
                require_once _lms_ . '/lib/lib.subscribe.php';

                $formaCourse = new FormaCourse($idCourseToDuplicate);
                $subscribeManager = new CourseSubscribe_Manager();

                $newCourseGroupLevels = FormaCourse::createCourseLevel($newCourseId);
                $oldCourseGroupLevels = $formaCourse->getCourseLevel($idCourseToDuplicate);
                $newCoursePermissions = createPermForDuplicatedCourse($oldCourseGroupLevels, $newCourseId, $idCourseToDuplicate);
                $levels = $subscribeManager->getUserLevel();

                foreach ($levels as $level => $levelName) {
                    foreach ($newCoursePermissions[$level] as $idrole => $value) {
                        if ($newCourseGroupLevels[$level] !== 0 && $idrole !== 0) {
                            \FormaLms\lib\Forma::getAclManager()->addToRole($idrole, $newCourseGroupLevels[$level]);
                        }
                    }
                }

                $duplicateCertificates = 1;
                //Create the new course file
                if (!empty($duplicateCertificates)) {
                    // duplicate the certificate assigned
                    $insertQueryList = [];
                    $query = "SELECT * FROM %lms_certificate_course WHERE id_course = '" . $idCourseToDuplicate . "' ";
                    $certificatesResult = sql_query($query);

                    foreach ($certificatesResult as $certificateData) {
                        $insertQueryList[] = "('" . $certificateData['id_certificate'] . "', '" . $newCourseId . "',
						'" . $certificateData['available_for_status'] . "', '" . $certificateData['point_required'] . "' )";
                    }
                    $menuDuplicated = true;

                    if (!empty($insertQueryList)) {
                        $query = 'INSERT INTO %lms_certificate_course
						(id_certificate, id_course, available_for_status, point_required)
						VALUES ' . implode(',', $insertQueryList);
                        $menuDuplicated = sql_query($query);
                    }
                }

                require_once \FormaLms\lib\Forma::inc(_lms_ . '/modules/organization/orglib.php');
                require_once \FormaLms\lib\Forma::inc(_lms_ . '/lib/lib.param.php');
                require_once \FormaLms\lib\Forma::inc(_lms_ . '/class.module/track.object.php');
                require_once \FormaLms\lib\Forma::inc(_lms_ . '/class.module/learning.object.php');

                $duplicateLearningObjects = 1;
                if (!empty($duplicateLearningObjects)) {
                    $learningObjectList = self::getLoIdList($idCourseToDuplicate);

                    $learningObjects = [];
                    $learningObjectsIdOrgs = [];
                    $learningObjectPrerequisites = [];

                    // retrive all the folders and object, the order by grant that folder are created before the elements contained in them
                    $query = 'SELECT * FROM %lms_organization WHERE idCourse = ' . (int)$idCourseToDuplicate . ' ORDER BY path ASC';
                    $learningObjectResult = sql_query($query);

                    // Go trough all the entry of learning_organization
                    foreach ($learningObjectResult as $source) {
                        $source = (object)$source;
                        // check if LO id is checked
                        if (in_array($source->idOrg, $learningObjectList, true)) {
                            // if it's an object we must make a copy, if it's a folder we can create a row
                            // inside learning_orgation and save the id for later use
                            if (empty($source->objectType)) {
                                // is a folder
                                // create a new row in learning_organization
                                $query = "INSERT INTO %lms_organization (
								idParent,
								path, lev, title,
								objectType, idResource, idCategory, idUser,
								idAuthor, version, difficult, description,
								language, resource, objective, dateInsert,
								idCourse, prerequisites, isTerminator, idParam,
								visible, milestone)
								VALUES
								('" . ($learningObjectsIdOrgs[$source->idParent] ?? 0) . "',
								'" . $source->path . "', '" . $source->lev . "', '" . sql_escape_string($source->title) . "',
								'" . $source->objectType . "', '" . $source->idResource . "', '" . $source->idCategory . "', '" . $source->idUser . "',
								'" . $source->idAuthor . "', '" . $source->version . "', '" . $source->difficult . "', '" . sql_escape_string($source->description) . "',
								'" . $source->language . "', '" . $source->resource . "', '" . $source->objective . "', '" . $source->dateInsert . "',
								'" . $newCourseId . "', '" . $source->prerequisites . "', '" . $source->isTerminator . "', '" . $source->idParam . "',
								'" . $source->visible . "', '" . $source->milestone . "')";
                                $result = sql_query($query);
                                if ($result) {
                                    $newIdReference = sql_insert_id();

                                    // map for later use
                                    $learningObjects['folder'][$source->idOrg] = $newIdReference;
                                }
                            } else {
                                // is an object
                                // make a copy
                                $newlearningObject = self::_createLO($source->objectType);
                                $newIdResource = $newlearningObject->copy($source->idResource);

                                // create a new row in learning_organization
                                $query = "INSERT INTO %lms_organization (
								idParent, path, lev, title,
								objectType, idResource, idCategory, idUser,
								idAuthor, version, difficult, description,
								language, resource, objective, dateInsert,
								idCourse, prerequisites, isTerminator, idParam,
								visible, milestone)
								VALUES
								('" . ($learningObjectsIdOrgs[$source->idParent] ?? 0) . "',
								'" . $source->path . "', '" . $source->lev . "', '" . sql_escape_string($source->title) . "',
								'" . $source->objectType . "', '" . $newIdResource . "', '" . $source->idCategory . "', '" . $source->idUser . "',
								'" . $source->idAuthor . "', '" . $source->version . "', '" . $source->difficult . "', '" . sql_escape_string($source->description) . "',
								'" . $source->language . "', '" . $source->resource . "', '" . $source->objective . "', '" . $source->dateInsert . "',
								'" . $newCourseId . "', '" . $source->prerequisites . "', '" . $source->isTerminator . "', '0',
								'" . $source->visible . "', '" . $source->milestone . "')";
                                $result = sql_query($query);
                                if ($result) {
                                    $newIdReference = sql_insert_id();

                                    // for a learning_object we have to create a row in lo_param as well
                                    // with 4.1 or 4.2 we plan to remove this table, but until then we need this
                                    $query = "INSERT INTO %lms_lo_param (param_name, param_value) VALUES ('idReference', '" . $newIdReference . "') ";
                                    $result = sql_query($query);
                                    if ($result) {
                                        $idLoParam = sql_insert_id();

                                        $query = "UPDATE %lms_lo_param SET idParam = '" . $idLoParam . "' WHERE id = '" . $idLoParam . "' ";
                                        $result = sql_query($query);

                                        $query = "UPDATE %lms_organization SET idParam = '" . $idLoParam . "' WHERE idOrg = '" . $newIdReference . "' ";
                                        $result = sql_query($query);

                                        // map for later use
                                        $learningObjects[$source->objectType][$source->idResource] = $newIdResource;
                                    }
                                }
                            }
                            // create a map for the olds and new idReferences
                            $learningObjectsIdOrgs[$source->idOrg] = $newIdReference;
                            if ($source->prerequisites != '') {
                                $learningObjectPrerequisites[$newIdReference] = $source->prerequisites;
                            }
                        }
                    }

                    // updates prerequisites
                    foreach ($learningObjectPrerequisites as $newIdReference => $oldPrerequisites) {
                        $newPrerequisites = [];
                        $oldPrerequisites = explode(',', $oldPrerequisites);
                        foreach ($oldPrerequisites as $oldPrerequisite) {
                            //a prerequisite can be a pure number or something like 7=NULL, or 7=incomplete

                            if (array_key_exists((int)$oldPrerequisite, $learningObjectsIdOrgs)) {
                                $newLearningObjectId = $learningObjectsIdOrgs[(int)$oldPrerequisite];

                                if ($newLearningObjectId !== $newIdReference) {
                                    $newPrerequisites[] = $newLearningObjectId;
                                }
                            }
                        }
                        if (!empty($newPrerequisites)) {
                            $query = "UPDATE %lms_organization "
                                . 'SET prerequisites = "' . implode(",", $newPrerequisites) . '" '
                                . "WHERE idOrg = " . $newIdReference . " ";
                            $result = sql_query($query);
                        }
                    }

                    //--- copy forum data --------------------------------------------------

                    $insertQueryList = [];
                    $query = "SELECT * FROM %lms_forum WHERE idCourse = '" . $idCourseToDuplicate . "' ";
                    $result = sql_query($query);

                    foreach ($result as $forum) {
                        $insertQueryList[] = "('" . $newCourseId . "', '" . sql_escape_string($forum['title']) . "', '" . sql_escape_string($forum['description']) . "',
						'" . $forum['locked'] . "', '" . $forum['sequence'] . "', '" . $forum['emoticons'] . "')";
                    }
                    $menuDuplicated = true;
                    if (!empty($insertQueryList)) {
                        $query = 'INSERT INTO %lms_forum
						(idCourse, title, description, locked, sequence, emoticons)
						VALUES ' . implode(',', $insertQueryList);
                        $menuDuplicated = sql_query($query);
                    }

                    //--- end forum --------------------------------------------------------

                    //--- copy coursereports data ------------------------------------------

                    //create a conversion table for tests and scoitems coursereports
                    $organizationArray = [
                        'test' => [],
                        'scoitem' => [],
                    ];
                    $itemsArray = [
                        'test' => [],
                        'scoitem' => [],
                    ];

                    $query = "SELECT source_of, id_source
					FROM %lms_coursereport WHERE id_course = '" . $idCourseToDuplicate . "'
					AND source_of IN ('test', 'scoitem')";
                    $result = sql_query($query);

                    foreach ($result as $row) {
                        switch ($row['source_of']) {
                            case 'scoitem':
                                $itemsArray['scoitem'][] = $row['id_source'];
                                break;
                            default:
                        }
                    }

                    if (!empty($itemsArray['scoitem'])) {
                        //retrieve idOrgs of scoitems' scormorgs
                        $oldIdOrganizationsArray = [];
                        $oldIdentifiersArray = [];
                        $query = "SELECT o.idOrg, o.idResource, s.idscorm_item, s.item_identifier
						FROM %lms_organization AS o
						JOIN %lms_scorm_items AS s
						ON (o.idResource = s.idscorm_organization)
						WHERE s.idscorm_item IN (" . implode(",", $itemsArray["scoitem"]) . ')
						AND o.objectType = "scormorg"';
                        $res = sql_query($query);

                        foreach ($res as $row) {
                            list($idOrg, $idResource, $idscorm_item, $item_identifier) = $row;

                            $oldIdOrganizationsArray[] = $idOrg;
                            $oldIdentifiersArray[$idOrg . '/' . $item_identifier] = $idscorm_item;
                        }
                        if (!empty($oldIdOrganizationsArray)) {
                            $newIdOrganizationsArray = [];
                            foreach ($oldIdOrganizationsArray as $idOrg) {
                                $newIdOrganizationsArray[] = $learningObjectsIdOrgs[$idOrg];
                            }
                            $query = "SELECT o.idOrg, o.idResource, s.idscorm_item, s.item_identifier
							FROM %lms_organization AS o
							JOIN %lms_scorm_items AS s
							ON (o.idResource = s.idscorm_organization)
							WHERE o.idOrg IN (" . implode(",", $newIdOrganizationsArray) . ')
							AND o.objectType = "scormorg"';
                            $res = sql_query($query);
                            $newToOld = array_flip($learningObjectsIdOrgs);
                            foreach ($res as $row) {
                                list($idOrg, $idResource, $idscorm_item, $item_identifier) = $row;

                                $_key = $newToOld[$idOrg] . '/' . $item_identifier;
                                if (array_key_exists($_key, $oldIdentifiersArray)) {
                                    $_index = $oldIdentifiersArray[$_key];
                                    $organizationArray['scoitem'][$_index] = $idscorm_item;
                                }
                            }
                        }
                    }

                    $insertQueryList = [];
                    $query = "SELECT * FROM %lms_coursereport WHERE id_course = '" . $idCourseToDuplicate . "' ";
                    $result = sql_query($query);
                    foreach ($result as $newOrg) {
                        $idSourceValue = 0;
                        switch ($newOrg['source_of']) {
                            case 'test':
                                $idSourceValue = !isset($learningObjects['test'][$newOrg['id_source']])
                                    ? 0
                                    : $learningObjects['test'][$newOrg['id_source']];

                                break;
                            case 'scoitem':
                                $idSourceValue = !isset($organizationArray['scoitem'][$newOrg['id_source']]) || $organizationArray['scoitem'][$newOrg['id_source']] == ''
                                    ? 0
                                    : $organizationArray['scoitem'][$newOrg['id_source']];

                                break;
                            default:
                        }

                        $insertQueryList[] = "('" . $newCourseId . "', '" . sql_escape_string($newOrg['title']) . "', '" . $newOrg['max_score'] . "',
						'" . $newOrg['required_score'] . "', '" . $newOrg['weight'] . "', '" . $newOrg['show_to_user'] . "',
						'" . $newOrg['use_for_final'] . "', '" . $newOrg['sequence'] . "', '" . $newOrg['source_of'] . "',
						'" . $idSourceValue . "')";
                    }

                    $result_dupman = true;
                    if (!empty($insertQueryList)) {
                        $query = 'INSERT INTO %lms_coursereport
						(id_course,title,max_score,required_score,weight,show_to_user,use_for_final,sequence,source_of,id_source)
						VALUES ' . implode(',', $insertQueryList);
                        $menuDuplicated = sql_query($query);
                    }
                    //--- end coursereports ------------------------------------------------

                    //--- copy htmlfront data ----------------------------------------------

                    $insertQueryList = [];
                    $query = "SELECT * FROM %lms_htmlfront WHERE id_course = '" . $idCourseToDuplicate . "' ";
                    $result = sql_query($query);
                    foreach ($result as $newOrg) {
                        $insertQueryList[] = "('" . $newCourseId . "', '" . sql_escape_string($newOrg['textof']) . "')";
                    }

                    $menuDuplicated = true;
                    if (!empty($insertQueryList)) {
                        $query = 'INSERT INTO %lms_htmlfront
						(id_course, textof)
						VALUES ' . implode(',', $insertQueryList);
                        $menuDuplicated = sql_query($query);
                    }

                    //--- end htmlfront ----------------------------------------------------
                }

                $duplicateAdvice = 1;
                //Create the new course file
                if (!empty($duplicateAdvice)) {
                    $query = 'SELECT * FROM %lms_advice WHERE idCourse = ' . (int)$idCourseToDuplicate;
                    $result = sql_query($query);

                    if (sql_num_rows($result) > 0) {
                        $insertQueryList = [];

                        $arraySub = [];
                        $arrayReplace = [];

                        foreach ($learningObjectsIdOrgs as $oldObjId => $newObjId) {
                            $arraySub[] = 'id_org=' . $oldObjId;
                            $arrayReplace[] = 'id_org=' . $newObjId;
                            //convert direct links to LOs. TO DO: make sure you are changing only the correct link urls
                            $arraySub[] = 'id_item=' . $oldObjId;
                            $arrayReplace[] = 'id_item=' . $newObjId;
                        }

                        foreach ($result as $row) {
                            $newDescription = (!empty($learningObjectsIdOrgs)) ? str_replace($arraySub, $arrayReplace, $row['description']) : $row['description'];
                            $insertQueryList[] = '(' . (int)$newCourseId . ", '" . $row['posted'] . "', " . (int)$row['author'] . ", '" . $row['title'] . "', '" . $newDescription . "', " . (int)$row['important'] . ')';
                        }

                        if (!empty($insertQueryList)) {
                            $query = 'INSERT INTO %lms_advice
							(idCourse, posted, author, title, description, important)
							VALUES ' . implode(',', $insertQueryList);
                            sql_query($query);
                        }
                    }
                }

                $successCount++;
            } catch (Exception $e) {
                $failedCount++;
            }
        }

        ob_clean();
        if ($successCount > 0) {
            return json_encode([
                'success' => true,
                'count' => $successCount,
                'failed' => $failedCount,
                'new_course_ids' => $newCourseIds
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'Failed to duplicate all courses',
                'count' => $successCount,
                'failed' => $failedCount
            ]);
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

}
