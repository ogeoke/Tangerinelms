<?php

/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\Proctoring;

use FormaLms\lib\Get;

class Plugin extends \FormaPlugin
{
    public static function getModule() {
        return "proctoring";
    }

    public static function install()
    {
        parent::addSetting('Proctoring_record_camera', 'on_off', 10, 'on');
        parent::addSetting('Proctoring_record_screen', 'on_off', 10, 'on');
        self::addRequest('lms', 'proctoring', 'ProctoringController', 'ProctoringModel');
    }

    public static function uninstall()
    {
        // Code to handle plugin uninstallation
    }

    public static function activate()
    {
        // Code to handle plugin activation
    }

    public static function deactivate()
    {
        // Code to handle plugin deactivation
    }
}
