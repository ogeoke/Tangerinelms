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

/**
 * @version  $Id: lib.manmenu.php 813 2006-11-27 15:45:33Z fabio $
 *
 * @category Course menu managment
 *
 * @author	 Fabio Pirovano
 */
function createCourseMenuFromCustom($id_custom, $id_course, $group_idst)
{
    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

    $menucustom_course_upquery = 'UPDATE %lms_course SET id_menucustom=' . $id_custom . ' WHERE idCourse=' . $id_course;
    sql_query($menucustom_course_upquery);

    $re_main = sql_query("
		SELECT idMain, sequence, name, image
		FROM %lms_menucustom_main
		WHERE idCustom = '" . $id_custom . "'"
    );

    $main_values = [];
    $query_ins_main = '
	INSERT INTO %lms_menucourse_main (idCourse, sequence, name, image ) VALUES';
    while (list($id_main, $seq, $name, $image) = sql_fetch_row($re_main)) {
        if (!sql_query($query_ins_main . " ( '" . $id_course . "','" . $seq . "', '" . sanitizeData($name) . "', '" . $image . "')")) {
            $map_main_id[$id_main] = false;
        } else {
            list($map_main_id[$id_main]) = sql_fetch_row(sql_query('SELECT LAST_INSERT_ID()'));
        }
    }

    // copy module ------------------------------------------
    $re_module = sql_query('
		SELECT idModule, idMain, sequence, my_name
		FROM ' . $GLOBALS['prefix_lms'] . "_menucustom_under
		WHERE idCustom = '" . $id_custom . "'"
    );

    $module_values = [];
    $re = true;
    $query_ins_module = 'INSERT INTO %lms_menucourse_under ( idCourse, idModule, idMain, sequence, my_name ) VALUES';
    while (list($id_module, $id_main, $seq, $my_name) = sql_fetch_row($re_module)) {
        if (isset($map_main_id[$id_main]) && ($map_main_id[$id_main] !== false)) {
            $re = $re && sql_query($query_ins_module
                . " ('" . $id_course . "', '" . $id_module . "', '" . $map_main_id[$id_main] . "', '" . $seq . "', '" . $my_name . "')");
        }
    }
    //copy module permission
    $group_of_from = &getCustomLevelSt($id_custom);
    $perm_form = &createPermForCourse($group_of_from, $id_course);
    $levels = CourseLevel::getTranslatedLevels();

    foreach ($levels as $level => $levelName) {
        foreach ($perm_form[$level] as $idrole => $value) {
            if ($group_idst[$level] != 0 && $idrole != 0) {
                $acl_man->addToRole($idrole, $group_idst[$level]);
            }
        }
    }

    return $re;
}

function getAllCustom()
{
    $tenantQuery = " WHERE 1 ".getTenantQuery($GLOBALS['prefix_lms'] . "_menucustom");
    $query = "
	SELECT idCustom, title
	FROM %lms_menucustom $tenantQuery
	ORDER BY title";
    $re_custom = sql_query($query);

    $customs = [];
    while (list($id, $name) = sql_fetch_row($re_custom)) {
        $customs[$id] = $name;
    }

    return $customs;
}

/**
 * Get the first custom menu ID for the current tenant.
 * Used as fallback when specific menu (e.g., "Standard") doesn't exist.
 *
 * @param int|null $tenantId Optional specific tenant ID, uses current context if null
 * @return int|false First menu ID for tenant, false if none found
 */
function getFirstCustomMenuIdByTenant($tenantId = null)
{
    $res = false;

    $tenantFilter = '';
    if ($tenantId !== null) {
        $tenantFilter = " AND tenant_id = " . (int) $tenantId;
    } else {
        $contextTenantFilter = getTenantQuery($GLOBALS['prefix_lms'] . "_menucustom");
        if (!empty($contextTenantFilter)) {
            $tenantFilter = " AND 1 " . $contextTenantFilter;
        }
    }

    $query = "
		SELECT TOP 1 idCustom
		FROM %lms_menucustom
		WHERE 1=1" . $tenantFilter . "
		ORDER BY title";
    $re_custom = \Tangerine365\db\DbConn::getInstance()->query($query);

    if ($re_custom && \Tangerine365\db\DbConn::getInstance()->num_rows($re_custom)) {
        list($res) = \Tangerine365\db\DbConn::getInstance()->fetch_row($re_custom);
    }

    return $res;
}

function getAssociatedCustom($id_course)
{
    /*$query = "
    SELECT mc.title
    FROM ".$GLOBALS['prefix_lms']."_course AS c
    JOIN ".$GLOBALS['prefix_lms']."_menucustom AS mc
            ON c.id_menucustom = mc.idCustom
    WHERE idCourse=".$id_course;*/
    $query = '
	SELECT id_menucustom
	FROM %lms_course
	WHERE idCourse=' . $id_course;
    $re_asscustom = sql_query($query);

    list($id_menucustom) = sql_fetch_row($re_asscustom);

    return $id_menucustom;
}

/**
 * Return the ID of a custom menu searching by a given menu name.
 *
 * Now tenant-aware: filters by current tenant context if in multi-tenant mode.
 *
 * @param string $name   The menu name to search for (e.g. "Standard")
 * @param int|null $tenantId Optional specific tenant ID, uses current context if null
 *
 * @return int|false Menu ID on success, false if not found
 */
function getCustomMenuIdByName($name, $tenantId = null)
{
    $res = false;

    // Build tenant query filter to ensure tenant-scoped menu lookup
    $tenantFilter = '';
    if ($tenantId !== null) {
        // Specific tenant ID provided
        $tenantFilter = " AND tenant_id = " . (int) $tenantId;
    } else {
        // Use current tenant context if in multi-tenant mode
        $contextTenantFilter = getTenantQuery($GLOBALS['prefix_lms'] . "_menucustom");
        if (!empty($contextTenantFilter)) {
            $tenantFilter = " AND 1 " . $contextTenantFilter;
        }
    }

    $query = "
		SELECT idCustom
		FROM %lms_menucustom
		WHERE title='" . sanitizeData($name) . "'" . $tenantFilter . " LIMIT 0,1";
    $re_custom = \Tangerine365\db\DbConn::getInstance()->query($query);

    if ($re_custom && \Tangerine365\db\DbConn::getInstance()->num_rows($re_custom)) {
        list($res) = \Tangerine365\db\DbConn::getInstance()->fetch_row($re_custom);
    }

    return $res;
}

function getIdCustomFromMain($id_main)
{
    $query_custom = '
	SELECT idCustom
	FROM ' . $GLOBALS['prefix_lms'] . "_menucustom_main
	WHERE idMain = '" . $id_main . "'";
    list($id_custom) = sql_fetch_row(sql_query($query_custom));

    return $id_custom;
}

function getModuleNextSeq($id_main)
{
    $query_seq = '
	SELECT MAX(sequence)
	FROM ' . $GLOBALS['prefix_lms'] . "_menucustom_under
	WHERE idMain = '" . $id_main . "'";
    list($seq) = sql_fetch_row(sql_query($query_seq));

    return $seq + 1;
}

/**
 * Determine whether a course's generated menu still matches a custom menu.
 *
 * Course menu main IDs are generated independently, so comparison is based on
 * each main-menu item's properties and on its child module entries rather than
 * on the IDs themselves.
 *
 * @param int $idCustom Custom menu ID
 * @param int $idCourse Course ID
 * @return bool True when the course menu is a complete copy of the custom menu
 */
function courseMenuMatchesCustom($idCustom, $idCourse)
{
    $idCustom = (int) $idCustom;
    $idCourse = (int) $idCourse;

    $customMainResult = sql_query("\n        SELECT idMain, sequence, name, image\n        FROM %lms_menucustom_main\n        WHERE idCustom = {$idCustom}");
    $courseMainResult = sql_query("\n        SELECT idMain, sequence, name, image\n        FROM %lms_menucourse_main\n        WHERE idCourse = {$idCourse}");

    if (!$customMainResult || !$courseMainResult) {
        return false;
    }

    $customMain = [];
    $courseMain = [];
    $customMainCounts = [];
    $courseMainCounts = [];

    while ($row = sql_fetch_assoc($customMainResult)) {
        $key = json_encode([(string) $row['sequence'], (string) $row['name'], (string) $row['image']]);
        $customMain[(int) $row['idMain']] = $key;
        $customMainCounts[$key] = ($customMainCounts[$key] ?? 0) + 1;
    }
    while ($row = sql_fetch_assoc($courseMainResult)) {
        $key = json_encode([(string) $row['sequence'], (string) $row['name'], (string) $row['image']]);
        $courseMain[(int) $row['idMain']] = $key;
        $courseMainCounts[$key] = ($courseMainCounts[$key] ?? 0) + 1;
    }

    if ($customMainCounts !== $courseMainCounts) {
        return false;
    }

    $customUnderResult = sql_query("\n        SELECT idMain, idModule, sequence, my_name\n        FROM %lms_menucustom_under\n        WHERE idCustom = {$idCustom}");
    $courseUnderResult = sql_query("\n        SELECT idMain, idModule, sequence, my_name\n        FROM %lms_menucourse_under\n        WHERE idCourse = {$idCourse}");

    if (!$customUnderResult || !$courseUnderResult) {
        return false;
    }

    $customUnderCounts = [];
    $courseUnderCounts = [];

    while ($row = sql_fetch_assoc($customUnderResult)) {
        $mainKey = $customMain[(int) $row['idMain']] ?? null;
        if ($mainKey === null) {
            return false;
        }
        $key = json_encode([$mainKey, (string) $row['idModule'], (string) $row['sequence'], (string) $row['my_name']]);
        $customUnderCounts[$key] = ($customUnderCounts[$key] ?? 0) + 1;
    }
    while ($row = sql_fetch_assoc($courseUnderResult)) {
        $mainKey = $courseMain[(int) $row['idMain']] ?? null;
        if ($mainKey === null) {
            return false;
        }
        $key = json_encode([$mainKey, (string) $row['idModule'], (string) $row['sequence'], (string) $row['my_name']]);
        $courseUnderCounts[$key] = ($courseUnderCounts[$key] ?? 0) + 1;
    }

    return $customUnderCounts === $courseUnderCounts;
}

/**
 * Determine whether the course-level groups have the permissions copied from a
 * custom menu. This also detects the permissions omitted by the former
 * id_menucustom-only correction.
 *
 * @param int $idCustom Custom menu ID
 * @param int $idCourse Course ID
 * @return bool True when each course level has the expected course roles
 */
function courseMenuPermissionsMatchCustom($idCustom, $idCourse)
{
    $aclManager = \Tangerine365\lib\Tangerine365::getAclManager();
    $levels = CourseLevel::getTranslatedLevels();
    $roleBasePath = '/lms/course/private/';

    foreach ($levels as $level => $levelName) {
        $customGroup = $aclManager->getGroup(false, '/lms/custom/' . (int) $idCustom . '/' . $level);
        $courseGroup = $aclManager->getGroup(false, '/lms/course/' . (int) $idCourse . '/subscribed/' . $level);

        if (!is_array($customGroup) || !isset($customGroup[ACL_INFO_IDST])
            || !is_array($courseGroup) || !isset($courseGroup[ACL_INFO_IDST])) {
            return false;
        }

        $customRoles = [];
        foreach ($aclManager->getRolesContainer($customGroup[ACL_INFO_IDST], true) as $roleId => $value) {
            $roleInfo = $aclManager->getRole($roleId, false);
            $rolePath = $roleInfo[ACL_INFO_ROLEID] ?? '';
            if (strpos($rolePath, $roleBasePath) === 0) {
                $customRoles[] = substr($rolePath, strlen($roleBasePath));
            }
        }

        $courseRoles = [];
        foreach ($aclManager->getRolesContainer($courseGroup[ACL_INFO_IDST], true) as $roleId => $value) {
            $roleInfo = $aclManager->getRole($roleId, false);
            $rolePath = $roleInfo[ACL_INFO_ROLEID] ?? '';
            $courseRolePath = '/lms/course/private/' . (int) $idCourse . '/';
            if (strpos($rolePath, $courseRolePath) === 0) {
                $courseRoles[] = substr($rolePath, strlen($courseRolePath));
            }
        }

        sort($customRoles);
        sort($courseRoles);
        if ($customRoles !== $courseRoles) {
            return false;
        }
    }

    return true;
}

/**
 * Correct courses in a tenant that are using default/admin menu instead of tenant-scoped Standard menu.
 *
 * This function identifies courses in a tenant that:
 * - Have NULL id_menucustom (using default menu)
 * - Have id_menucustom pointing to a menu not owned by the tenant
 *
 * Then rebuilds their course menu and permissions from the tenant's Standard menu,
 * just as createCourseMenuFromCustom() does for a newly assigned course menu.
 *
 * @param int $tenantId The tenant ID to correct courses for
 * @param bool $dryRun If true, only report what would be changed without making changes
 *
 * @return array [
 *   'success' => bool,
 *   'coursesFixed' => int (number of courses updated),
 *   'courseIds' => array (list of updated course IDs),
 *   'standardMenuId' => int (the Standard menu ID assigned),
 *   'message' => string (status message),
 *   'errors' => array (any errors encountered)
 * ]
 */
function correctTenantCoursesMenu($tenantId, $dryRun = false)
{
    $result = [
        'success' => false,
        'coursesFixed' => 0,
        'courseIds' => [],
        'standardMenuId' => null,
        'message' => '',
        'errors' => []
    ];

    try {
        require_once _lms_ . '/lib/lib.course.php';

        // Step 1: Get the tenant's Standard menu
        $standardMenuId = getCustomMenuIdByName('Standard', $tenantId);
        
        if (empty($standardMenuId)) {
            // If no Standard menu, try to get the first available menu for this tenant
            $standardMenuId = getFirstCustomMenuIdByTenant($tenantId);
        }

        if (empty($standardMenuId)) {
            $result['message'] = "No custom menu found for tenant {$tenantId}. Cannot correct courses without a target menu.";
            $result['errors'][] = $result['message'];
            return $result;
        }

        $result['standardMenuId'] = $standardMenuId;

        // Step 2: Find courses with an incorrect assignment, plus courses already
        // assigned to the target menu. The latter are checked below because an
        // earlier ID-only correction may have left their generated menu unchanged.
        // Check the attached menu directly rather than relying on the current tenant
        // context: this utility is normally run from the main/admin domain.
        // A non-NULL id_menucustom still needs correcting when its menu is missing
        // or belongs to another tenant.
        $query = "
            SELECT c.idCourse, c.id_menucustom
            FROM %lms_course c
            LEFT JOIN %lms_menucustom mc ON mc.idCustom = c.id_menucustom
            WHERE c.tenant_id = " . (int) $tenantId . "
            AND (
                c.id_menucustom IS NULL
                OR mc.idCustom IS NULL
                OR mc.tenant_id IS NULL
                OR mc.tenant_id <> " . (int) $tenantId . "
                OR c.id_menucustom = " . (int) $standardMenuId . "
            )
            ORDER BY c.idCourse";

        $coursesResult = sql_query($query);
        $coursesToFix = [];

        while ($row = sql_fetch_assoc($coursesResult)) {
            // A course already assigned to the target menu only needs repair when
            // its course-specific menu or copied role permissions are incomplete.
            if ((int) $row['id_menucustom'] !== (int) $standardMenuId
                || !courseMenuMatchesCustom($standardMenuId, (int) $row['idCourse'])
                || !courseMenuPermissionsMatchCustom($standardMenuId, (int) $row['idCourse'])) {
                $coursesToFix[] = $row;
            }
        }

        // Step 3: Rebuild each course menu from the tenant's Standard menu.
        // Updating id_menucustom alone leaves the course's main/under menu tables
        // and its menu permissions unchanged. Use the same replacement sequence as
        // the course menu assignment screen to keep all of that data in sync.
        if (!empty($coursesToFix)) {
            $courseMan = new Man_Course();

            foreach ($coursesToFix as $course) {
                $courseId = (int) $course['idCourse'];

                if (!$dryRun) {
                    $courseLevels = $courseMan->getCourseIdstGroupLevel($courseId);
                    if (empty($courseLevels) || implode('', $courseLevels) === '') {
                        $courseLevels = Tangerine365Course::createCourseLevel($courseId);
                    }

                    $courseMan->removeCourseRole($courseId);
                    $courseMan->removeCourseMenu($courseId);

                    if (createCourseMenuFromCustom($standardMenuId, $courseId, $courseLevels)) {
                        $result['courseIds'][] = $courseId;
                        $result['coursesFixed']++;
                    } else {
                        $result['errors'][] = "Failed to rebuild menu for course {$courseId}";
                    }
                } else {
                    // Dry run mode - just count menus that would be rebuilt.
                    $result['courseIds'][] = $courseId;
                    $result['coursesFixed']++;
                }
            }
        }

        $result['success'] = true;
        if ($dryRun) {
            $result['message'] = "[DRY RUN] {$result['coursesFixed']} course(s) would be corrected to use menu {$standardMenuId}";
        } else {
            $result['message'] = "{$result['coursesFixed']} course(s) successfully corrected to use menu {$standardMenuId}";
            error_log("Tenant {$tenantId}: Corrected " . $result['coursesFixed'] . " courses to use menu {$standardMenuId}");
        }

        return $result;

    } catch (\Exception $e) {
        $result['success'] = false;
        $result['message'] = "Error correcting tenant courses: " . $e->getMessage();
        $result['errors'][] = $e->getMessage();
        error_log("Error in correctTenantCoursesMenu: " . $e->getMessage());
        return $result;
    }
}

/**
 * Batch utility: Correct courses for ALL existing tenants.
 *
 * Loops through all tenants in the system and calls correctTenantCoursesMenu()
 * for each one. Aggregates results and provides comprehensive reporting.
 *
 * This is useful for:
 * - Post-migration cleanup (fixing menu assignments after tenant merges)
 * - Routine maintenance (ensuring all courses are properly scoped)
 * - Tenant onboarding (correcting legacy courses after provisioning)
 *
 * @param bool $dryRun If true, only reports what would be changed without committing
 * @param bool $verbose If true, logs detailed progress for each tenant
 *
 * @return array [
 *   'success' => bool,
 *   'totalTenantsProcessed' => int,
 *   'totalCoursesFixed' => int,
 *   'tenantsWithErrors' => int,
 *   'results' => [
 *     tenantId => [
 *       'success' => bool,
 *       'coursesFixed' => int,
 *       'courseIds' => array,
 *       'standardMenuId' => int,
 *       'message' => string,
 *       'errors' => array
 *     ],
 *     ...
 *   ],
 *   'summary' => string,
 *   'allErrors' => array
 * ]
 */
function correctAllTenantCoursesMenu($dryRun = false, $verbose = true)
{
    $result = [
        'success' => false,
        'totalTenantsProcessed' => 0,
        'totalCoursesFixed' => 0,
        'tenantsWithErrors' => 0,
        'results' => [],
        'summary' => '',
        'allErrors' => []
    ];

    try {
        // Step 1: Get all active tenants from the system
        $query = "
            SELECT DISTINCT d.orgId, d.title, d.domain
            FROM core_domain_configs d
            LEFT JOIN core_tenant_subscriptions s ON s.tenant_id = d.orgId AND s.status = 'active'
            WHERE d.orgId > 0
            ORDER BY d.created_at DESC";

        $tenantsResult = sql_query($query);
        $allTenants = [];

        while ($row = sql_fetch_assoc($tenantsResult)) {
            $allTenants[] = $row;
        }

        if (empty($allTenants)) {
            $result['summary'] = "No tenants found in system. Nothing to process.";
            $result['success'] = true;
            return $result;
        }

        if ($verbose) {
            error_log("Starting batch course menu correction for " . count($allTenants) . " tenant(s)");
        }

        // Step 2: Process each tenant
        foreach ($allTenants as $tenant) {
            $tenantId = (int)$tenant['orgId'];
            $tenantTitle = $tenant['title'] ?? "Tenant {$tenantId}";
            $tenantDomain = $tenant['domain'] ?? "N/A";

            if ($verbose) {
                error_log("  Processing tenant {$tenantId} ({$tenantTitle} @ {$tenantDomain})...");
            }

            // Call the single-tenant correction function
            $tenantResult = correctTenantCoursesMenu($tenantId, $dryRun);

            // Store result
            $result['results'][$tenantId] = $tenantResult;
            $result['totalTenantsProcessed']++;

            // Aggregate metrics
            if ($tenantResult['success']) {
                $result['totalCoursesFixed'] += $tenantResult['coursesFixed'];
            } else {
                $result['tenantsWithErrors']++;
                $result['allErrors'][] = "Tenant {$tenantId}: " . $tenantResult['message'];
            }

            // Log errors if any
            if (!empty($tenantResult['errors'])) {
                foreach ($tenantResult['errors'] as $error) {
                    $result['allErrors'][] = "Tenant {$tenantId}: " . $error;
                    if ($verbose) {
                        error_log("    ERROR: {$error}");
                    }
                }
            } else if ($tenantResult['coursesFixed'] > 0) {
                if ($verbose) {
                    error_log("    ✓ Fixed {$tenantResult['coursesFixed']} course(s) to menu {$tenantResult['standardMenuId']}");
                }
            } else if ($verbose) {
                error_log("    - No courses needed correction");
            }
        }

        // Step 3: Build final summary
        $result['success'] = true;
        
        if ($dryRun) {
            $result['summary'] = "[DRY RUN] Processed " . $result['totalTenantsProcessed'] . " tenant(s). " .
                                 "Would fix " . $result['totalCoursesFixed'] . " course(s) total.";
        } else {
            $result['summary'] = "✓ Successfully processed " . $result['totalTenantsProcessed'] . " tenant(s). " .
                                 "Fixed " . $result['totalCoursesFixed'] . " course(s) total.";
        }

        if ($result['tenantsWithErrors'] > 0) {
            $result['summary'] .= " Errors occurred in " . $result['tenantsWithErrors'] . " tenant(s).";
            $result['success'] = false;
        }

        if ($verbose) {
            error_log("Batch correction complete: " . $result['summary']);
        }

        return $result;

    } catch (\Exception $e) {
        $result['success'] = false;
        $result['summary'] = "Fatal error during batch correction: " . $e->getMessage();
        $result['allErrors'][] = $e->getMessage();
        error_log("Fatal error in correctAllTenantCoursesMenu: " . $e->getMessage());
        return $result;
    }
}

function cleanTokenFromModule($module_tokens)
{
    $cleaned = [];
    foreach ($module_tokens as $value => $element) {
        $cleaned[] = $element['code'];
    }

    return $cleaned;
}

/**
 * Find the idst of the group of a menu custom that represent the level.
 *
 * @param string $id_custom the id of the ciustom menu
 *
 * @return array [lv] => idst, [lv] => idst
 */
function &getCustomLevelSt($id_custom)
{
    $map = [];
    $levels = CourseLevel::getTranslatedLevels();
    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

    // find all the group created for this menu custom for permission management
    foreach ($levels as $level => $levelName) {
        $group_info = $acl_man->getGroup(false, '/lms/custom/' . $id_custom . '/' . $level);
        $map[$level] = $group_info[ACL_INFO_IDST];
    }

    return $map;
}

/**
 * Return the association from token_code and idst.
 *
 * @param string $module_name the module name
 * @param array  $all_token   all the token_code of the module
 * @param array  $flip        if true flip the returned array
 *
 * @return array [token_code] => idst, [token_code] => idst			$flip = false
 *               [idst] => token_code, [idst] => token_code			$flip = true
 */
function &getModuleRoleSt($module_name, $all_token, $flip = false)
{
    $map = [];
    $levels = CourseLevel::getTranslatedLevels();
    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

    // find the idst of all the role of the selected module
    foreach ($all_token as $token) {
        $code = $token['code'];
        $role_info = $acl_man->getRole(false, '/lms/course/private/' . $module_name . '/' . $code);

        //print_r($role_info);

        if ($role_info === false) {
            $id_role = $acl_man->registerRole('/lms/course/private/' . $module_name . '/' . $code, '');
        } else {
            $id_role = $role_info[ACL_INFO_IDST];
        }
        if ($flip === false) {
            $map[$code] = $id_role;
        } else {
            $map[$id_role] = $code;
        }
    }

    return $map;
}

function createPermForCourse($group_idst, $id_course)
{
    $basePerm = '/lms/course/private/';
    $map = [];
    $levels = CourseLevel::getTranslatedLevels();
    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
    $cut_at = strlen($basePerm);

    // find the idst of all the role of the selected module

    foreach ($levels as $level => $levelName) {
        $map[$level] = [];
        $all_idst = $acl_man->getRolesContainer($group_idst[$level], true);

        foreach ($all_idst as $idst => $value) {
            $role_info = $acl_man->getRole($idst, false);

            if ($role_info !== false && strpos($role_info[ACL_INFO_ROLEID], $basePerm) !== false) {
                $role_suffix = substr($role_info[ACL_INFO_ROLEID], $cut_at);
                $new_role = '/lms/course/private/' . $id_course . '/' . $role_suffix;

                $new_role_info = $acl_man->getRole(false, $new_role);
                if ($new_role_info === false) {
                    $id_role = $acl_man->registerRole($new_role, '');
                } else {
                    $id_role = $new_role_info[0];
                }

                $map[$level][$id_role] = $role_suffix;
            }
        }
    }

    return $map;
}

function createModuleRoleForCourse($id_course, $module_name, $tokens)
{
    $basePerm = '/lms/course/private/';
    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

    $role_and_id = [];
    if (!is_array($tokens)) {
        return $role_and_id;
    }

    foreach ($tokens as $token) {
        $new_role = '/lms/course/private/' . $id_course . '/' . $module_name . '/' . $token['code'];
        $new_role_info = $acl_man->getRole(false, $new_role);
        if ($new_role_info === false) {
            $id_role = $acl_man->registerRole($new_role, '');
        } else {
            $id_role = $new_role_info[0];
        }

        $role_and_id[$token['code']] = $id_role;
    }

    return $role_and_id;
}

/**
 * Return the actual permission of a module.
 *
 * @param array $group_idst [lv] => idst_level, [lv] => idst_level
 * @param array $idst_cast  cast the idst only on these [idst] => xxx, [idst] => xxx
 *
 * @return array [lv] => ( [idst] => 1, [idst] => 2, ...)
 */
function getAllModulesPermissionSt($group_idst, $idst_cast = false)
{
    $old_perm = [];
    $levels = CourseLevel::getTranslatedLevels();
    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

    // find all the roles associated to the main groups
    foreach ($levels as $level => $levelName) {
        $level_perm = $acl_man->getRolesContainer($group_idst[$level], true);
        if ($idst_cast === false) {
            $old_perm[$level] = $level_perm;
        } else {
            $i = 0;
            $old_perm[$level] = [];
            foreach ($level_perm as $idst => $value) {
                if (isset($idst_cast[$idst])) {
                    $old_perm[$level][$idst] = 1;
                }
            }
        }
    }

    return $old_perm;
}

/**
 * Convert the array with the permission of a module from token_code to idst.
 *
 * @param array $map_idst_roles [lv] => ( [token_code] => 1, [token_code] => 1)
 * @param array $token          [token_code] => idst, [token_code] => idst
 *
 * @return array an array where the token_code of the first array is substituded with
 *               the idst indicated in the second array
 */
function &fromTokenToSt(&$tokens, &$map_idst)
{
    //$map_idst[$level] = $group_info[ACL_INFO_IDST];

    $new_perm = [];
    $levels = CourseLevel::getTranslatedLevels();
    // convert all the permission from token code to idst
    foreach ($levels as $level => $levelName) {
        if (is_array($tokens[$level])) {
            foreach ($tokens[$level] as $token_code => $value) {
                $new_perm[$level][$map_idst[$token_code]] = 1;
            }
        }
    }

    return $new_perm;
}

/**
 * Convert the array with the permission of a module from idst to token_code.
 *
 * @param array $map_idst_roles [lv] => ( [idst] => 0, [idst] => 1)
 * @param array $token          [idst] => token_code, [idst] => token_code
 *
 * @return array an array where the idst of the first array is substituded with
 *               the token_code indicated in the second array
 */
function &fromStToToken(&$map_idst_roles, &$token)
{
    $convert = [];
    $levels = CourseLevel::getTranslatedLevels();

    foreach ($levels as $level => $levelName) {
        if (is_array($map_idst_roles[$level])) {
            foreach ($map_idst_roles[$level] as $idst => $value) {
                $convert[$level][$token[$idst]] = $value;
            }
        }
    }

    return $convert;
}

 /************** DUPLICA CORSO *********/

 function createPermForDuplicatedCourse($group_idst, $id_course, $id_principale)
 {
     $basePerm = '/lms/course/private/' . $id_principale . '/';
     $map = [];
     $levels = CourseLevel::getTranslatedLevels();
     $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
     $cut_at = strlen($basePerm);
     // find the idst of all the role of the selected module
     foreach ($levels as $level => $levelName) {
         $map[$level] = [];
         $allIdst = $acl_man->getRolesContainer($group_idst[$level], true);
         foreach ($allIdst as $idst => $value) {
             $roleInfo = $acl_man->getRole($idst, false);
             if ($roleInfo !== false && strpos($roleInfo[ACL_INFO_ROLEID], $basePerm) !== false) {
                 $roleSuffix = substr($roleInfo[ACL_INFO_ROLEID], $cut_at);
                 $newRole = '/lms/course/private/' . $id_course . '/' . $roleSuffix;
                 $newRoleInfo = $acl_man->getRole(false, $newRole);
                 if ($newRoleInfo === false) {
                     $idRole = $acl_man->registerRole($newRole, '');
                 } else {
                     $idRole = $newRoleInfo[0];
                 }
                 $map[$level][$idRole] = $roleSuffix;
             }
         }
     }

     return $map;
 }
