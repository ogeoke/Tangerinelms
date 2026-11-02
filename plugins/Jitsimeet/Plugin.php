<?php

/*
 * Jitsimeet
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\Jitsimeet;

require_once _lms_ . '/lib/lib.levels.php';
require_once _base_ . '/lib/lib.modulemanager.php';

class Plugin extends \Tangerine365Plugin
{
    public static function getModule() {
        return "jitsimeet";
    }

    public static function install()
    {
        parent::addSetting('jitsimeet_url', 'string', 255, '');
        parent::addSetting('jitsimeet_appid', 'string', 255, '');
        parent::addSetting('jitsimeet_apikeyid', 'string', 255, '');
        parent::addSetting('jitsimeet_apikey', 'textarea', 65535, '');

        self::addRequest('lms', 'jitsimeet', 'JitsimeetLmsController', 'JitsimeetLms');

    }

    public static function uninstall()
    {

    }

    public static function activate()
    {
        self::registerJitsiMeetModule();
    }

    public static function deactivate()
    {
        self::removeJitsiMeetModule();
    }

    private static function registerJitsiMeetModule()
    {
        $moduleManager = new \ModuleManager('jitsimeet', 'Jitsimeet Video Conference', [
            'default_op' => 'show',
            'default_name' => '_JITSI_MEET_VIDEO_CONFERENCING',
            'file_name' => 'class.jitsimeet.php',
            'class_name' => 'Module_Jitsimeet',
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
            ]
        ]);

        $moduleManager->installModule();
        $moduleManager->addModuleToLmsMenu();
        $moduleManager->addModuleToCourses('Collaborative Area');
    }

    private static function removeJitsiMeetModule() {
        $moduleManager = new \ModuleManager('jitsimeet', 'Jitsimeet Video Conference');
        $moduleManager->uninstallModule('Collaborative Area');
    }

}
