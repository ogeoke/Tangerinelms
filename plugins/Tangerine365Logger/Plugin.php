<?php

/*
 * Tangerine365Logger
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\Tangerine365Logger;


class Plugin extends \Tangerine365Plugin
{
    public static function getModule() {
        return "tangerine365logger";
    }

    public static function install()
    {
        $acl_manager = \Tangerine365\lib\Tangerine365::getAclManager();

        $permission_admin = [$acl_manager->getGroupST(ADMIN_GROUP_ADMIN)];
        $permission_godadmin = [$acl_manager->getGroupST(ADMIN_GROUP_GODADMIN)];
        $permission_admins = array_merge($permission_admin,$permission_godadmin);

        parent::addSetting('lmslogger_enable_activitylogs', 'on_off', 10, 'on');
        parent::addSetting('lmslogger_enable_systemlogs', 'on_off', 10, 'on');

         // CORE MENU
        $menu = ['name' => '_LMSLOGGER','idParent'=>'4', 'ofPlatform' => 'alms'];
        $menu_under = ['moduleName' => 'tangerine365logger', 'defaultName' => '_LMSLOGGER', 'associatedToken' => 'view', 'mvcPath' => 'alms/lmslogger/show', 'ofPlatform' => 'alms'];
        $idMenu = self::addMenu($menu, $menu_under, $permission_admins);

        self::addRequest('alms', 'lmslogger', 'LmsloggerAlmsController', 'LmsloggerAlms');


    }

    public static function update($pluginName = null, $pluginVersion = null)
    {
        parent::addSetting('lmslogger_enable_activitylogs', 'on_off', 10, 'on');
        parent::addSetting('lmslogger_enable_systemlogs', 'on_off', 10, 'on');
        parent::addRequest('alms', 'lmslogger', 'LmsloggerAlmsController', 'LmsloggerAlms');
        return true;
    }

    public static function uninstall()
    {
        // Code to handle plugin uninstallation
    }

    public static function activate()
    {
        // Code to handle plugin activation
        parent::addRequest('alms', 'lmslogger', 'LmsloggerAlmsController', 'LmsloggerAlms');

    }

    public static function deactivate()
    {
        // Code to handle plugin deactivation
    }


}
