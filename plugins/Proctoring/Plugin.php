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
        parent::addSetting('Proctoring_rules', 'tinymyce_textarea', 65535, '
            <ul class ="test_info_list">
                <li>You must not close the recording window.</li>
                <li>You must not use any unauthorized materials or aids during the exam.</li>
                <li>You must not communicate with anyone else during the exam.</li>
                <li>You must keep your webcam on and positioned so that your face and hands are visible throughout the exam.</li>
                <li>You must not leave the exam environment until you have completed and submitted your exam.</li>
                <li>You understand that any violation of these rules may result in penalties, including disqualification from the exam.</li>
            </ul>
        ');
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
