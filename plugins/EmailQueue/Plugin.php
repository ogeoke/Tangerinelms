<?php

/*
 * Failmailslogger
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\EmailQueue;


class Plugin extends \Tangerine365Plugin
{
    public static function getModule() {
        return "emailqueue";
    }

    public static function install()
    {
        parent::addSetting('emailqueue_batch_size', 'int', 100, 5);
        parent::addSetting('emailqueue_maxmax_attempts', 'int ', 100, 3);

        $acl_manager = \Tangerine365\lib\Tangerine365::getAclManager();
        $permission_admin = [$acl_manager->getGroupST(ADMIN_GROUP_ADMIN)];
        $permission_godadmin = [$acl_manager->getGroupST(ADMIN_GROUP_GODADMIN)];
        $permission_admins = array_merge($permission_admin,$permission_godadmin);

         // CORE MENU
        $menu = ['name' => '_EMAILQUEUE','idParent'=>'4', 'ofPlatform' => 'alms'];
        $menu_under = ['moduleName' => 'emailqueue', 'defaultName' => '_EMAILQUEUE', 'associatedToken' => 'view', 'mvcPath' => 'alms/emailqueue/show', 'ofPlatform' => 'alms'];
        $idMenu = self::addMenu($menu, $menu_under, $permission_admins);

    }

    public static function uninstall()
    {
        // Code to handle plugin uninstallation
    }

    public static function activate()
    {
        // Code to handle plugin activation
        parent::addRequest('alms', 'emailqueue', 'EmailqueueAlmsController', 'EmailqueueAlms');
    }

    public static function deactivate()
    {
        // Code to handle plugin deactivation
    }


}
