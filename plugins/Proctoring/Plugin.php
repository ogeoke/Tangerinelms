<?php

/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\Proctoring;

class Plugin extends \Tangerine365Plugin
{
    public static function getModule()
    {
        return "proctoring";
    }

    public static function install()
    {
        $acl_manager = \Tangerine365\lib\Tangerine365::getAclManager();

        $permission_admin = [$acl_manager->getGroupST(ADMIN_GROUP_ADMIN)];
        $permission_godadmin = [$acl_manager->getGroupST(ADMIN_GROUP_GODADMIN)];
        $permission_admins = array_merge($permission_admin,$permission_godadmin);

        parent::addSetting('Proctoring_record_camera', 'on_off', 10, 'on');
        parent::addSetting('Proctoring_record_screen', 'on_off', 10, 'on');
        parent::addSetting('Proctoring_face_detection', 'on_off', 10, 'on');
        //parent::addSetting('Proctoring_fullscreen_detection', 'on_off', 10, 'on');
        parent::addSetting('Proctoring_tabswitch_detection', 'on_off', 10, 'on');
        parent::addSetting('Proctoring_multiplemonitors_detection', 'on_off', 10, 'on');
        parent::addSetting('Proctoring_violation_interval', 'int', 10, '30');
        // what happens when an attempt has many violations: flag it (default), or fail it, after this many violations (0 = nothing happens by itself)
        parent::addSetting('Proctoring_violation_action', 'string', 8, 'flag');
        parent::addSetting('Proctoring_violation_limit', 'int', 4, '10');
        // the space of the client for recordings in megabytes (0 = no limit); recordings are deleted after 90 days, the same for everyone
        parent::addSetting('Proctoring_storage_limit_mb', 'int', 9, '0');
        // the summary e-mail of a proctored test (one for the whole test, with a CSV file) and the hours after its last attempt before it is sent
        parent::addSetting('Proctoring_summary_email', 'on_off', 10, 'on');
        parent::addSetting('Proctoring_summary_quiet_hours', 'int', 3, '3');
        // the notifications are events of the Event Manager (Admin > Settings > Event manager)
        require_once __DIR__ . '/Features/lib/ProctoringEvents.php';
        \ProctoringEvents::registerAll();
        parent::addSetting('Proctoring_rules', 'tinymyce_textarea', 65535, '
            <ul class="test_info_list">
                <li>You must not close the recording window.</li>
                <li>You must not use any unauthorized materials or aids during the exam.</li>
                <li>You must not communicate with anyone else during the exam.</li>
                <li>You must keep your webcam on and positioned so that your face and hands are visible throughout the exam.</li>
                <li>You must remain in a well-lit environment to ensure your face is clearly visible.</li>
                <li>You must not use multiple monitors during the exam.</li>
                <li>You must not switch tabs, windows, or applications during the exam.</li>
                <li>You must not leave the exam environment until you have completed and submitted your exam.</li>
                <li>You understand that any violation of these rules may result in penalties, including disqualification from the exam.</li>
            </ul>
        ');

        // CORE MENU
        $menu = ['name' => '_PROCTORING','idParent'=>'2', 'ofPlatform' => 'alms'];
        $menu_under = ['moduleName' => 'proctoring', 'defaultName' => '_PROCTORING', 'associatedToken' => 'view', 'mvcPath' => 'alms/proctoring/show', 'ofPlatform' => 'alms'];
        $idMenu = self::addMenu($menu, $menu_under, $permission_admins);

        self::addRequest('lms', 'proctoring', 'ProctoringController', 'ProctoringModel');
        self::addRequest('alms', 'proctoring', 'ProctoringAlmsController', 'ProctoringAlms');

        self::updateDatabaseColumns();
    }

    public static function uninstall()
    {
        // Code to handle plugin uninstallation
    }

    public static function activate()
    {
        // Code to handle plugin activation
        parent::addRequest('alms', 'proctoring', 'ProctoringAlmsController', 'ProctoringAlms');
        parent::addSetting('Proctoring_violation_action', 'string', 8, 'flag');
        parent::addSetting('Proctoring_violation_limit', 'int', 4, '10');
        // the space of the client for recordings in megabytes (0 = no limit); recordings are deleted after 90 days, the same for everyone
        parent::addSetting('Proctoring_storage_limit_mb', 'int', 9, '0');
        // the summary e-mail of a proctored test (one for the whole test, with a CSV file) and the hours after its last attempt before it is sent
        parent::addSetting('Proctoring_summary_email', 'on_off', 10, 'on');
        parent::addSetting('Proctoring_summary_quiet_hours', 'int', 3, '3');
        // the notifications are events of the Event Manager (Admin > Settings > Event manager)
        require_once __DIR__ . '/Features/lib/ProctoringEvents.php';
        \ProctoringEvents::registerAll();
    }

    public static function deactivate()
    {
        // Code to handle plugin deactivation
    }


    private static function updateDatabaseColumns(){
        $db_type = getDatabaseDriver();

        //check if the column exists
        if(!sql_column_exists('learning_testtrack','proctoring_video_path')){
            if($db_type == 'mssql'){
                $learning_testtrack_query = "ALTER TABLE learning_testtrack ADD proctoring_video_path VARCHAR(255) NULL";
            }else{
                $learning_testtrack_query = "ALTER TABLE learning_testtrack ADD COLUMN proctoring_video_path VARCHAR(255) NULL";
            }
            sql_query($learning_testtrack_query);
        }

        if(!sql_column_exists('learning_test','enable_proctoring')){
            if($db_type == 'mssql'){
                $learning_test_query = "ALTER TABLE learning_test ADD enable_proctoring INT NOT NULL DEFAULT 0";
            }else{
                $learning_test_query = "ALTER TABLE learning_test ADD COLUMN enable_proctoring INT NOT NULL DEFAULT 0";
            }
            sql_query($learning_test_query);
        }
    }
}
