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

class CoreMenu
{
    public static function getList($platform, $only_active = true)
    {
        if (!is_array($platform)) {
            $platform = [$platform];
        }

        $platform_sql = implode(', ', array_map(function ($pl) {
            return "'$pl'";
        }, $platform));

        if ($only_active) {
            $only_active = "AND m.is_active = 'true'";
        }

        $query =
            <<<SQL
SELECT  m.idMenu, m.idParent, m.sequence, m.name, m.image, m.is_active, mu.idUnder
      , mu.module_name, mu.default_op, mu.mvc_path, mu.associated_token, mu.of_platform, mu.sequence as menu_under_sequence
FROM %adm_menu AS m
    LEFT JOIN %adm_plugin AS p ON (m.idPlugin = p.plugin_id)
    LEFT JOIN %adm_menu_under AS mu ON (m.idMenu = mu.idMenu)
WHERE 1 = 1
    AND m.of_platform IN ($platform_sql)
    AND ( m.idPlugin IS NULL OR p.active = 1 )
    $only_active
ORDER BY m.sequence
SQL;

        $res = sql_query($query);

        $menu = [];
        while ($row = sql_fetch_object($res)) {
            $menu[] = $row;
        }

        $menu = self::buildMenuArray($menu);

        return $menu;
    }

    public static function updateSequence($idMenu, $sequence)
    {
        $query = <<<SQL
        UPDATE %adm_menu SET sequence = $sequence WHERE idMenu = $idMenu
SQL;

        $res = sql_query($query);
    }

    private static function buildMenuArray($menu, $parent = 0)
    {
        $_menu = [];
        foreach ($menu as &$item) {
            if ((int)$item->idParent === $parent) {
                // pages whose controllers refuse everyone else: Plugin Manager, Privacy Policies and
                // I/O Task (base Super Administrator only, never tenant admins)
                // 1Gov: accounts come from 1Gov SSO, so incomplete profiles and service accounts are not managed here;
                // learners never land on the Welcome page, and the Skills gap analytics page is not used
                if (is1Gov() && in_array($item->mvc_path ?? '', ['adm/usermanagement/show_incompleteprofiles', 'adm/serviceaccount/show', 'adm/welcomepage/show', 'alms/analytics/skills'], true)) {
                    continue;
                }
                // PMS Assignments lists the courses assigned from Gov PMS: 1Gov only (its controller refuses the others)
                if (!is1Gov() && ($item->mvc_path ?? '') === 'alms/pmsassignment/show') {
                    continue;
                }
                if ((($item->mvc_path ?? '') === 'adm/pluginmanager/show' && !isBaseSuperAdmin())
                    || ((($item->mvc_path ?? '') === 'adm/privacypolicy/show' || ($item->module_name ?? '') === 'iotask') && !isBaseSuperAdmin())) {
                    continue;
                }
                $item->submenu = self::buildMenuArray($menu, (int)$item->idMenu);
                $item->role = self::role($item->of_platform, $item->module_name, $item->associated_token);
                // 1Gov: Mail Settings is the Test Email form, for every Super Administrator (MailconfigAdmController::init).
                // A role that does not exist is one only Super Administrators match (Tangerine365User::matchUserRole).
                if (is1Gov() && ($item->mvc_path ?? '') === 'adm/mailconfig/show') {
                    $item->name = '_TEST_EMAIL';
                    $item->role = '/framework/admin/mailconfig/test';
                }
                $item->url = self::url($item->of_platform, $item->mvc_path, $item->module_name, $item->default_op);
                $_menu[] = $item;
            }
        }

        return $_menu;
    }

    public static function getTabsMenu()
    {

        $url = Tangerine365\lib\Get::abs_path('lms') . "index.php?r=";

        $conferenceMenu = [];

        if (PluginManager::is_plugin_active("Jitsimeet")) {
            $conferenceMenu[] = (object)[
                'id' => 'tb_videoconference',
                'name' => Lang::t('_VIDEOCONFERENCE', 'middlearea'),
                'mvc_path' => 'lms/jitsimeet/show',
                'url' => $url . 'lms/jitsimeet/show',
                'module_name' => 'jitsimeet',
                'image' => '<i data-lucide="video"></i>'
            ];
        } elseif (PluginManager::is_plugin_active("Tangerinelive")) {
            $conferenceMenu[] = (object)[
                'id' => 'tb_videoconference',
                'name' => Lang::t('_VIDEOCONFERENCE', 'middlearea'),
                'mvc_path' => 'lms/tangerinelive/show',
                'url' => $url . 'lms/tangerinelive/show',
                'module_name' => 'tangerinelive',
                'image' => '<i data-lucide="video"></i>'
            ];
        }

        // Static tabs always shown
        $menu_items = [
            (object)[
                'id' => 'tb_coursepath',
                'name' => Lang::t('_COURSEPATH', 'coursepath'),
                'mvc_path' => 'lms/coursepath/show',
                'url' => $url . 'lms/coursepath/show',
                'module_name' => 'coursepath',
                'image' => '<i data-lucide="book-open"></i>'
            ],

            ...$conferenceMenu,

            (object)[
                'id' => 'tb_communication',
                'name' => Lang::t('_COMMUNICATIONS', 'middlearea'),
                'mvc_path' => 'lms/communication/show',
                'url' => $url . 'lms/communication/show',
                'module_name' => 'communication',
                'image' => '<i data-lucide="messages-square"></i>'
            ]
        ];

        // Contests (tb_games) is no longer offered: no learner tab, no switch in User Area in LMS
        $dynamicTabs = [
            'tb_kb' => [
                'name' => Lang::t('_CONTENT_LIBRARY', 'middlearea'),
                'image' => '<i data-lucide="library"></i>'
            ]
        ];

        $query_menu = "SELECT obj_index FROM %lms_middlearea WHERE obj_index IN ('" . implode("','", array_keys($dynamicTabs)) . "') AND disabled !='1' ORDER BY sequence";
        $re_tablist = sql_query($query_menu);

        while ($row = sql_fetch_row($re_tablist)) {
            $obj_index = $row[0];
            $module = substr($obj_index, 3); // strip 'tb_'
            $tabData = $dynamicTabs[$obj_index];

            $menu_items[] = (object)[
                'id' => $obj_index,
                'name' => $tabData['name'],
                'mvc_path' => "lms/{$module}/show",
                'url' => $url . "lms/{$module}/show",
                'module_name' => $module,
                'image' => $tabData['image']
            ];
        }

        return array_values(array_filter($menu_items, fn($item) => !is1GovDisabledModule($item->module_name)));
    }


    private static function role($of_platform, $module_name, $associated_token)
    {
        switch ($of_platform) {
            case 'lms':
                $role = '/lms/course/public';
                break;
            case 'alms':
                $role = '/lms/admin';
                break;
            case 'framework':
                $role = '/framework/admin';
                break;
            default:
                $role = '';
                break;
        }

        if ($module_name) {
            $role .= "/$module_name";
        }

        if ($associated_token) {
            $role .= "/$associated_token";
        }

        return $role;
    }

    private static function url($of_platform, $mvc_path, $module_name, $default_op)
    {
        switch ($of_platform) {
            case 'lms':
                $to = 'lms';
                $of_platform = 'lms';
                break;
            case 'alms':
                $to = 'adm';
                $of_platform = 'lms';
                break;
            case 'framework':
                $to = 'adm';
                $of_platform = 'framework';
                break;
            default:
                $to = false;
                $of_platform = null;
                break;
        }

        $url = Tangerine365\lib\Get::abs_path($to);

        $query_url = [];
        if ($mvc_path) {
            $query_url['r'] = $mvc_path;
        } elseif ($module_name) {
            $query_url['modname'] = $module_name;
            $query_url['op'] = $default_op;
        }
        if ($to === 'lms') {
            $query_url['sop'] = 'unregistercourse';
        }
        if (!$mvc_path) {
            $query_url['of_platform'] = $of_platform;
        }
        $query_url = urldecode(http_build_query($query_url, '', '&'));
        if ($query_url) {
            $url .= "index.php?$query_url";
        }

        return $url;
    }

    public static function get($id)
    {
        $query =
            <<<SQL
SELECT  m.idMenu, m.idParent, m.sequence, m.name, m.image, m.is_active, mu.idUnder
      , mu.module_name, mu.default_op, mu.mvc_path, mu.associated_token, mu.of_platform
FROM %adm_menu AS m
    LEFT JOIN %adm_menu_under AS mu ON (m.idMenu = mu.idMenu)
WHERE 1 = 1
    AND m.idMenu = $id
SQL;

        $menu = sql_fetch_object(sql_query($query));
        $menu->role = self::role($menu->of_platform, $menu->module_name, $menu->associated_token);
        $menu->url = self::url($menu->of_platform, $menu->mvc_path, $menu->module_name, $menu->default_op);

        return $menu;
    }

    public static function getByMVC($mvc_path)
    {
        $query =
            <<<SQL
SELECT  m.idMenu, m.idParent, m.sequence, m.name, m.image, m.is_active, mu.idUnder
      , mu.module_name, mu.default_op, mu.mvc_path, mu.associated_token, mu.of_platform
FROM %adm_menu AS m
    LEFT JOIN %adm_menu_under AS mu ON (m.idMenu = mu.idMenu)
WHERE 1 = 1
    AND mu.mvc_path = '$mvc_path'
SQL;

        $menu = (object)sql_fetch_object(sql_query($query));
        if ($menu) {
            $menu->role = self::role($menu->of_platform, $menu->module_name, $menu->associated_token);
            $menu->url = self::url($menu->of_platform, $menu->mvc_path, $menu->module_name, $menu->default_op);
        }
        return $menu;
    }

    public static function set($id, $values)
    {
        if (empty($id)) {
            return false;
        }
        $sets = [];
        foreach ($values as $field => $value) {
            $sets[] = "$field = '$value'";
        }
        $sets = implode(', ', $sets);

        $query = "UPDATE %adm_menu SET $sets WHERE idMenu = $id";

        return (bool)sql_query($query);
    }

    /**
     * Add new menu item and create the required role.
     *
     * @param array $menu
     *                                string $name
     *                                string|null $image
     *                                int|null $sequence
     *                                bool|null $isActive
     *                                bool|null $collapse
     *                                int|null $idParent
     *                                string|null $ofPlatform
     * @param array|null $menuUnder
     *                                string $defaultName
     *                                string $moduleName
     *                                string $associatedToken
     *                                string|null $defaultOp
     *                                string|null $ofPlatform
     *                                int|null $sequence
     *                                string|null $classFile
     *                                string|null $className
     *                                string|null $mvcPath
     * @param array $roleMembers
     * @param int|null $idPlugin
     *
     * @return int|false
     */
    public static function addMenu($menu, $menuUnder = null, $roleMembers = [], $idPlugin = null)
    {
        $values = [];
        $values['name'] = "'{$menu['name']}'";
        $values['image'] = isset($menu['image']) ? "'{$menu['image']}'" : "''";
        if (isset($menu['isActive'])) {
            $values['is_active'] = $menu['isActive'] ? "'true'" : "'false'";
        }
        if (isset($menu['collapse'])) {
            $values['collapse'] = $menu['collapse'] ? "'true'" : "'false'";
        }
        if (isset($menu['idParent'])) {
            $values['idParent'] = $menu['idParent'];
        }
        if (isset($menu['ofPlatform'])) {
            $values['of_platform'] = "'{$menu['ofPlatform']}'";
        }
        if (!is_null($idPlugin)) {
            $values['idPlugin'] = $idPlugin;
        }
        if (isset($menu['sequence'])) {
            $values['sequence'] = $menu['sequence'];
        } else {
            $of_platform = $values['of_platform'];
            $querySequence = "SELECT  max(sequence) AS max_sequence, of_platform FROM %adm_menu WHERE  of_platform = $of_platform GROUP BY of_platform";
            if (!($resSequence = sql_query($querySequence))) {
                return false;
            } else {
                $rowSequence = sql_fetch_assoc($resSequence);
                if ($rowSequence['max_sequence'] >= 100) {
                    $values['sequence'] = $rowSequence['max_sequence'] + 1;
                } else {
                    $values['sequence'] = 100;
                }
            }
        }

        $query = 'INSERT INTO %adm_menu (' . implode(', ', array_keys($values)) . ') VALUES (' . implode(', ', array_values($values)) . ')';

        if (!sql_query($query)) {
            return false;
        }

        $id = sql_insert_id();

        if ($menuUnder) {
            $values = [];
            $values['idMenu'] = $id;
            $values['default_name'] = "'{$menuUnder['defaultName']}'";
            $values['module_name'] = "'{$menuUnder['moduleName']}'";
            $values['associated_token'] = "'{$menuUnder['associatedToken']}'";
            if (isset($menuUnder['ofPlatform'])) {
                $values['of_platform'] = "'{$menuUnder['ofPlatform']}'";
            }
            if (isset($menuUnder['sequence'])) {
                $values['sequence'] = $menuUnder['sequence'];
            }
            if (isset($menuUnder['classFile'])) {
                $values['class_file'] = "'{$menuUnder['classFile']}'";
            }
            if (isset($menuUnder['className'])) {
                $values['class_name'] = "'{$menuUnder['className']}'";
            }
            if (isset($menuUnder['mvcPath'])) {
                $values['mvc_path'] = "'{$menuUnder['mvcPath']}'";
            }

            $query = 'INSERT INTO %adm_menu_under (' . implode(', ', array_keys($values)) . ') VALUES (' . implode(', ', array_values($values)) . ')';

            if (!sql_query($query)) {
                self::delete($id);

                return false;
            }

            $role = self::role($menuUnder['ofPlatform'], $menuUnder['moduleName'], $menuUnder['associatedToken']);
            $am = \Tangerine365\lib\Tangerine365::getAclManager();
            $role_info = $am->getRole(false, $role);
            if (empty($role_info)) {
                $idst = $am->registerRole($role, '', $idPlugin);
            } else {
                $idst = $role_info[0];
            }
            foreach ($roleMembers as $roleMember) {
                $am->addToRole($idst, $roleMember);
            }
        }

        return $id;
    }

    /**
     * Add a menu every user can see, tenant and 1Gov users included, and fix its role if the menu already exists.
     * Safe to call on every install/update. Requires $menuUnder['mvcPath'], the menu's identity.
     *
     * @see grantMenuToEveryone()
     *
     * @return int|false the menu id
     */
    public static function addGlobalMenu($menu, $menuUnder, $idPlugin = null)
    {
        $menuUnder['ofPlatform'] = $menuUnder['ofPlatform'] ?? ($menu['ofPlatform'] ?? 'lms');

        $existing = self::getByMVC($menuUnder['mvcPath']);
        $id = !empty($existing->idMenu) ? (int)$existing->idMenu : self::addMenu($menu, $menuUnder, [], $idPlugin);
        if (!$id) {
            return false;
        }

        self::grantMenuToEveryone($menuUnder['ofPlatform'], $menuUnder['moduleName'], $menuUnder['associatedToken'] ?? 'view', $idPlugin);

        return $id;
    }

    /**
     * Make the root org chart group (/oc_0) the menu role's only member.
     *
     * userHasMenuAccess() ignores level groups for users placed in an organization node (every tenant and 1Gov
     * user) and only short-circuits to "allowed" when the role's members are exactly [/oc_0], as the core
     * catalogue menu is set up. /oc_0 covers every user, so access is the same for base users.
     */
    public static function grantMenuToEveryone($ofPlatform, $moduleName, $token = 'view', $idPlugin = null): void
    {
        $am = \Tangerine365\lib\Tangerine365::getAclManager();
        $root = $am->getGroupST('/oc_0');
        if (!$root) {
            return;
        }

        $role = self::role($ofPlatform, $moduleName, $token);
        $roleInfo = $am->getRole(false, $role);
        $idst = empty($roleInfo) ? $am->registerRole($role, '', $idPlugin) : $roleInfo[ACL_INFO_IDST];

        $am->addToRole($idst, $root);
        foreach ($am->getRoleMembers($idst) as $member) {
            if ((int)$member !== (int)$root) {
                $am->removeFromRole($idst, $member);
            }
        }
    }

    public static function delete($id)
    {
        $query = "DELETE FROM %adm_menu WHERE idMenu = $id";

        return (bool)sql_query($query);
    }

    /**
     * Add new menu item.
     *
     * @param string $name
     * @param string $mvcPath
     * @param string $of_platform
     * @param string $under_of_platform
     * @param bool $parent
     * @param string $icon
     * @param bool $is_active
     * @param int $idPlugin
     *
     * @return void
     * @deprecated
     *
     */
    public static function addMenuChild($name, $mvcPath, $of_platform, $under_of_platform, $parent = false, $icon = '', $is_active = true, $idPlugin = null)
    {
        // Check if $name contains only alphanumeric characters or undescores.
        if (preg_match('/[^a-z_\-0-9]/i', $name)) {
            return false;
        }

        $idPlugin = (int)$idPlugin;

        $idParent = 'NULL';

        $is_active = ($is_active) ? 'true' : 'false';

        // Get idMenu
        if ($parent) {
            $idParentQuery = " SELECT idMenu FROM core_menu WHERE name = '$parent' ";
            $idParentResult = sql_query($idParentQuery);
            if ($idParentResult) {
                if ($idParentRow = sql_fetch_row($idParentResult)) {
                    $idParent = $idParentRow[0];
                } else {
                    return false;
                }
            } else {
                return false;
            }
        }

        // Get sequence
        $where = ' idParent ';
        if ($idParent != 'NULL') {
            $where .= "= $idParent ";
        } else {
            $where .= 'IS NULL ';
        }
        $sequence = null;
        $sequenceQuery = " SELECT max(sequence)+1, count(sequence) as count FROM core_menu WHERE $where ";
        $sequenceResult = sql_query($sequenceQuery);
        if ($sequenceResult) {
            if ($sequenceRow = sql_fetch_row($sequenceResult)) {
                if ($sequenceRow[1] > 0) {
                    $sequence = $sequenceRow[0];
                } else {
                    $sequence = 1;
                }
            } else {
                return false;
            }
        } else {
            return false;
        }

        // Insert into core_menu
        $queryMenu = "INSERT INTO
            %adm_menu(
                idparent,
                name,
                sequence,
                of_platform,
                is_active,
                image,
                idPlugin
            )
        VALUES
            (
                $idParent,
                '$name',
                $sequence,
                '$of_platform',
                '$is_active',
                '$icon',
                $idPlugin
            )
        ";

        // Insert into core_menu_under
        if (sql_query($queryMenu)) {
            $idMenu = sql_insert_id();
            $queryMenuUnder = "INSERT INTO
                %adm_menu_under(
                    idMenu,
                    default_name,
                    default_op,
                    associated_token,
                    of_platform,
                    sequence,
                    class_file,
                    class_name,
                    mvc_path
                )
            VALUES
                (
                    $idMenu,
                    '$name',
                    '',
                    'view',
                    '$under_of_platform',
                    1,
                    '',
                    '',
                    '$mvcPath'
                )
            ";
            if (sql_query($queryMenuUnder)) {
                return true;
            } else {
                return false;
            }
        } else {
            return false;
        }
    }


    public static function userHasMenuAccess(int $idMenu): bool
    {
        $menu = self::get($idMenu);

        // the Service Account page is closed to operator sessions (the controller enforces it too): hide its entry
        if (($menu->mvc_path ?? '') === 'adm/serviceaccount/show' && \Tangerine365\lib\ServiceAccount\ServiceOperator::isOperatorSession()) {
            return false;
        }

        $aclManager = \Tangerine365\lib\Tangerine365::getAclManager();

        $roleIdst = $aclManager->getRole(false, $menu->role)[0];
        $menuMembers = $aclManager->getRoleMembers($roleIdst);
        $menu_groups = $aclManager->getAllGroupsFromSelection($menuMembers);

        $userId = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst();
        $user_Idsts = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getArrSt();
        $acl = new \Tangerine365ACL();
        $all_user_groups = $acl->getUserGroupsST($userId);
        $user_groups = self::getUserGroupsIdsts($all_user_groups);

        $group_exist = !empty($user_groups) && !empty($menu_groups);
        $user_group_intersect = $group_exist ? array_intersect($user_groups, $menu_groups) : [1];

        $intersect = array_intersect($user_Idsts, $menuMembers);

        // idst 1 (/oc_0) is "Everyone" on the permission page, even beside older entries saved with it
        if (in_array(1, $menuMembers)) {
            return true;
        } elseif ($group_exist) {
            return !empty($user_group_intersect);
        } else {
            return !empty($intersect) || empty($menuMembers);
        }

    }

    public static function getUserGroupsIdsts($all_user_groups)
    {
        $user_groups = [];
        if (!empty($all_user_groups)) {
            $user_group_array = implode(',', $all_user_groups);
            if (!empty($user_group_array)) {
                $query = "select idst_oc from core_org_chart_tree where idst_oc IN(" . $user_group_array . ")";
                $res = sql_query($query);
                if ($res) {
                    while ($row = sql_fetch_assoc($res)) {
                        $user_groups[] = $row['idst_oc'];
                    }
                }
            }
        }
        return $user_groups;
    }

}
