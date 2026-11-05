<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2022 (Forma), https://www.formalms.org
 */

namespace Plugin\Tangerinelive;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _lms_ . '/lib/lib.levels.php';
require_once _base_ . '/lib/lib.modulemanager.php';

class Plugin extends \Tangerine365Plugin
{
    /**
     * Administrator Profile permissions for the admin settings area
     * (meetings are course-scoped and use the course module permissions).
     *   view: provider overview, mod: change default provider / provider configuration.
     */
    public const ADMIN_PERMISSIONS = ['view', 'mod'];

    public static function getModule()
    {
        return 'tangerinelive';
    }

    public static function install()
    {
        self::registerSettings();

        $acl_manager = \Tangerine365\lib\Tangerine365::getAclManager();

        // Other administrators get access through their Administrator Profile.
        $permission_godadmin = [$acl_manager->getGroupST(ADMIN_GROUP_GODADMIN)];

        $menu = [
            'name' => '_TANGERINELIVE',
            'idParent' => 'NULL',
            'ofPlatform' => 'alms',
            'image' => '<i data-lucide="video"></i>'
        ];
        $menu_under = [
            'moduleName' => 'tangerinelive',
            'defaultName' => '_TANGERINELIVE',
            'associatedToken' => 'view',
            'mvcPath' => 'alms/tangerinelive/show',
            'ofPlatform' => 'alms'
        ];

        self::addMenu($menu, $menu_under, $permission_godadmin);

        self::addRequest('lms', 'tangerinelive', 'TangerineliveLmsController', 'TangerineliveLms');
        self::addRequest('alms', 'tangerinelive', 'TangerineliveAlmsController', 'TangerineliveAlms');
        parent::registerAdminPermissions('/lms/admin/tangerinelive/', self::ADMIN_PERMISSIONS);
    }

    public static function update()
    {
        self::registerSettings();
        parent::registerAdminPermissions('/lms/admin/tangerinelive/', self::ADMIN_PERMISSIONS);
    }

    public static function uninstall()
    {
    }

    public static function activate()
    {
        self::registerSettings();
        self::registerVideoconferenceModule();
        parent::registerAdminPermissions('/lms/admin/tangerinelive/', self::ADMIN_PERMISSIONS);
    }

    public static function deactivate()
    {
        self::removeVideoconferenceModule();
    }

    private static function registerVideoconferenceModule()
    {
        $moduleManager = new \ModuleManager('tangerinelive', 'Video Conference', [
            'default_op' => 'show',
            'default_name' => '_VIDEOCONFERENCE',
            'file_name' => 'class.tangerinelive.php',
            'class_name' => 'Module_Tangerinelive',
            'main_module_id' => 3,
            'module_info' => 'plugin',
            'permissions' => [
                7 => ['view' => 1, 'mod' => 1],
                6 => ['view' => 1, 'mod' => 1],
                5 => ['view' => 1, 'mod' => 1],
                4 => ['view' => 1],
                3 => ['view' => 1],
                2 => ['view' => 1],
                1 => ['view' => 1],
            ],
        ]);

        $moduleManager->installModule();
        $moduleManager->addModuleToLmsMenu();
        $moduleManager->addModuleToCourses('Collaborative Area');
    }

    private static function removeVideoconferenceModule()
    {
        $moduleManager = new \ModuleManager('tangerinelive', 'Video Conference');
        $moduleManager->uninstallModule('Collaborative Area');
    }

    private static function registerSettings()
    {
        // Register all settings to core_setting table with 'Tangerinelive' pack
        parent::addSetting('tangerinelive_default_provider', 'string', 255, 'jitsimeet');
        parent::addSetting('tangerinelive_zoom_enabled', 'on_off', 1, 'on');
        parent::addSetting('tangerinelive_jitsimeet_enabled', 'on_off', 1, 'on');
        parent::addSetting('tangerinelive_msteams_enabled', 'on_off', 1, 'off');

        parent::addSetting('tangerinelive_jitsimeet_domain', 'string', 255, 'meet.jitsi.si');
        parent::addSetting('tangerinelive_jitsimeet_app_id', 'string', 255, '');
        parent::addSetting('tangerinelive_jitsimeet_api_key_id', 'string', 255, '');
        parent::addSetting('tangerinelive_jitsimeet_app_secret', 'textarea', 65535, '');

        parent::addSetting('tangerinelive_zoom_account_id', 'string', 255, '');
        parent::addSetting('tangerinelive_zoom_client_id', 'string', 255, '');
        parent::addSetting('tangerinelive_zoom_client_secret', 'string', 255, '');
        parent::addSetting('tangerinelive_zoom_sdk_key', 'string', 255, '');
        parent::addSetting('tangerinelive_zoom_sdk_secret', 'string', 255, '');

        parent::addSetting('tangerinelive_msteams_tenant_id', 'string', 255, '');
        parent::addSetting('tangerinelive_msteams_client_id', 'string', 255, '');
        parent::addSetting('tangerinelive_msteams_client_secret', 'string', 255, '');
        parent::addSetting('tangerinelive_msteams_default_organizer', 'string', 255, '');

        parent::addSetting('tangerinelive_allow_tenant_provider_fallback', 'on_off', 1, 'off');
    }
}
