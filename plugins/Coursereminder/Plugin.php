<?php

/*
 * Coursereminder
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\Coursereminder;


class Plugin extends \Tangerine365Plugin
{
    public static function getModule() {
        return "coursereminder";
    }

    public static function install()
    {
        $acl_manager = \Tangerine365\lib\Tangerine365::getAclManager();

        $permission_admin = [$acl_manager->getGroupST(ADMIN_GROUP_ADMIN)];
        $permission_godadmin = [$acl_manager->getGroupST(ADMIN_GROUP_GODADMIN)];
        $permission_admins = array_merge($permission_admin,$permission_godadmin);

        $currentDate = date("Y-m-d");

        parent::addSetting('coursereminder_reminder_start_date', 'date_field', 50, $currentDate);
        parent::addSetting('coursereminder_reminder_batch_size', 'int', 100, 10);
        parent::addSetting('coursereminder_reminder_max_attempt', 'int', 10, 3);

         // CORE MENU
        $menu = ['name' => '_COURSE_REMINDER','idParent'=>'2', 'ofPlatform' => 'alms'];
        $menu_under = ['moduleName' => 'coursereminder', 'defaultName' => '_COURSE_REMINDER', 'associatedToken' => 'view', 'mvcPath' => 'alms/coursereminder/show', 'ofPlatform' => 'alms'];
        $idMenu = self::addMenu($menu, $menu_under, $permission_admins);

        self::addRequest('alms', 'coursereminder', 'CoursereminderAlmsController', 'CoursereminderAlms');
    }

    public static function uninstall()
    {
        // Code to handle plugin uninstallation
    }

    public static function activate()
    {
        // Code to handle plugin activation
        parent::addRequest('alms', 'coursereminder', 'CoursereminderAlmsController', 'CoursereminderAlms');
        self::installReminderTemplate();
        self::installReminderIntevral();
    }

    /**
     * Update to 1.1 (reminder intervals per course). The database changes are in db/<driver>/update.sql, which the Plugin manager imports before this
     * runs; this makes sure the request of the plugin is registered. Safe to run again.
     */
    public static function update($pluginName = null, $pluginVersion = null)
    {
        parent::addRequest('alms', 'coursereminder', 'CoursereminderAlmsController', 'CoursereminderAlms');

        return true;
    }

    public static function deactivate()
    {
        // Code to handle plugin deactivation
    }

    public static function installReminderTemplate(){
        require_once \Tangerine365\lib\Tangerine365::inc(_plugins_ . '/Coursereminder/Features/appLms/admin/models/CoursereminderAlms.php');

        $reminders = [
            [
                'reminderType' => "course_login",
                'message' => "Dear <strong>[user]</strong>,<br /><br />It's been <strong>[period] </strong>since you have been enrolled to the course;&nbsp;<strong>\"[course]\"</strong>. <br />Please remember to log in and start the course at your earliest convenience.<br /><br />Best regards,",
                'subject' => "Reminder: Start Your [course] Journey Today!"
            ],
            [
                'reminderType' => "course_start",
                'message' => "Dear <strong>[user]</strong>,<br /><br />Just a quick reminder that your course<strong> \"[course]\"</strong>, starts in<strong>&nbsp;[period]</strong>. Get ready to dive in and enhance your skills!<br /><br />See you there!<br /><br />Best regards,",
                'subject' => "Your [course] Begins Soon – Get Ready!"
            ],
            [
                'reminderType' => "course_end",
                'message' => "Dear <strong>[user]</strong>,<br /><br />The course <strong>\"[course]\" </strong>will close in<strong> [period]</strong>&nbsp;.&nbsp;Please ensure you log in to complete the course before the deadline.<br /><br />Keep up the good work!<br /><br />Best regards,",
                'subject' => "Last Chance: Complete [course] Before It Ends!"
            ],
        ];

        $model = new \CoursereminderAlms();
        foreach($reminders as $reminder){
            $model->saveReminder($reminder['reminderType'], $reminder['message'], $reminder['subject']);
        }
    }

    public static function installReminderIntevral(){
        require_once \Tangerine365\lib\Tangerine365::inc(_plugins_ . '/Coursereminder/Features/appLms/admin/models/CoursereminderAlms.php');
        $reminderTypes = ['course_login', 'course_start', 'course_end'];
        $model = new \CoursereminderAlms();
        foreach($reminderTypes as $reminderType){
            $model->saveReminderInterval($reminderType,'',5,0,0);
        }
    }


}
