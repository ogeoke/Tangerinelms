<?php

/*
 * Coursereminder
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_FORMA') or exit('Direct access is forbidden.');

class CoursereminderAlms extends Model
{
    protected $db;

    public function __construct()
    {
        $this->db = \FormaLms\db\DbConn::getInstance();
        parent::__construct();
    }

    public function saveReminder($reminderType, $message, $subject, $isActive = 1){
        $message = sanitizeData($message);
        $reminderType = sanitizeData($reminderType);
        $subject = sanitizeData($subject);

        if ($this->reminderExists($reminderType)) {
            $query = "UPDATE learning_course_reminders SET message = '$message', subject='$subject', is_active = $isActive, updated_at = ". sql_get_current_date() . " WHERE reminder_type = '$reminderType' ";
        } else {
            $query = "INSERT INTO learning_course_reminders (reminder_type, message, subject, is_active) VALUES ('$reminderType', '$message', '$subject', $isActive)";
        }

        $res = sql_query($query);

        return $res ? true : false;
    }

    private function reminderExists($reminderType){
        if(empty($reminderType)){
            return false;
        }

        $query = "SELECT id FROM learning_course_reminders WHERE reminder_type = '$reminderType'";

        $res = sql_query($query);

        if($res && sql_num_rows($res) > 0){
            return true;
        }

        return false;
    }


    public function getReminders($reminderType=null, $onlyActive=false)
    {
        $reminders = [];
        $query = "SELECT id, reminder_type, message, subject, is_active FROM learning_course_reminders ";

        if(!empty($reminderType)){
            $query .= " WHERE reminder_type = '$reminderType' ";
        }

        if($onlyActive){
            $query .= " WHERE is_active = 1";
        }

        $res = sql_query($query);
        if($res && sql_num_rows($res) > 0){
            if(!empty($reminderType)){
                $row = sql_fetch_assoc($res);
                $intervals = $this->getReminderInterval($row['reminder_type']);
                $row['intervals'] = $intervals;
                $reminders = $row;
            }
            else{
                while($row = sql_fetch_assoc($res)){
                    $intervals = $this->getReminderInterval($row['reminder_type']);
                    $row['intervals'] = $intervals;
                    $reminders[] = $row;
                }
            }
        }

        return $reminders;
    }

    public function saveReminderInterval($reminderType, $intervalId, $days, $hours, $mins)
    {
        if (empty($intervalId)) {
            $intervalId = $this->getReminderIntervalId($reminderType, $days, $hours, $mins);
        }

        if ($this->reminderIntervalExists($reminderType, $intervalId)) {
            $query = "UPDATE learning_course_reminders_interval SET days = $days, hours = $hours, mins = $mins, updated_at = ". sql_get_current_date() . " WHERE reminder_type = '$reminderType' AND id = $intervalId";
        } else {
            $query = "INSERT INTO learning_course_reminders_interval (reminder_type, days, hours, mins) VALUES ('$reminderType', $days, $hours, $mins)";
        }

        $res = sql_query($query);

        return $res ? true : false;
    }

    private function reminderIntervalExists($reminderType, $intervalId) {
        if (empty($reminderType) || empty($intervalId)) {
            return false;
        }

        $query = "SELECT id FROM learning_course_reminders_interval WHERE reminder_type = '$reminderType' AND id = $intervalId";
        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            return true;
        }

        return false;
    }

    private function getReminderIntervalId($reminderType, $days, $hours, $mins) {
        $query = "SELECT id FROM learning_course_reminders_interval WHERE reminder_type = '$reminderType' AND days = $days AND hours = $hours AND mins = $mins";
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

        $query = "SELECT id, reminder_type, days, hours, mins, created_at, updated_at FROM learning_course_reminders_interval WHERE reminder_type = '$reminderType' ORDER BY days ASC, hours ASC, mins ASC";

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

        $query = "DELETE FROM learning_course_reminders_interval WHERE id = $intervalId";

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



