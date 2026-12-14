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
use Tangerine365\lib\Interfaces\Accessible;
use Tangerine365\lib\Mailer\Handlers\MailTemplateHandler;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

class UsermanagementAdm extends Model implements Accessible
{
    protected $db;
    protected $aclManager;
    protected $json;
    protected $sessionPrefix;

    protected $orgUser;
    protected $orgCache;

    protected $mailer;

    public function __construct()
    {
        require_once _base_ . '/lib/lib.json.php';
        $this->db = \Tangerine365\db\DbConn::getInstance();
        $this->aclManager = \Tangerine365\lib\Tangerine365::getAclManager();
        $this->json = new Services_JSON();
        $this->orgUser = false;
        $this->orgCache = false;
        $this->sessionPrefix = 'usermanagement';
        $this->mailer = Tangerine365\lib\Mailer\Tangerine365Mailer::getInstance();

        parent::__construct();
    }

    public function getPerm()
    {
        return [
            'view' => 'standard/view.png',
            'add' => 'standard/add.png',
            'mod' => 'standard/edit.png',
            'del' => 'standard/delete.png',
            'approve_waiting_user' => 'standard/wait_alarm.png',
            'associate_user' => 'standard/moduser.png',
            // Enable orgchart nodes creation and edit permission for admins
            'add_org' => 'standard/add.png',
            'mod_org' => 'standard/modadmin.png',
            'del_org' => 'standard/delete.png',
        ];
    }

    public function getOrgPath($idOrg)
    {
        $output = '';
        $query = 'SELECT idOrg, idParent, path FROM %adm_org_chart_tree WHERE idOrg=' . (int)$idOrg;
        $res = sql_query($query);
        [$idOrg, $idParent, $path] = $this->db->fetch_row($res);
        if ($path != '') {
            $list = explode('/', str_replace('/root/', '', $path));
            for ($i = 0; $i < count($list); ++$i) {
                $list[$i] = (int)$list[$i];
            }

            //languages
            $names = [];
            $query = "SELECT id_dir, translation FROM %adm_org_chart WHERE lang_code='" . Lang::get() . "'";
            $res = sql_query($query);
            while (list($id_dir, $translation) = $this->db->fetch_row($res)) {
                $names[$id_dir] = $translation;
            }

            return $names[$idOrg];
        } else {
            $output .= Tangerine365\lib\Get::sett('title_organigram_chart', '') . ' (root)';
        }

        return $output;
    }

    public function isFolderEnabled($idOrg, $idstUser = false)
    {
        $output = true;
        $userlevelid = $this->getUserLevel($idstUser);
        if ($userlevelid != ADMIN_GROUP_GODADMIN) {
            $org_groups = $this->_getAdminOrgTree($idstUser);
            $output = in_array($idOrg, $org_groups);
        }

        return $output;
    }

    protected function _getOrgGroups($idOrg, $descendants)
    {
        $output = [];
        if ($descendants) {
            [$left, $right] = $this->getFolderLimits($idOrg);
            $query = 'SELECT idOrg FROM %adm_org_chart_tree WHERE iLeft>=' . $left . ' AND iRight<=' . $right;
            $res = sql_query($query);
            $arr_org = [];
            while (list($id_org) = $this->db->fetch_row($res)) {
                $arr_org[] = "'/oc_" . $id_org . "'";
                $arr_org[] = "'/ocd_" . $id_org . "'";
            }
            if ($idOrg == 0) {
                $arr_org[] = "'/oc_0'";
                $arr_org[] = "'/ocd_0'";
            }
            $query = 'SELECT idst FROM %adm_group WHERE groupid IN (' . implode(',', $arr_org) . ')';
            $res = sql_query($query);
            while (list($idg) = $this->db->fetch_row($res)) {
                $output[] = $idg;
            }
        } else {
            $query = "SELECT idst FROM %adm_group WHERE groupid='/oc_" . (int)$idOrg . "' OR groupid='/ocd_" . (int)$idOrg . "'";
            $res = sql_query($query);
            while (list($idst) = $this->db->fetch_row($res)) {
                $output[] = $idst;
            }
        }

        return $output;
    }

    public static function getOrgGroups($idOrg, $descendants)
    {
        $db = \Tangerine365\db\DbConn::getInstance();
        $output = [];
        if ($descendants) {
            [$left, $right] = self::_getFolderLimits($idOrg);
            $query = 'SELECT idOrg FROM %adm_org_chart_tree WHERE iLeft>=' . $left . ' AND iRight<=' . $right;
            $res = $db->query($query);
            $arr_org = [];
            while (list($id_org) = $db->fetch_row($res)) {
                $arr_org[] = "'/oc_" . $id_org . "'";
                $arr_org[] = "'/ocd_" . $id_org . "'";
            }
            if ($idOrg == 0) {
                $arr_org[] = "'/oc_0'";
                $arr_org[] = "'/ocd_0'";
            }
            $query = 'SELECT idst FROM %adm_group WHERE groupid IN (' . implode(',', $arr_org) . ')';
            $res = $db->query($query);
            while (list($idg) = $db->fetch_row($res)) {
                $output[] = $idg;
            }
        } else {
            $query = "SELECT idst FROM %adm_group WHERE groupid='/oc_" . (int)$idOrg . "' OR groupid='/ocd_" . (int)$idOrg . "'";
            $res = $db->query($query);
            while (list($idst) = $db->fetch_row($res)) {
                $output[] = $idst;
            }
        }

        return $output;
    }

    public function _getRootGroups()
    {
        $output = [];
        $arr_org = ["'/oc_0'", "'/ocd_0'"];
        $query = 'SELECT idst FROM %adm_group WHERE groupid IN (' . implode(',', $arr_org) . ')';
        $res = sql_query($query);
        while (list($idg) = $this->db->fetch_row($res)) {
            $output[] = $idg;
        }

        return $output;
    }

    public function getUsersList($idOrg, $descendants = false, $pagination = [], $filter = false, $usersFilter = false, $learning_filter = 'none', $columnsFilter = [], $userStatus = 'all', $includeTenantName = false)
    {
        require_once _adm_ . '/lib/lib.field.php';

        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $acl_man->include_suspended = true;
        $userStatusFilter  = $this->getuserStatusFilter($userStatus);
    
        $tenantJoin = '';
        $tenantSelect = '';
        
        if ($includeTenantName) {
            $tenantJoin = ' LEFT JOIN core_domain_configs AS d ON d.orgId = u.tenant_id ';
            $tenantSelect = ', d.title AS tenant_name ';
        }
        
        //retrieve custom fields definitions data
        $fman = new FieldList();
        $fields = $fman->getAllFields();

        //validate parameters
        if (!is_array($pagination)) {
            $pagination = [];
        }

        //read values for pagination, or use default if a value is not set
        $startIndex = (isset($pagination['startIndex']) ? $pagination['startIndex'] : 0);
        $results = (isset($pagination['results']) ? $pagination['results'] : Tangerine365\lib\Get::sett('visuItem', 25));

        $sort = 'u.userid';
        $dir = 'ASC';
        $query_type = 'standard';

        if (isset($pagination['sort'])) {
            if (is_numeric($pagination['sort'])) {
                //custom field
                $sort = $pagination['sort'];
                if (isset($fields[$sort][FIELD_INFO_TYPE]) && $fields[$sort][FIELD_INFO_TYPE] == 'dropdown') {
                    $query_type = 'custom_sons';
                } else {
                    $query_type = 'custom';
                }
            } else {
                switch ($pagination['sort']) {
                    //%adm_user fields
                    case 'firstname':
                        $sort = 'u.firstname';
                        break;
                    case 'lastname':
                        $sort = 'u.lastname';
                        break;
                    case 'fullname':
                        $sort = 'u.lastname, u.firstname';
                        break;
                    case 'email':
                        $sort = 'u.email';
                        break;
                    case 'lastenter':
                        $sort = 'u.lastenter';
                        break;
                    case 'register_date':
                        $sort = 'u.register_date';
                        break;
                    case 'employee_id':
                    case 'department':
                    case 'job_role':
                        $sort = 'u.' . $pagination['sort'];
                        break;
                    case 'is_ldap':
                        $sort = $this->userTypeSortSql('u');
                        break;
                    case 'tenant_name':
                        if ($includeTenantName) {
                            $sort = 'd.title';
                        }
                        break;

                    //dynamic other fields
                    case 'level':
                        $query_type = 'level';
                        break;
                    case 'language':
                        $query_type = 'language';
                        break;

                    default:
                        $sort = 'u.userid';
                }
            }
        }
        if (isset($pagination['dir'])) {
            $dir = $this->clean_dir($pagination['dir']);
        }

        $useAnonymous = false;
        $searchFilter = isset($filter['text']) ? $filter['text'] : false;
        $useSuspended = isset($filter['suspended']) ? (bool)$filter['suspended'] : true;
        $dynFilter = isset($filter['dyn_filter']) ? $filter['dyn_filter'] : false;

        //list of users idst to apply in main query as a filter
        $admin_info['users'] = [];
        $usersList = [];

        //detect admin level, if requested
        $is_subadmin = false;
        if ($usersFilter) {
            $userlevelid = $this->getUserLevel();
            if ($userlevelid !== ADMIN_GROUP_GODADMIN && $userlevelid !== ADMIN_GROUP_USER) {
                require_once _base_ . '/lib/lib.preference.php';
                $adminManager = new AdminPreference();
                $admin_info = $adminManager->getAdminAllSett(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), 'u.idst');
                $is_subadmin = true;
            }
        }

        //apply the dynamic conditional filter, if set. First extract all users idst,
        //then apply a filter in the main query (implementing the complex filter
        //directly in the main query may result impractical due to physical impossibility
        //or extremely poor performance)
        $is_dynfiltered = false;
        if ($dynFilter) {
            require_once _adm_ . '/lib/user_selector/lib.dynamicuserfilter.php';
            $obj_dynfilter = new DynamicUserFilter('user_dyn_filter');
            $usersList = $obj_dynfilter->getUsers($dynFilter);
            $is_dynfiltered = true;
        }

        //built users list's filter, if requested
        $queryUserFilter_1 = '';
        $queryUserFilter_2 = '';
        $queryUserFilter_3 = '';
        if ($is_subadmin && $is_dynfiltered) {
            $t_arr = array_intersect($usersList, $admin_info['users']);
            if (count($t_arr) <= 0) {
                return [];
            } //return a 0-length array, because at this point the selection is void and no more query is necessary
            $queryUserFilter_1 .= ' ) AND u.idst IN (' . implode(',', $t_arr) . ') ';
            $queryUserFilter_2 .= ' ) AND gm.idstMember IN (' . implode(',', $t_arr) . ') ';
            $queryUserFilter_3 .= ' AND gm.idstMember IN (' . implode(',', $t_arr) . ') ';
        } elseif ($is_subadmin && !$is_dynfiltered) {
            if (count($admin_info['users']) <= 0) {
                return [];
            } //if (count($admin_tree) <= 0) return array(); //return a 0-length array, because at this point the selection is void and no more query is necessary
            $queryUserFilter_1 .= ' AND u.idst IN (' . implode(',', $admin_info['users']) . ') ) '; //" AND gm.idst IN (".implode(',', $admin_tree).") ) ";
            $queryUserFilter_2 .= ' AND u.idst IN (' . implode(',', $admin_info['users']) . ') ) '; //" AND gm.idst IN (".implode(',', $admin_tree).") ) ";
            $queryUserFilter_3 .= ' AND u.idst IN (' . implode(',', $admin_info['users']) . ') '; //" AND gm.idst IN (".implode(',', $admin_tree).") ";
        } elseif (!$is_subadmin && $is_dynfiltered) {
            if (count($usersList) <= 0) {
                return [];
            } //return a 0-length array, because at this point the selection is void and no more query is necessary
            $queryUserFilter_1 .= ' AND u.idst IN (' . implode(',', $usersList) . ') ) ';
            $queryUserFilter_2 .= ' AND u.idst IN (' . implode(',', $usersList) . ') ) ';
            $queryUserFilter_3 .= ' AND u.idst IN (' . implode(',', $usersList) . ') ';
        } else { //no filter to apply
            $queryUserFilter_1 .= ')';
            $queryUserFilter_2 .= ')';
            $queryUserFilter_3 .= '';
        }

        switch ($learning_filter) {
            case 'message':
                $id_course = $this->session->get('message_filter');

                if ($id_course != 0) {
                    $res = $this->aclManager->getGroupsIdstFromBasePath('/lms/course/' . $id_course . '/subscribed/');
                } else {
                    if ($userlevelid !== ADMIN_GROUP_GODADMIN) {
                        require_once _lms_ . '/lib/lib.course.php';
                        $course_man = new Man_Course();
                        $all_courses = $course_man->getUserCourses(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
                        $res = [];
                        foreach ($all_courses as $id_course => $name) {
                            $arr_idst_group = $this->aclManager->getGroupsIdstFromBasePath('/lms/course/' . $id_course . '/subscribed/');
                            $res = array_merge($res, $arr_idst_group);
                        }
                    }
                }

                $queryUserFilter_1 .= ($userlevelid !== ADMIN_GROUP_GODADMIN ? ' AND u.idst IN ( SELECT idstMember FROM %adm_group_members as gm WHERE gm.idst IN (' . implode(',', $res) . ') ) ' : '')
                    . " AND u.idst <> '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "' ";
                $queryUserFilter_2 .= ($userlevelid !== ADMIN_GROUP_GODADMIN ? ' AND u.idst IN ( SELECT idstMember FROM %adm_group_members as gm WHERE gm.idst IN (' . implode(',', $res) . ') ) ' : '')
                    . " AND u.idst <> '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "' ";
                $queryUserFilter_3 .= ($userlevelid !== ADMIN_GROUP_GODADMIN ? ' AND u.idst IN ( SELECT idstMember FROM %adm_group_members as gm WHERE gm.idst IN (' . implode(',', $res) . ') ) ' : '')
                    . " AND u.idst <> '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "' ";
                break;
            case 'course':
                $id_course = $this->session->get('idCourse');

                $res = $this->aclManager->getGroupsIdstFromBasePath('/lms/course/' . $id_course . '/subscribed/');

                $queryUserFilter_1 .= ' AND u.idst IN ( SELECT idstMember FROM %adm_group_members as gm WHERE gm.idst IN (' . implode(',', $res) . ') ) ';
                $queryUserFilter_2 .= ' AND u.idst IN ( SELECT idstMember FROM %adm_group_members as gm WHERE gm.idst IN (' . implode(',', $res) . ') ) ';
                $queryUserFilter_3 .= ' AND u.idst IN ( SELECT idstMember FROM %adm_group_members as gm WHERE gm.idst IN (' . implode(',', $res) . ') ) ';
                break;
            default:
                break;
        }

        // Contruct user query
        if ($idOrg != 0) {
            $id_groups = $this->_getOrgGroups($idOrg, $descendants);
            if ($is_subadmin) {
                $id_groups = array_intersect($id_groups, $admin_info['groups']);
            }
            if (!$id_groups || (is_array($id_groups) && count($id_groups) <= 0)) {
                return [];
            }
        } else {
            if ($is_subadmin) {
                $id_groups = $admin_info['groups'];
                if (empty($id_groups)) {
                    $id_groups = $this->_getRootGroups();
                }
            } /*else {
                $id_groups = $this->_getOrgGroups(0, true);
            }*/
        }

        //user levels
        $levels_idst = $this->aclManager->getAdminLevels();
        $levels_flip = array_flip($levels_idst);

        $query = '';
        switch ($query_type) {
            //query with sorting on standard %adm_user field
            case 'standard':
                $query = 'SELECT DISTINCT u.idst, u.userid, u.lastname, u.firstname, u.email, u.register_date, u.lastenter, u.valid, u.employee_id, u.department, u.job_role, u.is_ldap' . $this->userTypeColumn('u') . ' '
                    . $tenantSelect 
                    . ' FROM %adm_user as u ' . $tenantJoin;
                if ($idOrg || $is_subadmin) {
                    $query .= ' JOIN (SELECT idstMember FROM %adm_group_members AS gm WHERE gm.idst IN ( ' . implode(',', $id_groups) . ' ))'
                        . ' AS uit ON uit.idstMember = u.idst';
                }
                $query .= ' WHERE (1 = 1'
                    //." WHERE u.idst IN ( SELECT idstMember FROM %adm_group_members as gm WHERE gm.idst IN ( ".implode(",", $id_groups)." )  "// )
                    . (isBaseSuperAdmin() ? '' : getTenantQuery('%adm_user','u','tenant_id',false))
                    . $queryUserFilter_1
                    . ($useSuspended ? '' : ' AND u.valid = 1 ') . ' '
                    . ($useAnonymous ? '' : " AND u.userid <> '/Anonymous' ") . ' ';
                
                $query .= $this->getuserStatusFilter($userStatus);

                if ($searchFilter) {
                    if (($typeSql = $this->userTypeFilterSql($searchFilter, 'u')) !== null) {
                        $query .= $typeSql;
                    }else{
                        $query .= " AND (
                            u.userid LIKE '%" . $searchFilter . "%' OR
                            u.firstname LIKE '%" . $searchFilter . "%' OR
                            u.lastname LIKE '%" . $searchFilter . "%' OR
                            u.email LIKE '%" . $searchFilter . "%' OR u.employee_id LIKE '%" . $searchFilter . "%' OR u.department LIKE '%" . $searchFilter . "%' OR u.job_role LIKE '%" . $searchFilter . "%'
                        )";
                     }
                }

                if (count($columnsFilter) && !$searchFilter) {
                    foreach ($columnsFilter as $columnName => $columnValue) {
                        $query .= " AND (u." . $columnName . " LIKE '%" . $columnValue . "%') ";
                    }
                }


                $query .= ' ORDER BY ' . $sort . ' ' . $dir . ' ' .
                    ' LIMIT ' . (int)$startIndex . ', ' . (int)$results;

                break;

            //query with sorting on a custom field (like texts)
            case 'custom':
                $query = ' u.userid, u.lastname, u.firstname, u.email, u.register_date, u.lastenter, u.valid, u.employee_id, u.department, u.job_role, u.is_ldap '
                    . ' FROM %adm_user as u LEFT JOIN %adm_field_userentry as f ON (u.idst=f.id_user AND f.id_common=' . (int)$sort . ') ';
                if ($idOrg || $is_subadmin) {
                    $query .= ' JOIN (SELECT idstMember FROM %adm_group_members AS gm WHERE gm.idst IN ( ' . implode(',', $id_groups) . ' ))'
                        . ' AS uit ON uit.idstMember = u.idst';
                }
                $query .= ' WHERE (1 = 1'
                    . $queryUserFilter_2
                    . ($useSuspended ? '' : ' AND u.valid = 1 ') . ' '
                    . ($useAnonymous ? '' : " AND u.userid <> '/Anonymous' ") . ' ';

                if ($searchFilter) {
                    if (($typeSql = $this->userTypeFilterSql($searchFilter, 'u')) !== null) {
                        $query .= $typeSql;
                    }else{
                        $query .= " AND (
                            u.userid LIKE '%" . $searchFilter . "%' OR
                            u.firstname LIKE '%" . $searchFilter . "%' OR
                            u.lastname LIKE '%" . $searchFilter . "%' OR
                            u.email LIKE '%" . $searchFilter . "%' OR u.employee_id LIKE '%" . $searchFilter . "%' OR u.department LIKE '%" . $searchFilter . "%' OR u.job_role LIKE '%" . $searchFilter . "%'
                        )";
                    }
                }

                if (count($columnsFilter)) {
                    foreach ($columnsFilter as $columnName => $columnValue) {
                        $query .= " AND (
                            u." . $columnName . " LIKE '%" . $columnValue . "%'
                        )";
                    }
                }

                $query .= ' ORDER BY f.user_entry ' . $dir . ' ' .
                    ' LIMIT ' . (int)$startIndex . ', ' . (int)$results;

                break;

            //query with sorting on a custom field with sons (like dropdowns)
            case 'custom_sons':
                $query = 'SELECT DISTINCT u.idst, u.userid, u.lastname, u.firstname, u.email, u.register_date, u.lastenter, u.valid, u.employee_id, u.department, u.job_role, u.is_ldap' . $this->userTypeColumn('u') . ' ';

                $query .= ' FROM %adm_user as u JOIN %adm_group_members as gm ON  u.idst = gm.idstMember  '
                    . ' LEFT JOIN %adm_field_userentry as f '
                    . ' ON u.idst=f.id_user AND f.id_common=' . (int)$sort
                    . ' LEFT JOIN %adm_field_son as fs '
                    . " ON f.user_entry = fs.id_common_son AND f.id_common = fs.idField AND fs.lang_code='" . Lang::get() . "'";
                if ($idOrg || $is_subadmin) {
                    $query .= ' JOIN (SELECT idstMember FROM %adm_group_members AS gm WHERE gm.idst IN ( ' . implode(',', $id_groups) . ' ))'
                        . ' AS uit ON uit.idstMember = u.idst';
                }
                $query .= ' WHERE (1 = 1'
                    . $queryUserFilter_3
                    . ($useSuspended ? '' : ' AND u.valid = 1 ') . ' '
                    . ($useAnonymous ? '' : " AND u.userid <> '/Anonymous' ") . ' ';
                $query .= ' )';

                if ($searchFilter) {
                     if (($typeSql = $this->userTypeFilterSql($searchFilter, 'u')) !== null) {
                        $query .= $typeSql;
                    }else{
                        $query .= " AND (
                            u.userid LIKE '%" . $searchFilter . "%' OR
                            u.firstname LIKE '%" . $searchFilter . "%' OR
                            u.lastname LIKE '%" . $searchFilter . "%' OR
                            u.email LIKE '%" . $searchFilter . "%' OR u.employee_id LIKE '%" . $searchFilter . "%' OR u.department LIKE '%" . $searchFilter . "%' OR u.job_role LIKE '%" . $searchFilter . "%'
                        )";
                    }
                }

                if (count($columnsFilter)) {
                    foreach ($columnsFilter as $columnName => $columnValue) {
                        $query .= " AND (
                            u." . $columnName . " LIKE '%" . $columnValue . "%'
                        )";
                    }
                }

                $query .= ' ORDER BY fs.translation ' . $dir . ' ' .
                    ' LIMIT ' . (int)$startIndex . ', ' . (int)$results;

                break;

            //query with sorting on user level
            case 'level':
                $query = 'SELECT DISTINCT u.idst, u.userid, u.lastname, u.firstname, u.email, u.register_date, u.lastenter, u.valid, u.employee_id, u.department, u.job_role, u.is_ldap' . $this->userTypeColumn('u') . ', gm.idst AS group_idst '
                    . ' FROM %adm_user as u JOIN %adm_group_members AS gm '
                    . ' ON (u.idst = gm.idstMember AND gm.idst IN (' . implode(',', array_values($levels_idst)) . ')) ';
                if ($idOrg || $is_subadmin) {
                    $query .= ' JOIN (SELECT idstMember FROM %adm_group_members AS gm WHERE gm.idst IN ( ' . implode(',', $id_groups) . ' ))'
                        . ' AS uit ON uit.idstMember = u.idst';
                }
                $query .= ' WHERE (1 = 1'
                    . $queryUserFilter_1
                    . ($useSuspended ? '' : ' AND u.valid = 1 ') . ' '
                    . ($useAnonymous ? '' : " AND u.userid <> '/Anonymous' ") . ' ';

                if ($searchFilter) {
                    if (($typeSql = $this->userTypeFilterSql($searchFilter, 'u')) !== null) {
                        $query .= $typeSql;
                    }else{
                        $query .= " AND (
                            u.userid LIKE '%" . $searchFilter . "%' OR
                            u.firstname LIKE '%" . $searchFilter . "%' OR
                            u.lastname LIKE '%" . $searchFilter . "%' OR
                            u.email LIKE '%" . $searchFilter . "%' OR u.employee_id LIKE '%" . $searchFilter . "%' OR u.department LIKE '%" . $searchFilter . "%' OR u.job_role LIKE '%" . $searchFilter . "%'
                        )";
                    }
                }

                if (count($columnsFilter)) {
                    foreach ($columnsFilter as $columnName => $columnValue) {
                        $query .= " AND (
                            u." . $columnName . " LIKE '%" . $columnValue . "%'
                        )";
                    }
                }
                $query .= ' ORDER BY gm.idst ' . (strtolower($dir) == 'asc' ? 'DESC' : 'ASC') . ', u.userid ' . $dir . ' ' . //we assume that idsts of level groups are pre-ordered
                    ' LIMIT ' . (int)$startIndex . ', ' . (int)$results;

                break;

            //query with sorting on user language
            case 'language':
                $levels_idst = array_values($this->aclManager->getAdminLevels());
                $query = 'SELECT u.idst, u.userid, u.lastname, u.firstname, u.email, u.register_date, u.lastenter, u.valid, u.employee_id, u.department, u.job_role, u.is_ldap' . $this->userTypeColumn('u') . ' '
                    . ' FROM %adm_user as u LEFT JOIN %adm_setting_user AS su '
                    . " ON (u.idst = su.id_user AND su.path_name = 'ui.language') ";
                if ($idOrg || $is_subadmin) {
                    $query .= ' JOIN (SELECT idstMember FROM %adm_group_members AS gm WHERE gm.idst IN ( ' . implode(',', $id_groups) . ' ))'
                        . ' AS uit ON uit.idstMember = u.idst';
                }
                $query .= ' WHERE (1 = 1'
                    . $queryUserFilter_1
                    . ($useSuspended ? '' : ' AND u.valid = 1 ') . ' '
                    . ($useAnonymous ? '' : " AND u.userid <> '/Anonymous' ") . ' ';

                if ($searchFilter) {
                    if (($typeSql = $this->userTypeFilterSql($searchFilter, 'u')) !== null) {
                        $query .= $typeSql;
                    }else{
                        $query .= " AND (
                            u.userid LIKE '%" . $searchFilter . "%' OR
                            u.firstname LIKE '%" . $searchFilter . "%' OR
                            u.lastname LIKE '%" . $searchFilter . "%' OR
                            u.email LIKE '%" . $searchFilter . "%' OR u.employee_id LIKE '%" . $searchFilter . "%' OR u.department LIKE '%" . $searchFilter . "%' OR u.job_role LIKE '%" . $searchFilter . "%'
                        )";
                    }
                }

                if (count($columnsFilter)) {
                    foreach ($columnsFilter as $columnName => $columnValue) {
                        $query .= " AND (
                            u." . $columnName . " LIKE '%" . $columnValue . "%'
                        )";
                    }
                }
                $query .= ' ORDER BY su.value ' . $dir . ', u.userid ' . $dir . ' ' . //we assume that idsts of level groups are pre-ordered
                    ' LIMIT ' . (int)$startIndex . ', ' . (int)$results;

                break;
        }
        // Retrive all the user selected
        $users_rows = [];

        $res = sql_query($query) ?: [];

        foreach ($res as $row) {
            $users_rows[$row['idst']] = $row;
        } //end while

        //retrieve which fields are required
        $custom_fields = array_keys($fields);

        if (count($users_rows) > 0) {
            if (!empty($custom_fields)) {
                //fields
                $query_fields = 'SELECT f.id_common, f.type_field, fu.id_user, fu.user_entry ' .
                    ' FROM %adm_field_userentry AS fu JOIN %adm_field AS f ON (fu.id_common=f.id_common) ' .
                    ' WHERE id_user IN (' . implode(',', array_keys($users_rows)) . ') AND fu.id_common IN (' . implode(',', $custom_fields) . ') ';
                $res_fields = sql_query($query_fields) ?? [];

                $field_sons = false;
                $countries = false;

                //get values to add in the row
                $custom_values = [];
                foreach ($res_fields as $frow) {
                    if (!in_array($frow['id_common'], $custom_fields)) {
                        $custom_fields[] = $frow['id_common'];
                    }

                    $field_value = '';
                    switch ($frow['type_field']) {
                        case 'yesno':
                            switch ($frow['user_entry']) {
                                case 1:
                                    $field_value = Lang::t('_YES', 'field');
                                    break;
                                case 2:
                                    $field_value = Lang::t('_NO', 'field');
                                    break;
                                default:
                                    $field_value = '';
                                    break;
                            }

                            break;
                        case 'dropdown':
                            if ($field_sons === false) {
                                //retrieve translations for dropdowns fields
                                $query_fields_sons = "SELECT idField, id_common_son, translation FROM %adm_field_son WHERE lang_code = '" . Lang::get() . "' ORDER BY idField, sequence";
                                $res_fields_sons = sql_query($query_fields_sons);
                                $field_sons = [];
                                while ($fsrow = $this->db->fetch_obj($res_fields_sons)) {
                                    $field_sons[$fsrow->idField][$fsrow->id_common_son] = $fsrow->translation;
                                }
                            }
                            if (isset($field_sons[$frow['id_common']][$frow['user_entry']])) {
                                $field_value = $field_sons[$frow['id_common']][$frow['user_entry']];
                            } else {
                                $field_value = '';
                            }

                            break;
                        //PURPLE fix class copy per visualizzazione corretta dei record nelle tabelle
                        case 'copy':
                            if ($field_sons === false) {
                                //retrieve translations for dropdowns fields
                                $query_fields_sons = "SELECT idField, id_common_son, translation FROM %adm_field_son WHERE lang_code = '" . Lang::get() . "' ORDER BY idField, sequence";
                                $res_fields_sons = sql_query($query_fields_sons);
                                $field_sons = [];
                                while ($fsrow = $this->db->fetch_obj($res_fields_sons)) {
                                    $field_sons[$fsrow->idField][$fsrow->id_common_son] = $fsrow->translation;
                                }
                            }
                            if (isset($field_sons[$frow['copy_of']][$frow['user_entry']])) {
                                $field_value = $field_sons[$frow['copy_of']][$frow['user_entry']];
                            } else {
                                $field_value = '';
                            }

                            break;
                        //END PURPLE
                        case 'country':
                            if ($countries === false) {
                                //retrieve countries names
                                $query_countries = 'SELECT id_country, name_country FROM %adm_country ORDER BY name_country';
                                $res_countries = sql_query($query_countries);
                                $countries = [];
                                foreach ($res_countries as $crow) {
                                    //while ($crow = $this->db->fetch_obj($res_countries)) {
                                    $countries[$crow->id_country] = $crow['name_country'];
                                }
                            }
                            if (isset($countries[$frow['user_entry']])) {
                                $field_value = $countries[$frow['user_entry']];
                            } else {
                                $field_value = '';
                            }

                            break;
                        default:
                            $field_value = $frow['user_entry'];
                            break;
                    }
                    $custom_values[$frow['id_user']]['_custom_' . $frow['id_common']] = $field_value; //$frow->user_entry;
                }

                foreach ($users_rows as $idst => $value) {
                    foreach ($custom_fields as $id_field) {
                        $users_rows[$idst]['_custom_' . $id_field] = (isset($custom_values[$idst]['_custom_' . $id_field]) ? $custom_values[$idst]['_custom_' . $id_field] : '');
                    }
                }
            }
            if ($descendants) {
                //check which users are descendants, if option is selected
                $idst_org = $acl_man->getGroupST('oc_' . $idOrg);
                $query = 'SELECT idstMember FROM %adm_group_members WHERE idst = ' . $idst_org . ' AND idstMember IN (' . implode(',', array_keys($users_rows)) . ')';
                $res = sql_query($query);
                $arr_no_descendants = [];
                while (list($idst_user) = $this->db->fetch_row($res)) {
                    $arr_no_descendants[] = $idst_user;
                }
                foreach ($users_rows as $idst => $value) {
                    $users_rows[$idst]['is_descendant'] = !in_array($idst, $arr_no_descendants);
                }
            } else {
                //no descendants selected => the condition is always false
                foreach ($users_rows as $idst => $value) {
                    $users_rows[$idst]['is_descendant'] = false;
                }
            }

            //retrieve language and level for extracted users
            $db_driver = getDatabaseDriver();

            $cast_expression = ($db_driver === 'mssql') ? 'CAST(gm.idst AS VARCHAR(255))' : 'CAST(gm.idst AS CHAR CHARACTER SET utf8) COLLATE utf8_general_ci';

            $query_others = "SELECT u.idst, su.value, 'language' AS type " .
                ' FROM %adm_user as u JOIN %adm_setting_user AS su ' .
                " ON u.idst = su.id_user AND su.path_name = 'ui.language' " .
                ' WHERE u.idst IN (' . implode(',', array_keys($users_rows)) . ') ' .
                ' UNION ' .
                " (SELECT u.idst, $cast_expression AS value, 'level' AS type " .
                ' FROM %adm_user AS u JOIN %adm_group_members AS gm ' .
                ' ON u.idst = gm.idstMember AND gm.idst IN (' . implode(',', array_values($levels_idst)) . ')' .
                ' WHERE u.idst IN (' . implode(',', array_keys($users_rows)) . ') )';
            $res_others = sql_query($query_others);
            while (list($idst, $value, $type) = $this->db->fetch_row($res_others)) {
                switch ($type) {
                    case 'language':
                        $users_rows[$idst]['language'] = $value;
                        break;
                    case 'level':
                        $users_rows[$idst]['level'] = $levels_flip[$value];
                        break;
                }
            }
        }
        return $users_rows;
    }

    public function getTotalUsers($idOrg, $descendants = false, $filter = false, $usersFilter = false, $learning_filter = 'none', $columnsFilter = [], $userStatus = 'all')
    {
        $useAnonymous = false;
        $searchFilter = isset($filter['text']) ? $filter['text'] : false;
        $useSuspended = isset($filter['suspended']) ? (bool)$filter['suspended'] : true;
        $dynFilter = isset($filter['dyn_filter']) ? $filter['dyn_filter'] : false;
        $userStatusFilter  = $this->getuserStatusFilter($userStatus);

        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $acl_man->include_suspended = true;

        //list of users idst to apply in main query as a filter
        $admin_info = ['users' => []];
        $usersList = [];

        $is_subadmin = false;
        if ($usersFilter) {
            $userlevelid = $this->getUserLevel();
            if ($userlevelid !== ADMIN_GROUP_GODADMIN && $userlevelid !== ADMIN_GROUP_USER) {
                require_once _base_ . '/lib/lib.preference.php';
                $adminManager = new AdminPreference();
                $admin_info = $adminManager->getAdminAllSett(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), 'u.idst');
                $is_subadmin = true;
            }
        }

        if ($idOrg != 0) {
            $id_groups = $this->_getOrgGroups($idOrg, $descendants);
            if ($is_subadmin) {
                $id_groups = array_intersect($id_groups, $admin_info['groups']);
            }
            if (!$id_groups || (is_array($id_groups) && count($id_groups) <= 0)) {
                return 0;
            }
        } else {
            if ($is_subadmin) {
                $id_groups = $admin_info['groups'];
                if (empty($id_groups)) {
                    $id_groups = $this->_getRootGroups();
                }
            } /*else {
                $id_groups = $this->_getOrgGroups(0, true);
            }*/
        }

        $is_dynfiltered = false;
        if ($dynFilter) {
            require_once _adm_ . '/lib/user_selector/lib.dynamicuserfilter.php';
            $obj_dynfilter = new DynamicUserFilter('user_dyn_filter');
            $usersList = $obj_dynfilter->getUsers($dynFilter);
            $is_dynfiltered = true;
        }

        //built users list filter, if requested
        $queryUserFilter = '';
        if ($is_subadmin && $is_dynfiltered) {
            $t_arr = array_intersect($usersList, $admin_info['users']);
            if (count($t_arr) <= 0) {
                return 0;
            } //no users can be extracted at this point: no more querying is necessary
            $queryUserFilter .= ' AND u.idst IN (' . implode(',', $t_arr) . ') ';
        } elseif ($is_subadmin && !$is_dynfiltered) {
            if (count($admin_info['users']) <= 0) {
                return 0;
            } //no users can be extracted at this point: no more querying is necessary
            $queryUserFilter .= ' AND u.idst IN (' . implode(',', $admin_info['users']) . ') ';
        } elseif (!$is_subadmin && $is_dynfiltered) {
            if (count($usersList) <= 0) {
                return 0;
            } //no users can be extracted at this point: no more querying is necessary
            $queryUserFilter .= ' AND u.idst IN (' . implode(',', $usersList) . ') ';
        } //else: no filter to apply

        $filtered_query = ' select COUNT(DISTINCT u.idst) '
            . ' from %adm_user as u ';
        if ($idOrg || $is_subadmin) {
            $filtered_query .= ' join %adm_group_members as gm on (u.idst = gm.idstMember) and gm.idst IN (' . implode(',', $id_groups) . ') ';
        }
        $filtered_query .= ' WHERE 1 = 1 ';

        $filtered_query .= $queryUserFilter
            . ($useSuspended ? '' : ' AND u.valid = 1 ')
            . ($useAnonymous ? '' : " AND u.userid <> '/Anonymous' ");

        if ($searchFilter) {
            if (($typeSql = $this->userTypeFilterSql($searchFilter, 'u')) !== null) {
                        $filtered_query .= $typeSql;
            }else{
                $filtered_query .= ' AND ( ' .
                    "	u.userid LIKE '%" . $searchFilter . "%' OR " .
                    "	u.firstname LIKE '%" . $searchFilter . "%' OR " .
                    "	u.lastname LIKE '%" . $searchFilter . "%' OR " .
                    "	u.email LIKE '%" . $searchFilter . "%' OR u.employee_id LIKE '%" . $searchFilter . "%' OR u.department LIKE '%" . $searchFilter . "%' OR u.job_role LIKE '%" . $searchFilter . "%' " .
                    ') ';
            }
        }

        switch ($learning_filter) {
            case 'message':
                $id_course = $this->session->get('message_filter');

                if ($id_course != 0) {
                    $res = $this->aclManager->getGroupsIdstFromBasePath('/lms/course/' . $id_course . '/subscribed/');
                } else {
                    if ($userlevelid !== ADMIN_GROUP_GODADMIN) {
                        require_once _lms_ . '/lib/lib.course.php';
                        $course_man = new Man_Course();
                        $all_courses = $course_man->getUserCourses(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
                        $res = [];
                        foreach ($all_courses as $id_course => $name) {
                            $arr_idst_group = $this->aclManager->getGroupsIdstFromBasePath('/lms/course/' . $id_course . '/subscribed/');
                            $res = array_merge($res, $arr_idst_group);
                        }
                    }
                }

                $filtered_query .= ($userlevelid !== ADMIN_GROUP_GODADMIN ? ' AND u.idst IN ( SELECT idstMember FROM %adm_group_members as gm WHERE gm.idst IN (' . implode(',', $res) . ') ) ' : '')
                    . " AND u.idst <> '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "' ";
                break;
            case 'course':
                $id_course = $this->session->get('idCourse');

                $res = $this->aclManager->getGroupsIdstFromBasePath('/lms/course/' . $id_course . '/subscribed/');

                $filtered_query .= ' AND u.idst IN ( SELECT idstMember FROM %adm_group_members as gm WHERE gm.idst IN (' . implode(',', $res) . ') ) ';
                break;
        }

        if (count($columnsFilter) && !$searchFilter) {
            foreach ($columnsFilter as $columnName => $columnValue) {
                $filtered_query .= " AND (
                    u." . $columnName . " LIKE '%" . $columnValue . "%'
                )";
            }
        }
        $filtered_query .= (isBaseSuperAdmin() ? '' : getTenantQuery('%adm_user','u','tenant_id',false));
        $filtered_query .= $userStatusFilter ;
        $res = sql_query($filtered_query) ?? [];
        $row = $this->db->fetch_row($res);

        $output = is_array($row) ? $row[0] : [];

        return $output;
    }

    public function getAllUsers($idOrg, $descendants = false, $filter = false, $usersFilter = false, $learning_filter = 'none', $columnsFilter = [])
    {
        $useAnonymous = false;
        $searchFilter = isset($filter['text']) ? $filter['text'] : false;
        $useSuspended = isset($filter['suspended']) ? (bool)$filter['suspended'] : true;
        $dynFilter = isset($filter['dyn_filter']) ? $filter['dyn_filter'] : false;

        //list of users idst to apply in main query as a filter
        $admin_info = ['users' => []];
        $usersList = [];

        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();;
        $acl_man->include_suspended = true;

        //detect admin level, if requested
        $is_subadmin = false;
        if ($usersFilter) {
            $userlevelid = $this->getUserLevel();
            if ($userlevelid != ADMIN_GROUP_GODADMIN) {
                //retrieve a list of idsts of the users that the sub-admin can view
                require_once _base_ . '/lib/lib.preference.php';
                $adminManager = new AdminPreference();
                $admin_info = $adminManager->getAdminAllSett(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), 'u.idst');
                $is_subadmin = true;
            }
        }

        //if we are a sub admin and we don't have permission to view root folder (without descendants), check it
        if ($is_subadmin && $idOrg == 0) {
            $idst_oc0 = $acl_man->getGroupST('/oc_0');
            if (!$descendants) {
                if (!in_array($idst_oc0, $admin_info['groups'])) {
                    // this code rows give problems in two cases: selecting root org-chart and then "all users" the user selector widget selects only first users page
                    // and then in all cases in which a sub-admin clicks "all-users" in users selector widget without org-chart (setting up report, selecting users for enrollment...)
                    // comment out for now.

                    // $admin_info['groups'] = array($idst_oc0);
                    // $admin_info['users'] = $admin_info['tree']['users'];
                    //return array();
                }
            } else {
                $admin_info['groups'][] = $idst_oc0;
            }
        }

        //apply the dynamic conditional filter, if set. First extract all users idst,
        //then apply a filter in the main query (implementing the complex filter
        //directly in the main query may result impractical due to physical impossibility
        //or extremely poor performance)
        $is_dynfiltered = false;
        if ($dynFilter) {
            require_once _adm_ . '/lib/user_selector/lib.dynamicuserfilter.php';
            $obj_dynfilter = new DynamicUserFilter('user_dyn_filter');
            $usersList = $obj_dynfilter->getUsers($dynFilter);
            $is_dynfiltered = true;
        }

        //built users list's filter, if requested
        $queryUserFilter = '';
        if ($is_subadmin && $is_dynfiltered) {
            $t_arr = array_intersect($usersList, $admin_info['users']);
            if (count($t_arr) <= 0) {
                return [];
            } //return a 0-length array, because at this point the selection is void and no more query is necessary
            $queryUserFilter .= ' AND u.idst IN (' . implode(',', $t_arr) . ') ';
        } elseif ($is_subadmin && !$is_dynfiltered) {
            if (count($admin_info['users']) <= 0) {
                return [];
            } //return a 0-length array, because at this point the selection is void and no more query is necessary
            $queryUserFilter .= ' AND u.idst IN (' . implode(',', $admin_info['users']) . ') ';
        } elseif (!$is_subadmin && $is_dynfiltered) {
            if (count($usersList) <= 0) {
                return [];
            } //return a 0-length array, because at this point the selection is void and no more query is necessary
            $queryUserFilter .= ' AND u.idst IN (' . implode(',', $usersList) . ') ';
        } //else: no filter to apply

        // Contruct user query
        if ($idOrg != 0) {
            $id_groups = $this->_getOrgGroups($idOrg, $descendants);
            if ($is_subadmin) {
                $id_groups = array_intersect($id_groups, $admin_info['groups']);
            }
            if (!$id_groups || (is_array($id_groups) && count($id_groups) <= 0)) {
                return [];
            }
        } else {
            if ($is_subadmin) {
                $id_groups = $admin_info['groups'];
                if (empty($id_groups)) {
                    $id_groups = $this->_getRootGroups();
                }
            } else {
                $id_groups = $this->_getOrgGroups(0, true);
            }
        }

        $query = 'SELECT DISTINCT u.idst '
            . ' FROM %adm_user as u JOIN %adm_group_members as gm ON ( u.idst = gm.idstMember )'
            . ' WHERE gm.idst IN ( ' . implode(',', $id_groups) . ' ) ' . $queryUserFilter
            . ($useSuspended ? '' : ' AND u.valid = 1 ') . ' '
            . ($useAnonymous ? '' : " AND u.userid <> '/Anonymous' ") . ' ';
        if ($searchFilter) {
            if (($typeSql = $this->userTypeFilterSql($searchFilter, 'u')) !== null) {
                        $query .= $typeSql;
            }else{
                $query .= " AND (
                    u.userid LIKE '%" . $searchFilter . "%' OR
                    u.firstname LIKE '%" . $searchFilter . "%' OR
                    u.lastname LIKE '%" . $searchFilter . "%' OR
                    u.email LIKE '%" . $searchFilter . "%' OR u.employee_id LIKE '%" . $searchFilter . "%' OR u.department LIKE '%" . $searchFilter . "%' OR u.job_role LIKE '%" . $searchFilter . "%'
                )";
            }
        }

        // same tenant scope as getUsersList(), so "all pages" never selects users the list does not show
        $query .= (isBaseSuperAdmin() ? '' : getTenantQuery('%adm_user', 'u', 'tenant_id', false));

        switch ($learning_filter) {
            case 'course':
                $id_course = $this->session->get('idCourse');
                $res = $this->aclManager->getGroupsIdstFromBasePath('/lms/course/' . $id_course . '/subscribed/');
                $query .= ' AND u.idst IN ( SELECT idstMember FROM %adm_group_members as gm WHERE gm.idst IN (' . implode(',', $res) . ') ) ';
                break;
        }

        if (count($columnsFilter)) {
            foreach ($columnsFilter as $columnName => $columnValue) {
                $query .= " AND (
                    u." . $columnName . " LIKE '%" . $columnValue . "%'
                )";
            }
        }

        // Retrive all the user selected
        $output = [];
        $res = sql_query($query);
        while (list($idst) = $this->db->fetch_row($res)) {
            $output[] = $idst;
        }

        return $output;
    }

    public function getUsersDetails($users, $objs = false, $keys = false)
    {
        require_once _adm_ . '/lib/lib.field.php';

        if (is_numeric($users)) {
            $users = [(int)$users];
        }
        if (!is_array($users)) {
            return false;
        }

        $fman = new FieldList();
        $field_list = $fman->getFlatAllFields();
        $field_entries = $fman->getUsersFieldEntryData($users, false, true);

        $levels = $this->aclManager->getAdminLevels();
        $levels_idst = array_flip($levels);

        $query = 'SELECT u.*, g.idst AS level'
            . ' FROM %adm_user AS u'
            . ' JOIN %adm_group_members AS g ON g.idstMember = u.idst'
            . ' WHERE u.idst IN (' . implode(',', $users) . ')'
            . ' AND g.idst IN (' . implode(',', $levels) . ')'
            . ' ORDER BY u.userid';
        $res = sql_query($query);
        if (!$res) {
            return false;
        }

        $output = [];
        $fetch = ($objs ? 'fetch_obj' : 'fetch_assoc');
        while ($row = $this->db->$fetch($res)) {
            $values = [];

            if ($objs) {
                $row->level = $levels_idst[$row->level];
            } else {
                $row['level'] = $levels_idst[$row['level']];
            }

            //retrieve custom fields values
            foreach ($field_list as $id_common => $translation) {
                $uidst = $objs ? $row->idst : $row['idst'];
                $values[$id_common] = (isset($field_entries[$uidst][$id_common]) ? $field_entries[$uidst][$id_common] : '');
            }

            //set custom field values in the output record
            if ($objs) {
                $row->_custom_fields = $values;
            } else {
                $row['_custom_fields'] = $values;
            }

            //set the record in the output variable (with key association if needed)
            if ($keys) {
                $output[$objs ? $row->idst : $row['idst']] = $row;
            } else {
                $output[] = $row;
            }
        }

        return $output;
    }

    /**
     * Readable name of an ADMIN_GROUP_* level for audit events.
     */
    public static function levelLabel($level)
    {
        $labels = [ADMIN_GROUP_GODADMIN => 'Super Administrator', ADMIN_GROUP_ADMIN => 'Administrator', ADMIN_GROUP_USER => 'User'];

        return $labels[$level] ?? (string)$level;
    }

    /** On the 1Gov instance the user type is 1Gov (imported from 1Gov, core_user.onegov_id set) or Manual; elsewhere LDAP or Manual. */
    private function userTypeUsesOneGov(): bool
    {
        static $uses = null;

        return $uses ?? ($uses = is1Gov() && sql_column_exists('core_user', 'onegov_id'));
    }

    /** SQL for a search that is a user type ("ldap"; on 1Gov also "1gov" and "manual"), or null for a plain text search. */
    private function userTypeFilterSql($term, $alias)
    {
        $term = strtolower(trim((string) $term));
        if ($term === 'ldap') {
            return " AND {$alias}.is_ldap = 1 ";
        }
        if ($this->userTypeUsesOneGov()) {
            if ($term === '1gov') {
                return " AND {$alias}.onegov_id IS NOT NULL AND {$alias}.onegov_id <> '' ";
            }
            if ($term === 'manual') {
                return " AND ({$alias}.onegov_id IS NULL OR {$alias}.onegov_id = '') ";
            }
        }

        return null;
    }

    private function userTypeSortSql($alias)
    {
        return $this->userTypeUsesOneGov() ? $alias . '.onegov_id' : $alias . '.is_ldap';
    }

    /** extra select column so the sort expression is in the select list (SELECT DISTINCT on MSSQL requires it) */
    private function userTypeColumn($alias)
    {
        return $this->userTypeUsesOneGov() ? ', ' . $alias . '.onegov_id' : '';
    }

    public function getUserLevel($idst = false)
    {
        $level = ADMIN_GROUP_USER;

        if (is_numeric($idst) && $idst > 0) {
            $this->aclManager = \Tangerine365\lib\Tangerine365::getAclManager();
            $arr_levels_id = array_flip($this->aclManager->getAdminLevels());
            $arr_levels_idst = array_keys($arr_levels_id);

            $query = 'SELECT idst FROM %adm_group_members WHERE idstMember=' . (int)$idst . ' AND idst IN (' . implode(',', $arr_levels_idst) . ')';
            $res = sql_query($query);
            if ($res) {
                if ($this->db->num_rows($res) > 0) {
                    [$idst_level] = $this->db->fetch_row($res);
                    $level = $arr_levels_id[$idst_level];
                }
            }
        } else {
            $level = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId();
        }

        return $level;
    }

    public function getUserId($idst)
    {
        $info = $this->aclManager->getUser($idst, false);

        return $this->aclManager->relativeId($info[ACL_INFO_USERID]);
    }

    public function getUsersCount()
    {
        $query = "SELECT COUNT(*) FROM %adm_user WHERE userid <> '/Anonymous'";
        $res = sql_query($query);
        [$total] = $this->db->fetch_row($res);

        return $total;
    }

    public function getProfileData($idst)
    {
        $query = 'SELECT * FROM %adm_user as u WHERE u.idst=' . (int)$idst;
        $res = sql_query($query);
        $output = $this->db->fetch_obj($res);

        return $output;
    }

    public function suspendUsers($users)
    {
        $query = 'UPDATE %adm_user SET valid=0 WHERE ';
        if (is_array($users)) {
            if (count($users) > 0) {
                $query .= ' idst IN (' . implode(',', $users) . ')';
            } else {
                return true;
            }
        } else {
            $query .= ' idst = ' . (int)$users;
        }

        return sql_query($query) ? true : false;
    }

    public function unsuspendUsers($users)
    {
        $query = 'UPDATE %adm_user SET valid=1 WHERE ';
        if (is_array($users)) {
            if (count($users) > 0) {
                $query .= ' idst IN (' . implode(',', $users) . ')';
            } else {
                return true;
            }
        } else {
            $query .= ' idst = ' . (int)$users;
        }

        return sql_query($query) ? true : false;
    }

    public function checkUserPassword($idst, $password)
    {
        $output = false;
        $query = 'SELECT pass FROM %adm_user WHERE idst=' . (int)$idst;
        $res = sql_query($query);
        if ($res && $this->db->num_rows($res) > 0) {
            [$user_pass] = $this->db->fetch_row($res);
            $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
            $check_pass = $acl_man->encrypt($password);
            $output = ($user_pass == $check_pass);
        }

        return $output;
    }

    public function createUser($userdata, $folders = false)
    {
        require_once _base_ . '/lib/lib.preference.php';
        require_once _adm_ . '/lib/lib.field.php';
        $result = false;

        if (property_exists($userdata, 'userid') && $userdata->userid != '') {
            $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
            if (Tangerine365\lib\Get::sett('custom_fields_mandatory_for_admin', 'off') == 'on') {
                $fields = new FieldList();
                $filledFieldsForUser = $fields->isFilledFieldsForUser(0);
                if ($filledFieldsForUser !== true) {
                    return Lang::t('_OPERATION_FAILURE', 'standard') . '<br/>' . implode('<br/>', $filledFieldsForUser);
                }
            }
            $user_idst = $acl_man->registerUser(
                $userdata->userid,
                (property_exists($userdata, 'firstname') ? $userdata->firstname : ''),
                (property_exists($userdata, 'lastname') ? $userdata->lastname : ''),
                (property_exists($userdata, 'password') ? $userdata->password : ''),
                (property_exists($userdata, 'email') ? $userdata->email : ''),
                (property_exists($userdata, 'avatarl') ? $userdata->avatar : false),
                (property_exists($userdata, 'signature') ? $userdata->signature : ''),
                false, // $alredy_encripted
                false, // $idst
                '', // $pwd_expire_at
                (property_exists($userdata, 'force_change') ? $userdata->force_change : ''), // $force_change
                (property_exists($userdata, 'facebook_id') ? $userdata->facebook_id : ''),
                (property_exists($userdata, 'twitter_id') ? $userdata->twitter_id : ''),
                (property_exists($userdata, 'linkedin_id') ? $userdata->linkedin_id : ''),
                (property_exists($userdata, 'google_id') ? $userdata->google_id : ''),
                (property_exists($userdata, 'tenant_id') ? $userdata->tenant_id : null),
                (property_exists($userdata, 'email_verified') ? $userdata->email_verified : 1)
            );
            if (is_numeric($user_idst) && $user_idst > 0) {
                //add user to root branch
                $oc = $acl_man->getGroupST('oc_0');
                $ocd = $acl_man->getGroupST('ocd_0');

                $acl_man->addToGroup($oc, $user_idst);
                $acl_man->addToGroup($ocd, $user_idst);

                //apply enroll rules
                $langs = \Tangerine365\lib\Tangerine365::langManager()->getAllLangCode();
                $lang_code = (isset($langs[(isset($_POST['user_preference']['ui.language']) ? $_POST['user_preference']['ui.language'] : 'eng')]) ? $langs[$_POST['user_preference']['ui.language']] : false);

                $enrollrules = new EnrollrulesAlms();

                $folder_count = 0;


                if (is_array($folders)) {
                    foreach ($folders as $folder) {
                        if ((int)$folder > 0) {
                            ++$folder_count;
                        }
                    }
                    reset($folders);
                }

                if ($folder_count == 0) {
                    if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
                        $subadmin_folder = $this->getAdminFolder(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst(), true);
                        if ($subadmin_folder > 0) {
                            if (!is_array($folders)) {
                                $folders = [];
                            }
                            $folders[] = $subadmin_folder;
                        }
                    }
                }

                if (is_array($folders) && !empty($folders)) {
                    foreach ($folders as $folder) {
                        if ((int)$folder > 0) {
                            $oc_sn = $acl_man->getGroupST('oc_' . (int)$folder);
                            $ocd_sn = $acl_man->getGroupST('ocd_' . (int)$folder);

                            $acl_man->addToGroup($oc_sn, $user_idst);
                            $acl_man->addToGroup($ocd_sn, $user_idst);

                            $enrollrules->newRules('_NEW_USER', [$user_idst], $lang_code, $folder);
                        }
                    }
                }

                //set level, preferences and custom fields
                $level = ADMIN_GROUP_USER;
                if (property_exists($userdata, 'level')) {
                    //filter level property to get a valid value
                    switch ($userdata->level) {
                        case ADMIN_GROUP_ADMIN:
                            $level = ADMIN_GROUP_ADMIN;
                            break;
                        case ADMIN_GROUP_GODADMIN:
                            $level = ADMIN_GROUP_GODADMIN;
                            break;
                    }
                }

                //subscribe user to level group
                $lev_group = $acl_man->getGroupST($acl_man->relativeId($level));
                $acl_man->addToGroup($lev_group, $user_idst);
                if ($level === ADMIN_GROUP_ADMIN) {
                    // cloud instances: a new administrator gets the base profile, like a tenant admin
                    (new AdminmanagerAdm())->assignDefaultAdminProfile($user_idst);
                }

                //set preferences
                if (property_exists($userdata, 'preferences')) {
                    $preference = new UserPreferences($user_idst);
                    $preference->savePreferences($userdata->preferences, 'ui.');
                }

                //set custom fields
                $fields = new FieldList();
                $fields->storeFieldsForUser($user_idst);

                $result = $user_idst;
            }
        }

        return $result;
    }

    public function editUser($idst, $userdata)
    {
        require_once _base_ . '/lib/lib.preference.php';
        require_once _adm_ . '/lib/lib.field.php';
        $result = 'unable to edit user properties';

        if (is_numeric($idst) && $idst > 0) {
            $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
            $res = $acl_man->updateUser(
                $idst,
                (property_exists($userdata, 'userid') ? $userdata->userid : false),
                (property_exists($userdata, 'firstname') ? $userdata->firstname : false),
                (property_exists($userdata, 'lastname') ? $userdata->lastname : false),
                (property_exists($userdata, 'password') ? $userdata->password : false),
                (property_exists($userdata, 'email') ? $userdata->email : false),
                (property_exists($userdata, 'avatarl') ? $userdata->avatar : false),
                (property_exists($userdata, 'signature') ? $userdata->signature : false),
                (property_exists($userdata, 'lastenterl') ? $userdata->lastenter : false),
                false, // $resume
                //$userdata->force_change, //$force_change
                (property_exists($userdata, 'force_change') ? $userdata->force_change : ''),
                (property_exists($userdata, 'facebook_id') ? $userdata->facebook_id : false),
                (property_exists($userdata, 'twitter_id') ? $userdata->twitter_id : false),
                (property_exists($userdata, 'linkedin_id') ? $userdata->linkedin_id : false),
                (property_exists($userdata, 'google_id') ? $userdata->google_id : false)
            );
            if ($res) {
                //set level, preferences and custom fields

                //set level
                if (property_exists($userdata, 'level') && $userdata->level !== false) {
                    //filter level property to get a valid value
                    switch ($userdata->level) {
                        case ADMIN_GROUP_ADMIN:
                            $level = ADMIN_GROUP_ADMIN;
                            break;
                        case ADMIN_GROUP_GODADMIN:
                            $level = ADMIN_GROUP_GODADMIN;
                            break;
                        default:
                            $level = ADMIN_GROUP_USER;
                            break;
                    }
                    //remove user to old group
                    $old_level = $this->getUserLevel($idst);
                    $old_group = $acl_man->getGroupST($old_level);
                    $acl_man->removeFromGroup($old_group, $idst);

                    //subscribe user to level group
                    $lev_group = $acl_man->getGroupST($level);
                    $acl_man->addToGroup($lev_group, $idst);
                    if ($level === ADMIN_GROUP_ADMIN) {
                        // cloud instances: promoting a user to administrator gives them the base profile, like a tenant admin
                        (new AdminmanagerAdm())->assignDefaultAdminProfile($idst);
                    }

                    // level groups live outside the user row, so updateUser()'s profile audit cannot see this change
                    if ($old_level !== $level) {
                        \Tangerine365\lib\Audit\AuditLog::record('User Level Change', [
                            'summary' => 'User administrator level changed',
                            'event_type' => 'user.level_changed',
                            'category' => 'security',
                            'resource' => \Tangerine365\lib\Audit\AuditLog::user($idst),
                            'changes' => ['level' => ['label' => 'Level', 'old' => self::levelLabel($old_level), 'new' => self::levelLabel($level)]],
                        ]);
                    }
                }

                //set preferences
                if (property_exists($userdata, 'preferences')) {
                    $preference = new UserPreferences($idst);
                    $preference->savePreferences($userdata->preferences, 'ui.');
                }

                //set custom fields
                $fields = new FieldList();
                $fields->storeFieldsForUser($idst);
                if (Tangerine365\lib\Get::sett('custom_fields_mandatory_for_admin', 'off') == 'on') {
                    $result = $fields->isFilledFieldsForUser($idst);
                    if ($result !== true) {
                        $result = implode('<br/>', $result);
                    }
                } else {
                    $result = true;
                }
            }
        }

        return $result;
    }

    /**
     * delete a list of users (specified by their idst) from users table.
     *
     * @param int|array $users
     *
     * @return array the list of users effectively deleted
     */
    public function deleteUsers($users)
    {
        $output = [];
        if (is_numeric($users) && $users > 0) {
            $users = [$users];
        }
        if (is_array($users)) {
            $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
            $current_user = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
            $i = 0;
            $open_transaction = false;
            foreach ($users as $user) {
                if ($user != $current_user) {
                    if ($i == 0) {
                        $this->db->start_transaction();
                        $open_transaction = true;
                    }

                    if ($acl_man->deleteUser($user)) {
                        $output[] = $user;
                    }
                    ++$i;

                    if ($i == 100) {
                        $this->db->commit();
                        $open_transaction = false;
                        $i = 0;
                    }
                }
            }
            if ($open_transaction) {
                $this->db->commit();
            }

            //other operations related to users
            $cmodel = new CompetencesAdm();
            $cmodel->removeUsersFromCompetences($users);
        }

        return $output;
    }

    //------------------------------------------------------------------------------

    /** A node or organization name as shown: first letter in capitals. The stored name is left as it is. */
    public static function displayName($name): string
    {
        $name = (string)$name;

        return $name === '' ? '' : mb_strtoupper(mb_substr($name, 0, 1)) . mb_substr($name, 1);
    }

    /**
     * The org chart nodes the current admin may see in the trees, or null for every node. An admin below godadmin
     * sees the nodes of their admin profile; a tenant's Super Administrator only their tenant's branch. Only the
     * base Super Administrator (or a designated one, in the platform scope) sees every tenant.
     */
    public function visibleOrgTree(): ?array
    {
        if ($this->getUserLevel() != ADMIN_GROUP_GODADMIN) {
            return $this->_getAdminOrgTree();
        }
        if (!isCloudInstance() || isBaseSuperAdmin()) {
            return null;
        }

        $tenant = (int)\Tangerine365\lib\Tangerine365User::getCurrentUser()->getTenantId();
        $ids = [];
        $res = $tenant > 0 ? sql_query('SELECT c.idOrg FROM %adm_org_chart_tree AS c JOIN %adm_org_chart_tree AS t ON t.idOrg = ' . $tenant
            . ' WHERE c.iLeft >= t.iLeft AND c.iRight <= t.iRight') : false;
        while ($res && ($row = sql_fetch_row($res))) {
            $ids[] = (int)$row[0];
        }

        return $ids;
    }

    public function _getAdminOrgTree($idst = false)
    {
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $admin_idst = (is_numeric($idst) && $idst > 0 ? $idst : \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());
        if ($this->orgCache === false || $this->orgUser != $admin_idst) {
            $this->orgUser = $admin_idst;
            require_once _base_ . '/lib/lib.preference.php';
            $adminManager = new AdminPreference();
            $admtree = $adminManager->getAdminTree($admin_idst);
            $admtree = $acl_man->getGroupsFromMixedIdst($admtree);
            $tmp_admin_tree = [];
            foreach ($admtree as $id_group) {
                $tmp_admin_tree = array_merge($tmp_admin_tree, $acl_man->getGroupGDescendants($id_group));
            }
            $admtree = $tmp_admin_tree;
            //$admtree = $this->aclManager->getGroupsFromMixedIdst($admtree);
            //$admtree = $this->aclManager->getGroupGMembers($admtree);
            $this->orgCache = [];
            $orgtree = [];
            if (count($admtree) > 0) {
                $query = 'SELECT idst, groupid FROM %adm_group WHERE idst IN (' . implode(',', $admtree) . ')'; //equal to getGroupsFromMixedIdst
                $res = sql_query($query);
                if ($res && $this->db->num_rows($res) > 0) {
                    while (list($idst, $groupid) = $this->db->fetch_row($res)) {
                        $str_id = str_replace('/oc_', '', $groupid);
                        $str_id = str_replace('/ocd_', '', $str_id);
                        $orgtree[] = (int)$str_id;
                    }
                    $orgtree = array_unique($orgtree);
                }
                //store left and right values in cache
                if (count($orgtree) > 0) { //this should be always true ...
                    $query = 'SELECT idOrg, iLeft, iRight FROM %adm_org_chart_tree WHERE idOrg IN (' . implode(',', $orgtree) . ')';
                    $res = sql_query($query);
                    while (list($idorg, $left, $right) = $this->db->fetch_row($res)) {
                        $this->orgCache[$idorg] = [$left, $right];
                    }
                }
            }
        }

        return array_keys($this->orgCache);
    }

    public function _checkSubnodesVisibility($id, $left, $right, $org_tree)
    {
        $output = 0;
        //$this->_setOrgCache();
        foreach ($this->orgCache as $idOrg => $value) { //value => (iLEFT, iRIGHT)
            if ($value[0] > $left && $value[1] < $right) {
                ++$output;
            }
        }

        return $output;
    }

    protected function _formatFolderCode($id, $code)
    {
        if (!$code || $id <= 0) {
            return '';
        }

        return '<span id="orgchart_code_' . (int)$id . '">[' . $code . ']&nbsp;</span>';
    }

    public function buildOrgChartNodes($idNode, $recursive = false, $language = false)
    {


        $langCode = ($language == false ? Lang::get() : $language);
        $searchQuery = "SELECT	t1.idOrg, t1.path, t2.translation, t1.iLeft, t1.iRight, t1.code
			FROM %adm_org_chart_tree AS t1 LEFT JOIN %adm_org_chart AS t2
				ON (t1.idOrg = t2.id_dir AND t2.lang_code = '" . $langCode . "' )
			WHERE t1.idParent = '" . (int)$idNode . "' ORDER BY t2.translation";
        $results = sql_query($searchQuery);

        return $results;
    }


    //DA DEPRECARE COL NUOVO FOLDER TREE
    public function getOrgChartNodes($id_node, $recursive = false, $language = false, $userFilter = false)
    {
        $is_subadmin = false;
        if ($userFilter && ($orgTree = $this->visibleOrgTree()) !== null) {
            $is_subadmin = true; // an admin's own nodes, or a tenant Super Administrator's tenant branch
        }

        $lang_code = ($language == false ? Lang::get() : $language);
        $search_query = "SELECT	t1.idOrg, t1.path, t2.translation, t1.iLeft, t1.iRight, t1.code
			FROM %adm_org_chart_tree AS t1 LEFT JOIN %adm_org_chart AS t2
				ON (t1.idOrg = t2.id_dir AND t2.lang_code = '" . $lang_code . "' )
			WHERE t1.idParent = '" . (int)$id_node . "' ORDER BY t2.translation";
        $re = sql_query($search_query);

        $output = [];
        while (list($id, $path, $translation, $left, $right, $code) = $this->db->fetch_row($re)) {
            $is_node_visible = true;

            $code_label = $this->_formatFolderCode($id, $code);
            if ($is_subadmin) {
                $is_forbidden = !in_array($id, $orgTree);
                $count_subnodes = $this->_checkSubnodesVisibility($id, $left, $right, $orgTree);
                $has_visible_subnodes = ($count_subnodes > 0);

                if ($is_forbidden && !$has_visible_subnodes) {
                    //forbidden with no visible subnodes:don't show it
                    $is_node_visible = false;
                } else {
                    if ($is_forbidden) {
                        //forbidden, but with visible valid subnodes: show it
                        $label = $code_label . self::displayName($translation);
                        $is_leaf = false;
                        $count = $count_subnodes;
                        $style = 'disabled';
                    } else {
                        //not forbidden, check as normal
                        $label = $code_label . self::displayName($translation); //end(explode('/', $path));
                        $is_leaf = !$has_visible_subnodes;
                        $count = $count_subnodes;
                        $style = false;
                    }
                }
            } else {
                $label = $code_label . self::displayName($translation); //end(explode('/', $path));
                $is_leaf = ($right - $left) == 1;
                $count = (int)(($right - $left - 1) / 2);
                $style = false;
            }

            //set node for output
            if ($is_node_visible) {
                $output[] = ['id' => $id, 'label' => $label, 'is_leaf' => $is_leaf, 'count_content' => $count, 'style' => $style];
            }
        }

        return array_values($output);
    }

    public function getOrgChartInitialNodes($idOrg, $userFilter = false)
    {
        $results = [];

        $is_subadmin = false;
        if ($userFilter && ($orgTree = $this->visibleOrgTree()) !== null) {
            $is_subadmin = true; // an admin's own nodes, or a tenant Super Administrator's tenant branch
        }

        $folders = $this->getOpenedFolders($idOrg);
        if ($folders === false) {
            return false;
        }

        $ref = &$results;
        foreach ($folders as $folder) {
            if ($folder > 0) {
                for ($i = 0; $i < count($ref); ++$i) {
                    if ($ref[$i]['node']['id'] == $folder) {
                        $ref[$i]['children'] = [];
                        $ref = &$ref[$i]['children'];
                        break;
                    }
                }
            }

            $children = $this->getSubFolders($folder, false, false);
            for ($i = 0; $i < count($children); ++$i) {
                $is_node_visible = true;
                [$id_org, $id_parent, $path, $lev, $left, $right, $translation, $code] = $children[$i];

                $code_label = $this->_formatFolderCode($id_org, $code);
                if ($is_subadmin) {
                    $is_forbidden = !in_array($id_org, $orgTree);
                    $count_subnodes = $this->_checkSubnodesVisibility($id_org, $left, $right, $orgTree);
                    $has_visible_subnodes = ($count_subnodes > 0);

                    if ($is_forbidden && !$has_visible_subnodes) {
                        //forbidden with no visible subnodes:don't show it
                        $is_node_visible = false;
                    } else {
                        if ($is_forbidden) {
                            //forbidden, but with visible valid subnodes: show it
                            $label = $code_label . self::displayName($translation);
                            $is_leaf = false;
                            $count = $count_subnodes;
                            $node_options = [];
                            $style = 'disabled';
                        } else {
                            //not forbidden, check as normal
                            $label = $code_label . self::displayName($translation); //end(explode('/', $path));
                            $is_leaf = !$has_visible_subnodes;
                            $count_subnodes = $count_subnodes;
                            $node_options = [];
                            $style = false;
                        }
                    }
                } else {
                    $is_leaf = ($right - $left) == 1;
                    $label = $code_label . self::displayName($translation);
                    $node_options = []; //getNodeOptions($id_org, $is_leaf);
                    $count_subnodes = (int)(($right - $left - 1) / 2);
                    $style = false;
                }

                if ($is_node_visible) {
                    $ref[] = [
                        'node' => [
                            'id' => $id_org,
                            'label' => $label,
                            'is_leaf' => $is_leaf,
                            'count_content' => $count_subnodes,
                            'options' => $node_options,
                            'style' => $style,
                        ],
                    ];
                }
            }
        }

        return $results;
    }

    public function getOrgchartIdstConversionTable()
    {
        $_arr_groupid = ['/oc_0', '/ocd_'];

        $query = 'SELECT idOrg FROM %adm_org_chart_tree';
        $res = sql_query($query);
        while (list($idOrg) = $this->db->fetch_row($res)) {
            $_arr_groupid[] = '/oc_' . $idOrg;
            $_arr_groupid[] = '/ocd_' . $idOrg;
        }

        $output = [
            [], //single groups (/oc_*)
            [],  //descendants (/ocd_*)
        ];
        $query = "SELECT * FROM %adm_group WHERE groupid IN ('" . implode("','", $_arr_groupid) . "')";
        $res = sql_query($query);
        while ($obj = $this->db->fetch_obj($res)) {
            if (strpos($obj->groupid, 'oc_') !== false) {
                $idOrg = str_replace('/oc_', '', $obj->groupid);
                $output[0][$idOrg] = $obj->idst;
            } else {
                $idOrg = str_replace('/ocd_', '', $obj->groupid);
                $output[1][$idOrg] = $obj->idst;
            }
        }

        return $output;
    }

    /*
     * returns iLeft and iRight of a node
     */
    public function getFolderLimits($idOrg)
    {
        if ($idOrg <= 0) {
            $query = 'SELECT MIN(iLeft), MAX(iRight) FROM %adm_org_chart_tree';
            $res = sql_query($query);
            $row = $this->db->fetch_row($res);
            if (is_array($row)) {
                --$row[0];
                ++$row[1];
            }
        } else {
            $query = 'SELECT iLeft, iRight, lev FROM %adm_org_chart_tree WHERE idOrg=' . (int)$idOrg;
            $res = sql_query($query);
            $row = $this->db->fetch_row($res);
        }

        return $row;
    }

    protected static function _getFolderLimits($idOrg)
    {
        $db = \Tangerine365\db\DbConn::getInstance();
        if ($idOrg <= 0) {
            $query = 'SELECT MIN(iLeft), MAX(iRight) FROM %adm_org_chart_tree';
            $res = $db->query($query);
            $row = $db->fetch_row($res);
            if (is_array($row)) {
                --$row[0];
                ++$row[1];
            }
        } else {
            $query = 'SELECT iLeft, iRight, lev FROM %adm_org_chart_tree WHERE idOrg=' . (int)$idOrg;
            $res = $db->query($query);
            $row = $db->fetch_row($res);
        }

        return $row;
    }

    /*
     * returns an ordered list of ids (like a path)
     */
    public function getOpenedFolders($idOrg)
    {
        $folders = [0];
        if ($idOrg <= 0) {
            return $folders;
        }
        [$ileft, $iright] = $this->getFolderLimits($idOrg);
        $query = 'SELECT idOrg FROM %adm_org_chart_tree WHERE iLeft<=' . (int)$ileft . ' AND iRight>=' . (int)$iright . ' AND idOrg>0 ORDER BY iLeft';
        $res = sql_query($query);
        if ($res) {
            while (list($id_org) = $this->db->fetch_row($res)) {
                $folders[] = (int)$id_org;
            }

            return $folders;
        } else {
            return false;
        }
    }

    /**
     * Return the idorg, idst of oc and idst of ocd for the idOrg specified including itself.
     *
     * @param int $idOrg a valid idOrg
     *
     * @return array an array with separated ( id_org => array idst_oc => array idst_ocd => array )
     */
    public function getAncestorInfoFolders($idOrg)
    {
        $folders = [
            'id_org' => [],
            'id_oc' => [],
            'id_ocd' => [],
        ];
        if ($idOrg <= 0) {
            return $folders;
        }
        [$ileft, $iright] = $this->getFolderLimits($idOrg);
        $query = 'SELECT idOrg, idst_oc, idst_ocd FROM %adm_org_chart_tree WHERE iLeft<=' . (int)$ileft . ' AND iRight>=' . (int)$iright . ' AND idOrg>0 ORDER BY iLeft';
        $res = sql_query($query);
        if ($res) {
            while (list($id_org, $id_oc, $id_ocd) = $this->db->fetch_row($res)) {
                $folders['id_org'][] = (int)$id_org;
                $folders['idst_oc'][] = (int)$id_oc;
                $folders['idst_ocd'][] = (int)$id_ocd;
            }

            return $folders;
        } else {
            return false;
        }
    }

    /**
     * Returns oc and ocd of a given folder.
     *
     * @param int $idOrg
     *
     * @return array
     */
    public function getFolderGroups($idOrg)
    {
        $res = [];
        $query = "SELECT idst_oc, idst_ocd FROM %adm_org_chart_tree
			WHERE idOrg = '" . (int)$idOrg . "'";

        $q = sql_query($query);

        if ($q) {
            $row = $this->db->fetch_assoc($q);
            $res[] = $row['idst_oc'];
            $res[] = $row['idst_ocd'];
        }

        return $res;
    }

    /**
     * Return the idorg, name, code, idst oc and idst ocd for all the folders in the org_chart.
     *
     * @return array of object
     */
    public function getAllFolders($use_as_key = false, $descendantof = false)
    {
        $folders = [];
        switch ($use_as_key) {
            case 'code':
                $use_as_key = 'code';
                break;
            case 'translation':
                $use_as_key = 'translation';
                break;
            case 'both':
                $use_as_key = 'both';
                break;
            default:
                $use_as_key = 'idOrg';
                break;
        }
        if ($descendantof) {
            $result = sql_query('SELECT iLeft, iRight '
                . 'FROM %adm_org_chart_tree '
                . 'WHERE idOrg = ' . (int)$descendantof);
            [$iLeft, $iRight] = $this->db->fetch_row($result);
        }

        $query = 'SELECT ot.idOrg, ot.code, oc.translation, ot.idst_oc, ot.idst_ocd '
            . 'FROM %adm_org_chart_tree AS ot '
            . 'LEFT JOIN %adm_org_chart AS oc ON (ot.idOrg = oc.id_dir) '
            . "WHERE oc.lang_code = '" . Lang::get() . "'"
            . ($descendantof ? ' AND iLeft >= ' . $iLeft . ' AND iRight <= ' . $iRight . ' ' : '');

        $result = sql_query($query);

        while ($folder = $this->db->fetch_obj($result)) {
            if ($use_as_key != 'both') {
                $folders[trim(strtolower($folder->$use_as_key))] = $folder;
            } else {
                $folders[trim(strtolower($folder->translation))] = $folder;
                if ($folder->code != '') {
                    $folders[trim(strtolower($folder->code))] = $folder;
                }
            }
        }

        return $folders;
    }

    /**
     * Return the idorg, idst of oc and idst of ocd for the idst from oc e ocd specified.
     *
     * @param int $idOrg a valid idOrg
     *
     * @return array an array with separated ( id_org => array idst_oc => array idst_ocd => array )
     */
    public function getInfoFolders($id_groups, $language = false)
    {
        $folders = [
            'id_org' => [],
            'idst' => [],
        ];

        $groups = [];
        foreach ($id_groups as $id_group) {
            if ($id_group) {
                $groups[] = $id_group;
            }
        }

        if ($language == false) {
            $language = Lang::get();
        }
        if (!is_array($id_groups) || empty($id_groups)) {
            return $folders;
        }
        $result = sql_query('SELECT ot.idOrg, oc.translation, ot.idst_oc, ot.idst_ocd '
            . 'FROM %adm_org_chart_tree AS ot JOIN %adm_org_chart AS oc ON (ot.idOrg = oc.id_dir)'
            . " WHERE oc.lang_code = '" . $language . "' AND ( "
            . ' idst_oc IN (' . implode(',', $groups) . ') '
            . ' OR idst_ocd IN (' . implode(',', $groups) . ') '
            . ')');

        while (list($id_dir, $dir_name, $oc, $ocd) = $this->db->fetch_row($result)) {
            $folders['id_org'][$id_dir] = $dir_name;
            $folders['idst'][$oc] = $dir_name;
            $folders['idst'][$ocd] = $dir_name . ' <i>(' . Lang::t('_INHERIT', 'standard') . ')</i>';
        }

        return $folders;
    }

    /*
     * return a list of subfolders given a node id (idOrg)
     */
    public function getSubFolders($idOrg, $language = false, $userFilter = false)
    {
        $query_filter = '';
        if (is_array($userFilter)) {
            if (count($userFilter) > 0) {
                $query_filter .= ' AND t1.idOrg IN (' . implode(',', $userFilter) . ')';
            } else {
                return [];
            }
        }

        $lang_code = ($language == false ? Lang::get() : $language);
        $search_query = "SELECT	t1.idOrg, t1.idParent, t1.path, t1.lev, t1.iLeft, t1.iRight, t2.translation, t1.code
			FROM %adm_org_chart_tree AS t1 LEFT JOIN	%adm_org_chart AS t2
			ON (t1.idOrg = t2.id_dir AND t2.lang_code = '" . $lang_code . "' )
			WHERE t1.idParent = '" . (int)$idOrg . "' " . $query_filter . ' ORDER BY t2.translation';
        $re = sql_query($search_query);

        $output = [];
        while (list($id, $parent, $path, $level, $ileft, $iright, $translation, $code) = $this->db->fetch_row($re)) {
            $output[] = [
                $id,
                $parent,
                $path,
                $level,
                $ileft,
                $iright,
                $translation,
                $code,
            ];
        }

        return $output;
    }

    public function getOcFolders($org_list)
    {
        $search_query = 'SELECT	idOrg, idst_oc, idst_ocd
			FROM %adm_org_chart_tree
			WHERE idOrg IN (' . implode(',', $org_list) . ') ';
        $res = sql_query($search_query);

        $output = [];
        foreach ($res as $row) {
            $output[$row['idOrg']] = [$row['idst_oc'], $row['idst_ocd']];
        }

        return $output;
    }

    /*
     * get folder's properties by ID
     */
    public function getFolderById($idOrg, $array = false)
    {
        if ($idOrg <= 0) { //root node, not present in DB, but it's "virtual"
            [$left, $right] = $this->getFolderLimits(0);
            if ($array) {
                return [
                    'idOrg' => 0,
                    'idParent' => 0,
                    'path' => '/root/',
                    'lev' => 0,
                    'iLeft' => $left,
                    'iRight' => $right,
                ];
            } else {
                $obj = new stdClass();
                $obj->idOrg = 0;
                $obj->idParent = 0; //or NULL ?
                $obj->path = '/root/';
                $obj->lev = 0;
                $obj->iLeft = $left;
                $obj->iRight = $right;

                return $obj;
            }

            return false;
        }
        $query = 'SELECT * FROM %adm_org_chart_tree WHERE idOrg=' . (int)$idOrg . ' LIMIT 1';
        $res = sql_query($query);
        if ($res) {
            if ($array) {
                return $this->db->fetch_assoc($res);
            } else {
                return $this->db->fetch_obj($res);
            }
        } else {
            return false;
        }
    }

    /*
     * returns the code of a org branch
     */
    public function getFolderCode($idOrg)
    {
        $query = 'SELECT code FROM %adm_org_chart_tree WHERE idOrg=' . (int)$idOrg;
        $res = sql_query($query);
        $output = false;
        if ($res && $this->db->num_rows($res) > 0) {
            [$output] = $this->db->fetch_row($res);
        }

        return $output;
    }

    /*
     * returns the code of a org branch
     */
    public function getAllFolderNames($only_with_code = false)
    {
        $tree_codes = [];
        $query = 'SELECT t1.idOrg, t1.code, t2.translation '
            . 'FROM %adm_org_chart_tree as t1 JOIN %adm_org_chart as t2 '
            . 'ON ( t1.idOrg = t2.id_dir ) '
            . "WHERE t2.lang_code = '" . Lang::get() . "' "
            . ($only_with_code ? " AND t1.code != '' " : '')
            . 'ORDER BY t2.translation';
        if (!$res = sql_query($query)) {
            return $tree_codes;
        }
        foreach ($res as $row) {
            $tree_codes[$row['idOrg']] = $row['translation'];
        }

        return $tree_codes;
    }

    public function getAllFolderCode()
    {
        $tree_codes = [];
        $query = 'SELECT idOrg, code FROM %adm_org_chart_tree WHERE 1';
        if (!$res = sql_query($query)) {
            return $tree_codes;
        }
        foreach ($res as $row) {
            $tree_codes[$row['idOrg']] = $row['code'];
        }

        return $tree_codes;
    }

    /*
     * returns the code of a org branch
     */
    public function getFoldersFromCode($code)
    {
        $tree_folders = [];
        $query = "SELECT idOrg FROM %adm_org_chart_tree WHERE code = '" . $code . "' ";
        if (!$res = sql_query($query)) {
            return $tree_folders;
        }
        foreach ($res as $row) {
            $tree_folders[$row['idOrg']] = $row['idOrg'];
        }

        return $tree_folders;
    }

    /*
     * returns a set of folder name translations indexed by lang code
     */
    public function getFolderTranslations($idOrg, $array = false)
    {
        if ($idOrg == 0) {
            $translation = Tangerine365\lib\Get::sett('title_organigram_chart', Lang::t('_ORG_CHART', ''));
        }

        $query = 'SELECT * FROM %adm_org_chart WHERE id_dir=' . (int)$idOrg;
        $res = sql_query($query);
        $output = ($array ? [] : new stdClass());
        while ($row = $this->db->fetch_obj($res)) {
            if ($array) {
                $output[$row->lang_code] = $row->translation;
            } else {
                $lang_code = $row->lang_code;
                $output->$lang_code = $row->translation;
            }
        }

        return $output;
    }

    /*
     * returns a set of folder name translations indexed by lang code
     */
    public function getFolderTranslation($idOrg, $lang_code = false)
    {
        if (!$lang_code) {
            $lang_code = Lang::get();
        }
        $query = 'SELECT translation FROM %adm_org_chart WHERE id_dir=' . (int)$idOrg . " AND lang_code='" . $lang_code . "'";
        $res = sql_query($query);
        $output = false;
        if ($res && ($this->db->num_rows($res) > 0)) {
            [$output] = $this->db->fetch_row($res);
        }

        return $output;
    }

    public function getFolderIdParent($idOrg)
    {
        $query = 'SELECT idParent FROM %adm_org_chart_tree WHERE idOrg=' . (int)$idOrg;
        $res = sql_query($query);
        $output = false;
        if ($res && $this->db->num_rows($res) > 0) {
            [$output] = $this->db->fetch_row($res);
        }

        return $output;
    }

    /* check if node already exist  */
    public function ifNodeExists($id_parent, $langs, $code, $node_id = null){
        if (is_array($langs)) {
            $tables = " %adm_org_chart_tree as coct INNER JOIN %adm_org_chart as coc on coct.idOrg = coc.id_dir";
            $exclude = !empty($node_id) ? " AND coct.idOrg <> " . (int)$node_id . " " : "";
            if($id_parent === null){
                $id_parent = $this->getFolderIdParent($node_id);
            }
            foreach ($langs as $lang_code => $translation) {
                $code = sanitizeData($code);
                $lang_code = sanitizeData($lang_code);
                $translation = sanitizeData($translation);
                $where_clause = " (coct.code = '{$code}' OR (coc.translation = '{$translation}' AND coc.lang_code = '{$lang_code}')
                                OR (coc.translation = '{$translation}' AND coc.lang_code = '{$lang_code}' AND coct.code = '{$code}')
                                ) AND coct.idParent = " . (int)$id_parent . " {$exclude}";
                return sql_value_exists($tables, $where_clause);
            }
        }
        return false;
    }

    /*
     * add a node the the org chart tree
     */
    public function addFolder($id_parent, $langs, $code = '', $id_template = 0)
    {
        $output = false;

        if (is_array($langs)) {
            //get directory's number and attach new folder at the end of the list
            $query = 'SELECT MAX(path) FROM %adm_org_chart_tree WHERE idParent=' . (int)$id_parent;
            $res = sql_query($query);
            if ($this->db->num_rows($res) > 0) { //check if there are any subfolder
                [$path] = $this->db->fetch_row($res);
                $folder_indx = explode('/', $path);
                $folder_index = ((int)end($folder_indx) + 1); //get next index
            } else {
                $folder_index = 1; //start with first folder index
            }

            //calculate new folder parameters in org_chart_tree table
            $parent = $this->getFolderById($id_parent);
            $path = sanitizeData($parent->path) . '/' . str_pad($folder_index, 8, '0', STR_PAD_LEFT);
            $path = str_replace('//', '/', $path);
            $level = $parent->lev + 1;

            //sql_query("START TRANSACTION");
            $new_limits = ['iLeft' => $parent->iRight, 'iRight' => $parent->iRight];

            //updating left limits
            $query = "UPDATE %adm_org_chart_tree SET iRight=iRight+2 WHERE iRight>=" . $new_limits['iRight'];
            $rsl = sql_query($query);
            //TO DO: handle error case (if !$rs ... )

            //updating right limits
            $query = "UPDATE %adm_org_chart_tree SET iLeft=iLeft+2 WHERE iLeft>=" . $new_limits['iLeft'];
            $rsr = sql_query($query);
            //TO DO: handle error case (if !$rs ... )

            $templates_name_array = getTemplateList(true);
            $template_name = array_key_exists($id_template, $templates_name_array) ? $templates_name_array[$id_template] : null;
            //insert node in the table, with newly calculated iLeft and iRight
            $query = "INSERT into %adm_org_chart_tree (idParent, path, lev, iLeft, iRight, code, associated_template) VALUES "
                . "('" . (int)$id_parent . "', '" . $path . "', '" . (int)$level . "', '" . (int)$new_limits['iLeft'] . "', '" . ((int)$new_limits['iRight'] + 1) . "', '" . $code . "', " . ($template_name ? "'" . $template_name . "'" : "NULL") . ")";

            $res = sql_query($query);
            $id = $this->db->insert_id();

            //if node has been correctly inserted then ...
            if ($id) {
                //create group and descendants
                $acl = \Tangerine365\lib\Tangerine365::getAclManager();
                $idst_oc = $acl->registerGroup('/oc_' . (int)$id, '', true);
                $idst_ocd = $acl->registerGroup('/ocd_' . (int)$id, '', true);
                $acl->addToGroup($acl->getGroupST('ocd_' . (int)$id_parent), $idst_ocd); //register the idst of the new branch's descendants into the parent node /ocd_
                $acl->addToGroup($idst_ocd, $idst_oc);

                //if the creator is a sub admin, make the folder visible for himself
                $userlevelid = $this->getUserLevel();
                if ($userlevelid != ADMIN_GROUP_GODADMIN) {
                    require_once _base_ . '/lib/lib.preference.php';
                    $adminManager = new AdminPreference();
                    $adminManager->addAdminTree($idst_oc, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());
                }

                // update the node inserted with the oc and ocd founded
                $query = 'UPDATE %adm_org_chart_tree '
                    . 'SET idst_oc = ' . (int)$idst_oc . ', '
                    . '	idst_ocd = ' . (int)$idst_ocd . ' '
                    . 'WHERE idOrg = ' . (int)$id . ' ';
                $res = sql_query($query);

                //insert translations in database
                $conditions = [];
                foreach ($langs as $lang_code => $translation) { //TO DO: check if lang_code exists ...
                    $conditions[] = '(' . (int)$id . ", '" . $lang_code . "', '" . $translation . "')";
                }
                $query = 'INSERT INTO %adm_org_chart (id_dir, lang_code, translation) VALUES ' . implode(',', $conditions);
                $res = sql_query($query);
                if ($res) {
                    $output = $id;
                }
            } else {
                $output = false;
            }
        }

        return $output;
    }

    /*
     * delete a folder from the orgchart tree
     */
    public function deleteFolder($idOrg, $onlyLeaf = false)
    {
        $acl = \Tangerine365\lib\Tangerine365::getAclManager();;
        $folder = $this->getFolderById($idOrg);

        if (!$folder) {
            return false;
        }
        if ($idOrg <= 0) {
            return false;
        }

        [$left, $right] = $this->getFolderLimits($idOrg);
        $limits = ['iLeft' => $left, 'iRight' => $right];
        if ($onlyLeaf) {
            if (((int)$limits['iRight'] - (int)$limits['iLeft']) > 1) {
                return false;
            }
        }

        $query = 'SELECT idOrg FROM %adm_org_chart_tree WHERE iLeft>=' . $limits['iLeft'] . ' AND iRight<=' . $limits['iRight'];
        $res = sql_query($query);
        $nodes = [];
        while (list($node) = $this->db->fetch_row($res)) {
            $nodes[] = $node;
        }

        $query = 'DELETE FROM %adm_org_chart_tree WHERE iLeft>=' . $limits['iLeft'] . ' AND iRight<=' . $limits['iRight'];
        $res = sql_query($query);
        $shift = $limits['iRight'] - $limits['iLeft'] + 1; //or -1 ??

        $query = 'UPDATE %adm_org_chart_tree SET iLeft=iLeft-' . $shift . ' WHERE iLeft>=' . $limits['iLeft'];
        $res = sql_query($query);
        $query = 'UPDATE %adm_org_chart_tree SET iRight=iRight-' . $shift . ' WHERE iRight>=' . $limits['iRight'];
        $res = sql_query($query);
        //handle error ....
        //...

        // deleting custom fields
        $this->deleteInfoCustomOrg($idOrg);

        $query = 'DELETE FROM %adm_org_chart WHERE id_dir IN (' . implode(',', $nodes) . ')';
        $res = sql_query($query);
        if ($res) {
            foreach ($nodes as $node) {
                $res = $acl->deleteGroup($acl->getGroupST('/oc_' . (int)$node));
                $res = $acl->deleteGroup($acl->getGroupST('/ocd_' . (int)$node));
            }
            //if ($res) return true; else return false;
            return true;
        } else {
            return false;
        }
    }

    // deleting custom fields
    private function deleteInfoCustomOrg($idOrg)
    {
        $query = 'delete from %adm_customfield_entry where id_obj=' . $idOrg;
        sql_query($query);
    }

    public function moveFolder($src_folder, $dest_folder)
    {
        if ($src_folder <= 0) {
            return false;
        }
        if ($dest_folder < 0) {
            return false;
        }
        $output = false;

        $query = 'SELECT idParent'
            . ' FROM %adm_org_chart_tree'
            . " WHERE idOrg = '" . $src_folder . "'";

        [$id_parent] = sql_fetch_row(sql_query($query));

        //todo: back compatibility
        /*
        $folder->idParent = $parentFolder->id;
        $folder->path = (($parentFolder->id == 0)?'/root/':($parentFolder->path . "/"))
                        .(($newfoldername!==FALSE)?$newfoldername:$oldFolder->getFolderName());

        $folder->level = $parentFolder->level+1;
        $query = "UPDATE ". $this->table
                ." SET "
                . $this->fields['idParent'] ." = '".$folder->idParent ."',"
                . $this->fields['path']	." = '". $folder->path ."',"
                . $this->fields['lev'] ." = '".$folder->level ."'"
                ." WHERE (". $this->fields['id'] ." = '". $folder->id ."')"
                .$this->_getFilter();
        $this->_executeQuery( $query )
            or $this->_printSQLError( 'moveFolder' );
        $this->_propagateChange( $oldFolder, $folder);
        */

        [$src_left, $src_right, $lvl_src] = $this->getFolderLimits($src_folder);
        [$dest_left, $dest_right, $lvl_dest] = $this->getFolderLimits($dest_folder);

        //dest folder is a son of the src ?
        if ($src_left < $dest_left && $src_right > $dest_right) {
            return $output;
        }
        $output = true;

        $query = 'SELECT path'
            . ' FROM %adm_org_chart_tree'
            . ' WHERE idParent = ' . (int)$dest_folder
            . ' ORDER BY path DESC'
            . ' LIMIT 0, 1';

        [$path_max_new_folder] = sql_fetch_row(sql_query($query));

        $dest_left = $dest_left + 1;
        $gap = $src_right - $src_left + 1;

        $this->shiftRL($dest_left, $gap);
        if ($src_left >= $dest_left) {
            // this happen when the src has shiften too
            $src_left += $gap;
            $src_right += $gap;
        }

        // update parent of source and level for descendants
        $lvl_gap = $lvl_dest - $lvl_src + 1;
        $query1 = 'UPDATE %adm_org_chart_tree SET idParent = ' . (int)$dest_folder . ' WHERE idOrg = ' . (int)$src_folder;
        $query2 = 'UPDATE %adm_org_chart_tree SET lev = lev + ' . $lvl_gap . ' WHERE iLeft > ' . $src_left . ' AND iRight < ' . $src_right;
        $res1 = sql_query($query1);
        $res2 = sql_query($query2);

        //Update path
        $query = 'SELECT path'
            . ' FROM %adm_org_chart_tree'
            . ' WHERE idOrg = ' . (int)$src_folder;

        [$src_path] = sql_fetch_row(sql_query($query));

        $query = 'SELECT path'
            . ' FROM %adm_org_chart_tree'
            . ' WHERE idOrg = ' . (int)$dest_folder;

        [$dest_path] = sql_fetch_row(sql_query($query));

        $path_max = (int)str_replace($dest_path . '/', '', $path_max_new_folder);
        ++$path_max;

        $new_path = $dest_path . '/' . sprintf('%08s', $path_max);

        $query = 'UPDATE %adm_org_chart_tree'
            . " SET path = REPLACE(path, '" . $src_path . "', '" . $new_path . "')"
            . " WHERE path LIKE '" . $src_path . "%'";

        sql_query($query);

        // move the subtree
        $this->shiftRLSpecific($src_left, $src_right, $dest_left - $src_left);

        // fix values from the gap created
        $this->shiftRL($src_right + 1, -$gap);

        /*
        //update path column for source
        list($parent_path) = $this->db->fetch_row(sql_query("SELECT path FROM %adm_org_chart_tree WHERE idOrg=".(int)$dest_folder));
        list($source_endpath) = $this->db->fetch_row(sql_query("SELECT MAX(path) FROM %adm_org_chart_tree WHERE idParent=".(int)$dest_folder." GROUP BY idParent"));
        $_last_index = !$source_endpath ? 0 : (int)end(explode("/", $source_endpath));
        $source_name = str_pad("".$_last_index, 8, '0');
        list($old_src_path) = sql_query("SELECT path FROM %adm_org_chart_tree WHERE idOrg=".(int)$src_folder);
        $res = sql_query("UPDATE %adm_org_chart_tree SET path='".$parent_path.'/'.$source_name."' WHERE idOrg=".(int)$src_folder);
        $res = sql_query("UPDATE %adm_org_chart_tree SET path = REPLACE(path,'".$old_src_path."', '".$parent_path."')");
*/
        //if folder moving has been successfull than set new /ocd_ groups
        if ($output) {
            $query = 'SELECT idst'
                . ' FROM %adm_group'
                . " WHERE groupid = '/ocd_" . $src_folder . "'";

            [$ocd_src] = sql_fetch_row(sql_query($query));

            $query = 'SELECT idst'
                . ' FROM %adm_group'
                . " WHERE groupid = '/ocd_" . $dest_folder . "'";

            [$ocs_dest] = sql_fetch_row(sql_query($query));

            $query = 'SELECT idst'
                . ' FROM %adm_group'
                . " WHERE groupid = '/ocd_" . $id_parent . "'";

            [$ocd_parent] = sql_fetch_row(sql_query($query));

            //Update groups
            $query = 'DELETE FROM %adm_group_members'
                . " WHERE idst = '" . $ocd_parent . "'"
                . " AND idstMember = '" . $ocd_src . "'";

            sql_query($query);

            $query = 'INSERT INTO %adm_group_members (idst, idstMember)'
                . " VALUES ('" . $ocs_dest . "', '" . $ocd_src . "')";

            $output = sql_query($query);
        }

        return $output;
    }

    public function shiftRL($from, $shift)
    {
        $q[] = $query1 = 'UPDATE %adm_org_chart_tree SET iLeft = iLeft + ' . $shift . ' WHERE iLeft >= ' . $from;
        $q[] = $query2 = 'UPDATE %adm_org_chart_tree SET iRight = iRight + ' . $shift . ' WHERE iRight >= ' . $from;
        $res1 = sql_query($query1);
        $res2 = sql_query($query2);
    }

    public function shiftRLSpecific($from, $to, $shift)
    {
        $q[] = $query1 = 'UPDATE %adm_org_chart_tree SET iLeft = iLeft + ' . $shift . ' WHERE iLeft >= ' . $from . ' AND iRight <= ' . $to;
        $q[] = $query2 = 'UPDATE %adm_org_chart_tree SET iRight = iRight + ' . $shift . ' WHERE iRight >= ' . $from . ' AND iRight <= ' . $to;
        $res1 = sql_query($query1);
        $res2 = sql_query($query2);
    }

    /*
     * modify the name of a folde
     */
    public function renameFolder($idOrg, $langs)
    {
        if ($idOrg <= 0) {
            return false;
        }
        $output = false;
        if (is_array($langs)) {
            // retrive previous saved languages
            $prev_lang = [];
            $re = sql_query('SELECT lang_code FROM %adm_org_chart WHERE id_dir = ' . (int)$idOrg);
            while (list($lang_code) = $this->db->fetch_row($re)) {
                $prev_lang[$lang_code] = $lang_code;
            }
            //update translations in database
            foreach ($langs as $lang_code => $translation) {
                if (isset($prev_lang[$lang_code])) {
                    $query = "UPDATE %adm_org_chart SET translation = '" . $translation . "' "
                        . "WHERE lang_code='" . $lang_code . "' AND id_dir=" . (int)$idOrg;
                    $res = sql_query($query);
                } else {
                    $query = 'INSERT INTO %adm_org_chart (id_dir, lang_code, translation) VALUES '
                        . '(' . (int)$idOrg . ", '" . $lang_code . "', '" . $translation . "')";
                    $res = sql_query($query);
                }
            }
            $output = true;
        }

        return $output;
    }

    public function modFolderCode($idOrg, $code)
    {
        if ($idOrg <= 0) {
            return false;
        }
        $query = "UPDATE %adm_org_chart_tree SET code = '" . trim($code) . "' WHERE idOrg=" . (int)$idOrg;

        return sql_query($query) ? true : false;
    }

    public function modFolderCodeAndTemplate($idOrg, $code, $template)
    {
        if ($idOrg <= 0) {
            return false;
        }

        //    if ($template == getDefaultTemplate()) {
        //        $template = ''; // set the value to NULL if no custom template selected
        //    }

        $query = "UPDATE %adm_org_chart_tree SET
			code = '" . trim($code) . "',
			associated_template = " . (!empty($template) ? "'" . $template . "'" : 'NULL') . '
			WHERE idOrg=' . (int)$idOrg;

        return sql_query($query) ? true : false;
    }

    public function renameRootFolder($name)
    {
        $output = false;
        if (is_string($name) && $name != '') {
            // one row per tenant: rename only the current tenant's (or the platform's) root, never every tenant's
            $tenantId = isCloudInstance() ? (int) getCurrentTenantId() : 0;
            $query = "UPDATE %adm_setting SET param_value='" . $name . "' WHERE param_name='title_organigram_chart'"
                . ($tenantId > 0 ? ' AND tenant_id = ' . $tenantId : ' AND (tenant_id IS NULL OR tenant_id = 0)');
            $res = sql_query($query);
            $output = ($res ? true : false);
        }

        return $output;
    }

    /*
     * get all users of a branch (optional descendants)
     */
    public function getFolderUsers($idOrg, $descendants = false)
    {
        $output = false;
        $acl = \Tangerine365\lib\Tangerine365::getAclManager();;
        $groupidst = $acl->getGroupSt('/oc_' . (int)$idOrg);
        $query = 'SELECT idstMember FROM %adm_group_members as gm JOIN %adm_user as u '
            . ' ON (gm.idstMember=u.idst) WHERE gm.idst=' . (int)$groupidst . ' ';
        if ($descendants) {
            $groupidst_d = $acl->getGroupSt('/ocd_' . (int)$idOrg);
            $query .= ' OR gm.idst=' . (int)$groupidst_d . ' ';
        }
        $res = sql_query($query);

        if ($res) {
            $output = [];
            while (list($user) = $this->db->fetch_row($res)) {
                $output[] = $user;
            }
        }

        return $output;
    }

    /*
     * assign users to a branch of the orgchart
     */
    /** Users a tenant admin selected but could not add, at the last assignUsers() call: they belong to another tenant. */
    public int $lastSkippedUsers = 0;

    /** The tenant (orgId) an org chart node belongs to; null for the root and main-site nodes, and outside the cloud. */
    public function nodeTenant(int $idOrg): ?int
    {
        if (!isCloudInstance() || $idOrg <= 0) {
            return null;
        }
        $tenant = (int)TenantContext::getTenantIdFromOrgTree($idOrg);

        return $tenant > 0 && TenantContext::getTenantByOrgId($tenant) ? $tenant : null;
    }

    /**
     * The current admin may put users in this node (assign, create, import): the base Super Administrator any node,
     * anyone else only the nodes of their own tenant (main-site nodes for a main-site admin). Always true outside the cloud.
     */
    public function mayUseNode(int $idOrg): bool
    {
        return !isCloudInstance() || isBaseSuperAdmin() || $this->nodeTenant($idOrg) === (getCurrentTenantId() ?: null);
    }

    /**
     * Who may join a node, on cloud installs. A tenant admin adds only users of their own tenant, and only to their
     * tenant's nodes; the base Super Administrator may also bring users from another tenant (or from the main site)
     * into a tenant's node, which moves them to that tenant once confirmed (see moveUsersToNodeTenant()). On 1Gov nobody
     * does: users only join nodes of their own organization (main-site users only main-site nodes), whoever assigns them.
     *
     * @return array{allowed: bool, tenant: ?int, users: int[], moves: int[], skipped: int[]}
     *   users: the whole selection as users; moves: new members the base Super Administrator would move;
     *   skipped: new members a tenant admin may not add
     */
    public function checkNodeAssignment(int $idOrg, array $selection): array
    {
        $acl = \Tangerine365\lib\Tangerine365::getAclManager();
        $acl->include_suspended = true;
        $users = array_values(array_unique(array_map('intval', $acl->getUsersFromMixedIdst($selection))));
        $check = ['allowed' => true, 'tenant' => null, 'users' => $users, 'moves' => [], 'skipped' => []];
        if (!isCloudInstance() || !sql_column_exists('core_user', 'tenant_id')) {
            return $check;
        }

        $tenant = $this->nodeTenant($idOrg);
        $check['tenant'] = $tenant;
        $baseSuperAdmin = isBaseSuperAdmin();
        if (!$this->mayUseNode($idOrg)) {
            $check['allowed'] = false; // a tenant admin never assigns to another tenant's nodes

            return $check;
        }
        // 1Gov: users never change organization through a node (1Gov SSO decides it), not even by the base Super
        // Administrator; elsewhere the base Super Administrator may move them, after confirming
        $mayMove = $baseSuperAdmin && !is1Gov();
        if ($mayMove && $tenant === null) {
            return $check; // a main-site node: nobody is moved
        }

        $members = array_map('intval', $acl->getGroupUMembers($acl->getGroupSt('/oc_' . $idOrg)));
        $new = array_diff($users, $members);
        $foreign = [];
        if (!empty($new)) {
            $res = sql_query('SELECT idst FROM core_user WHERE idst IN (' . implode(',', $new) . ')'
                . ($tenant === null ? ' AND tenant_id IS NOT NULL' : ' AND (tenant_id IS NULL OR tenant_id <> ' . $tenant . ')'));
            while ($res && ($row = sql_fetch_row($res))) {
                $foreign[] = (int)$row[0];
            }
        }
        $check[$mayMove ? 'moves' : 'skipped'] = $foreign;

        return $check;
    }

    /**
     * @param bool $confirmedMoves the base Super Administrator confirmed moving users of another tenant into the node's
     *                             tenant; without it those users are left out, as are users a tenant admin may not add
     */
    public function assignUsers($idOrg, $users, bool $confirmedMoves = false)
    {
        $this->lastSkippedUsers = 0;
        $check = $this->checkNodeAssignment((int)$idOrg, (array)$users);
        if (!$check['allowed']) {
            return false;
        }
        $blocked = array_merge($check['skipped'], $confirmedMoves ? [] : $check['moves']);
        $this->lastSkippedUsers = count($check['skipped']);

        $acl = \Tangerine365\lib\Tangerine365::getAclManager();;
        $acl->include_suspended = true;
        $groupidst = $acl->getGroupSt('/oc_' . (int)$idOrg); //get group idst from group table
        $groupdesc = $acl->getGroupSt('/ocd_' . (int)$idOrg); //get descendants' group idst from group table
        $old_users = $acl->getGroupUMembers($groupidst); //users already assigned to the group
        $users = $check['users'];
        $common = array_intersect($users, $old_users); //search common users by intersection
        $users_to_add = array_diff($users, $common, $blocked); //users to add
        if (isCloudInstance() && isBaseSuperAdmin() && !is1Gov() && $confirmedMoves) { // never on 1Gov
            // assigning a user to a node of another tenant moves them to that tenant (confirmed by the Super Administrator)
            $users_to_add = $this->moveUsersToNodeTenant((int)$idOrg, $users_to_add);
        }
        $users_to_rem = array_diff($old_users, $common); //users to remove
        if (count($users_to_add) > 0) {
            $acl->addToGroup($groupidst, $users_to_add);
            $acl->addToGroup($groupdesc, $users_to_add);
        }
        if (count($users_to_rem) > 0) {
            $acl->removeFromGroup($groupidst, $users_to_rem);
            $acl->removeFromGroup($groupdesc, $users_to_rem);
        }

        return true;
    }

    /**
     * Moves users into the tenant of the given node: tenant id, the tenant's org code in the userid, and out of
     * the nodes of any other tenant. Users whose new userid is already taken are left where they are.
     *
     * @return array the users that can be assigned to the node
     */
    private function moveUsersToNodeTenant(int $idOrg, array $idsts): array
    {
        $tenantOrg = TenantContext::getTenantIdFromOrgTree($idOrg);
        $orgCode = $tenantOrg ? (TenantContext::getTenantByOrgId($tenantOrg)['orgCode'] ?? '') : '';
        $idsts = array_values(array_filter(array_map('intval', $idsts)));
        if (!$orgCode || empty($idsts) || !sql_column_exists('core_user', 'tenant_id')) {
            return $idsts;
        }
        $res = sql_query('SELECT iLeft, iRight FROM core_org_chart_tree WHERE idOrg = ' . (int)$tenantOrg);
        $tenant = $res ? sql_fetch_assoc($res) : null;
        if (empty($tenant)) {
            return $idsts;
        }

        $acl = \Tangerine365\lib\Tangerine365::getAclManager();
        $res = sql_query('SELECT idst, userid, tenant_id FROM core_user WHERE idst IN (' . implode(',', $idsts) . ')'
            . ' AND (tenant_id IS NULL OR tenant_id <> ' . (int)$tenantOrg . ')');
        while ($res && ($row = sql_fetch_assoc($res))) {
            $idst = (int)$row['idst'];
            $newUserid = $this->movedUserid((string)$row['userid'], $orgCode);
            if ($this->useridTaken($newUserid, $idst)) {
                $idsts = array_diff($idsts, [$idst]);
                continue;
            }
            $previousNodes = $this->userNodeNames($idst);

            sql_query("UPDATE core_user SET tenant_id = " . (int)$tenantOrg . ", userid = '" . sql_escape_string($newUserid) . "' WHERE idst = " . $idst);
            \Tangerine365\lib\Audit\AuditLog::record('User Moved to Another Tenant', [
                'summary' => 'User moved to ' . $this->nodeLabel((int)$tenantOrg) . ' by assigning them to a node',
                'event_type' => 'user.tenant_moved',
                'category' => 'user',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('user', $idst, $acl->relativeId($newUserid)),
                'context' => [
                    'Previous Organization' => $row['tenant_id'] ? $this->nodeLabel((int)$row['tenant_id']) : 'Main site',
                    'Previous Nodes' => implode(', ', $previousNodes),
                    'Previous Username' => ltrim((string)$row['userid'], '/'),
                    'New Organization' => $this->nodeLabel((int)$tenantOrg),
                    'New Node' => $this->nodeLabel($idOrg),
                    'New Username' => ltrim($newUserid, '/'),
                ],
            ]);
            $groups = sql_query('SELECT DISTINCT gm.idst FROM core_group_members gm'
                . ' JOIN core_org_chart_tree t ON (t.idst_oc = gm.idst OR t.idst_ocd = gm.idst)'
                . ' WHERE gm.idstMember = ' . $idst . ' AND t.idOrg <> 0'
                . ' AND (t.iLeft < ' . (int)$tenant['iLeft'] . ' OR t.iRight > ' . (int)$tenant['iRight'] . ')');
            while ($groups && ($group = sql_fetch_row($groups))) {
                $acl->removeFromGroup((int)$group[0], $idst);
            }

            if ($acl->getUserLevelId($idst) === ADMIN_GROUP_ADMIN) {
                $this->makeTenantAdmin($idst, $newUserid, (int)$tenantOrg);
            }
        }

        return array_values($idsts);
    }

    /**
     * What moving these users into the node's tenant would do, for the Super Administrator to confirm: each user's
     * current organization, nodes and username, the new username, and whether that username is already taken
     * (such a user is not moved).
     *
     * @return array{node: string, organization: string, users: array<int, array<string, mixed>>}
     */
    public function describeMoves(int $idOrg, array $idsts): array
    {
        $tenantOrg = (int)TenantContext::getTenantIdFromOrgTree($idOrg);
        $orgCode = (string)(TenantContext::getTenantByOrgId($tenantOrg)['orgCode'] ?? '');
        $acl = \Tangerine365\lib\Tangerine365::getAclManager();
        $out = ['node' => $this->nodeLabel($idOrg), 'organization' => $this->nodeLabel($tenantOrg), 'users' => []];
        $idsts = array_values(array_filter(array_map('intval', $idsts)));
        if (empty($idsts)) {
            return $out;
        }

        $res = sql_query('SELECT idst, userid, firstname, lastname, email, tenant_id FROM core_user WHERE idst IN (' . implode(',', $idsts) . ') ORDER BY lastname, firstname');
        while ($res && ($row = sql_fetch_assoc($res))) {
            $idst = (int)$row['idst'];
            $newUserid = $this->movedUserid((string)$row['userid'], $orgCode);
            $out['users'][] = [
                'idst' => $idst,
                'name' => trim($row['firstname'] . ' ' . $row['lastname']),
                'email' => (string)$row['email'],
                'username' => ltrim((string)$row['userid'], '/'),
                'organization' => $row['tenant_id'] ? $this->nodeLabel((int)$row['tenant_id']) : 'Main site',
                'nodes' => $this->userNodeNames($idst),
                'new_username' => ltrim($newUserid, '/'), // with the organization code: that is what changes
                'taken' => $this->useridTaken($newUserid, $idst),
            ];
        }

        return $out;
    }

    /** "/username" or "/OTHERCODE/username" -> "/CODE/username" */
    private function movedUserid(string $userid, string $orgCode): string
    {
        $parts = explode('/', trim($userid, '/'));

        return '/' . $orgCode . '/' . end($parts);
    }

    private function useridTaken(string $userid, int $idst): bool
    {
        $taken = sql_query("SELECT idst FROM core_user WHERE userid = '" . sql_escape_string($userid) . "' AND idst <> " . $idst);

        return $taken && sql_fetch_row($taken);
    }

    /** "[CODE] Name" of an org chart node, as the tree shows it. */
    private function nodeLabel(int $idOrg): string
    {
        $res = sql_query('SELECT code FROM core_org_chart_tree WHERE idOrg = ' . $idOrg);
        $code = $res ? (string)(sql_fetch_row($res)[0] ?? '') : '';

        return ($code !== '' ? '[' . $code . '] ' : '') . self::displayName(strip_tags((string)$this->getFolderTranslation($idOrg, Lang::get())));
    }

    /** The org chart nodes the user is assigned to, as labels. */
    private function userNodeNames(int $idst): array
    {
        $names = [];
        $res = sql_query('SELECT t.idOrg FROM core_group_members gm JOIN core_org_chart_tree t ON t.idst_oc = gm.idst'
            . ' WHERE gm.idstMember = ' . $idst . ' AND t.idOrg <> 0 ORDER BY t.iLeft');
        while ($res && ($row = sql_fetch_row($res))) {
            $names[] = $this->nodeLabel((int)$row[0]);
        }

        return $names;
    }

    /** Same tenant admin setup as a 1Gov sign-in (OneGovAuthService::importUser): node, groups and admin profile on the tenant. */
    private function makeTenantAdmin(int $idst, string $userid, int $tenantOrg): void
    {
        $acl = \Tangerine365\lib\Tangerine365::getAclManager();
        $org = sql_fetch_assoc(sql_query('SELECT path, code FROM core_org_chart_tree WHERE idOrg = ' . $tenantOrg)) ?: [];
        $setup = TenantHelper::setupAdminProfile($acl, $idst, [
            'orgchart' => $org['path'] ?? '',
            'reg_code' => $org['code'] ?? '',
            'reg_code_type' => 'tree_man',
            'language' => Lang::get(),
        ]);
        $assign = !empty($setup['success']) ? TenantHelper::assignAdminProfile($userid, '', $tenantOrg, $idst) : $setup;
        if (empty($assign['success'])) {
            error_log('Moved user ' . $idst . ' not set up as tenant admin of ' . $tenantOrg . ': ' . ($assign['message'] ?? ''));
        }
    }

    public function searchUsersByUserid($query, $limit = false, $filter = false)
    {
        if ((int)$limit <= 0) {
            $limit = Tangerine365\lib\Get::sett('visuItem', 25);
        }
        $output = [];
        $tenant_query = getTenantQuery('%lms_report_filter');

        $_qfilter = '';
        if ($filter) {
            $ulevel = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId();
            if ($ulevel != ADMIN_GROUP_GODADMIN) {
                require_once _base_ . '/lib/lib.preference.php';
                $adminManager = new AdminPreference();
                //$admin_tree = $adminManager->getAdminTree(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());
                $admin_users = $adminManager->getAdminUsers(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST()); //$this->aclManager->getAllUsersFromIdst($admin_tree);
                $_qfilter .= ' AND idst IN (' . implode(',', $admin_users) . ') ';
            }
        }

        $query = 'SELECT idst, userid, firstname, lastname, email FROM %adm_user '
            . " WHERE userid LIKE '%" . $query . "%' " . $_qfilter . $tenant_query . ' ORDER BY userid '
            . ((int)$limit > 0 ? ' LIMIT 0, ' . (int)$limit : '');
        $res = sql_query($query);
        if ($res) {
            while ($obj = $this->db->fetch_obj($res)) {
                $output[] = $obj;
            }
        }

        return $output;
    }

    public function randomPassword($idst)
    {
        $new_password = $this->aclManager->random_password();
        $userid = $this->aclManager->getUserid($idst, false);
        if ($this->changePassword($idst, $new_password)) {
            $permission_godadmin = $this->aclManager->getGroupST(ADMIN_GROUP_GODADMIN);
            $permission_admin = $this->aclManager->getGroupST(ADMIN_GROUP_ADMIN);

            $adminRecipients = $this->aclManager->getGroupAllUser($permission_godadmin);
            $adminRecipients = array_merge($adminRecipients, $this->aclManager->getGroupAllUser($permission_admin));

            $reg_code = null;
            $uma = new UsermanagementAdm();
            if ($nodes = $uma->getUserFolders($userid)) {
                $idst_oc = array_keys($nodes)[0];

                if ($query = sql_query("SELECT idOrg FROM %adm_org_chart_tree WHERE idst_oc = $idst_oc LIMIT 1")) {
                    $reg_code = sql_fetch_object($query)->idOrg;
                }
            }

            $array_subst = [
                '[url]' => Tangerine365\lib\Get::site_url(),
                '[userid]' => $this->aclManager->getUserid($userid),
                '[dynamic_link]' => getCurrentDomain($reg_code) ?: Tangerine365\lib\Get::site_url(),
                '[password]' => $new_password,
            ];

            require_once _base_ . '/lib/lib.eventmanager.php';
            $msg_composer = new EventMessageComposer();

            $msg_composer->setSubjectLangText('email', '_MODIFIED_USER_SBJ', false);
            $msg_composer->setBodyLangText('email', '_MODIFIED_USER_TEXT', $array_subst);

            $msg_composer->setBodyLangText('sms', '_MODIFIED_USER_TEXT_SMS', $array_subst);
            if (!empty($new_password)) {
                $msg_composer->setBodyLangText('email', '_PASSWORD_CHANGED', ['[password]' => $new_password]);
                $msg_composer->setBodyLangText('sms', '_PASSWORD_CHANGED_SMS', ['[password]' => $new_password]);
            }

            createNewAlert(
                'UserMod',
                'directory',
                'edit',
                '1',
                'User ' . $userid . ' was modified',
                [$userid],
                $msg_composer
            );

            $uinfo = \Tangerine365\lib\Tangerine365::getAclManager()->getUser(false, $userid);

            $array_subst = [
                '[url]' => Tangerine365\lib\Get::site_url(),
                '[dynamic_link]' => getCurrentDomain($reg_code) ?: Tangerine365\lib\Get::site_url(),
                '[firstname]' => $uinfo[ACL_INFO_FIRSTNAME],
                '[lastname]' => $uinfo[ACL_INFO_LASTNAME],
                '[username]' => $userid,
            ];

            // message to user that is odified
            $msg_composer = new EventMessageComposer();

            $msg_composer->setSubjectLangText('email', '_EVENT_MOD_USER_SBJ', false);
            $msg_composer->setBodyLangText('email', '_EVENT_MOD_USER_TEXT', $array_subst);

            $msg_composer->setBodyLangText('sms', '_EVENT_MOD_USER_TEXT_SMS', $array_subst);

            createNewAlert(
                'UserModSuperAdmin',
                'directory',
                'edit',
                '1',
                'User ' . $userid . ' was modified',
                $adminRecipients,
                $msg_composer
            );

            return true;
        }

        return false;
    }

    /**
     * Enterprise only: LDAP is switched on per tenant on cloud instances, so clearing passwords across tenants could
     * lock out those that have it off.
     */
    public function canClearLdapPasswords(): bool
    {
        return isBaseSuperAdmin() && !isCloudInstance() && Tangerine365\lib\Get::sett('ldap_used') == 'on';
    }

    private function ldapLocalPasswordWhere(): string
    {
        return " WHERE is_ldap = 1 AND LEFT(pass, 1) <> '!'"; // see Tangerine365ACLManager::noLocalPassword()
    }

    /** LDAP users who still have a local password. */
    public function countLdapLocalPasswords(): int
    {
        $row = sql_fetch_assoc(sql_query('SELECT COUNT(*) AS n FROM core_user' . $this->ldapLocalPasswordWhere()));

        return (int) ($row['n'] ?? 0);
    }

    /** @return int|false users changed, false when the update failed */
    public function clearLdapLocalPasswords()
    {
        $ok = sql_query("UPDATE core_user SET pass = '" . Tangerine365ACLManager::noLocalPassword() . "'" . $this->ldapLocalPasswordWhere());

        return $ok ? (int) sql_affected_rows() : false;
    }

    public function changePassword($idst, $new_password, $force_changepwd = 0)
    {
        if ($idst <= 0 || $new_password == '') {
            return false;
        }
        $query = "UPDATE %adm_user SET pass='" . $this->aclManager->encrypt($new_password) . "', force_change = '" . (int)$force_changepwd . "' WHERE idst=" . (int)$idst;
        $res = sql_query($query);

        // raw update outside Tangerine365ACLManager::updateUser(), which audits other password changes
        if ($res) {
            $auditUser = \Tangerine365\lib\Audit\AuditLog::user($idst);
            \Tangerine365\lib\Audit\AuditLog::record('User Password Reset', [
                'summary' => 'Password set by an administrator',
                'event_type' => 'user.password_reset',
                'category' => 'security',
                'resource' => $auditUser,
                'context' => ['Force Change At Next Login' => $force_changepwd ? 'Yes' : 'No'],
            ]);
        }

        return $res ? true : false; //TO DO: check affected rows
    }

    public function checkUserRequestedFields($user_idst = false)
    {
        require_once _adm_ . '/lib/lib.field.php';
        $fl = new FieldList();

        return $fl->checkUserMandatoryFields((int)$user_idst > 0 ? (int)$user_idst : \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
    }

    public function confirmWaitingUsers($arr_idst)
    {
        require_once _base_ . '/lib/lib.preference.php';
        require_once _base_ . '/lib/lib.platform.php';
        require_once _base_ . '/lib/lib.eventmanager.php';

        if (is_numeric($arr_idst)) {
            $arr_idst = [$arr_idst];
        } //handle single user case
        if (!is_array($arr_idst)) {
            return false;
        } //invalid user data
        if (count($arr_idst) <= 0) {
            return true;
        } //0 users operation: always "successfull"

        $idst_usergroup = $this->aclManager->getGroupST($this->aclManager->relativeId(ADMIN_GROUP_USER));
        $idst_oc = $this->aclManager->getGroupST('oc_0');
        $idst_ocd = $this->aclManager->getGroupST('ocd_0');
        $uinfo = $this->aclManager->getTempUsers($arr_idst, false);
        $approved = [];

        foreach ($arr_idst as $idst) {
            $res = $this->aclManager->registerUser(
                sanitizeData($uinfo[$idst]['userid']),
                sanitizeData($uinfo[$idst]['firstname']),
                sanitizeData($uinfo[$idst]['lastname']),
                $uinfo[$idst]['pass'],
                sanitizeData($uinfo[$idst]['email']),
                '',
                '',
                true,
                $idst
            );
            if ($res) {
                $approved[] = $idst;
                $this->aclManager->addToGroup($idst_usergroup, $idst);
                $this->aclManager->addToGroup($idst_oc, $idst);
                $this->aclManager->addToGroup($idst_ocd, $idst);
                if ($uinfo[$idst]['create_by_admin'] != 0) {
                    $pref = new UserPreferences($uinfo[$idst]['create_by_admin']);
                    if ($pref->getAdminPreference('admin_rules.limit_user_insert') == 'on') {
                        $max_insert = $pref->getAdminPreference('admin_rules.max_user_insert');
                        $pref->setPreference('admin_rules.max_user_insert', $max_insert - 1);
                    }
                }
                //$this->aclManager->deleteTempUser( $idst , false, false, false );
            }
        }

        $this->aclManager->deleteTempUsers($approved);

        if (!empty($approved)) {
            \Tangerine365\lib\Audit\AuditLog::record('Pending Users Approval', [
                'summary' => 'Pending user registrations approved',
                'event_type' => 'user.registration_approved',
                'category' => 'user',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('user', null, 'Pending registrations', ['label' => 'Users']),
                'related' => \Tangerine365\lib\Audit\AuditLog::users(array_map('intval', $approved)),
                'related_total' => count($approved),
                'related_label' => 'Approved Users',
            ]);

            $pl_man = &PlatformManager::createInstance();
            $array_subst = ['[url]' => Tangerine365\lib\Get::site_url()]; //$GLOBALS[$pl_man->getHomePlatform()]['url']);
            $msg_composer2 = new EventMessageComposer();
            $msg_composer2->setSubjectLangText('email', '_REGISTERED_USER_SBJ', false);
            $msg_composer2->setBodyLangText('email', '_APPROVED_USER_TEXT', $array_subst);
            $msg_composer2->setBodyLangText('sms', '_APPROVED_USER_TEXT_SMS', $array_subst);
            createNewAlert('UserApproved', 'directory', 'edit', '1', 'Users approved', $approved, $msg_composer2, true);
        }

        //TO DO: more specific error messages, check if count($approved) == count($arr_idst)
        return count($approved) > 0;
    }

    public function deleteWaitingUsers($arr_idst)
    {
        $auditInfo = [];
        try {
            $auditInfo = (array) $this->aclManager->getTempUsers(is_array($arr_idst) ? $arr_idst : [$arr_idst], false);
        } catch (\Throwable $e) {
            $auditInfo = [];
        }
        $result = $this->aclManager->deleteTempUsers($arr_idst);

        if ($result && !empty($arr_idst)) {
            $ids = is_array($arr_idst) ? $arr_idst : [$arr_idst];
            $usernames = [];
            foreach ($ids as $idst) {
                $usernames[] = isset($auditInfo[$idst]['userid']) ? $this->aclManager->relativeId($auditInfo[$idst]['userid']) : '';
            }
            \Tangerine365\lib\Audit\AuditLog::record('Pending Users Rejection', [
                'summary' => 'Pending user registrations deleted',
                'event_type' => 'user.registration_rejected',
                'category' => 'user',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('user', null, 'Pending registrations', ['label' => 'Users']),
                'related' => \Tangerine365\lib\Audit\AuditLog::users(array_map('intval', $ids), $usernames),
                'related_total' => count($ids),
                'related_label' => 'Deleted Requests',
            ]);
        }

        return $result;
    }

    public function getWaitingUsersIds($filter = false)
    {
        $query = 'SELECT w.idst '
            . ' FROM %adm_user_temp as w LEFT JOIN %adm_user as u ON (w.create_by_admin = u.idst)'
            . ' WHERE w.confirmed > 0 ';

        if ($filter) {
            $query .= " AND (w.userid LIKE '%" . $filter . "%' "
                . " OR w.firstname LIKE '%" . $filter . "%' "
                . " OR w.lastname LIKE '%" . $filter . "%' "
                . " OR w.email LIKE '%" . $filter . "%') ";
        }

        $res = sql_query($query);

        $output = [];
        if ($res) {
            while (list($idst) = $this->db->fetch_row($res)) {
                $output[] = (int)$idst;
            }
        }

        return $output;
    }

    public function getWaitingUsersTotal($filter = false, $userStatus = 'all')
    {
        $userStatusFilter  = $this->getuserStatusFilter($userStatus);
        $query = 'SELECT COUNT(*) '
            . ' FROM %adm_user_temp as w LEFT JOIN %adm_user as u ON (w.create_by_admin = u.idst)'
            . ' WHERE 1 ';
        
        if($userStatus){
            $query .= $userStatusFilter ;
        }else{
            $query .= " AND (w.confirmed > 0 OR  w.confirmed = 0)";
        }

        if ($filter) {
            $query .= " AND (w.userid LIKE '%" . $filter . "%' "
                . " OR w.firstname LIKE '%" . $filter . "%' "
                . " OR w.lastname LIKE '%" . $filter . "%' "
                . " OR w.email LIKE '%" . $filter . "%') ";
        }

        $res = sql_query($query);

        $output = false;
        if ($res) {
            [$total] = $this->db->fetch_row($res);
            $output = (int)$total;
        }

        return $output;
    }

    public function getWaitingUsersList($pagination = [], $filter = false, $userStatus = 'all')
    {
        if (!is_array($pagination)) {
            $pagination = [];
        }

        $startIndex = (isset($pagination['startIndex']) ? $pagination['startIndex'] : 0);
        $results = (isset($pagination['results']) ? $pagination['results'] : Tangerine365\lib\Get::sett('visuItem', 25));
        $userStatusFilter  = $this->getuserStatusFilter($userStatus);
        $dir = 'ASC';
        if (isset($pagination['dir'])) {
            $_pdir = str_replace('yui-dt-', '', strtolower($pagination['dir']));
            switch ($_pdir) {
                case 'asc':
                    $dir = 'ASC';
                    break;
                case 'desc':
                    $dir = 'DESC';
                    break;
                default:
                    $dir = 'ASC';
            }
        }
        $sort = 'w.userid';
        if (isset($pagination['sort'])) {
            switch ($pagination['sort']) {
                case 'firstname':
                    $sort = 'w.lastname ' . $dir . ', w.firstname';
                    break;
                case 'lastname':
                    $sort = 'w.firstname ' . $dir . ', w.lastname';
                    break;
                case 'email':
                    $sort = 'w.email';
                    break;
                case 'confirmed':
                    $sort = 'w.confirmed';
                    break;
                case 'insert_date':
                    $sort = 'insert_date';
                    break;
                case 'insert_by':
                    $sort = 'insert_by';
                    break;
            }
        }

        $query = 'SELECT w.idst, w.userid, w.firstname, w.lastname, w.email, w.confirmed, w.request_on as insert_date, u.userid as inserted_by '
            . ' FROM %adm_user_temp as w LEFT JOIN %adm_user as u ON (w.create_by_admin = u.idst) '
            . ' WHERE 1 ';
        if($userStatus){
            $query .= $userStatusFilter ;
        }else{
            $query .= " AND (w.confirmed > 0 OR  w.confirmed = 0)";
        }

        if ($filter) {
            $query .= " AND (w.userid LIKE '%" . $filter . "%' "
                . " OR w.firstname LIKE '%" . $filter . "%' "
                . " OR w.lastname LIKE '%" . $filter . "%' "
                . " OR w.email LIKE '%" . $filter . "%') ";
        }

        $query .= ' ORDER BY ' . $sort . ' ' . $dir . ' ';
        $query .= 'LIMIT ' . $startIndex . ', ' . $results;

        $res = sql_query($query);

        $output = [];
        if ($res) {
            while ($obj = $this->db->fetch_obj($res)) {
                $output[] = $obj;
            }
        } else {
            return false;
        }

        return $output;
    }

    public function getDeletedUsersTotal($filter = false)
    {
        $query = 'SELECT COUNT(*) '
            . ' FROM %adm_deleted_user as d LEFT JOIN %adm_user as u ON (d.deleted_by = u.idst)';

        if ($filter) {
            $query .= " WHERE (d.userid LIKE '%" . $filter . "%' "
                . " OR d.firstname LIKE '%" . $filter . "%' "
                . " OR d.lastname LIKE '%" . $filter . "%' "
                . " OR d.email LIKE '%" . $filter . "%') ";
        }

        $res = sql_query($query);

        $output = false;
        if ($res) {
            [$total] = $this->db->fetch_row($res);
            $output = $total;
        }

        return $output;
    }

    public function getDeletedUsersList($pagination = [], $filter = false)
    {
        if (!is_array($pagination)) {
            $pagination = [];
        }

        $startIndex = (isset($pagination['startIndex']) ? $pagination['startIndex'] : 0);
        $results = (isset($pagination['results']) ? $pagination['results'] : Tangerine365\lib\Get::sett('visuItem', 25));

        $dir = 'ASC';
        if (isset($pagination['dir'])) {
            $_pdir = str_replace('yui-dt-', '', strtolower($pagination['dir']));
            switch ($_pdir) {
                case 'asc':
                    $dir = 'ASC';
                    break;
                case 'desc':
                    $dir = 'DESC';
                    break;
                default:
                    $dir = 'ASC';
            }
        }

        $sort = 'd.userid';
        if (isset($pagination['sort'])) {
            switch ($pagination['sort']) {
                case 'userid':
                    $sort = 'd.userid';
                    break;
                case 'firstname':
                    $sort = 'd.lastname ' . $dir . ', d.firstname';
                    break;
                case 'lastname':
                    $sort = 'd.firstname ' . $dir . ', d.lastname';
                    break;
                case 'email':
                    $sort = 'd.email';
                    break;
                case 'deletion_date':
                    $sort = 'd.deletion_date';
                    break;
                case 'deleted_by':
                    $sort = 'deleted_by';
                    break;
            }
        }

        $query = 'SELECT d.idst, d.userid, d.firstname, d.lastname, d.email, d.deletion_date, u.userid as deleted_by '
            . ' FROM %adm_deleted_user as d LEFT JOIN %adm_user as u ON (d.deleted_by = u.idst)';

        if ($filter) {
            $query .= " WHERE (d.userid LIKE '%" . $filter . "%' "
                . " OR d.firstname LIKE '%" . $filter . "%' "
                . " OR d.lastname LIKE '%" . $filter . "%' "
                . " OR d.email LIKE '%" . $filter . "%') ";
        }

        $query .= ' ORDER BY ' . $sort . ' ' . $dir . ' ';
        $query .= 'LIMIT ' . $startIndex . ', ' . $results;

        $res = sql_query($query);

        $output = [];
        if ($res) {
            while ($obj = $this->db->fetch_obj($res)) {
                $output[] = $obj;
            }
        } else {
            return false;
        }

        return $output;
    }

    public function getOrgChartDropdownList($idstUser = null)
    {
        $output = [];
        if ($idstUser == null) {
            $output = ['0' => '(' . Lang::t('_ROOT', 'standard') . ')'];
        } else {
            $queryRoot = 'SELECT count(G.idst) FROM %adm_admin_tree T JOIN %adm_group G ON T.idst = G.idst WHERE idstAdmin =' . $idstUser . " AND G.groupid = '/ocd_0'";
            [$control] = $this->db->fetch_row(sql_query($queryRoot));
            if ($control < 0) {
                $output = ['0' => '(' . Lang::t('_ROOT', 'standard') . ')'];
            } elseif ($control == 0 && \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() == ADMIN_GROUP_GODADMIN) { //#3725
                $output = ['0' => '(' . Lang::t('_ROOT', 'standard') . ')'];
            }
        }

        $org_lang = [];
        $query = "SELECT * FROM %adm_org_chart WHERE lang_code = '" . Lang::get() . "'";
        $res = sql_query($query);
        while ($obj = $this->db->fetch_obj($res)) {
            $org_lang[$obj->id_dir] = $obj->translation;
        }

        $query = 'SELECT * FROM %adm_org_chart_tree ORDER BY path';
        if ($idstUser != null) {
            $org_groups = $this->_getAdminOrgTree($idstUser);
            if (!empty($org_groups)) {
                $query = 'SELECT * FROM %adm_org_chart_tree where idOrg in (' . implode(',', $org_groups) . ') ORDER BY path';
            }
        }
        $res = sql_query($query);
        if ($res) {
            while ($obj = $this->db->fetch_obj($res)) {
                $indend = '';
                for ($i = 0; $i < $obj->lev; ++$i) {
                    $indend .= '&nbsp;&nbsp;';
                }
                $output[$obj->idOrg] = $indend . (isset($org_lang[$obj->idOrg]) ? $org_lang[$obj->idOrg] : '');
            }
        }

        return $output;
    }

    public function updateMultipleUsers($users, $info)
    {
        if (is_numeric($users)) {
            $users = [$users];
        }
        if (!is_array($users)) {
            return false;
        }
        if (count($users) <= 0) {
            return true;
        }

        if (is_array($info)) {
            $info = Util::arrayToObject($info);
        }
        if (!is_object($info)) {
            return false;
        }

        $output = true;

        $user_conditions = [];

        if (property_exists($info, 'firstname')) {
            $user_conditions[] = " firstname='" . $info->firstname . "' ";
        }
        if (property_exists($info, 'lastname')) {
            $user_conditions[] = " lastname='" . $info->lastname . "' ";
        }
        if (property_exists($info, 'email')) {
            $user_conditions[] = " email='" . $info->email . "' ";
        }
        if (property_exists($info, 'password')) {
            $user_conditions[] = "pass='" . $this->aclManager->encrypt($info->password) . "' ";
        }
        if (property_exists($info, 'force_change')) {
            $user_conditions[] = 'force_change=' . ($info->force_change ? '1' : '0');
        }

        //set level
        if (property_exists($info, 'level')) {
            //filter level property to get a valid value
            switch ($info->level) {
                case ADMIN_GROUP_ADMIN:
                    $level = ADMIN_GROUP_ADMIN;
                    break;
                case ADMIN_GROUP_GODADMIN:
                    $level = ADMIN_GROUP_GODADMIN;
                    break;
                case ADMIN_GROUP_USER:
                    $level = ADMIN_GROUP_USER;
                    break;
                default:
                    $level = false;
                    break;
            }

            if ($level) {
                $arr_levels_id = $this->aclManager->getAdminLevels();
                $arr_levels_idst = array_values($arr_levels_id);

                //remove users to old level groups
                foreach ($arr_levels_id as $level_groupid => $level_idst) {
                    $this->aclManager->removeFromGroup($level_idst, $users);
                }

                //subscribe users to level group
                $this->aclManager->addToGroup($arr_levels_id[$level], $users);
                if ($level === ADMIN_GROUP_ADMIN) {
                    $adminManager = new AdminmanagerAdm();
                    foreach ((array) $users as $idstUser) {
                        $adminManager->assignDefaultAdminProfile($idstUser);
                    }
                }
            }
        }

        $fields = property_exists($info, '__fields') ? $info->__fields : false;
        $preferences = property_exists($info, '__preferences') ? $info->__preferences : false;

        $output = true;

        //TO DO : start transaction ...

        if (!empty($user_conditions)) {
            $query = 'UPDATE %adm_user SET ' . implode(',', $user_conditions) . ' '
                . ' WHERE idst IN (' . implode(',', $users) . ')';
            $res = sql_query($query);
            if (!$res) {
                $output = false;
            }
        }

        if (!empty($fields)) {
            require_once _adm_ . '/lib/lib.field.php';
            $fman = new FieldList();
            $res = $fman->storeDirectFieldsForUsers($users, $fields);
            if (!$res) {
                $output = false;
            }
        }

        if (!empty($preferences)) {
        }

        //TO DO : end transaction ...

        return $output;
    }

    public function getUserFolders($id_user, $language = false)
    {
        if (!$language) {
            $language = Lang::get();
        }

        $output = [];

        $groups = [];
        $query = 'SELECT g.idst, g.groupid FROM %adm_group_members AS gm JOIN %adm_group AS g '
            . " ON (gm.idst = g.idst AND g.hidden = 'true' AND g.groupid LIKE '/oc\_%') "
            . ' WHERE gm.idstMember = ' . (int)$id_user . ' ';
        $res = sql_query($query);
        if ($res && $this->db->num_rows($res) > 0) {
            while (list($idst, $groupid) = $this->db->fetch_row($res)) {
                $groups[$idst] = $this->aclManager->relativeId($groupid);
            }
        }

        //extract entire tree folders with translation
        $folders = [];
        $trans = [];
        $query = 'SELECT * FROM %adm_org_chart_tree AS ot JOIN %adm_org_chart AS o '
            . " ON (ot.idOrg = o.id_dir AND o.lang_code = '" . $language . "') ORDER BY ot.path";
        $res = sql_query($query);
        if ($res && $this->db->num_rows($res) > 0) {
            while ($obj = $this->db->fetch_obj($res)) {
                $str_path = str_replace('/root/', '', $obj->path);
                $folders[$obj->idst_oc] = $str_path;
                $trans['/' . $str_path] = $obj->translation;
            }

            foreach ($groups as $idst => $groupid) {
                if (array_key_exists($idst, $folders)) {
                    $arr_path = explode('/', $folders[$idst]);
                    $str_path = '';
                    $arr_output = [];
                    foreach ($arr_path as $index) {
                        $str_path .= '/' . $index;
                        $arr_output[] = $trans[$str_path];
                    }
                    $output[$idst] = implode('/', $arr_output);
                }
            }
        }

        return $output;
    }

    public function getUserGroups($id_user)
    {
        $output = [];

        $groups = [];
        $query = 'SELECT g.idst, g.groupid FROM %adm_group_members AS gm JOIN %adm_group AS g '
            . " ON (gm.idst = g.idst AND g.hidden = 'false' AND g.type <> 'course') "
            . ' WHERE idstMember = ' . (int)$id_user . ' ';
        $res = sql_query($query);
        if ($res && $this->db->num_rows($res) > 0) {
            while (list($id_group, $group_name) = $this->db->fetch_row($res)) {
                $output[$id_group] = $this->aclManager->relativeId($group_name);
            }
        }

        return $output;
    }

    /**
     * Return the idst of the public admin first orgchart folder.
     *
     * @param int $id_admin
     *
     * @return int
     */
    public function getAdminFolder($id_admin, $return_org = false)
    {
        $admin_tree = $this->getAdminTree($id_admin);

        $output = 0;
        if (!empty($admin_tree)) {
            $query = 'SELECT oct.idOrg, oct.idst_oc FROM %adm_org_chart_tree AS oct '
                . ' WHERE oct.idst_oc IN (' . implode(',', $admin_tree) . ') OR oct.idst_ocd IN (' . implode(',', $admin_tree) . ') '
                . ' ORDER BY oct.iLeft ASC LIMIT 1';
            $res = sql_query($query);
            if ($res && $this->db->num_rows($res) > 0) {
                [$id_org, $idst_oc] = $this->db->fetch_row($res);
                if ($return_org) {
                    $output = (int)$id_org;
                } else {
                    $output = (int)$idst_oc;
                }
            }
        }

        return $output;
    }

    public function getAdminFolders($id_admin, $return_org = false)
    {
        $admin_tree = $this->getAdminTree($id_admin);

        $output = [];
        if (!empty($admin_tree)) {
            $query = 'SELECT oct.idOrg, oct.idst_oc FROM %adm_org_chart_tree AS oct '
                . ' WHERE oct.idst_oc IN (' . implode(',', $admin_tree) . ') OR oct.idst_ocd IN (' . implode(',', $admin_tree) . ') '
                . ' ORDER BY oct.iLeft ASC';
            $res = sql_query($query);
            foreach ($res as $row) {
                if ($return_org) {
                    $output[] = (int)$row['idOrg'];
                } else {
                    $output[] = (int)$row['idst_oc'];
                }
            }
        }

        return $output;
    }

    public function getAdminTree($id_admin)
    {
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();;
        require_once _base_ . '/lib/lib.preference.php';
        $adminManager = new AdminPreference();
        $admin_tree = $adminManager->getAdminTree($id_admin);
        $admin_tree = $acl_man->getGroupsFromMixedIdst($admin_tree);
        $tmp_admin_tree = [];
        foreach ($admin_tree as $id_group) {
            $tmp_admin_tree = array_merge($tmp_admin_tree, $acl_man->getGroupGDescendants($id_group));
        }
        return $tmp_admin_tree;
    }

    /**
     * Return the users fields and custom fields values, given a set of idsts.
     *
     * @param int|array a list of users idsts
     *
     * @return array extracted values, the idst of the user as key
     */
    public function getCustomFieldValues($users)
    {
        $output = [];

        //validate input
        if (empty($users)) {
            return $output;
        }
        if (is_numeric($users)) {
            $users = [(int)$users];
        }
        if (!is_array($users)) {
            return [];
        }

        $query_std = 'SELECT u.idst, u.email, u.register_date, u.lastenter, u.employee_id, u.department, u.job_role '
            . ' FROM %adm_user AS u '
            . ' WHERE u.idst IN (' . implode(',', $users) . ')';
        $res_std = sql_query($query_std);
        while ($urow = $this->db->fetch_obj($res_std)) {
            $output[$urow->idst] = [
                'email' => $urow->email,
                'register_date' => Format::date($urow->register_date, 'datetime'), //formatting should be placed in the controller
                'lastenter' => Format::date($urow->lastenter, 'datetime'), //formatting should be placed in the controller
                'employee_id' => (string) $urow->employee_id,
                'department' => (string) $urow->department, // from LDAP; the one picked in the profile is used below only when this is empty
                'job_role' => (string) $urow->job_role,
            ];
        }

        $query_department = 'SELECT user_idst, department FROM core_user_profiledetail WHERE user_idst IN (' . implode(',', $users) . ')';
        $res_department = sql_query($query_department);
        while ($drow = $this->db->fetch_obj($res_department)) {
            if (!empty($drow->department) && ($output[$drow->user_idst]['department'] ?? '') === '') {
                $output[$drow->user_idst]['department'] = HelperTool::getItemDesc($drow->department, 'dept');
            }
        }

        //user levels
        $levels_idst = \Tangerine365\lib\Tangerine365::getAclManager()->getAdminLevels();
        $levels_flip = array_flip($levels_idst);

        //retrieve language and level for given users
        $params = [
            'users' => $users,
            'levels_idst' => $levels_idst
        ];
        $query_others = getQuery('UsermanagementAdm', 'getCustomFieldValues', $params);
        $res_others = sql_query($query_others);
        while (list($idst, $value, $type) = $this->db->fetch_row($res_others)) {
            switch ($type) {
                case 'language':
                    $output[(int)$idst]['language'] = $value;
                    break;
                case 'level':
                    $output[(int)$idst]['level'] = $levels_flip[$value];
                    break;
            }
        }

        //fields
        $query_fields = 'SELECT f.id_common, f.type_field, fu.id_user, fu.user_entry ' .
            ' FROM %adm_field_userentry as fu JOIN %adm_field as f ON (fu.id_common=f.id_common) ' .
            ' WHERE id_user IN (' . implode(',', $users) . ') ';
        //." AND fu.id_common IN (".implode(",", $custom_fields).") ";
        $res_fields = sql_query($query_fields);

        $field_sons = false;
        $countries = false;

        //get values to add in the row
        $custom_fields = [];
        while ($frow = $this->db->fetch_obj($res_fields)) {
            if (!in_array($frow->id_common, $custom_fields)) {
                $custom_fields[] = $frow->id_common;
            }

            $field_value = '';
            switch ($frow->type_field) {
                case 'yesno':
                    switch ($frow->user_entry) {
                        case 1:
                            $field_value = Lang::t('_YES', 'field');
                            break;
                        case 2:
                            $field_value = Lang::t('_NO', 'field');
                            break;
                        default:
                            $field_value = '';
                            break;
                    }

                    break;
                case 'dropdown':
                    if ($field_sons === false) {
                        //retrieve translations for dropdowns fields
                        $query_fields_sons = "SELECT idField, id_common_son, translation FROM %adm_field_son WHERE lang_code = '" . Lang::get() . "' ORDER BY idField, sequence";
                        $res_fields_sons = sql_query($query_fields_sons);
                        while ($fsrow = $this->db->fetch_obj($res_fields_sons)) {
                            $field_sons[$fsrow->idField][$fsrow->id_common_son] = $fsrow->translation;
                        }
                    }
                    if (isset($field_sons[$frow->id_common][$frow->user_entry])) {
                        $field_value = $field_sons[$frow->id_common][$frow->user_entry];
                    }

                    break;
                case 'date':
                    $field_value = Format::date(substr($frow->user_entry, 0, 10), 'date');

                    break;
                case 'copy':
                    if ($field_sons === false) {
                        //retrieve translations for dropdowns fields
                        $query_fields_sons = "SELECT idField, id_common_son, translation FROM %adm_field_son WHERE lang_code = '" . Lang::get() . "' ORDER BY idField, sequence";
                        $res_fields_sons = sql_query($query_fields_sons);
                        $field_sons = [];
                        while ($fsrow = $this->db->fetch_obj($res_fields_sons)) {
                            $field_sons[$fsrow->idField][$fsrow->id_common_son] = $fsrow->translation;
                        }
                    }
                    if (isset($field_sons[$frow->copy_of][$frow->user_entry])) {
                        $field_value = $field_sons[$frow->copy_of][$frow->user_entry];
                    } else {
                        $field_value = '';
                    }

                    break;
                case 'country':
                    if ($countries === false) {
                        //retrieve countries names
                        $query_countries = 'SELECT id_country, name_country FROM %adm_country ORDER BY name_country';
                        $res_countries = sql_query($query_countries);
                        $countries = [];
                        while ($crow = $this->db->fetch_obj($res_countries)) {
                            $countries[$crow->id_country] = $crow->name_country;
                        }
                    }
                    if (isset($countries[$frow->user_entry])) {
                        $field_value = $countries[$frow->user_entry];
                    } else {
                        $field_value = '';
                    }

                    break;
                default:
                    $field_value = $frow->user_entry;
                    break;
            }
            $output[(int)$frow->id_user][(int)$frow->id_common] = $field_value; //$frow->user_entry;
        }

        return $output;
    }

    public function checkUserid($userid)
    {
        $query = 'SELECT COUNT(*)'
            . ' FROM %adm_user'
            . " WHERE userid like '" . ($userid[0] === '/' ? '' : '/') . $userid . "'";
        [$control] = $this->db->fetch_row(sql_query($query));
        if ($control > 0) {
            return false;
        }

        return true;
    }

    //LRZ ************
    // return vett of custom field for ORG-CHART
    public function getCustomFieldOrg($nodeid)
    {
        $query = "select %adm_customfield_lang.id_field, translation, type_field
                from %adm_customfield_lang, %adm_customfield
                where %adm_customfield_lang.id_field = %adm_customfield.id_field  and
                 %adm_customfield_lang.lang_code = '" . Lang::get() . "' and area_code='ORG_CHART'";
        $rs = sql_query($query) or
            errorCommunication('getCustomFieldOrg');
        $result = [];
        while (list($id_field, $translation, $type_field) = sql_fetch_row($rs)) {
            $arr = [
                'id_field' => $id_field,
                'translation' => $translation,
                'type_field' => $type_field,
            ];
            $result[$id_field] = $arr;
        }

        return $result;
    }

    public function getLO_Custom_Value_Array($id_field)
    {
        $query = 'select %adm_customfield_son_lang.id_field_son ,  translation from
            %adm_customfield_son_lang  , %adm_customfield_son
            where %adm_customfield_son_lang.id_field_son=%adm_customfield_son.id_field_son and id_field=' . $id_field . ' order by sequence ';
        $rs = sql_query($query) or
            errorCommunication('getLO_Custom_Value_Array');
        $result = [];
        while (list($id_field_son, $translation) = sql_fetch_row($rs)) {
            $result[$id_field_son] = $translation;
        }

        return $result;
    }

    private function countCustomForItem($idOrg, $id_field)
    {
        $query = 'select * from %adm_customfield_entry where id_obj=' . $idOrg . ' and id_field=' . $id_field;
        $rs = sql_query($query) or
            errorCommunication('countCustomForItem');
        if (sql_num_rows($rs) > 0) {
            return true;
        } else {
            return false;
        }
    }

    // UPDATE or ADD a ORG-CHART CUSTOM FIELD VALUE
    public function addCustomFieldValue($idOrg, $id_field, $value)
    {
        // controlla se esiste il record, se esiste aggiorna altrimenti aggiungi
        $res = $this->countCustomForItem($idOrg, $id_field);
        if ($res) {
            //aggiornamento
            $query = "UPDATE %adm_customfield_entry set obj_entry='" . $value . "' where id_obj=" . $idOrg . " and id_field='" . $id_field . "'";
            sql_query($query);
        } else {
            //inserimento
            $query = 'INSERT INTO %adm_customfield_entry '
                . '( id_field, id_obj, obj_entry)'
                . ' VALUES '
                . "( '" . ($id_field) . "' ," . intval($idOrg) . " , '" . $value . "')";
            sql_query($query);
        }

        return $res;
    }

    // get custom for lo_org
    public function getCustomOrg()
    {
        $query = "select id_field from %adm_customfield where area_code = 'ORG_CHART'";
        $rs = sql_query($query) or
            errorCommunication('getCustomOrg');
        $result = [];
        while (list($id_field, $translation) = sql_fetch_row($rs)) {
            $result[$id_field] = $id_field;
        }

        return $result;
    }

    public function getValueCustom($idOrg, $idField)
    {
        $query = 'SELECT obj_entry FROM %adm_customfield_entry '
            . "WHERE id_field = '" . $idField . "'"
            . '  AND id_obj = ' . $idOrg;
        $rs = sql_query($query) or
            errorCommunication('getValueCustom');
        if (sql_num_rows($rs) == 1) {
            [$obj_entry] = sql_fetch_row($rs);

            return $obj_entry;
        } else {
            return '';
        }
    }

    /**
     *   Returns only custom fields values, given single user.
     *
     * @param int|array a list of users idsts
     *
     * @return array extracted values, the idst of the user as key
     */
    public function getCustomFieldUserValues($user)
    {
        $output = [];
        $currentLanguage = Lang::get();

        if (is_null($user)) {
            return $output;
        }
        $query = 'select idField, user_entry, type_field from
                    %adm_field JOIN %adm_field_userentry ON core_field.id_common = core_field_userentry.id_common where
                    id_user =' . $user . " and lang_code='" . $currentLanguage . "' order by idField";

        $res = sql_query($query);

        foreach ($res as $row) {

            $id_field = $row['idField'];
            $user_entry = $row['user_entry'];
            $type_field = $row['type_field'];
            if ($type_field == 'dropdown') {
                $q = sprintf("SELECT translation FROM %%adm_field_son WHERE idField = %s AND id_common_son = %s AND lang_code = '%s'", $id_field, $user_entry, $currentLanguage);
                $res = sql_query($q);
                [$translation] = sql_fetch_row($q);
                $output[$id_field] = $translation;
            } else {
                $output[$id_field] = $user_entry;
            }
        }

        return $output;
    }


    public function getAccessList($resourceId): array
    {

        return  $this->getFolderUsers($resourceId);
    }

    public function setAccessList($resourceId, array $selection): bool
    {

        return $this->assignUsers($resourceId, $selection);
    }


    public function getIncompleteProfileUsersIds($filter = '', $requiredFields = [])
    {
        $output = [];
        $whereClause = '';
        $excludeClause = '';

        // Define the required profile elements
        $nullableTextFields = [];
        if (empty($requiredFields)) {
            // Get all column names from core_user_profiledetail table
            $sqlGetColumns = "SELECT COLUMN_NAME, DATA_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = 'core_user_profiledetail'";
            $resultGetColumns = sql_query($sqlGetColumns);
            $requiredFields = array();
            while ($row = $this->db->fetch_assoc($resultGetColumns)) {
                $requiredFields[] = $row['COLUMN_NAME'];
                if (in_array($row['DATA_TYPE'], ['varchar', 'nvarchar', 'text', 'char','longtext'])) {
                    $nullableTextFields[] = $row['COLUMN_NAME'];
                }
            }
        }
        foreach ($requiredFields as $field) {
            if (in_array($field, $nullableTextFields)) {
                $whereClause .= "OR cupd.$field IS NULL OR cupd.$field = '' ";
            } else {
                $whereClause .= "OR cupd.$field IS NULL ";
            }
        }
        $whereClause = ltrim($whereClause, 'OR');
        $excludeClause = " cu.userid NOT IN ('/Anonymous') AND ";

        //get tenant query
        $tenant_query = getTenantQuery('core_user','cu','tenant_id',false);

        $query = "
            SELECT COUNT(*) AS incomplete_profile_count
            FROM core_user cu
            LEFT JOIN core_user_profiledetail cupd ON cu.idst = cupd.user_idst
            WHERE $excludeClause ($whereClause) $tenant_query
        ";

        if ($filter) {
            // Prevent SQL injection by using prepared statements or proper escaping
            $escapedFilter = $this->db->real_escape_string($filter);
            if (($typeSql = $this->userTypeFilterSql($escapedFilter, 'cu')) !== null) {
                        $query .= $typeSql;
            }else{
                $query .= " AND (cu.userid LIKE '%$escapedFilter%' "
                    . " OR cu.firstname LIKE '%$escapedFilter%' "
                    . " OR cu.lastname LIKE '%$escapedFilter%' "
                    . " OR cu.email LIKE '%$escapedFilter%') ";
            }
        }
        $res = sql_query($query);
        if ($res && $this->db->num_rows($res) > 0) {
            while (list($idst) = $this->db->fetch_row($res)) {
                $output[] = (int)$idst;
            }
        }


        return $output;
    }

    public function getIncompleteProfileUsersTotal($filter = '', $requiredFields = [])
    {
        $output = 0;
        $whereClause = '';
        $excludeClause = '';
        $nullableTextFields = [];

        // Define the required profile elements
        if (empty($requiredFields)) {
            // Get all column names from core_user_profiledetail table
            $sqlGetColumns = "SELECT COLUMN_NAME, DATA_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = 'core_user_profiledetail'";
            $resultGetColumns = sql_query($sqlGetColumns);
            $requiredFields = array();
            while ($row = $this->db->fetch_assoc($resultGetColumns)) {
                $requiredFields[] = $row['COLUMN_NAME'];
                if (in_array($row['DATA_TYPE'], ['varchar', 'nvarchar', 'text', 'char','longtext'])) {
                    $nullableTextFields[] = $row['COLUMN_NAME'];
                }
            }
        }

        foreach ($requiredFields as $field) {
            if (in_array($field, $nullableTextFields)) {
                $whereClause .= "OR cupd.$field IS NULL OR cupd.$field = '' ";
            } else {
                $whereClause .= "OR cupd.$field IS NULL ";
            }
        }

        $whereClause = ltrim($whereClause, 'OR');
        $excludeClause = " cu.userid NOT IN ('/Anonymous') AND ";

        //get tenant query
        $tenant_query = getTenantQuery('core_user','cu','tenant_id',false);

        $query = "
            SELECT COUNT(*) AS incomplete_profile_count
            FROM core_user cu
            LEFT JOIN core_user_profiledetail cupd ON cu.idst = cupd.user_idst
            WHERE $excludeClause ($whereClause) $tenant_query
        ";

        if ($filter) {
            // Prevent SQL injection by using prepared statements or proper escaping
            $escapedFilter = $this->db->real_escape_string($filter);
            if (($typeSql = $this->userTypeFilterSql($escapedFilter, 'cu')) !== null) {
                        $query .= $typeSql;
            }else{
                $query .= " AND (cu.userid LIKE '%$escapedFilter%' "
                    . " OR cu.firstname LIKE '%$escapedFilter%' "
                    . " OR cu.lastname LIKE '%$escapedFilter%' "
                    . " OR cu.email LIKE '%$escapedFilter%') ";
            }
        }

        $res = sql_query($query);
        if ($res && $this->db->num_rows($res) > 0) {
            $row = $this->db->fetch_assoc($res);
            $output = (int)$row['incomplete_profile_count'];
        }

        return $output;
    }


    public function getIncompleteProfileUsersList($pagination = [], $filter = '', $requiredFields = [])
    {
        if (!is_array($pagination)) {
            $pagination = [];
        }

        $startIndex = (isset($pagination['startIndex']) ? $pagination['startIndex'] : 0);
        $results = (isset($pagination['results']) ? $pagination['results'] : Tangerine365\lib\Get::sett('visuItem', 25));

        $dir = 'ASC';
        if (isset($pagination['dir'])) {
            $_pdir = str_replace('yui-dt-', '', strtolower($pagination['dir']));
            switch ($_pdir) {
                case 'asc':
                    $dir = 'ASC';
                    break;
                case 'desc':
                    $dir = 'DESC';
                    break;
                default:
                    $dir = 'ASC';
            }
        }
        $sort = 'profile_completion';
        if (isset($pagination['sort'])) {
            switch ($pagination['sort']) {
                case 'firstname':
                    $sort = 'cu.lastname ' . $dir . ', cu.firstname';
                    break;
                case 'lastname':
                    $sort = 'cu.firstname ' . $dir . ', cu.lastname';
                    break;
                case 'email':
                    $sort = 'cu.email';
                    break;
                case 'profile_completion':
                    $sort = 'profile_completion';
                    break;
                case 'register_date':
                    $sort = 'cu.register_date';
                    break;
                case 'is_ldap':
                    $sort = $this->userTypeSortSql('cu');
                    break;
            }
        }

        $output = false;
        $whereClause = '';
        $excludeClause = '';
        $nullableTextFields = [];
        // Define the required profile elements
        if (empty($requiredFields)) {
            // Get all column names from core_user_profiledetail table
            $sqlGetColumns = "SELECT COLUMN_NAME, DATA_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = 'core_user_profiledetail'";
            $resultGetColumns = sql_query($sqlGetColumns);
            $requiredFields = array();
            while ($row = $this->db->fetch_assoc($resultGetColumns)) {
                $requiredFields[] = $row['COLUMN_NAME'];
                if (in_array($row['DATA_TYPE'], ['varchar', 'nvarchar', 'text', 'char','longtext'])) {
                    $nullableTextFields[] = $row['COLUMN_NAME'];
                }
            }
        }
        foreach ($requiredFields as $field) {
            if (in_array($field, $nullableTextFields)) {
                $whereClause .= "OR cupd.$field IS NULL OR cupd.$field = '' ";
            } else {
                $whereClause .= "OR cupd.$field IS NULL ";
            }
        }
        $whereClause = ltrim($whereClause, 'OR');
        $excludeClause = " cu.userid NOT IN ('/Anonymous') AND ";

        $profileCompletionExpression = '';
        if (!empty($requiredFields)) {
            $totalRequiredFields = count($requiredFields);
            $nonEmptyFields = '';
            foreach ($requiredFields as $field) {
                if (in_array($field, $nullableTextFields)) {
                    $nonEmptyFields .= "CAST(SUM(CASE WHEN cupd.$field IS NOT NULL AND cupd.$field <> '' THEN 1 ELSE 0 END) AS DECIMAL(10, 2)) + ";
                } else {
                    $nonEmptyFields .= "CAST(SUM(CASE WHEN cupd.$field IS NOT NULL THEN 1 ELSE 0 END) AS DECIMAL(10, 2)) + ";
                }
            }
            $nonEmptyFields = rtrim($nonEmptyFields, ' + '); // Remove trailing '+'
            $profileCompletionExpression = "CAST((($nonEmptyFields) / $totalRequiredFields * 100) AS DECIMAL(10,2)) AS profile_completion";
        } else {
            // Handle case where no required fields are specified
            $profileCompletionExpression = '0 AS profile_completion';
        }

        //get tenant query
        $tenant_query = getTenantQuery('core_user','cu','tenant_id',false);

        $query = "
            SELECT cu.idst, cu.userid, cu.firstname, cu.lastname, cu.email, cu.register_date, cu.is_ldap{$this->userTypeColumn('cu')}, $profileCompletionExpression
            FROM core_user cu
            LEFT JOIN core_user_profiledetail cupd ON cu.idst = cupd.user_idst
            WHERE $excludeClause ($whereClause) $tenant_query
        ";

        if ($filter) {
            // Prevent SQL injection by using prepared statements or proper escaping
            $escapedFilter = $this->db->real_escape_string($filter);
             if (($typeSql = $this->userTypeFilterSql($escapedFilter, 'cu')) !== null) {
                        $query .= $typeSql;
            }else{
                $query .= " AND (cu.userid LIKE '%$escapedFilter%' "
                    . " OR cu.firstname LIKE '%$escapedFilter%' "
                    . " OR cu.lastname LIKE '%$escapedFilter%' "
                    . " OR cu.email LIKE '%$escapedFilter%') ";
            }
        }
        $query .= "GROUP BY cu.idst, cu.userid, cu.firstname, cu.lastname, cu.email, cu.register_date ";
        $query .= " ORDER BY " . $sort . " " . $dir . " ";
        $query .= "LIMIT " . $startIndex . ", " . $results;

        $res = sql_query($query);

        $output = [];
        if ($res) {
            while ($obj = $this->db->fetch_obj($res)) {
                $output[$obj->idst] = $obj;
                $output[$obj->idst]->profile_completion = ($obj->profile_completion === ".00" ? "0.00" : $obj->profile_completion);
            }
        } else {
            return false;
        }

        return $output;
    }

    public function remindIncompleteProfileUsers($arr_idst)
    {
        require_once _base_ . '/lib/lib.preference.php';
        require_once _base_ . '/lib/lib.platform.php';
        require_once _base_ . '/lib/lib.eventmanager.php';

        if (is_numeric($arr_idst)) {
            $arr_idst = [$arr_idst];
        } //handle single user case
        if (!is_array($arr_idst)) {
            return false;
        } //invalid user data
        if (count($arr_idst) <= 0) {
            return true;
        } //0 users operation: always "successfull"
        $uinfo = $this->aclManager->getUsers($arr_idst, false);
        $reminded = [];
        // var_dump($uinfo);
        $templateCode = "INCOMPLETE_PROFILE_REMINDER";
        $mailTemplateHandler = new MailTemplateHandler();
        $templateDet = $mailTemplateHandler->getTemplate($templateCode);
        $tmpbody = '';
        $subject = 'INCOMPLETE PROFILE REMINDER';
        $sender = null;
        if (!empty($templateDet)) {
            $tmpbody = $templateDet['body'];
            $subject =  $templateDet['subject'];
        }
        foreach ($arr_idst as $idst) {
            $body = $tmpbody;
            $recipients = [];
            if (isset($uinfo[$idst])) {
                $bodyElArray = [
                    'userid' =>  $this->aclManager->relativeId($uinfo[$idst]['userid']),
                    'firstname' => $uinfo[$idst]['firstname'],
                    'lastname' => $uinfo[$idst]['lastname'],
                    'email' => $uinfo[$idst]['email'],
                    'dynamic_link' => Tangerine365\lib\Get::site_url() . _folder_adm_ . '/index.php?r=lms/profile/show&ap=mod_profiledetail',
                    'url' => Tangerine365\lib\Get::site_url() . _folder_adm_ . '/index.php?r=lms/profile/show&ap=mod_profiledetail'
                ];
                $body = HelperTool::shortCodeReplacer($body, $bodyElArray);
                $recipients[$idst] = $uinfo[$idst]['email'];

                $result = $this->mailer->SendMail($recipients, $subject, $body, $sender);
                //var_dump($result,$recipients);
                if ($result[$recipients[$idst]]) {
                    $reminded[] = $idst;
                }
            }
        }

        //TO DO: more specific error messages, check if count($reminded) == count($arr_idst)
        return count($reminded) > 0;
    }

    public function restoreDeletedUsers($arr_idst)
    {
        require_once _base_ . '/lib/lib.preference.php';
        require_once _base_ . '/lib/lib.platform.php';
        require_once _base_ . '/lib/lib.eventmanager.php';

        if (!is_array($arr_idst)) {
            $arr_idst = is_numeric($arr_idst) ? [$arr_idst] : [];
        }

        if (empty($arr_idst)) {
            return true; // No users to restore
        }

        $idList = implode(',', $arr_idst);
        $restored = [];
        $userExtraInfo = [];

        $query = "SELECT * FROM core_deleted_user
                  WHERE idst IN ($idList)
                  AND idst NOT IN (SELECT idst FROM core_user WHERE idst IN ($idList))";
        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            while ($user = sql_fetch_assoc($res)) {
                $restored[] = $user['idst'];

                $extraInfo = unserialize($user['extra_info']);
                $userExtraInfo[$user['idst']] = $extraInfo;
                $user_level = !empty($user['level']) ? (int)$user['level'] : "null";
                $insertQuery = "INSERT INTO core_user (idst, userid, firstname, lastname, pass, email, avatar, signature, level, lastenter, valid, pwd_expire_at, register_date, created_at, updated_at)
                                VALUES ('{$user['idst']}', '{$user['userid']}', '{$user['firstname']}', '{$user['lastname']}', '{$user['pass']}',
                                        '{$user['email']}', '{$user['avatar']}', '{$user['signature']}', '{$user_level}', '{$user['lastenter']}',
                                        '{$user['valid']}', '{$user['pwd_expire_at']}', '{$user['register_date']}', '{$user['created_at']}', '{$user['updated_at']}')";
                sql_query($insertQuery);
                if (!empty($user['tenant_id']) && sql_column_exists('core_user', 'tenant_id')) {
                    sql_query('UPDATE core_user SET tenant_id = ' . (int) $user['tenant_id'] . ' WHERE idst = ' . (int) $user['idst']);
                }
            }
        }

        if (!empty($restored)) {
            $restoredList = implode(',', $restored);

            $courseQuery = "SELECT * FROM learning_courseuser_deleted
                WHERE idUser IN ($restoredList)
                AND idCourse NOT IN (SELECT idCourse FROM learning_courseuser WHERE idUser IN ($restoredList))
                AND idCourse IN (SELECT idCourse FROM learning_course)";

            $resp = sql_query($courseQuery);

            if ($resp && sql_num_rows($resp) > 0) {
                $courseInsertValues = [];

                while ($row = sql_fetch_assoc($resp)) {
                    $courseInsertValues[] = "('{$row['idUser']}', '{$row['idCourse']}', '{$row['edition_id']}', '{$row['level']}', '{$row['date_inscr']}',
                                              '{$row['date_first_access']}', '{$row['date_complete']}', '{$row['status']}', '{$row['waiting']}', '{$row['subscribed_by']}',
                                              '{$row['rule_log']}', '{$row['score_given']}', '{$row['imported_from_connection']}', '{$row['absent']}', '{$row['cancelled_by']}',
                                              '{$row['new_forum_post']}', '{$row['date_begin_validity']}', '{$row['date_expire_validity']}', '{$row['requesting_unsubscribe']}',
                                              '{$row['requesting_unsubscribe_date']}', '{$row['created_at']}', '{$row['updated_at']}')";
                }

                if (!empty($courseInsertValues)) {
                    $courseInsertQuery = "INSERT INTO learning_courseuser
                        (idUser, idCourse, edition_id, level, date_inscr, date_first_access, date_complete, status, waiting, subscribed_by, rule_log, score_given, imported_from_connection, absent, cancelled_by, new_forum_post, date_begin_validity, date_expire_validity, requesting_unsubscribe, requesting_unsubscribe_date, created_at, updated_at)
                        VALUES " . implode(',', $courseInsertValues);

                    sql_query($courseInsertQuery);
                }
            }

            foreach ($userExtraInfo as $idst => $info) {
                if (!empty($info['groups'])) {
                    $groups = $info['groups'];
                    $this->aclManager->addToGroups($groups, $idst);
                }

                if (!empty($info['role'])) {
                    $roles = $info['role'];
                    $this->aclManager->addToRoles($roles, $idst);
                }

                if (!empty($info['course'])) {
                    $courseIds = implode(',', $info['course']);

                    // Find courses missing in both deleted and active course tables
                    $missingCourseQuery = "SELECT valid_courses.idCourse
                       FROM (SELECT idCourse FROM learning_courseuser WHERE idUser = $idst
                             UNION
                             SELECT idCourse FROM learning_courseuser_deleted WHERE idUser = $idst) AS course
                       RIGHT JOIN (SELECT idCourse FROM learning_course WHERE idCourse IN ($courseIds)) AS valid_courses
                       ON course.idCourse = valid_courses.idCourse
                       WHERE course.idCourse IS NULL";

                    $missingCoursesRes = sql_query($missingCourseQuery);
                    if ($missingCoursesRes && sql_num_rows($missingCoursesRes) > 0) {
                        $extraCourseValues = [];

                        while ($row = sql_fetch_assoc($missingCoursesRes)) {
                            $extraCourseValues[] = "('$idst', '{$row['idCourse']}', NOW(), NOW())";
                        }

                        if (!empty($extraCourseValues)) {
                            $extraCourseInsertQuery = "INSERT INTO learning_courseuser (idUser, idCourse, date_inscr, created_at) VALUES " . implode(',', $extraCourseValues);
                            sql_query($extraCourseInsertQuery);
                        }
                    }
                }
            }

            sql_query("DELETE FROM core_deleted_user WHERE idst IN ($restoredList)");
            sql_query("DELETE FROM learning_courseuser_deleted WHERE idUser IN ($restoredList)");

            \Tangerine365\lib\Audit\AuditLog::record('Deleted Users Restore', [
                'summary' => 'Deleted users restored',
                'event_type' => 'user.restored',
                'category' => 'user',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('user', null, 'Restored users', ['label' => 'Users']),
                'related' => \Tangerine365\lib\Audit\AuditLog::users(array_map('intval', $restored)),
                'related_total' => count($restored),
                'related_label' => 'Restored Users',
            ]);
        }

        return count($restored) > 0;
    }
    private function getuserStatusFilter($userStatus)
    {
        switch ($userStatus) {
            case 'online':
                return sprintf(
                    " AND u.%s >= '%s' ",
                    \Tangerine365\lib\Tangerine365User::getOnlineUserField(),
                    \Tangerine365\lib\Tangerine365User::getOnlineUserCutoff()
                );

            case 'inactive':
                return sprintf(
                    " AND u.lastenter < '%s' ",
                    date('Y-m-d', time() - (30 * 86400)) . ' 00:00:00'
                ) . " AND u.userid <> '/Anonymous' ";

            case 'suspended':
                return " AND u.valid = 0 AND u.userid <> '/Anonymous' ";

            case 'waiting':
                return " AND w.confirmed = 1 ";

            case 'new':
                return sprintf(
                    " AND u.register_date > '%s' ",
                    date('Y-m-d', time() - (7 * 86400)) . ' 00:00:00'
                );

            case 'all':
            default:
                return '';
        }
    }

    public function canCreateUser($tenantId)
    {
        if ($tenantId === null) {
            return true;
        }
        $tenantId = (int)$tenantId;       
        $query = "SELECT pur.max_users
                    FROM core_tenant_subscriptions ts
                    INNER JOIN core_subscription_package_user_ranges pur
                        ON pur.id = ts.user_range_id
                    WHERE ts.tenant_id = " . $tenantId . "
                    AND ts.status = 'active'
                    LIMIT 1
                ";

        $subscriptionRange = sql_fetch_assoc(sql_query($query));

        if (!$subscriptionRange || $subscriptionRange['max_users'] === null) {
            return true;
        }

        $maxUsers = (int)$subscriptionRange['max_users'];

        $countQuery = "SELECT COUNT(*) AS user_count FROM core_user WHERE tenant_id = " . $tenantId;

        $countData = sql_fetch_assoc(sql_query($countQuery));
        $currentUserCount = (int)($countData['user_count'] ?? 0);

        return $currentUserCount < $maxUsers;
    }
}
