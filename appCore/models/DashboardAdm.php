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

class DashboardAdm extends Model
{
    protected $db;

    protected $user_level;
    protected $users_filter;
    protected $courses_filter;

    //--- init functions ---------------------------------------------------------

    public function __construct()
    {
        $this->db = \Tangerine365\db\DbConn::getInstance();

        $this->users_filter = false;
        $this->courses_filter = false;

        $this->user_level = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId();
        if ($this->user_level != ADMIN_GROUP_GODADMIN) {
            require_once _base_ . '/lib/lib.preference.php';

            $adminManager = new AdminPreference();
            $this->users_filter = $adminManager->getAdminUsers(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST(), true);

            $all_courses = false;
            $array_courses = [];
            $admin_courses = $adminManager->getAdminCourse(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());
            foreach ($admin_courses['course'] as $key => $id_course) {
                if ($key > 0) {
                    $array_courses[$key] = $id_course;
                }
            }
            if (isset($admin_courses['course'][0])) {
                $all_courses = true;
            } elseif (isset($admin_courses['course'][-1])) {
                require_once _lms_ . '/lib/lib.catalogue.php';
                $cat_man = new Catalogue_Manager();
                $user_catalogue = $cat_man->getUserAllCatalogueId(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
                if (count($user_catalogue) > 0) {
                    $courses = [];
                    foreach ($user_catalogue as $id_cat) {
                        $catalogue_course = &$cat_man->getCatalogueCourse($id_cat, true);
                        if (empty($courses)) {
                            $courses = $catalogue_course;
                        } else {
                            $courses = array_merge($courses, $catalogue_course);
                        }
                    }
                    foreach ($courses as $id_course) {
                        if ($id_course != 0) {
                            $array_courses[$id_course] = $id_course;
                        }
                    }
                } elseif (Tangerine365\lib\Get::sett('on_catalogue_empty', 'off') == 'on') {
                    $all_courses = true;
                }
            } else {
                if (!empty($admin_courses['coursepath'])) {
                    require_once _lms_ . '/lib/lib.coursepath.php';
                    $path_man = new CoursePath_Manager();
                    $coursepath_course = &$path_man->getAllCourses($admin_courses['coursepath']);
                    $array_courses = array_merge($array_courses, $coursepath_course);
                }
                if (!empty($admin_courses['catalogue'])) {
                    require_once _lms_ . '/lib/lib.catalogue.php';
                    $cat_man = new Catalogue_Manager();
                    foreach ($admin_courses['catalogue'] as $id_cat) {
                        $catalogue_course = &$cat_man->getCatalogueCourse($id_cat, true);
                        $array_courses = array_merge($array_courses, $catalogue_course);
                    }
                }
            }

            if (!$all_courses) {
                $this->courses_filter = array_values($array_courses);
            }
            //if "$all_courses" is true, than leave "$this->courses_filter" as false
        }
        parent::__construct();
    }

    public function getPerm()
    {
        return ['view' => 'standard/view.png'];
    }

    /**
     * @return array|false ids of the users the current admin can see, false = all
     */
    public function getUsersFilter()
    {
        return $this->users_filter;
    }

    /**
     * @return array|false ids of the courses the current admin can see, false = all
     */
    public function getCoursesFilter()
    {
        return $this->courses_filter;
    }

    //----------------------------------------------------------------------------
    public function deactivateFeeds()
    {
        $query = "UPDATE %adm_setting SET param_value = 'off' WHERE param_name = 'welcome_use_feed'";
        $res = sql_query($query);

        return $res ? true : false;
    }

    public function activateFeeds()
    {
        $query = "UPDATE %adm_setting SET param_value = 'on' WHERE param_name = 'welcome_use_feed'";
        $res = sql_query($query);

        return $res ? true : false;
    }

    public function getSqlInfo()
    {
        $query = 'SELECT @@GLOBAL.sql_mode';
        $res = sql_query($query);
        list($sql_mode) = $this->db->fetch_row($res);

        $info_character = [];
        $info_collation = [];

        //string sql_client_encoding ([ resource $link_identifier ] )
        $query = "SHOW VARIABLES LIKE 'character_set%'";
        $res = sql_query($query);
        while (list($name, $value) = $this->db->fetch_row($res)) {
            $info_character[$name] = $value;
        }

        $query = "SHOW VARIABLES LIKE 'collation%'";
        $res = sql_query($query);
        while (list($name, $value) = $this->db->fetch_row($res)) {
            $info_collation[$name] = $value;
        }

        $query = 'SELECT @@time_zone';
        $res = sql_query($query);
        list($sql_timezone) = $this->db->fetch_row($res);

        return [
            'sql_mode' => $sql_mode,
            'character_info' => $info_character,
            'collation_info' => $info_collation,
            'sql_timezone' => $sql_timezone,
        ];
    }

    public function updateVersion($old_version, $new_version)
    {
        if (sql_query("UPDATE %adm_setting SET param_value = '" . $new_version . "' WHERE param_name = 'core_version'")) {
            return $new_version;
        } else {
            return $old_version;
        }
    }

    public function getVersionExternalInfo()
    {
        $version = [
            'db_version' => Tangerine365\lib\Get::sett('core_version'),
            'file_version' => \Tangerine365\lib\Version\VersionChecker::getFileVersion(),
            'online_version' => '',
        ];

        // check for differences beetween files and database version
        if (\Tangerine365\lib\Version\VersionChecker::compareDbVersions($version['db_version']) == 1) {
            switch ($version['db_version']) {
                // handling old docebo ce version
                case '3.6.0.3':
                case '3.6.0.4':
                case '4.0.0':
                case '4.0.5':
                    break;
                case '4.0.1':
                case '4.0.2':
                case '4.0.3':
                case '4.0.4':
                    $version['db_version'] = $this->updateVersion($version['db_version'], '4.0.5');
                    break;
                // new formalms versions
                case '1.0':
                case '1.1':
                case '1.2':
                    break;
            }
        }

        return $version;
    }

    /**
     * various stats and data retrieving to display in the dashboard.
     *
     * @param bool $stats_required
     * @param bool $arr_users
     *
     * @return array
     */
    /**
     * Scope a PeopleDataRetriever to the current tenant, the same way getTenantQuery() scopes the other widgets.
     */
    private function applyTenantScope(PeopleDataRetriever $data)
    {
        $tenantWhere = trim(preg_replace('/^\s*AND\s+/i', '', getTenantQuery('%adm_user')));
        if ($tenantWhere !== '') {
            $data->addCustomFilter('', $tenantWhere);
        }
    }

    public function getUsersStats($stats_required = false, $arr_users = false)
    {
        $aclManager = \Tangerine365\lib\Tangerine365::getAclManager();;
        $users = [];
        if ($stats_required == false || empty($stats_required) || !is_array($stats_required)) {
            $stats_required = ['all', 'suspended', 'register_today', 'register_yesterday', 'register_7d',
                'now_online', 'inactive_30d', 'waiting', 'superadmin', 'admin', 'public_admin',];
        }
        $stats_required = array_flip($stats_required);

        $data = new PeopleDataRetriever($GLOBALS['dbConn'], $GLOBALS['prefix_fw']);

        // false = unrestricted; an empty list means the admin manages nobody, not everybody
        if ($this->users_filter !== false) {
            $data->setUserFilter($this->users_filter);
        }
        $this->applyTenantScope($data);

        if (isset($stats_required['all'])) {
            $users['all'] = $data->getTotalRows();
        }
        if (isset($stats_required['suspended'])) {
            $data->addFieldFilter('valid', 0);
            $data->addFieldFilter('userid', 'Anonymous', '<>'); //or idst <> \Tangerine365\lib\Tangerine365User::getCurrentUser()->getAnonymousId() ...
            $users['suspended'] = $data->getTotalRows();
        }
        if (isset($stats_required['register_today'])) {
            $data->resetFieldFilter();
            $data->addFieldFilter('register_date', date('Y-m-d') . ' 00:00:00', '>');
            $users['register_today'] = $data->getTotalRows();
        }
        if (isset($stats_required['register_yesterday'])) {
            $data->resetFieldFilter();
            $yesterday = date('Y-m-d', time() - 86400);
            $data->addFieldFilter('register_date', $yesterday . ' 00:00:00', '>');
            $data->addFieldFilter('register_date', $yesterday . ' 23:59:59', '<');
            $users['register_yesterday'] = $data->getTotalRows();
        }
        if (isset($stats_required['register_7d'])) {
            $data->resetFieldFilter();
            $sevendaysago = date('Y-m-d', time() - (7 * 86400));
            $data->addFieldFilter('register_date', $sevendaysago . ' 00:00:00', '>');
            $users['register_7d'] = $data->getTotalRows();
        }
        if (isset($stats_required['now_online'])) {
            $data->resetFieldFilter();
            $data->addFieldFilter(\Tangerine365\lib\Tangerine365User::getOnlineUserField(), \Tangerine365\lib\Tangerine365User::getOnlineUserCutoff(), '>=');
            $users['now_online'] = $data->getTotalRows();
            if (($arr_users !== false) && (is_array($arr_users)) && (count($arr_users) > 0)) {
                $data->setUserFilter($arr_users);
                $users['now_online_filtered'] = $data->getTotalRows();
            } else {
                $users['now_online_filtered'] = 0;
            }
        }
        if (isset($stats_required['inactive_30d'])) {
            $data->resetFieldFilter();
            $data->addFieldFilter('lastenter', date('Y-m-d', time() - 30 * 86400) . ' 00:00:00', '<');
            $data->addFieldFilter('userid', 'Anonymous', '<>'); //or idst <> \Tangerine365\lib\Tangerine365User::getCurrentUser()->getAnonymousId() ...
            $users['inactive_30d'] = $data->getTotalRows();
        }
        if (isset($stats_required['waiting'])) {
            $users['waiting'] = $aclManager->getTempUserNumber();
        }
        if (isset($stats_required['superadmin'])) {
            $idst_sadmin = $aclManager->getGroupST(ADMIN_GROUP_GODADMIN);
            $users['superadmin'] = $aclManager->getGroupUMembersNumber($idst_sadmin);
        }
        if (isset($stats_required['admin'])) {
            $idst_admin = $aclManager->getGroupST(ADMIN_GROUP_ADMIN);
            $users['admin'] = $aclManager->getGroupUMembersNumber($idst_admin);
        }

        return $users;
    }

    public function getCoursesStats()
    {
        require_once _lms_ . '/lib/lib.course.php';
        require_once _lms_ . '/lib/lib.course_managment.php';

        $course_man = new AdminCourseManagment();

        return $course_man->getCoursesStats($this->courses_filter);
    }

    /**
     * Current account-state totals. Online is intentionally separate because it is
     * presence, not an account status.
     */
    public function getUserStatusStats()
    {
        $data = new PeopleDataRetriever($GLOBALS['dbConn'], $GLOBALS['prefix_fw']);
        if ($this->users_filter !== false) {
            $data->setUserFilter($this->users_filter);
        }
        $this->applyTenantScope($data);

        $data->addFieldFilter('userid', 'Anonymous', '<>');
        $total = (int)$data->getTotalRows();

        $data->addFieldFilter('valid', 0);
        $suspended = (int)$data->getTotalRows();

        $data->resetFieldFilter();
        $data->addFieldFilter('userid', 'Anonymous', '<>');
        $data->addFieldFilter('valid', 1);
        $data->addFieldFilter('lastenter', date('Y-m-d H:i:s', time() - (30 * 86400)), '>=');
        $active = (int)$data->getTotalRows();

        $data->resetFieldFilter();
        if ($this->users_filter !== false) {
            // Restricted administrators are not always included in their managed-user list.
            // Their own authenticated account still represents an online user in this tenant.
            $data->setUserFilter([\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt()]);
        }
        $data->addFieldFilter('userid', 'Anonymous', '<>');
        $data->addFieldFilter('valid', 1);
        $data->addFieldFilter(\Tangerine365\lib\Tangerine365User::getOnlineUserField(), \Tangerine365\lib\Tangerine365User::getOnlineUserCutoff(), '>=');
        $online = (int)$data->getTotalRows();

        return [
            'total' => $total,
            'active' => $active,
            'suspended' => $suspended,
            'inactive' => max(0, $total - $suspended - $active),
            'waiting' => (int)\Tangerine365\lib\Tangerine365::getAclManager()->getTempUserNumber(),
            'online' => $online,
        ];
    }

    private function appendDashboardScope($query, $userField = null, $courseField = null)
    {
        if ($userField !== null && $this->users_filter !== false) {
            $query .= empty($this->users_filter)
                ? ' AND 0=1'
                : ' AND ' . $userField . ' IN (' . implode(',', array_map('intval', $this->users_filter)) . ')';
        }
        if ($courseField !== null && $this->courses_filter !== false) {
            $query .= empty($this->courses_filter)
                ? ' AND 0=1'
                : ' AND ' . $courseField . ' IN (' . implode(',', array_map('intval', $this->courses_filter)) . ')';
        }

        return $query;
    }

    public function getCourseCompletionCount()
    {
        $query = 'SELECT COUNT(*) FROM %lms_courseuser cu WHERE cu.status = ' . (int)_CUS_END;
        $query .= getTenantQuery('%lms_courseuser', 'cu');
        $query = $this->appendDashboardScope($query, 'cu.idUser', 'cu.idCourse');
        list($count) = $this->db->fetch_row(sql_query($query));

        return (int)$count;
    }

    /** The latest registered users, or with $byAccess the users who accessed most recently */
    public function getRecentUsers($limit = 5, bool $byAccess = false)
    {
        $query = "SELECT u.idst, u.userid, u.firstname, u.lastname, u.email, u.register_date, u.lastenter, u.valid
            FROM %adm_user u WHERE u.userid <> '/Anonymous'" . ($byAccess ? ' AND u.lastenter IS NOT NULL' : '');
        $query .= getTenantQuery('%adm_user', 'u');
        $query = $this->appendDashboardScope($query, 'u.idst');
        $query .= $byAccess ? ' ORDER BY u.lastenter DESC' : ' ORDER BY u.register_date DESC';

        $result = sql_limit_query($query, 0, (int)$limit);
        $users = [];
        while ($row = $this->db->fetch_assoc($result)) {
            $users[] = $row;
        }

        return $users;
    }

    /**
     * Courses ranked by access rate: distinct enrolled students who entered the course / enrolled students.
     *
     * Enrolled follows CourseAlms::getCoursesStudentsNumber(): students (level 3), not waiting for
     * approval, status >= 0 (excludes waiting list / to-confirm). Accessed = enrolled students with at
     * least one learning_tracksession row for the course, so repeat entries and non-enrolled users never count.
     */
    public function getTopCourses($limit = 5)
    {
        // tracksession has no (idCourse, idUser) index: reduce it to distinct pairs in one pass, not a per-row EXISTS.
        $enrolled = 'SELECT cu.idCourse,
                COUNT(DISTINCT cu.idUser) AS enrolled_users,
                COUNT(DISTINCT ts.idUser) AS accessed_users
            FROM %lms_courseuser cu
            LEFT JOIN (SELECT DISTINCT idCourse, idUser FROM %lms_tracksession) ts
                ON ts.idCourse = cu.idCourse AND ts.idUser = cu.idUser
            WHERE cu.level = 3 AND cu.waiting = 0 AND COALESCE(cu.status, 0) >= 0';
        $enrolled .= getTenantQuery('%lms_courseuser', 'cu');
        $enrolled = $this->appendDashboardScope($enrolled, 'cu.idUser', 'cu.idCourse');
        $enrolled .= ' GROUP BY cu.idCourse';

        $rate = 'CASE WHEN COALESCE(s.enrolled_users, 0) = 0 THEN 0 ELSE s.accessed_users * 100.0 / s.enrolled_users END';
        $query = 'SELECT c.idCourse, c.code, c.name,
                COALESCE(s.enrolled_users, 0) AS enrolled_users,
                COALESCE(s.accessed_users, 0) AS accessed_users
            FROM %lms_course c
            LEFT JOIN (' . $enrolled . ') s ON s.idCourse = c.idCourse
            WHERE 1=1';
        $query .= getTenantQuery('%lms_course', 'c');
        $query = $this->appendDashboardScope($query, null, 'c.idCourse');
        $query .= ' ORDER BY ' . $rate . ' DESC, accessed_users DESC, enrolled_users DESC, c.name ASC';

        $result = sql_limit_query($query, 0, (int)$limit);
        $courses = [];
        while ($row = $this->db->fetch_assoc($result)) {
            $row['enrolled_users'] = (int)$row['enrolled_users'];
            $row['accessed_users'] = (int)$row['accessed_users'];
            $row['access_rate'] = $row['enrolled_users'] > 0
                ? round($row['accessed_users'] / $row['enrolled_users'] * 100, 1)
                : 0.0;
            $courses[] = $row;
        }

        return $courses;
    }

    /**
     * Safe, high-level deployment information for the administrator dashboard.
     */
    /**
     * What a tenant admin sees instead of the platform's System Information: their own organization.
     * Null when the tenant has no domain configuration.
     */
    public function getTenantInformation(int $tenantId): ?array
    {
        $res = sql_query('SELECT title, domain, orgCode, created_at, is_active FROM core_domain_configs WHERE orgId = ' . $tenantId);
        $row = $res ? sql_fetch_assoc($res) : false;
        if (!$row) {
            return null;
        }

        $tenant = \TenantContext::getTenantByOrgId($tenantId);

        $res = sql_query("SELECT COUNT(*) FROM core_user WHERE tenant_id = " . $tenantId . " AND valid = 1 AND userid <> '/Anonymous'");
        $users = $res ? (int) sql_fetch_row($res)[0] : 0;

        // tenants provisioned through the API (1Gov) have no subscription: only show a plan when there is one
        $plan = null;
        $usersLimit = null;
        $now = date('Y-m-d H:i:s');
        $res = sql_query("SELECT p.name, p.active_users_limit, s.end_date, s.is_trial
            FROM core_tenant_subscriptions s
            JOIN core_subscription_packages p ON p.id = s.package_id
            WHERE s.tenant_id = " . $tenantId . " AND s.status = 'active' AND (s.end_date IS NULL OR s.end_date > '" . $now . "')
            ORDER BY s.id DESC");
        $subscription = $res ? sql_fetch_assoc($res) : false;
        if ($subscription) {
            $plan = [
                'name' => $subscription['name'],
                'ends' => $subscription['end_date'],
                'trial' => (bool) $subscription['is_trial'],
            ];
            $usersLimit = (int) $subscription['active_users_limit'] > 0 ? (int) $subscription['active_users_limit'] : null;
        }

        return [
            'name' => $row['title'],
            'code' => $row['orgCode'],
            'domain' => $row['domain'],
            'url' => $tenant['tenant_url'] ?? '',
            'active' => (int) $row['is_active'] === 1,
            'since' => $row['created_at'],
            'users' => $users,
            'users_limit' => $usersLimit,
            'plan' => $plan,
        ];
    }

    public function getSystemInformation()
    {
        $environment = strtolower(trim((string) EnvUtil::getEnv('APP_ENV')));
        $environmentLabels = [
            'dev' => 'Development',
            'development' => 'Development',
            'prod' => 'Production',
            'production' => 'Production',
            'staging' => 'Staging',
            'stage' => 'Staging',
            'test' => 'Testing',
            'testing' => 'Testing',
            'local' => 'Local',
            'qa' => 'QA',
        ];
        $environmentLabel = $environmentLabels[$environment] ?? ucwords(str_replace(['_', '-'], ' ', $environment ?: 'production'));

        $driver = strtolower((string) getDatabaseDriver());
        $serverVersion = trim((string) sql_get_server_info());
        $databaseLabel = 'Database';
        if ($driver === 'mssql') {
            $databaseLabel = 'Microsoft SQL Server';
            if (preg_match('/^(\d+)/', $serverVersion, $matches)) {
                $releases = ['13' => '2016', '14' => '2017', '15' => '2019', '16' => '2022'];
                $databaseLabel .= isset($releases[$matches[1]]) ? ' ' . $releases[$matches[1]] : ' ' . $matches[1];
            }
        } elseif ($driver === 'mysqli') {
            $databaseLabel = stripos($serverVersion, 'mariadb') !== false ? 'MariaDB' : 'MySQL';
            if (preg_match('/(\d+\.\d+)/', $serverVersion, $matches)) {
                $databaseLabel .= ' ' . $matches[1];
            }
        }

        $cloud = isCloudInstance();
        $activeTenants = null;
        if ($cloud) {
            $now = date('Y-m-d H:i:s');
            // A tenant is active when its domain is active and it either has a live subscription or none at all:
            // tenants provisioned through the API (1Gov) never get a subscription row, so requiring one counted none of them.
            // A tenant whose subscriptions are all expired or not active is not counted.
            $query = "SELECT COUNT(DISTINCT d.orgId)
                FROM core_domain_configs d
                WHERE d.is_active = 1
                    AND d.orgId IS NOT NULL AND d.orgId <> 0
                    AND (
                        NOT EXISTS (SELECT 1 FROM core_tenant_subscriptions s WHERE s.tenant_id = d.orgId)
                        OR EXISTS (
                            SELECT 1 FROM core_tenant_subscriptions s
                            WHERE s.tenant_id = d.orgId
                                AND s.status = 'active'
                                AND (s.end_date IS NULL OR s.end_date > '" . $now . "')
                        )
                    )";
            list($activeTenants) = $this->db->fetch_row(sql_query($query));
            $activeTenants = (int) $activeTenants;
        }

        return [
            'environment' => $environmentLabel,
            'deployment' => $cloud ? 'Cloud (Multi-tenant)' : 'Enterprise',
            'database' => $databaseLabel,
            'active_tenants' => $activeTenants,
        ];
    }

    public function getCoursesMonthsStats()
    {
        $output = [
            'month_subs_1' => 0,
            'month_subs_2' => 0,
            'month_subs_3' => 0,
        ];

        //extract subscriptions for the last three months
        for ($i = 0; $i < 3; ++$i) {
            $date = date('Y-m', strtotime('-' . $i . ' months'));
            $query = "SELECT COUNT(*) FROM %lms_courseuser WHERE date_inscr > '" . $date . "-01' AND date_inscr < '" . $date . "-28'" . getTenantQuery('%lms_courseuser');
            if ($this->user_level != ADMIN_GROUP_GODADMIN) {
                if ($this->users_filter !== false) {
                    if (empty($this->users_filter)) {
                        $query .= ' AND 1 = 0 ';
                    } else {
                        $query .= ' AND idUser IN (' . implode(',', $this->users_filter) . ') ';
                    }
                }
                if ($this->courses_filter !== false) {
                    if (empty($this->courses_filter)) {
                        $query .= ' AND 1 = 0 ';
                    } else {
                        $query .= ' AND idCourse IN (' . implode(',', $this->courses_filter) . ')';
                    }
                }
            }
            list($num) = $this->db->fetch_row(sql_query($query));
            $output['month_subs_' . ($i + 1)] = (int)$num;
        }

        return $output;
    }

    public function getUsersChartAccessData($how_many_days)
    {
        $output = [];
        $dates = [];

        $today = date('Y-m-d');
        for ($i = $how_many_days - 1; $i >= 0; --$i) {//for ($i=0; $i<$how_many_days; $i++) {
            $date = date('Y-m-d', strtotime('-' . (int)$i . ' days'));
            $dates[$date] = 0;
        }
        $last_date = date('Y-m-d', strtotime('-' . ((int)$how_many_days - 1) . ' days'));

        $query = 'SELECT MAX(enterTime) FROM %lms_tracksession '
            . " WHERE enterTime>'" . $last_date . " 00:00:00' "
            . " AND enterTime<='" . $today . " 23:59:59'";
        if ($this->user_level != ADMIN_GROUP_GODADMIN) {
            if ($this->users_filter !== false) {
                if (empty($this->users_filter)) {
                    $query .= ' AND 1 = 0 ';
                } else {
                    $query .= ' AND idUser IN (' . implode(',', $this->users_filter) . ') ';
                }
            }
            if ($this->courses_filter !== false) {
                if (empty($this->courses_filter)) {
                    $query .= ' AND 1 = 0 ';
                } else {
                    $query .= ' AND idCourse IN (' . implode(',', $this->courses_filter) . ')';
                }
            }
        }
        // the conditions above belong before GROUP BY
        $query .= ' GROUP BY idUser';
        $res = sql_query($query);
        while (list($last_access) = $this->db->fetch_row($res)) {
            $date = date('Y-m-d', strtotime($last_access));
            if (isset($dates[$date])) {
                ++$dates[$date];
            }
        }

        foreach ($dates as $date => $count) {
            $output[] = ['x_axis' => $date, 'c' => $count];
        }

        return $output;
    }

    public function getUsersChartRegisterData($how_many_days)
    {
        $output = [];
        $dates = [];

        $today = date('Y-m-d');
        for ($i = $how_many_days - 1; $i >= 0; --$i) {//for ($i=0; $i<$how_many_days; $i++) {
            $date = date('Y-m-d', strtotime('-' . (int)$i . ' days'));
            $dates[$date] = 0;
        }
        $last_date = date('Y-m-d', strtotime('-' . ((int)$how_many_days - 1) . ' days'));

        $query = 'SELECT register_date FROM %adm_user '
            . " WHERE register_date>'" . $last_date . " 00:00:00' "
            . " AND register_date<='" . $today . " 23:59:59' ";
        $query .= getTenantQuery('%adm_user');
        if ($this->user_level != ADMIN_GROUP_GODADMIN) {
            if ($this->users_filter !== false) {
                if (empty($this->users_filter)) {
                    $query .= ' AND 1 = 0 ';
                } else {
                    $query .= ' AND idst IN (' . implode(',', $this->users_filter) . ') ';
                }
            }
        }
        $query .= ' ORDER BY register_date DESC';
        $res = sql_query($query);
        while (list($last_access) = $this->db->fetch_row($res)) {
            $date = date('Y-m-d', strtotime($last_access));
            if (isset($dates[$date])) {
                ++$dates[$date];
            }
        }

        foreach ($dates as $date => $count) {
            $output[] = ['x_axis' => $date, 'y_axis' => $count];
        }

        return $output;
    }

    public function getUsersChartAccessDataJS($how_many_days)
    {
        require_once _base_ . '/lib/lib.json.php';
        $json = new Services_JSON();
        $output = [];
        $dates = [];

        $today = date('Y-m-d');
        for ($i = $how_many_days - 1; $i >= 0; --$i) {//for ($i=0; $i<$how_many_days; $i++) {
            $date = date('Y-m-d', strtotime('-' . (int)$i . ' days'));
            $dates[$date] = 0;
        }
        $last_date = date('Y-m-d', strtotime('-' . ((int)$how_many_days - 1) . ' days'));

        $query = 'SELECT MAX(enterTime) FROM %lms_tracksession '
            . " WHERE enterTime>'" . $last_date . " 00:00:00' "
            . " AND enterTime<='" . $today . " 23:59:59'";

        if ($this->user_level != ADMIN_GROUP_GODADMIN) {
            if ($this->users_filter !== false) {
                if (empty($this->users_filter)) {
                    $query .= ' AND 1 = 0 ';
                } else {
                    $query .= ' AND idUser IN (' . implode(',', $this->users_filter) . ') ';
                }
            }
            if ($this->courses_filter !== false) {
                if (empty($this->courses_filter)) {
                    $query .= ' AND 1 = 0 ';
                } else {
                    $query .= ' AND idCourse IN (' . implode(',', $this->courses_filter) . ')';
                }
            }
        }
        // the conditions above belong before GROUP BY
        $query .= ' GROUP BY idUser';
        $res = sql_query($query);

        while (list($last_access) = $this->db->fetch_row($res)) {
            $date = date('Y-m-d', strtotime($last_access));
            if (isset($dates[$date])) {
                ++$dates[$date];
            }
        }
        $outputCounts = [];
        $outputDates = [];
        foreach ($dates as $date => $count) {
            if (!is_array($count) && !is_array($date)) {
                $outputCounts[] = $count;
                $outputDates[] = $date;
            }
        }

        return ['x_axis' => $json->encode($outputDates), 'y_axis' => $json->encode($outputCounts)];
    }

    /** Users per day by register_date, or by lastenter (each user counted once, on their latest access) */
    public function getUsersChartRegisterDataJS($how_many_days, string $dateField = 'register_date')
    {
        $dateField = $dateField === 'lastenter' ? 'lastenter' : 'register_date';
        require_once _base_ . '/lib/lib.json.php';
        $json = new Services_JSON();
        $output = [];
        $dates = [];

        $today = date('Y-m-d');
        for ($i = $how_many_days - 1; $i >= 0; --$i) {//for ($i=0; $i<$how_many_days; $i++) {
            $date = date('Y-m-d', strtotime('-' . (int)$i . ' days'));
            $dates[$date] = 0;
        }
        $last_date = date('Y-m-d', strtotime('-' . ((int)$how_many_days - 1) . ' days'));

        $query = 'SELECT ' . $dateField . ' FROM %adm_user '
            . ' WHERE ' . $dateField . ">'" . $last_date . " 00:00:00' "
            . ' AND ' . $dateField . "<='" . $today . " 23:59:59' ";
        $query .= getTenantQuery('%adm_user');
        if ($this->user_level != ADMIN_GROUP_GODADMIN) {
            if ($this->users_filter !== false) {
                if (empty($this->users_filter)) {
                    $query .= ' AND 1 = 0 ';
                } else {
                    $query .= ' AND idst IN (' . implode(',', $this->users_filter) . ') ';
                }
            }
        }
        $query .= ' ORDER BY ' . $dateField . ' DESC';
        $res = sql_query($query);
        while (list($last_access) = $this->db->fetch_row($res)) {
            $date = date('Y-m-d', strtotime($last_access));
            if (isset($dates[$date])) {
                ++$dates[$date];
            }
        }

        $outputCounts = [];
        $outputDates = [];
        foreach ($dates as $date => $count) {
            if (!is_array($count) && !is_array($date)) {
                $outputCounts[] = $count;
                $outputDates[] = $date;
            }
        }

        return ['x_axis' => $json->encode($outputDates), 'y_axis' => $json->encode($outputCounts)];
    }

    public function getCoursesChartSubscriptionData($how_many_days)
    {
        $output = [];
        $dates = [];

        $today = date('Y-m-d');
        for ($i = $how_many_days - 1; $i >= 0; --$i) {//for ($i=0; $i<$how_many_days; $i++) {
            $date = date('Y-m-d', strtotime('-' . (int)$i . ' days'));
            $dates[$date] = 0;
        }
        $last_date = date('Y-m-d', strtotime('-' . ((int)$how_many_days - 1) . ' days'));

        $query = 'SELECT date_inscr FROM %lms_courseuser '
            . " WHERE date_inscr>'" . $last_date . " 00:00:00' AND date_inscr<='" . $today . " 23:59:59'";
        $query .= getTenantQuery('%lms_courseuser');
        if ($this->user_level != ADMIN_GROUP_GODADMIN) {
            if ($this->users_filter !== false) {
                if (empty($this->users_filter)) {
                    $query .= ' AND 1 = 0 ';
                } else {
                    $query .= ' AND idUser IN (' . implode(',', $this->users_filter) . ') ';
                }
            }
            if ($this->courses_filter !== false) {
                if (empty($this->courses_filter)) {
                    $query .= ' AND 1 = 0 ';
                } else {
                    $query .= ' AND idCourse IN (' . implode(',', $this->courses_filter) . ')';
                }
            }
        }
        $res = sql_query($query);
        while (list($date_inscr) = $this->db->fetch_row($res)) {
            $date = date('Y-m-d', strtotime($date_inscr));
            if (isset($dates[$date])) {
                ++$dates[$date];
            }
        }

        foreach ($dates as $date => $count) {
            $output[] = ['x_axis' => $date, 'y_axis' => $count];
        }

        return $output;
    }

    public function getCoursesChartStartAttendingData($how_many_days)
    {
        $output = [];
        $dates = [];

        $today = date('Y-m-d');
        for ($i = $how_many_days - 1; $i >= 0; --$i) {//for ($i=0; $i<$how_many_days; $i++) {
            $date = date('Y-m-d', strtotime('-' . (int)$i . ' days'));
            $dates[$date] = 0;
        }
        $last_date = date('Y-m-d', strtotime('-' . ((int)$how_many_days - 1) . ' days'));

        $query = 'SELECT date_first_access FROM %lms_courseuser '
            . " WHERE date_first_access>'" . $last_date . " 00:00:00' AND date_first_access<='" . $today . " 23:59:59'";
        $query .= getTenantQuery('%lms_courseuser');
        if ($this->user_level != ADMIN_GROUP_GODADMIN) {
            if ($this->users_filter !== false) {
                if (empty($this->users_filter)) {
                    $query .= ' AND 1 = 0 ';
                } else {
                    $query .= ' AND idUser IN (' . implode(',', $this->users_filter) . ') ';
                }
            }
            if ($this->courses_filter !== false) {
                if (empty($this->courses_filter)) {
                    $query .= ' AND 1 = 0 ';
                } else {
                    $query .= ' AND idCourse IN (' . implode(',', $this->courses_filter) . ')';
                }
            }
        }
        $res = sql_query($query);
        while (list($date_first) = $this->db->fetch_row($res)) {
            $date = date('Y-m-d', strtotime($date_first));
            if (isset($dates[$date])) {
                ++$dates[$date];
            }
        }

        foreach ($dates as $date => $count) {
            $output[] = ['x_axis' => $date, 'y_axis' => $count];
        }

        return $output;
    }

    public function getCoursesChartCompletedData($how_many_days)
    {
        $output = [];
        $dates = [];

        $today = date('Y-m-d');
        for ($i = $how_many_days - 1; $i >= 0; --$i) {//for ($i=0; $i<$how_many_days; $i++) {
            $date = date('Y-m-d', strtotime('-' . (int)$i . ' days'));
            $dates[$date] = 0;
        }
        $last_date = date('Y-m-d', strtotime('-' . ((int)$how_many_days - 1) . ' days'));

        $query = 'SELECT date_complete FROM %lms_courseuser '
            . " WHERE date_complete>'" . $last_date . " 00:00:00' AND date_complete<='" . $today . " 23:59:59'";
        $query .= getTenantQuery('%lms_courseuser');
        if ($this->user_level != ADMIN_GROUP_GODADMIN) {
            if ($this->users_filter !== false) {
                if (empty($this->users_filter)) {
                    $query .= ' AND 1 = 0 ';
                } else {
                    $query .= ' AND idUser IN (' . implode(',', $this->users_filter) . ') ';
                }
            }
            if ($this->courses_filter !== false) {
                if (empty($this->courses_filter)) {
                    $query .= ' AND 1 = 0 ';
                } else {
                    $query .= ' AND idCourse IN (' . implode(',', $this->courses_filter) . ')';
                }
            }
        }
        $res = sql_query($query);
        while (list($date_first) = $this->db->fetch_row($res)) {
            $date = date('Y-m-d', strtotime($date_first));
            if (isset($dates[$date])) {
                ++$dates[$date];
            }
        }

        foreach ($dates as $date => $count) {
            $output[] = ['x_axis' => $date, 'y_axis' => $count];
        }

        return $output;
    }

    public function getCoursesChartSubscriptionDataJS($how_many_days)
    {
        require_once _base_ . '/lib/lib.json.php';
        $json = new Services_JSON();
        $output = [];
        $dates = [];

        $today = date('Y-m-d');
        for ($i = $how_many_days - 1; $i >= 0; --$i) {//for ($i=0; $i<$how_many_days; $i++) {
            $date = date('Y-m-d', strtotime('-' . (int)$i . ' days'));
            $dates[$date] = 0;
        }
        $last_date = date('Y-m-d', strtotime('-' . ((int)$how_many_days - 1) . ' days'));

        $query = 'SELECT date_inscr FROM %lms_courseuser '
            . " WHERE date_inscr>'" . $last_date . " 00:00:00' AND date_inscr<='" . $today . " 23:59:59'";
        $query .= getTenantQuery('%lms_courseuser');
        if ($this->user_level != ADMIN_GROUP_GODADMIN) {
            if ($this->users_filter !== false) {
                if (empty($this->users_filter)) {
                    $query .= ' AND 1 = 0 ';
                } else {
                    $query .= ' AND idUser IN (' . implode(',', $this->users_filter) . ') ';
                }
            }
            if ($this->courses_filter !== false) {
                if (empty($this->courses_filter)) {
                    $query .= ' AND 1 = 0 ';
                } else {
                    $query .= ' AND idCourse IN (' . implode(',', $this->courses_filter) . ')';
                }
            }
        }
        $res = sql_query($query);
        while (list($date_inscr) = $this->db->fetch_row($res)) {
            $date = date('Y-m-d', strtotime($date_inscr));
            if (isset($dates[$date])) {
                ++$dates[$date];
            }
        }

        $outputCounts = [];
        $outputDates = [];
        foreach ($dates as $date => $count) {
            if (!is_array($count) && !is_array($date)) {
                $outputCounts[] = $count;
                $outputDates[] = $date;
            }
        }

        return ['x_axis' => $json->encode($outputDates), 'y_axis' => $json->encode($outputCounts)];
    }

    public function getCoursesChartStartAttendingDataJS($how_many_days)
    {
        require_once _base_ . '/lib/lib.json.php';
        $json = new Services_JSON();
        $output = [];
        $dates = [];

        $today = date('Y-m-d');
        for ($i = $how_many_days - 1; $i >= 0; --$i) {//for ($i=0; $i<$how_many_days; $i++) {
            $date = date('Y-m-d', strtotime('-' . (int)$i . ' days'));
            $dates[$date] = 0;
        }
        $last_date = date('Y-m-d', strtotime('-' . ((int)$how_many_days - 1) . ' days'));

        $query = 'SELECT date_first_access FROM %lms_courseuser '
            . " WHERE date_first_access>'" . $last_date . " 00:00:00' AND date_first_access<='" . $today . " 23:59:59'";
        $query .= getTenantQuery('%lms_courseuser');
        if ($this->user_level != ADMIN_GROUP_GODADMIN) {
            if ($this->users_filter !== false) {
                if (empty($this->users_filter)) {
                    $query .= ' AND 1 = 0 ';
                } else {
                    $query .= ' AND idUser IN (' . implode(',', $this->users_filter) . ') ';
                }
            }
            if ($this->courses_filter !== false) {
                if (empty($this->courses_filter)) {
                    $query .= ' AND 1 = 0 ';
                } else {
                    $query .= ' AND idCourse IN (' . implode(',', $this->courses_filter) . ')';
                }
            }
        }
        $res = sql_query($query);
        while (list($date_first) = $this->db->fetch_row($res)) {
            $date = date('Y-m-d', strtotime($date_first));
            if (isset($dates[$date])) {
                ++$dates[$date];
            }
        }

        $outputCounts = [];
        $outputDates = [];
        foreach ($dates as $date => $count) {
            if (!is_array($count) && !is_array($date)) {
                $outputCounts[] = $count;
                $outputDates[] = $date;
            }
        }

        return ['x_axis' => $json->encode($outputDates), 'y_axis' => $json->encode($outputCounts)];
    }

    public function getCoursesChartCompletedDataJS($how_many_days)
    {
        require_once _base_ . '/lib/lib.json.php';
        $json = new Services_JSON();
        $output = [];
        $dates = [];

        $today = date('Y-m-d');
        for ($i = $how_many_days - 1; $i >= 0; --$i) {//for ($i=0; $i<$how_many_days; $i++) {
            $date = date('Y-m-d', strtotime('-' . (int)$i . ' days'));
            $dates[$date] = 0;
        }
        $last_date = date('Y-m-d', strtotime('-' . ((int)$how_many_days - 1) . ' days'));

        $query = 'SELECT date_complete FROM %lms_courseuser '
            . " WHERE date_complete>'" . $last_date . " 00:00:00' AND date_complete<='" . $today . " 23:59:59'";
        $query .= getTenantQuery('%lms_courseuser');
        if ($this->user_level != ADMIN_GROUP_GODADMIN) {
            if ($this->users_filter !== false) {
                if (empty($this->users_filter)) {
                    $query .= ' AND 1 = 0 ';
                } else {
                    $query .= ' AND idUser IN (' . implode(',', $this->users_filter) . ') ';
                }
            }
            if ($this->courses_filter !== false) {
                if (empty($this->courses_filter)) {
                    $query .= ' AND 1 = 0 ';
                } else {
                    $query .= ' AND idCourse IN (' . implode(',', $this->courses_filter) . ')';
                }
            }
        }
        $res = sql_query($query);
        while (list($date_first) = $this->db->fetch_row($res)) {
            $date = date('Y-m-d', strtotime($date_first));
            if (isset($dates[$date])) {
                ++$dates[$date];
            }
        }

        $outputCounts = [];
        $outputDates = [];
        foreach ($dates as $date => $count) {
            if (!is_array($count) && !is_array($date)) {
                $outputCounts[] = $count;
                $outputDates[] = $date;
            }
        }

        return ['x_axis' => $json->encode($outputDates), 'y_axis' => $json->encode($outputCounts)];
    }

    public function getDashBoardReportList()
    {
        $report_list = [];
        $where_cond = '';
        $user_idst = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        $user_level = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId();
        $tenant_query = getTenantQuery('%lms_report_filter');
        if ($user_level != ADMIN_GROUP_GODADMIN) {
            $where_cond .= "AND (author='" . $user_idst . "' OR is_public>0)";
        }

        $query = 'SELECT id_filter, filter_name, author, creation_date, is_public '
            . ' FROM %lms_report_filter '
            . ' WHERE (author>0 OR is_public>0) ' . $where_cond
            . $tenant_query
            . ' ORDER BY filter_name ASC ';

        $r = sql_query($query);
        while (list($idrep, $name, $author, $creation_date, $is_public) = $this->db->fetch_row($r)) {
            $report_list[$idrep] = $name;
        }

        return $report_list;
    }

    public function getDashBoardCertList($id_course, $id_user)
    {
        $params = [
            'id_course' => $id_course,
            'id_user' => $id_user
        ];
        $query = getQuery('DashboardAdm', 'getDashBoardCertList', $params);
        return sql_query($query);
    }
}
