<?php


/*
 * LicenseManager
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\RegCodeManager;

defined('IN_FORMA') or exit('Direct access is forbidden.');

class Plugin extends \FormaPlugin
{
    public static function install(){
        $acl_manager = \FormaLms\lib\Forma::getAclManager();

        $permission_admin = [$acl_manager->getGroupST(ADMIN_GROUP_ADMIN)];
        $permission_godadmin = [$acl_manager->getGroupST(ADMIN_GROUP_GODADMIN)];
        $permission_admins = array_merge($permission_admin,$permission_godadmin);

         // CORE MENU
        $menu = ['name' => '_REGCODEMANAGER','idParent'=>'52', 'ofPlatform' => 'alms'];
        $menu_under = ['moduleName' => 'regcodeman', 'defaultName' => '_REGCODEMANAGER', 'associatedToken' => 'view', 'mvcPath' => 'alms/regcodeman/show', 'ofPlatform' => 'alms'];
        $idMenu = self::addMenu($menu, $menu_under, $permission_admins);

        parent::addSetting('regcodeman_code_length', 'int', 100, 10);

        self::addRequest('alms', 'regcodeman', 'RegcodemanAlmsController', 'RegcodemanAlms');
    }

    public static function uninstall(){

    }

    public static function activate(){

    }

    public static function deactivate(){

    }
}
