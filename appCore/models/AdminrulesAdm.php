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

class AdminrulesAdm extends Model
{
    /** same value as TenantHelper::DEFAULT_ADMIN_PROFILE */
    public const PROTECTED_PROFILE = 'administrator';

    protected $acl_man;
    protected $preference;
    protected $rules_path;
    protected $rules_cache;

    public function __construct()
    {
        require_once _base_ . '/lib/lib.preference.php';
        $this->preference = new AdminPreference();
        $this->acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $this->rules_path = '/framework/adminrules/';
        $this->rules_cache = null;
        parent::__construct();
    }

    public function getPerm()
    {
        return [
            'view' => 'standard/view.png',
            'mod' => 'standard/edit.png',
        ];
    }

    public function totalGroup()
    {
        $tenantFilter = '';
        if (isCloudInstance() && isTenantInstance()) {
            $tenantQuery = getTenantQuery('core_adminrules_tenant','art');

            if ($tenantQuery !== '') {
                $tenantFilter = ' AND EXISTS ('
                                    . ' SELECT 1'
                                    . ' FROM core_adminrules_tenant art'
                                    . ' WHERE art.idst = g.idst'
                                        . $tenantQuery
                                    . ' )';
            }
        }
        $query = 'SELECT COUNT(*)'
                    . ' FROM %adm_group g'
                    . " WHERE g.groupid LIKE '" . $this->rules_path . "%'" . $tenantFilter ;

        list($res) = sql_fetch_row(sql_query($query));

        return $res;
    }

    public function loadGroup($start_index, $results, $sort, $dir, $filter_text = '')
    {
        $tenantFilter = '';
        if (isCloudInstance() && isTenantInstance()) {
            $tenantQuery = getTenantQuery('core_adminrules_tenant','art');

            if ($tenantQuery !== '') {
                 $tenantFilter = ' AND EXISTS ('
                                    . ' SELECT 1'
                                    . ' FROM core_adminrules_tenant art'
                                    . ' WHERE art.idst = g.idst'
                                    . $tenantQuery
                                    . ' )';
            }
        }
        $query = 'SELECT idst, groupid'
                    . ' FROM %adm_group g'
                    . " WHERE g.groupid LIKE '" . $this->rules_path . '%' . ($filter_text != '' ? $filter_text . '%' : '') . "' "
                    . $tenantFilter
                    . ' ORDER BY g.groupid ' . $dir;

        ($start_index === false ? '' : $query .= ' LIMIT ' . $start_index . ', ' . $results);

        $result = sql_query($query);
        $res = [];

        while (list($idst, $groupid) = sql_fetch_row($result)) {
            $users = $this->loadUserSelectorSelection($idst);
            $menu = $this->preference->getAdminPerm($idst);

            $have_user = false;
            $have_menu = false;

            if (count($users) > 0) {
                $have_user = true;
            }
            if (count($menu) > 0) {
                $have_menu = true;
            }

            $name = str_replace($this->rules_path, '', $groupid);

            $res[] = [
                'id' => (int) $idst,
                'idst' => (int) $idst,
                'groupid' => $name,
                'special' => '<a id="special_' . $idst . '" href="ajax.adm_server.php?r=adm/adminrules/special&amp;idst=' . $idst . '" title="' . Lang::t('_SPECIAL_SETTING', 'adminrules') . ': ' . $name . '"><i data-lucide="settings"></i></a>',
                'menu' => '<a href="index.php?r=adm/adminrules/menu&amp;idst=' . $idst . '" title="' . Lang::t('_EDIT_SETTINGS', 'adminrules') . ': ' . $name . '"><i data-lucide="pencil"></i></a>',
                'lang' => '<a id="lang_' . $idst . '" href="ajax.adm_server.php?r=adm/adminrules/lang&amp;idst=' . $idst . Lang::t('_LANG_SETTING', 'adminrules') . ': ' . $name . '"><i data-lucide="flag"></i></a>',
                'admin_manage' => '<a href="index.php?r=adm/adminrules/admin_manage&amp;idst=' . $idst . '" title="' . Lang::t('_MANAGE_SUBSCRIPTION', 'adminrules') . '"><i data-lucide="users"></i></a>',
                'del' => 'ajax.adm_server.php?r=adm/adminrules/delGroup&amp;idst=' . $idst,
            ];
        }

        return $res;
    }

    public function addGroup($name)
    {
        $idst = $this->acl_man->_createST();

        sql_start_transaction();

        $query = 'INSERT INTO %adm_group'
                    . ' (idst, groupid, hidden)'
                    . " VALUES ('" . $idst . "', '" . $this->rules_path . '' . $name . "', 'true')";

        if (!sql_query($query)) {
            sql_rollback();
            return false;
        }

        if (isCloudInstance() && isTenantInstance()) {
            $tenantId = getCurrentTenantId();

            if (!$tenantId) {
                sql_rollback();
                return false;
            }

            $timestamp = isMssql() ? 'GETDATE()' : 'NOW()';

            $query = 'INSERT INTO core_adminrules_tenant'
                        . ' (idst, tenant_id, created_at, updated_at)'
                        . " VALUES ('" . (int) $idst . "', '" . (int) $tenantId . "', "
                        . $timestamp . ', ' . $timestamp . ')';

            if (!sql_query($query)) {
                sql_rollback();
                return false;
            }
        }

        sql_commit();

        return true;
    }

    /**
     * The base "administrator" profile is what tenant admins are created with (TenantHelper::DEFAULT_ADMIN_PROFILE),
     * so on cloud instances (1Gov and the other tenant platforms) it can be neither deleted nor renamed.
     */
    public function isProtectedProfile($idst)
    {
        if (!isCloudInstance()) {
            return false;
        }

        $res = sql_query('SELECT groupid FROM %adm_group WHERE idst = ' . (int) $idst);
        $row = $res ? sql_fetch_row($res) : false;

        return $row && strtolower($row[0]) === strtolower($this->rules_path . self::PROTECTED_PROFILE);
    }

    public function delGroup($idst)
    {
        if ($this->isProtectedProfile($idst)) {
            return false;
        }

        $query = 'DELETE FROM %adm_group'
                    . " WHERE idst = '" . $idst . "'";

        if (sql_query($query)) {
            $this->preference->clearAdmRules($idst);
            $this->preference->clearAdmPerm($idst);
            $this->clearAdminAssociation($idst);

            if (isCloudInstance() && isTenantInstance()) {
                $this->clearAdminrulesTenant($idst);
            }

            return true;
        }

        return false;
    }

    public function getGroupName($idst)
    {
        $tenantFilter = '';
        if (isCloudInstance() && isTenantInstance()) {
            $tenantQuery = getTenantQuery('core_adminrules_tenant','art');

            if ($tenantQuery !== '') {
                 $tenantFilter = ' AND EXISTS ('
                                    . ' SELECT 1'
                                    . ' FROM core_adminrules_tenant art'
                                    . ' WHERE art.idst = g.idst'
                                    . $tenantQuery
                                    . ' )';
            }
        }
        $query = 'SELECT groupid'
                    . ' FROM %adm_group g'
                    . " WHERE g.idst = '" . $idst . "'" . $tenantFilter;

        list($groupid) = sql_fetch_row(sql_query($query));

        $res = str_replace($this->rules_path, '', $groupid);

        return $res;
    }

    public function printPageWithElement($id, $idst)
    {
        $adm_old_perm = $this->preference->getAdminPerm($idst);

        $array_image = [
            'add_category' => '<i data-lucide="eye" aria-hidden="true"></i>',
            'mod_category' => '<i data-lucide="eye" aria-hidden="true"></i>',
            'del_category' => '<i data-lucide="eye" aria-hidden="true"></i>',
            'view' => '<i data-lucide="eye" aria-hidden="true"></i>',
            'add' => '<i data-lucide="plus" aria-hidden="true"></i>',
            'assign' => '<i data-lucide="plus" aria-hidden="true"></i>',
            'release' => '<i data-lucide="circle-check" aria-hidden="true"></i>',
            'schedule' => '<i data-lucide="clock" aria-hidden="true"></i>',
            'mod' => '<i data-lucide="pencil" aria-hidden="true"></i>',
            'del' => '<i data-lucide="trash-2" aria-hidden="true"></i>',
            'associate_user' => '<i data-lucide="users" aria-hidden="true"></i>',
            'approve_waiting_user' => '<i data-lucide="user" aria-hidden="true"></i>',
            'subscribe' => '<i data-lucide="users" aria-hidden="true"></i>',
            'moderate' => '<i data-lucide="user" aria-hidden="true"></i>',
            'add_org' => '<i data-lucide="plus" aria-hidden="true"></i>',
            'mod_org' => '<i data-lucide="pencil" aria-hidden="true"></i>',
            'del_org' => '<i data-lucide="trash-2" aria-hidden="true"></i>',
        ];

        // $array_image = [
        //     'add_category' => '<i data-lucide="folder-plus" title="Add Category"></i>',
        //     'mod_category' => '<i data-lucide="pencil" title="Modify Category"></i>',
        //     'del_category' => '<i data-lucide="trash-2" title="Delete Category"></i>',
        //     'view' => '<i data-lucide="eye" title="View"></i>',
        //     'add' => '<i data-lucide="plus" title="Add"></i>',
        //     'assign' => '<i data-lucide="user-plus" title="Assign"></i>',
        //     'release' => '<i data-lucide="unlock" title="Release"></i>',
        //     'schedule' => '<i data-lucide="calendar-days" title="Schedule"></i>',
        //     'mod' => '<i data-lucide="pen" title="Modify"></i>',
        //     'del' => '<i data-lucide="trash-2" title="Delete"></i>',
        //     'associate_user' => '<i data-lucide="users" title="Associate User"></i>',
        //     'approve_waiting_user' => '<i data-lucide="user-check" title="Approve User"></i>',
        //     'subscribe' => '<i data-lucide="user-plus" title="Subscribe"></i>',
        //     'moderate' => '<i data-lucide="user-shield" title="Moderate"></i>',
        //     'add_org' => '<i data-lucide="building-2" title="Add Organization"></i>',
        //     'mod_org' => '<i data-lucide="building-2" title="Modify Organization"></i>',
        //     'del_org' => '<i data-lucide="building-2" title="Delete Organization"></i>',
        // ];


        require_once _base_ . '/lib/lib.table.php';

        $tab = sql_fetch_row(sql_query("SELECT m.idMenu, m.name, m.collapse, mu.module_name, mu.default_name, mu.class_file, mu.class_name, mu.mvc_path, mu.of_platform
				FROM %adm_menu m JOIN %adm_menu_under mu ON m.idMenu = mu.idMenu
				WHERE m.idMenu = " . (int) $id));
        if ($tab) {
            list($total_perm, $module_perm) = $this->createPerm(...$tab);
            $this->printPermissionGrid($total_perm, $module_perm, $adm_old_perm, $tab[0], $tab[1], $tab[4], $tab[6], (string) $tab[7]);
        }

        $query = "SELECT m.idMenu, m.name, m.collapse, mu.module_name, mu.default_name, mu.class_file, mu.class_name, mu.mvc_path, mu.of_platform
				FROM %adm_menu m left outer join %adm_menu_under mu on m.idMenu = mu.idMenu
				WHERE (m.is_active='1' OR m.is_active='true')
				AND m.idParent = '" . $id . "'
				ORDER BY m.sequence, mu.sequence";

        $result = sql_query($query);

        while (list($id_menu, $name, $collapse, $module_name, $default_name, $class_file, $class_name, $mvc_path, $of_platform) = sql_fetch_row($result)) {
            if ($module_name == '' && $mvc_path == '') {
                // SE SUB
                $query = "SELECT m.idMenu, m.name, m.collapse, mu.module_name, mu.default_name, mu.class_file, mu.class_name, mu.mvc_path, mu.of_platform
							FROM %adm_menu m left outer join %adm_menu_under mu on m.idMenu = mu.idMenu
							WHERE (m.is_active='1' OR m.is_active='true')
							AND m.idParent = '" . $id_menu . "'
							ORDER BY m.sequence, mu.sequence";

                $result_under = sql_query($query);

                echo '<div class="perm-main-category"><h3>' . Lang::t($name, 'menu') . '</h3></div>';

                while (list($id_menu_u, $name_u, $collapse_u, $module_name_u, $default_name_u, $class_file_u, $class_name_u, $mvc_path_u, $of_platform_u) = sql_fetch_row($result_under)) {
                        if(in_array($name_u, getSpecialUsersMenu()) && !isSpecialUser()){
                        continue;
                    }
                    if(in_array($name_u, getHiddenMenuItems())){
                        continue;
                    }

                    $total_perm = [];
                    $module_perm = [];

                    // CREAZIONE ARRAY PERMESSI
                    list($total_perm, $module_perm) = $this->createPerm($id_menu_u, $name_u, $collapse_u, $module_name_u, $default_name_u, $class_file_u, $class_name_u, $mvc_path_u, $of_platform_u);

                    // INIZIO STAMPA GRID
                    $this->printPermissionGrid($total_perm, $module_perm, $adm_old_perm, $id_menu_u, $name_u, $default_name_u, $class_name_u, $mvc_path_u);
                }
            } else {
                // SE MENU

                if(in_array($name, getSpecialUsersMenu()) && !isSpecialUser()){
                    continue;
                }
                if(in_array($name, getHiddenMenuItems())){
                    continue;
                }

                $total_perm = [];
                $module_perm = [];

                // CREAZIONE ARRAY PERMESSI
                list($total_perm, $module_perm) = $this->createPerm($id_menu, $name, $collapse, $module_name, $default_name, $class_file, $class_name, $mvc_path, $of_platform);

                // INIZIO STAMPA GRID
                $this->printPermissionGrid($total_perm, $module_perm, $adm_old_perm, $id_menu, $name, $default_name, $class_name, $mvc_path);
            }
        }
    }

    public function printPermissionGrid($total_perm, $module_perm, $adm_old_perm, $id_menu, $name, $default_name, $class_name, $mvc_path = '')
    {
        if (empty($total_perm)) {
            return;
        }

        $mvc_name = '';
        if ($mvc_path !== '') {
            $tmp = explode('/', $mvc_path);
            $mvc_name = ucwords($tmp[1]);
        }

        echo '<div class="perm-section mb-20">';
        echo '  <h5 class="perm-section-title">' . Lang::t($name, 'menu') . '</h5>';
        echo '  <div class="row">';

        foreach ($total_perm as $perm => $img) {
            $perm_idst = false;

            if ($mvc_name !== '' && isset($module_perm[$mvc_name][$perm])) {
                $perm_idst = $module_perm[$mvc_name][$perm];
            } elseif ($class_name !== '' && isset($module_perm[$class_name][$perm])) {
                $perm_idst = $module_perm[$class_name][$perm];
            }

            if ($perm_idst !== false) {
                $is_checked = isset($adm_old_perm[$perm_idst]);
                $checked_attr = $is_checked ? ' checked="checked"' : '';

                echo '<div class="col-xl-3 col-lg-4 col-md-6 col-12">';
                echo '  <div class="form-check">';
                echo '    <input type="checkbox" class="form-check-input" id="adm_perm_' . $perm_idst . '" name="adm_perm[' . $perm_idst . ']" value="1"' . $checked_attr . '>';
                echo '    <label class="form-check-label" for="adm_perm_' . $perm_idst . '">' . Lang::t('_' . strtoupper($perm), 'menu') . '</label>';
                echo '  </div>';
                echo '</div>';
            }
        }

        echo '  </div>';
        echo '</div>';
    }

    public function createPerm($id_menu, $name, $collapse, $module_name, $default_name, $class_file, $class_name, $mvc_path, $of_platform)
    {

        $total_perm = [];
        if ($module_name && ($mvc_path !== '')) {
            $tmp = explode('/', $mvc_path);
            $platform_name = $tmp[0];
            $mvc_name = ucwords($tmp[1]);
            switch ($platform_name) {
                case 'alms':
                    $folder_abspath = _lms_ . '/admin';
                    $folder_name = _folder_lms_;
                    $perm_base = '/lms/admin/';
                    $suffix = 'Alms';
                    break;
                case 'lms':
                    $folder_abspath = _lms_;
                    $folder_name = _folder_lms_;
                    $perm_base = '/lms/admin/';
                    $suffix = 'Lms';
                    break;
                case 'adm':
                    $folder_abspath = _adm_;
                    $folder_name = _folder_adm_;
                    $perm_base = '/framework/admin/';
                    $suffix = 'Adm';
                    break;
            }
            $perm_path = $perm_base . strtolower($mvc_name) . '/';

            $p = $folder_abspath . '/models/' . $mvc_name . 'Adm.php';

            // the model of a plugin lives in the plugin folder: Tangerine365::inc gives the path of the file that is really used
            $model_file = \Tangerine365\lib\Tangerine365::inc($folder_abspath . '/models/' . $mvc_name . $suffix . '.php');
            if (file_exists($model_file)) {
            require_once $model_file;
            }

            $class_name = $mvc_name . $suffix;
            if (class_exists($class_name)) {
            if (method_exists($class_name, 'getPerm')) {
                $tmp_class = new $class_name();

                $perm = $tmp_class->getPerm();

                if (!empty($perm)) {
                    foreach ($perm as $perm_name => $img) {
                        if (array_search($perm_name, array_keys($total_perm)) == false) {
                            $total_perm[$perm_name] = $img;

                            if ($collapse === 'true') {
                                $th = [''];
                            }//array(Lang::t($default_name, 'menu'));
                        }

                        $roleId = $perm_path . $perm_name;
                        list($perm_idst) = sql_fetch_row(sql_query("SELECT idst FROM %adm_role WHERE roleid = '" . $perm_path . $perm_name . "'"));
                        if(!$perm_idst){
                            $am = \Tangerine365\lib\Tangerine365::getAclManager();
                            $perm_idst = $am->registerRole($roleId, '');
                        }

                        $module_perm[$mvc_name][$perm_name] = $perm_idst;
                    }
                }
            }
            }
        } elseif ($module_name) {
            switch ($of_platform) {
                case 'alms':
                    $folder_abspath = _lms_ . '/admin';
                    $folder_name = _folder_lms_;
                    $perm_base = '/lms/admin/';
                    $suffix = 'Lms';
                    break;
                case 'lms':
                    $folder_abspath = _lms_;
                    $folder_name = _folder_lms_;
                    $perm_base = '/lms/course/public/';
                    $suffix = 'Lms';
                    break;
                case 'framework':
                    $folder_abspath = _adm_;
                    $folder_name = _folder_adm_;
                    $perm_base = '/framework/admin/';
                    $suffix = 'Adm';
                    break;
            }

            if (file_exists($folder_abspath . '/class.module/' . $class_file)) {
                require_once \Tangerine365\lib\Tangerine365::inc($folder_abspath . '/class.module/' . $class_file);
            } else {
                $a = $a;
                $a = $class_file;
                $p = $folder_abspath . '/class.module/' . $class_file;
            }

            if (class_exists($class_name)) {
                $tmp_class = new $class_name();
                $perm_path = $perm_base . strtolower($module_name) . '/';

                $perm = $tmp_class->getAllToken('lang');
            }

            if (!empty($perm)) {
                foreach ($perm as $perm_name => $info) {
                    if (array_search($perm_name, array_keys($total_perm)) == false) {
                        $total_perm[$perm_name] = $info['image'];

                        if ($collapse === 'true') {
                            $th = [''];
                        }//array(Lang::t($default_name, 'menu'));
                    }

                
                    $roleId = $perm_path . $perm_name;
                    list($perm_idst) = sql_fetch_row(sql_query("SELECT idst FROM %adm_role WHERE roleid = '" . $perm_path . $perm_name . "'"));
                    if(!$perm_idst){
                        $am = \Tangerine365\lib\Tangerine365::getAclManager();
                        $perm_idst = $am->registerRole($roleId, '');
                    }
                    $module_perm[$class_name][$perm_name] = $perm_idst;

                }
            }
        }

        return [$total_perm, $module_perm ?? []];
    }


    public function saveAdminPerm($idst, $adm_perm)
    {
        return $this->preference->saveAdminPerm($idst, $adm_perm);
    }

    public function totalAdmin($idst)
    {
        $query = 'SELECT COUNT(*)'
                    . ' FROM %adm_group_members'
                    . " WHERE idst = '" . $idst . "'";

        list($res) = sql_fetch_row(sql_query($query));

        return $res;
    }

    public function loadAdmin($idst, $start_index, $results, $sort, $dir)
    {
        $query = 'SELECT g.idstMember, u.userid, u.firstname, u.lastname'
                    . ' FROM %adm_group_members as g'
                    . ' JOIN %adm_user as u ON g.idstMember = u.idst'
                    . " WHERE g.idst = '" . $idst . "'"
                    . ' ORDER BY ' . $sort . ' ' . $dir;

        ($start_index === false ? '' : $query .= ' LIMIT ' . $start_index . ', ' . $results);

        $result = sql_query($query);
        $res = [];

        while (list($id_user, $userid, $firstname, $lastname) = sql_fetch_row($result)) {
            $res[] = ['id_user' => $id_user,
                            'userid' => $this->acl_man->relativeId($userid),
                            'firstname' => $firstname,
                            'lastname' => $lastname,
                            'del' => 'ajax.adm_server.php?r=adm/adminrules/delAdmin&amp;idst=' . $idst . '&amp;idstMember=' . $id_user, ];
        }

        return $res;
    }

    public function loadUserSelectorSelection($idst)
    {
        $query = 'SELECT idstMember'
                    . ' FROM %adm_group_members'
                    . " WHERE idst = '" . $idst . "'";

        $result = sql_query($query);
        $res = [];

        while (list($id_user) = sql_fetch_row($result)) {
            $res[$id_user] = $id_user;
        }

        return $res;
    }

    public function saveNewAdmin($idst, $user_selected)
    {
        $this->clearAdminAssociation(false, $user_selected);

        $query = 'INSERT INTO %adm_group_members'
                    . ' (idst, idstMember)'
                    . ' VALUES ';

        $first = true;

        foreach ($user_selected as $id_user) {
            if ($first) {
                $first = false;
            } else {
                $query .= ', ';
            }

            $query .= "('" . $idst . "', '" . $id_user . "')";
        }

        return sql_query($query);
    }

    public function clearAdminAssociation($idst = false, $user_selected = [])
    {
        if (is_numeric($user_selected)) {
            $user_selected = [(int) $user_selected];
        }
        if (!is_array($user_selected)) {
            return false;
        }
        if (empty($user_selected)) {
            return true;
        }

        $groups = $this->idstGroup();
        if (isset($groups[0])) {
            unset($groups[0]);
        }
        if (empty($groups)) {
            return true;
        }

        $query = 'DELETE FROM %adm_group_members'
                    . ' WHERE idst ' . ($idst !== false ? "= '" . $idst . "'" : 'IN (' . implode(',', $groups) . ')')
                    . (!empty($user_selected) ? ' AND idstMember IN (' . implode(',', $user_selected) . ')' : '');

        return sql_query($query);
    }

    public function idstGroup()
    {
        $tenantFilter = '';
        if (isCloudInstance() && isTenantInstance()) {
            $tenantQuery = getTenantQuery('core_adminrules_tenant','art');

            if ($tenantQuery !== '') {
                 $tenantFilter = ' AND EXISTS ('
                                    . ' SELECT 1'
                                    . ' FROM core_adminrules_tenant art'
                                    . ' WHERE art.idst = g.idst'
                                    . $tenantQuery
                                    . ' )';
            }
        }
        $query = 'SELECT idst'
                    . ' FROM %adm_group g'
                    . " WHERE g.groupid LIKE '" . $this->rules_path . "%'" . $tenantFilter;

        $result = sql_query($query);
        $res = [0 => 0];

        while (list($idst) = sql_fetch_row($result)) {
            $res[$idst] = $idst;
        }

        return $res;
    }

    public function getGroupForDropdown()
    {
        $tenantFilter = '';
        if (isCloudInstance() && isTenantInstance()) {
            $tenantQuery = getTenantQuery('core_adminrules_tenant','art');

            if ($tenantQuery !== '') {
                 $tenantFilter = ' AND EXISTS ('
                                    . ' SELECT 1'
                                    . ' FROM core_adminrules_tenant art'
                                    . ' WHERE art.idst = g.idst'
                                    . $tenantQuery
                                    . ' )';
            }
        }
        $query = 'SELECT idst, groupid'
                    . ' FROM %adm_group g'
                    . " WHERE g.groupid LIKE '" . $this->rules_path . "%' "
                    . $tenantFilter
                    . ' ORDER BY groupid';

        $result = sql_query($query);
        $res = [0 => '(' . strtolower(Lang::t('_NONE', 'adminrules')) . ')'];

        while (list($idst, $groupid) = sql_fetch_row($result)) {
            $res[$idst] = str_replace($this->rules_path, '', $groupid);
        }

        return $res;
    }

    public function getProfileAssociatedToAdmin($id_user)
    {
        $query = 'SELECT idst'
                    . ' FROM %adm_group_members'
                    . " WHERE idstMember = '" . $id_user . "'"
                    . ' AND idst IN (' . implode(',', $this->idstGroup()) . ')';

        list($res) = sql_fetch_row(sql_query($query));

        if (!$res) {
            $res = 0;
        }

        return $res;
    }

    public function saveSingleAdminAssociation($idst, $id_user)
    {
        $this->clearAdminAssociation(false, [$id_user]);

        $query = 'INSERT INTO %adm_group_members'
                    . ' (idst, idstMember)'
                    . ' VALUES '
                    . "('" . $idst . "', '" . $id_user . "')";

        return sql_query($query);
    }

    public function getAllRules()
    {
        if (!is_array($this->rules_cache)) {
            $query = "SELECT idst, groupid FROM %adm_group WHERE groupid LIKE '" . $this->rules_path . "%'";
            $res = sql_query($query);
            if (!$res) {
                return false;
            }
            $output = [];
            while (list($idst, $groupid) = sql_fetch_row($res)) {
                $output[$idst] = $groupid;
            }
            $this->rules_cache = $output;
        }

        return $this->rules_cache;
    }

    public function renameProfile($id_profile, $new_name)
    {
        $output = false;
        if ($id_profile && !$this->isProtectedProfile($id_profile)) {
            $query = "UPDATE %adm_group SET groupid = '" . $this->rules_path . $new_name . "' WHERE idst = " . (int) $id_profile;
            $res = sql_query($query);
            $output = $res ? true : false;
        }

        return $output;
    }

    private function clearAdminrulesTenant($idst)
    {
        $query = 'DELETE FROM core_adminrules_tenant'
                    . " WHERE idst = '" . (int) $idst . "'";

        return sql_query($query);
    }
}
