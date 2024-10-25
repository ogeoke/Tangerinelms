<?php

/*
 * Failmailslogger
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\Failmailslogger;


class Plugin extends \FormaPlugin
{
    public static function getModule() {
        return "failmailslogger";
    }

    public static function install()
    {
        $acl_manager = \FormaLms\lib\Forma::getAclManager();

        $permission_admin = [$acl_manager->getGroupST(ADMIN_GROUP_ADMIN)];
        $permission_godadmin = [$acl_manager->getGroupST(ADMIN_GROUP_GODADMIN)];
        $permission_admins = array_merge($permission_admin,$permission_godadmin);

        parent::addSetting('failmailslogger_enable_logger', 'on_off', 10, 'on');

         // CORE MENU
        $menu = ['name' => '_FAILMAILSLOGGER','idParent'=>'4', 'ofPlatform' => 'alms'];
        $menu_under = ['moduleName' => 'failmailslogger', 'defaultName' => '_FAILMAILSLOGGER', 'associatedToken' => 'view', 'mvcPath' => 'alms/mailslogger/show', 'ofPlatform' => 'alms'];
        $idMenu = self::addMenu($menu, $menu_under, $permission_admins);

        self::addRequest('alms', 'mailslogger', 'MailsloggerAlmsController', 'MailsloggerAlms');
    }

    public static function uninstall()
    {
        // Code to handle plugin uninstallation
    }

    public static function activate()
    {
        // Code to handle plugin activation
        parent::addRequest('alms', 'mailslogger', 'MailsloggerAlmsController', 'MailsloggerAlms');
    }

    public static function deactivate()
    {
        // Code to handle plugin deactivation
    }


}
