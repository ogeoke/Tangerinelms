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

abstract class Tangerine365Plugin
{
    public static function install()
    {
        //code executed after install
    }

    public static function uninstall()
    {
        //code executed after uninstall
    }

    public static function activate()
    {
        //code executed after activation
    }

    public static function deactivate()
    {
        //code executed after deactivation
    }

    public static function img($plugin_name)
    {
        return Tangerine365\lib\Get::rel_path('plugins') . '/' . $plugin_name . '/images';
    }

    public static function css($plugin_name, $css_name)
    {
        Util::get_css(Tangerine365\lib\Get::rel_path('plugins') . '/' . $plugin_name . '/style/' . $css_name, true, true);
    }

    public static function js($plugin_name, $js_name)
    {
        Util::get_js(Tangerine365\lib\Get::rel_path('plugins') . '/' . $plugin_name . '/js/' . $js_name, true, true);
    }

    public static function getPath($file = '')
    {
        return _plugins_ . '/' . static::getName() . '/' . $file;
    }

    public static function getURL($file = '')
    {
        return \Tangerine365\lib\Get::site_url() . _folder_plugins_ . '/' . static::getName() . '/' . $file;
    }

    public static function getName()
    {
        $reflector = new ReflectionClass(get_called_class());
        $fn = $reflector->getFileName();
        $name = basename(dirname($fn));

        return $name;
    }

    public static function getID()
    {
        $pg_adm = new PluginmanagerAdm();
        $plugin_info = $pg_adm->getPluginFromDB(self::getName(), 'name');

        return (int) $plugin_info['plugin_id'];
    }

    public static function addSetting($name, $type, $size, $value = '', $sequence = 0)
    {
        $pg_adm = new PluginmanagerAdm();
        $plugin_info = $pg_adm->getPluginFromDB(self::getName(), 'name');

        // Query to check if the setting exists
        $query_check = " SELECT 1 FROM %adm_setting WHERE param_name = '" . $name . "'";

        $res_check = sql_query($query_check);

        // If it does not exist, insert the new setting
        if ($res_check && sql_num_rows($res_check) <= 0) {
            $query_insert_string = "
            INSERT INTO %adm_setting
            (param_name, param_value, value_type, max_size, pack, regroup, sequence, extra_info, hide_in_modify)
            VALUES ('" . $name . "', '" . $value . "', '" . $type . "', " . $size . ", '" . $plugin_info['name'] . "', " . $plugin_info['regroup'] . ", " . $sequence . ", '','0')";

            sql_query($query_insert_string);
        }

        return true;
    }


    /**
     * Add a route to the specified controller to handle the request.
     *
     * @param $app
     * @param $name
     * @param $controller
     * @param $model
     *
     * @return bool
     */
    public static function addRequest($app, $name, $controller, $model)
    {
        $query_exist = "SELECT id FROM %adm_requests WHERE app='" . $app . "' AND name ='" . $name . "' AND controller='" . $controller . "' AND model='" . $model . "' AND plugin=" . self::getID();
        $res=sql_query($query_exist);
        if($res && sql_num_rows($res)!=0){
            return true;
        }

        $query_insert_string = 'INSERT %adm_requests (app, name, controller, model, plugin) VALUES ';
        $query_insert_string .= "('" . $app . "','" . $name . "','" . $controller . "','" . $model . "'," . self::getID() . ')';
        sql_query($query_insert_string);

        return true;
    }

    /**
     * Add a role.
     *
     * @param string $role
     *
     * @return void
     */
    public static function addRole($role)
    {
        $am = \Tangerine365\lib\Tangerine365::getAclManager();
        if ($role_info = $am->getRole(false, $role)) {
            $idst = $role_info[ACL_INFO_IDST];
        } else {
            $idst = $am->registerRole($role, '', self::getID());
        }

        return $idst;
    }

    /**
     * Register the plugin's administrator permissions ($basePath . $token roles, e.g.
     * '/lms/admin/supportdesk/view'): they are listed in Administrator Profiles and
     * matched by checkPerm(). Super admins always hold them. Safe to run repeatedly.
     *
     * Older plugin versions granted "view" to every administrator through the admin
     * level group, which a profile cannot revoke. While that grant still exists it is
     * replaced, once, by granting $legacyTokens (what those administrators could
     * already do) to every existing administrator profile, so nobody loses access.
     *
     * @param string $basePath     role prefix, ending with '/'
     * @param array  $tokens       every permission token the plugin checks
     * @param array  $legacyTokens tokens existing profiles keep when migrating
     */
    public static function registerAdminPermissions($basePath, array $tokens, array $legacyTokens = ['view'])
    {
        $am = \Tangerine365\lib\Tangerine365::getAclManager();
        $godAdmin = $am->getGroupST(ADMIN_GROUP_GODADMIN);

        $roles = [];
        foreach ($tokens as $token) {
            $roles[$token] = self::addRole($basePath . $token);
            $am->addToRole($roles[$token], $godAdmin);
        }

        $adminLevel = (int) $am->getGroupST(ADMIN_GROUP_ADMIN);
        $res = sql_query('SELECT r.idst FROM %adm_role r JOIN %adm_role_members rm ON rm.idst = r.idst'
            . " WHERE r.roleid = '" . $basePath . "view' AND rm.idstMember = " . $adminLevel);
        $legacyGrants = [];
        while ($res && (list($idst) = sql_fetch_row($res))) {
            $legacyGrants[] = $idst;
        }
        if (empty($legacyGrants)) {
            return;
        }

        $profiles = sql_query("SELECT idst FROM %adm_group WHERE groupid LIKE '/framework/adminrules/%'");
        while ($profiles && (list($profile) = sql_fetch_row($profiles))) {
            foreach ($legacyTokens as $token) {
                $am->addToRole($roles[$token], $profile);
            }
        }
        foreach ($legacyGrants as $idst) {
            $am->removeFromRole($idst, $adminLevel);
        }
    }

    /**
     * Add new menu item and create the required role using the plug-in ID reference.
     *
     * @param array      $menu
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
     * @param array      $roleMembers
     *
     * @return int|false
     */
    public static function addMenu($menu, $menuUnder = null, $roleMembers = [])
    {
        return CoreMenu::addMenu($menu, $menuUnder, $roleMembers, self::getID());
    }

    /**
     * Add a menu visible to every user, including tenant and 1Gov users (see CoreMenu::addGlobalMenu()).
     * Idempotent: call it from install() and update() so existing menus get their role corrected too.
     * $menuUnder needs moduleName, defaultName, associatedToken and mvcPath.
     *
     * @return int|false
     */
    public static function addGlobalMenu($menu, $menuUnder)
    {
        return CoreMenu::addGlobalMenu($menu, $menuUnder, self::getID());
    }

    /**
     * Add menu item in admin area using plug-in ID reference.
     *
     * @deprecated
     *
     * @param string $name
     * @param string $mvcPath
     * @param bool   $parent
     * @param string $icon
     * @param bool   $is_active
     * @param string $of_platform
     *
     * @return void
     */
    public static function addCoreMenu($name, $mvcPath, $parent = false, $icon = '', $is_active = false, $of_platform = 'framework')
    {
        CoreMenu::addMenuChild($name, $mvcPath, 'framework', $of_platform, $parent, $icon, $is_active, self::getID());
    }

    /**
     * Add menu item in LMS area using plug-in ID reference.
     *
     * @deprecated
     *
     * @param string $name
     * @param string $mvcPath
     * @param bool   $parent
     * @param string $icon
     * @param bool   $is_active
     * @param string $of_platform
     *
     * @return void
     */
    public static function addLmsMenu($name, $mvcPath, $parent = false, $icon = '', $is_active = false, $of_platform = 'lms')
    {
        CoreMenu::addMenuChild($name, $mvcPath, 'lms', $of_platform, $parent, $icon, $is_active, self::getID());
    }
}
