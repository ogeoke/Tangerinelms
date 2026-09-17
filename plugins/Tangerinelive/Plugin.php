<?php

/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2022 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\Tangerinelive;

defined('IN_FORMA') or exit('Direct access is forbidden.');

require_once _lms_ . '/lib/lib.levels.php';
require_once _base_ . '/lib/lib.modulemanager.php';

class Plugin extends \FormaPlugin
{
    public static function getModule()
    {
        return 'tangerinelive';
    }

    public static function install()
    {
        self::registerSettings();

        $acl_manager = \FormaLms\lib\Forma::getAclManager();

        $permission_admin = [$acl_manager->getGroupST(ADMIN_GROUP_ADMIN)];
        $permission_godadmin = [$acl_manager->getGroupST(ADMIN_GROUP_GODADMIN)];
        $permission_admins = array_merge($permission_admin, $permission_godadmin);

        $menu = [
            'name' => '_TANGERINELIVE',
            'idParent' => 'NULL',
            'ofPlatform' => 'alms',
            'image' => '<i class="fa fa-video fa-fw"></i>'
        ];
        $menu_under = [
            'moduleName' => 'tangerinelive',
            'defaultName' => '_TANGERINELIVE',
            'associatedToken' => 'view',
            'mvcPath' => 'alms/tangerinelive/show',
            'ofPlatform' => 'alms'
        ];

        self::addMenu($menu, $menu_under, $permission_admins);

        self::addRequest('lms', 'tangerinelive', 'TangerineliveLmsController', 'TangerineliveLms');
        self::addRequest('alms', 'tangerinelive', 'TangerineliveAlmsController', 'TangerineliveAlms');
    }

    public static function uninstall()
    {
    }

    public static function activate()
    {
        self::registerSettings();
        self::registerVideoconferenceModule();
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
        // Zoom Meeting SDK credentials are distinct from the Server-to-Server OAuth
        // credentials above: the SDK key/secret are used only to compute the
        // client-side meeting signature and must never be sourced from the OAuth
        // client_id/client_secret pair.
        parent::addSetting('tangerinelive_zoom_sdk_key', 'string', 255, '');
        parent::addSetting('tangerinelive_zoom_sdk_secret', 'string', 255, '');

        parent::addSetting('tangerinelive_msteams_tenant_id', 'string', 255, '');
        parent::addSetting('tangerinelive_msteams_client_id', 'string', 255, '');
        parent::addSetting('tangerinelive_msteams_client_secret', 'string', 255, '');
        // Used by OrganizerResolver when a meeting's creator has no matching
        // Microsoft 365 account (see Features/lib/OrganizerResolver.php).
        parent::addSetting('tangerinelive_msteams_default_organizer', 'string', 255, '');

        // Security-relevant, default OFF: on a cloud/multi-tenant install, a
        // tenant with no provider_config row of its own does NOT inherit the
        // default/enterprise or legacy global Zoom/Teams credentials unless an
        // admin explicitly opts in here. Without this, an unconfigured tenant
        // would silently start creating meetings under another tenant's (or
        // the platform operator's own) Microsoft/Zoom identity — see
        // ProviderConfigResolver::resolve(). Irrelevant on non-cloud installs
        // (there is only one "tenant", so fallback is always safe there).
        parent::addSetting('tangerinelive_allow_tenant_provider_fallback', 'on_off', 1, 'off');
    }
}
