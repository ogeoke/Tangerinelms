<?php

/*
 * Failmailslogger
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\Coursereco;


class Plugin extends \Tangerine365Plugin
{
    public static function getModule() {
        return "coursereco";
    }

    public static function install()
    {
        $acl_manager = \Tangerine365\lib\Tangerine365::getAclManager();
        $permission_admin = [$acl_manager->getGroupST(ADMIN_GROUP_ADMIN)];
        $permission_godadmin = [$acl_manager->getGroupST(ADMIN_GROUP_GODADMIN)];
        $permission_admins = array_merge($permission_admin,$permission_godadmin);

         // CORE MENU
        $menu = ['name' => '_COURSE_RECOMMENDATION','idParent'=>'2', 'ofPlatform' => 'alms'];
        $menu_under = ['moduleName' => 'coursereco', 'defaultName' => '_COURSE_RECOMMENDATION', 'associatedToken' => 'view', 'mvcPath' => 'alms/coursereco/show', 'ofPlatform' => 'alms'];
        $idMenu = self::addMenu($menu, $menu_under, $permission_admins);

    }

    public static function uninstall()
    {
        // Code to handle plugin uninstallation
    }

    public static function activate()
    {
        // Code to handle plugin activation
        parent::addRequest('alms', 'coursereco', 'CourserecoAlmsController', 'CourserecoAlms');
    }

    public static function update($pluginName = null, $pluginVersion = null)
    {
        // the table change of 1.1 is in db/mysqli/update.sql, which the Plugin manager imports before this runs
        parent::addRequest('alms', 'coursereco', 'CourserecoAlmsController', 'CourserecoAlms');

        return true;
    }

    public static function deactivate()
    {
        // Code to handle plugin deactivation
    }


}
