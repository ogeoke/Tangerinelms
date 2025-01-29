<?php

/*
 * Failmailslogger
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\Emaillogger;


class Plugin extends \FormaPlugin
{
    public static function getModule() {
        return "emaillogger";
    }

    public static function install()
    {
        parent::addSetting('log_failed_emails', 'on_off', 10, 'on');
        parent::addSetting('log_successful_emails', 'on_off', 10, 'on');

        $acl_manager = \FormaLms\lib\Forma::getAclManager();
        $permission_admin = [$acl_manager->getGroupST(ADMIN_GROUP_ADMIN)];
        $permission_godadmin = [$acl_manager->getGroupST(ADMIN_GROUP_GODADMIN)];
        $permission_admins = array_merge($permission_admin,$permission_godadmin);

         // CORE MENU
        $menu = ['name' => '_EMAILLOGGER','idParent'=>'4', 'ofPlatform' => 'alms'];
        $menu_under = ['moduleName' => 'emaillogger', 'defaultName' => '_EMAILLOGGER', 'associatedToken' => 'view', 'mvcPath' => 'alms/emaillogger/show', 'ofPlatform' => 'alms'];
        $idMenu = self::addMenu($menu, $menu_under, $permission_admins);

    }

    public static function uninstall()
    {
        // Code to handle plugin uninstallation
    }

    public static function activate()
    {
        // Code to handle plugin activation
        parent::addRequest('alms', 'emaillogger', 'EmailloggerAlmsController', 'EmailloggerAlms');
    }

    public static function deactivate()
    {
        // Code to handle plugin deactivation
    }


}
