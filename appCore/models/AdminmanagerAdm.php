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

use Tangerine365\lib\Interfaces\Accessible;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

class AdminmanagerAdm extends Model implements Accessible
{
    //TO DO: change these in 'protected' and update the controller
    public $idst_admin_group;

    public $acl_man;
    public $preference;

    protected $model_adminrules;

    public function __construct()
    {
        require_once _base_ . '/lib/lib.preference.php';
        $this->preference = new AdminPreference();

        $this->acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

        $idst = key($this->acl_man->getGroupsIdstFromBasePath('/framework/level/admin'));

        $this->idst_admin_group = $idst;

        $this->model_adminrules = new AdminrulesAdm();
        parent::__construct();
    }

    public function getPerm()
    {
        return [];
    }

    public function getAdminFullname($id_user)
    {
        $user_info = $this->acl_man->getUser($id_user, false);

        if ($user_info[ACL_INFO_FIRSTNAME] !== '' && $user_info[ACL_INFO_LASTNAME] !== '') {
            $res = $user_info[ACL_INFO_FIRSTNAME] . ' ' . $user_info[ACL_INFO_LASTNAME] . ' (' . $this->acl_man->relativeId($user_info[ACL_INFO_USERID]) . ')';
        } elseif ($user_info[ACL_INFO_FIRSTNAME] !== '') {
            $res = $user_info[ACL_INFO_FIRSTNAME] . ' (' . $this->acl_man->relativeId($user_info[ACL_INFO_USERID]) . ')';
        } elseif ($user_info[ACL_INFO_LASTNAME] !== '') {
            $res = $user_info[ACL_INFO_LASTNAME] . ' (' . $this->acl_man->relativeId($user_info[ACL_INFO_USERID]) . ')';
        } else {
            $res = $this->acl_man->relativeId($user_info[ACL_INFO_USERID]);
        }

        return $res;
    }

    public function totalAdmin($filter)
    {
        $array_idst = $this->acl_man->getGroupMembers($this->idst_admin_group);
        if(empty($array_idst)){
            return 0;
        }
        $query_filter = '';
        if ($filter != '') {
            $query_filter .= " AND (u.userid LIKE '%" . $filter . "%' "
                . " OR u.firstname LIKE '%" . $filter . "%' "
                . " OR u.lastname LIKE '%" . $filter . "%')";
        }

        $rules = $this->model_adminrules->getAllRules();

        if (!empty($rules)) {
            $query = 'SELECT COUNT(*) '
                . ' FROM %adm_user AS u LEFT JOIN %adm_group_members AS gm '
                . ' ON u.idst = gm.idstMember AND gm.idst IN (' . implode(',', array_keys($rules)) . ') '
                . ' LEFT JOIN %adm_group AS g ON g.idst = gm.idst '
                . ' WHERE u.idst IN (' . implode(',', $array_idst) . ') ' . $query_filter;
        } else {
            $query = 'SELECT COUNT(*) '
                . ' FROM %adm_user AS u WHERE u.idst IN (' . implode(',', $array_idst) . ') ' . $query_filter;
        }

        $result = sql_query($query);

        $output = false;
        if ($result) {
            list($output) = sql_fetch_row($result);
        }

        return $output;
    }

    public function loadAdmin($start_index, $results, $sort, $dir, $filter)
    {
        $array_idst = $this->acl_man->getGroupMembers($this->idst_admin_group);
        $output = [];

        if (!empty($array_idst)) {
            $query_filter = '';
            if ($filter != '') {
                $query_filter .= " AND (u.userid LIKE '%" . $filter . "%' "
                    . " OR u.firstname LIKE '%" . $filter . "%' "
                    . " OR u.lastname LIKE '%" . $filter . "%')";
            }

            $_dir = (trim(strtolower($dir)) == 'desc') ? 'DESC' : 'ASC';

            $_sort = 'u.userid';
            switch ($sort) {
                case 'firstname': $_sort = 'u.firstname ' . $_dir . ', u.lastname ' . $_dir . ', u.userid'; break;
                case 'lastname': $_sort = 'u.lastname ' . $_dir . ', u.firstname ' . $_dir . ', u.userid'; break;
                case 'user_profile': $_sort = 'g.groupid ' . $_dir . ', u.userid'; break;
            }

            $rules = $this->model_adminrules->getAllRules();

            if (!empty($rules)) {
                $query = 'SELECT u.idst, u.userid, u.firstname, u.lastname, gm.idst, g.groupid '
                    . ' FROM %adm_user AS u LEFT JOIN %adm_group_members AS gm '
                    . ' ON u.idst = gm.idstMember AND gm.idst IN (' . implode(',', array_keys($rules)) . ') '
                    . ' LEFT JOIN %adm_group AS g ON g.idst = gm.idst '
                    . ' WHERE u.idst IN (' . implode(',', $array_idst) . ') ' . $query_filter
                    . ' ORDER BY ' . $_sort . ' ' . $_dir
                    . ($start_index === false ? '' : ' LIMIT ' . (int) $start_index . ', ' . (int) $results);
            } else {
                $query = 'SELECT u.idst, u.userid, u.firstname, u.lastname, NULL, NULL '
                    . ' FROM %adm_user AS u WHERE u.idst IN (' . implode(',', $array_idst) . ') ' . $query_filter
                    . ' ORDER BY ' . $_sort . ' ' . $_dir
                    . ($start_index === false ? '' : ' LIMIT ' . (int) $start_index . ', ' . (int) $results);
            }

            $result = sql_query($query);

            while (list($id_user, $userid, $firstname, $lastname, $id_group, $groupid) = sql_fetch_row($result)) {
                $output[] = ['id_user' => $id_user,
                    'userid' => $userid,
                    'firstname' => $firstname,
                    'lastname' => $lastname,
                    'user_profile' => $groupid,
                    'idst_profile' => $id_group,
                ];
            }
        }

        return $output;
    }

    public function getAllProfile()
    {
        return $this->model_adminrules->getGroupForDropdown();
    }

    public function getProfileAssociatedToAdmin($id_user)
    {
        return $this->model_adminrules->getProfileAssociatedToAdmin($id_user);
    }

    public function saveSingleAdminAssociation($idst_profile, $id_user)
    {
        $res = $this->model_adminrules->saveSingleAdminAssociation($idst_profile, $id_user);
        $this->auditScope('Admin Profile Assignment', 'Administrator profile assigned', 'admin.profile_assigned', $id_user, $res, ['Profile' => $this->model_adminrules->getGroupName($idst_profile)]);

        return $res;
    }

    /**
     * Cloud instances: give a user who just became an administrator what a tenant admin gets at tenant creation
     * (TenantHelper): the base "administrator" profile, their tenant's org node and every course.
     * A user who already has a profile keeps it, and an existing admin scope is not overwritten.
     */
    public function assignDefaultAdminProfile($idst)
    {
        $idst = (int) $idst;
        if ($idst <= 0 || !isCloudInstance()) {
            return false;
        }

        if ($this->model_adminrules->getProfileAssociatedToAdmin($idst)) {
            return true;
        }

        $res = sql_query("SELECT idst FROM %adm_group WHERE groupid = '/framework/adminrules/" . AdminrulesAdm::PROTECTED_PROFILE . "'");
        $row = $res ? sql_fetch_row($res) : false;
        if (!$row || !$row[0]) {
            return false;
        }

        $assigned = $this->saveSingleAdminAssociation((int) $row[0], $idst);

        $res = sql_query('SELECT tenant_id FROM core_user WHERE idst = ' . $idst);
        $user = $res ? sql_fetch_row($res) : false;
        $tenantId = $user ? (int) $user[0] : 0;

        if ($tenantId > 0 && empty($this->preference->getAdminTree($idst))) {
            $res = sql_query('SELECT idst_ocd FROM core_org_chart_tree WHERE idOrg = ' . $tenantId);
            $node = $res ? sql_fetch_row($res) : false;
            if ($node && $node[0]) {
                $this->preference->saveAdminTree($idst, [$node[0]]);
                $this->preference->saveAdminCourse($idst, [-1], [], []);
            }
        }

        return (bool) $assigned;
    }

    public function removeAdminAssociation($id_user)
    {
        $res = $this->model_adminrules->clearAdminAssociation(false, (int) $id_user);
        $this->auditScope('Admin Profile Removal', 'Administrator profile removed', 'admin.profile_removed', $id_user, $res);

        return $res;
    }

    public function loadUserSelectorSelection($id_user)
    {
        return $this->preference->getAdminTree($id_user);
    }

    public function saveUsersAssociation($id_user, $user_selected)
    {
        $old = (array)$this->preference->getAdminTree($id_user);
        $res = $this->preference->saveAdminTree($id_user, $user_selected);
        $this->auditScope('Admin Users Scope Update', 'Users managed by administrator changed', 'admin.scope_users_updated', $id_user, $res, self::scopeDiff($old, (array)$user_selected));

        return $res;
    }

    public function loadCourseSelectorSelection($id_user)
    {
        return $this->preference->getAdminCourse($id_user);
    }

    public function saveCoursesAssociation($id_user, $course_selected, $coursepath_selected, $catalogue_selected)
    {
        $old = (array)$this->preference->getAdminCourse($id_user);
        $res = $this->preference->saveAdminCourse($id_user, $course_selected, $coursepath_selected, $catalogue_selected);
        $context = [];
        foreach (['Courses' => ['course', $course_selected], 'Curricula' => ['coursepath', $coursepath_selected], 'Catalogues' => ['catalogue', $catalogue_selected]] as $label => [$key, $new]) {
            $diff = self::scopeDiff(array_keys((array)($old[$key] ?? [])), (array)$new);
            if (array_filter($diff)) { // only kinds that changed or are in scope
                foreach ($diff as $k => $v) {
                    $context[$label . ' ' . $k] = $v;
                }
            }
        }
        $this->auditScope('Admin Courses Scope Update', 'Courses managed by administrator changed', 'admin.scope_courses_updated', $id_user, $res, $context);

        return $res;
    }

    public function loadClasslocationsSelection($id_user)
    {
        return $this->preference->getAdminClasslocation($id_user);
    }

    public function saveClasslocationsAssociation($id_user, $classlocations_selected)
    {
        $old = (array)$this->preference->getAdminClasslocation($id_user);
        $res = $this->preference->saveAdminClasslocation($id_user, $classlocations_selected);
        $this->auditScope('Admin Class Locations Scope Update', 'Class locations managed by administrator changed', 'admin.scope_locations_updated', $id_user, $res, self::scopeDiff($old, (array)$classlocations_selected));

        return $res;
    }

    public function getAccessList( $resourceId) : array{

        return  $this->loadUserSelectorSelection($resourceId);
    }

    public function setAccessList( $resourceId, array $selection) : bool{

        return $this->saveUsersAssociation((int) $resourceId, $selection);
    }

    /**
     * Added/removed counts between two id selections.
     */
    private static function scopeDiff(array $old, array $new)
    {
        $old = array_map('strval', $old);
        $new = array_map('strval', array_filter($new, 'strlen'));

        return ['Added' => count(array_diff($new, $old)), 'Removed' => count(array_diff($old, $new)), 'Total' => count(array_unique($new))];
    }

    /**
     * Permission-scope change on one administrator account.
     */
    private function auditScope($action, $summary, $eventType, $id_user, $ok, array $context = [])
    {
        \Tangerine365\lib\Audit\AuditLog::record($action, [
            'summary' => $ok ? $summary : $summary . ' (operation failed)',
            'event_type' => $eventType,
            'category' => 'administration',
            'result' => $ok ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
            'resource' => \Tangerine365\lib\Audit\AuditLog::user((int) $id_user),
            'context' => $context,
        ]);
    }
}
