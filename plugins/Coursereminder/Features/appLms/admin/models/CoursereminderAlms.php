<?php

/*
 * Coursereminder
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

class CoursereminderAlms extends Model
{
    protected $db;

    public function __construct()
    {
        $this->db = \Tangerine365\db\DbConn::getInstance();
        parent::__construct();
    }

    public function saveReminder($reminderType, $message, $subject, $isActive = 1){
        $message = sanitizeData($message);
        $reminderType = sanitizeData($reminderType);
        $subject = sanitizeData($subject);
        $reminder_exists = $this->reminderExists($reminderType);
        $tenant_query = getTenantQuery('learning_course_reminders');
        if ($reminder_exists) {
            $query = "UPDATE learning_course_reminders SET message = '$message', subject='$subject', is_active = $isActive, updated_at = ". sql_get_current_date() . " WHERE reminder_type = '$reminderType' $tenant_query";
        } else {
            $query = "INSERT INTO learning_course_reminders (reminder_type, message, subject, is_active) VALUES ('$reminderType', '$message', '$subject', $isActive)";
        }
        $res = sql_query($query);
        if(!$reminder_exists && $res){
            updateTenantIdAfterInsert("learning_course_reminders", null);
        }
        return $res ? true : false;
    }

    private function reminderExists($reminderType){
        if(empty($reminderType)){
            return false;
        }
        $tenant_query = getTenantQuery('learning_course_reminders');
        $query = "SELECT id FROM learning_course_reminders WHERE reminder_type = '$reminderType' $tenant_query";

        $res = sql_query($query);

        if($res && sql_num_rows($res) > 0){
            return true;
        }

        return false;
    }


    public function getReminders($reminderType=null, $onlyActive=false)
    {
        $reminders = [];
        $tenant_query = getTenantQuery('learning_course_reminders');
        $query = "SELECT id, reminder_type, message, subject, is_active FROM learning_course_reminders ";

        if(!empty($reminderType)){
            $query .= " WHERE reminder_type = '$reminderType' $tenant_query";
        }

        if($onlyActive){
            $query .= " WHERE is_active = 1";
        }

        $res = sql_query($query);
        if(!empty($reminderType)){
            // Intervals are saved independently of the message row, so read them even when that row is missing
            $reminders = ($res && sql_num_rows($res) > 0) ? sql_fetch_assoc($res) : ['reminder_type' => $reminderType];
            $reminders['intervals'] = $this->getReminderInterval($reminderType);
        }
        elseif($res && sql_num_rows($res) > 0){
            while($row = sql_fetch_assoc($res)){
                $intervals = $this->getReminderInterval($row['reminder_type']);
                $row['intervals'] = $intervals;
                $reminders[] = $row;
            }
        }

        return $reminders;
    }

    public function saveReminderInterval($reminderType, $intervalId, $days, $hours, $mins)
    {
        $interval_exists = $this->reminderIntervalExists($reminderType, $intervalId);
        $tenant_query = getTenantQuery('learning_course_reminders_interval');
        if (empty($intervalId)) {
            $intervalId = $this->getReminderIntervalId($reminderType, $days, $hours, $mins);
        }

        if ($interval_exists) {
            $query = "UPDATE learning_course_reminders_interval SET days = $days, hours = $hours, mins = $mins, updated_at = ". sql_get_current_date() . " WHERE reminder_type = '$reminderType' AND id = $intervalId $tenant_query";
        } else {
            $query = "INSERT INTO learning_course_reminders_interval (reminder_type, days, hours, mins) VALUES ('$reminderType', $days, $hours, $mins)";
        }
        $res = sql_query($query);
        if($res && !$interval_exists)
            updateTenantIdAfterInsert("learning_course_reminders_interval", null);
        return $res ? true : false;
    }

    private function reminderIntervalExists($reminderType, $intervalId) {
        if (empty($reminderType) || empty($intervalId)) {
            return false;
        }
        $tenant_query = getTenantQuery('learning_course_reminders_interval');
        $query = "SELECT id FROM learning_course_reminders_interval WHERE reminder_type = '$reminderType' AND id = $intervalId $tenant_query";
        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            return true;
        }

        return false;
    }

    private function getReminderIntervalId($reminderType, $days, $hours, $mins) {
        $tenant_query = getTenantQuery('learning_course_reminders_interval');
        $query = "SELECT id FROM learning_course_reminders_interval WHERE reminder_type = '$reminderType' AND days = $days AND hours = $hours AND mins = $mins $tenant_query";
        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            $row = sql_fetch_assoc($res);
            return $row['id'];
        }

        return 0;
    }

    public function getReminderInterval($reminderType)
    {
        $intervals = [];
        $tenant_query = getTenantQuery('learning_course_reminders_interval');
        $query = "SELECT id, reminder_type, days, hours, mins, created_at, updated_at FROM learning_course_reminders_interval WHERE reminder_type = '$reminderType' $tenant_query ORDER BY days ASC, hours ASC, mins ASC";
        $res = sql_query($query);
        if($res && sql_num_rows($res) > 0){
            while($row = sql_fetch_assoc($res)){
                $intervals[] = $row;
            }
        }

        return $intervals;
    }

    public function deleteReminderInterval($intervalId) {
        if (empty($intervalId)) {
            return false;
        }
        $tenant_query = getTenantQuery('learning_course_reminders_interval');
        $query = "DELETE FROM learning_course_reminders_interval WHERE id = $intervalId $tenant_query";

        $res = sql_query($query);

        return $res ? true : false;
    }

    public function setCourseReminder($courseId, $action) {
        if (empty($courseId)) {
            return false;
        }

        $query = "UPDATE learning_course SET reminders_enabled = '$action' WHERE idCourse = $courseId";

        $res = sql_query($query);

        return $res ? true : false;
    }


}



