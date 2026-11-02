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

    /**
     * Where an interval belongs: the default list shared by the courses (no course) or the own list of one course.
     */
    private function courseScope($courseId): string
    {
        return empty($courseId) ? ' AND course_id IS NULL ' : ' AND course_id = ' . (int) $courseId . ' ';
    }

    public function saveReminderInterval($reminderType, $intervalId, $days, $hours, $mins, $courseId = null)
    {
        $reminderType = sanitizeData($reminderType);
        $intervalId = (int) $intervalId;
        $days = max(0, (int) $days);
        $hours = max(0, min(23, (int) $hours));
        $mins = max(0, min(59, (int) $mins));
        $scope = $this->courseScope($courseId);
        $tenant_query = getTenantQuery('learning_course_reminders_interval');

        if (empty($intervalId)) {
            // the same interval is kept once
            $intervalId = $this->getReminderIntervalId($reminderType, $days, $hours, $mins, $courseId);
        }
        $interval_exists = $this->reminderIntervalExists($reminderType, $intervalId, $courseId);

        if ($interval_exists) {
            $query = "UPDATE learning_course_reminders_interval SET days = $days, hours = $hours, mins = $mins, updated_at = ". sql_get_current_date() . " WHERE reminder_type = '$reminderType' AND id = $intervalId $scope $tenant_query";
        } else {
            $courseValue = empty($courseId) ? 'NULL' : (int) $courseId;
            $query = "INSERT INTO learning_course_reminders_interval (reminder_type, days, hours, mins, course_id) VALUES ('$reminderType', $days, $hours, $mins, $courseValue)";
        }
        $res = sql_query($query);
        if($res && !$interval_exists)
            updateTenantIdAfterInsert("learning_course_reminders_interval", null);
        return $res ? true : false;
    }

    private function reminderIntervalExists($reminderType, $intervalId, $courseId = null) {
        if (empty($reminderType) || empty($intervalId)) {
            return false;
        }
        $tenant_query = getTenantQuery('learning_course_reminders_interval');
        $query = "SELECT id FROM learning_course_reminders_interval WHERE reminder_type = '$reminderType' AND id = " . (int) $intervalId . $this->courseScope($courseId) . $tenant_query;
        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            return true;
        }

        return false;
    }

    private function getReminderIntervalId($reminderType, $days, $hours, $mins, $courseId = null) {
        $tenant_query = getTenantQuery('learning_course_reminders_interval');
        $query = "SELECT id FROM learning_course_reminders_interval WHERE reminder_type = '$reminderType' AND days = $days AND hours = $hours AND mins = $mins " . $this->courseScope($courseId) . $tenant_query;
        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            $row = sql_fetch_assoc($res);
            return $row['id'];
        }

        return 0;
    }

    /**
     * The intervals of the default list (no course) or the own list of one course.
     */
    public function getReminderInterval($reminderType, $courseId = null)
    {
        $intervals = [];
        $reminderType = sanitizeData($reminderType);
        $tenant_query = getTenantQuery('learning_course_reminders_interval');
        $query = "SELECT id, reminder_type, days, hours, mins, created_at, updated_at FROM learning_course_reminders_interval WHERE reminder_type = '$reminderType' " . $this->courseScope($courseId) . $tenant_query . " ORDER BY days ASC, hours ASC, mins ASC";
        $res = sql_query($query);
        if($res && sql_num_rows($res) > 0){
            while($row = sql_fetch_assoc($res)){
                $intervals[] = $row;
            }
        }

        return $intervals;
    }

    public function getCourse($courseId)
    {
        $courseId = (int) $courseId;
        if ($courseId <= 0) {
            return null;
        }
        $res = sql_query("SELECT idCourse, code, name, reminders_enabled, reminders_custom FROM learning_course WHERE idCourse = $courseId " . getTenantQuery('learning_course'));
        if ($res && sql_num_rows($res) > 0) {
            return sql_fetch_assoc($res);
        }

        return null;
    }

    /**
     * Courses for the overview: name or code search, one page. Returns ['rows' => [...], 'total' => n].
     */
    public function getCourses($search = '', $offset = 0, $limit = 25)
    {
        $where = ' WHERE 1 = 1 ' . getTenantQuery('learning_course');
        $search = trim((string) $search);
        if ($search !== '') {
            $like = sanitizeData($search);
            $where .= " AND (name LIKE '%$like%' OR code LIKE '%$like%') ";
        }
        $total = 0;
        $res = sql_query("SELECT COUNT(*) FROM learning_course $where");
        if ($res) {
            list($total) = sql_fetch_row($res);
        }
        $rows = [];
        $res = sql_query("SELECT idCourse, code, name, reminders_enabled, reminders_custom FROM learning_course $where ORDER BY name ASC " . sql_get_limit((int) $limit, (int) $offset, true));
        if ($res) {
            while ($row = sql_fetch_assoc($res)) {
                $rows[] = $row;
            }
        }

        return ['rows' => $rows, 'total' => (int) $total];
    }

    /**
     * How many own intervals each of the given courses has, per type: [courseId => [type => n]].
     */
    public function countOwnIntervals(array $courseIds)
    {
        $counts = [];
        $ids = array_filter(array_map('intval', $courseIds));
        if (empty($ids)) {
            return $counts;
        }
        $res = sql_query('SELECT course_id, reminder_type, COUNT(*) AS n FROM learning_course_reminders_interval WHERE course_id IN (' . implode(',', $ids) . ') ' . getTenantQuery('learning_course_reminders_interval') . ' GROUP BY course_id, reminder_type');
        if ($res) {
            while ($row = sql_fetch_assoc($res)) {
                $counts[(int) $row['course_id']][$row['reminder_type']] = (int) $row['n'];
            }
        }

        return $counts;
    }

    /**
     * The course starts its own list of intervals from the default ones (all three reminders), once: nothing is done when it already has intervals of
     * its own. Used when a course changes from the default intervals to its own, so it does not end up with no interval at all.
     */
    public function adoptDefaultIntervals($courseId)
    {
        $courseId = (int) $courseId;
        if ($courseId <= 0 || array_sum($this->countOwnIntervals([$courseId])[$courseId] ?? []) > 0) {
            return;
        }
        foreach (['course_login', 'course_start', 'course_end'] as $type) {
            foreach ($this->getReminderInterval($type) as $i) {
                $this->saveReminderInterval($type, 0, $i['days'], $i['hours'], $i['mins'], $courseId);
            }
        }
    }

    /**
     * A course uses the default intervals (false) or its own (true).
     */
    public function setCourseIntervalMode($courseId, $custom)
    {
        $courseId = (int) $courseId;
        if ($courseId <= 0) {
            return false;
        }
        $res = sql_query('UPDATE learning_course SET reminders_custom = ' . ($custom ? 1 : 0) . " WHERE idCourse = $courseId " . getTenantQuery('learning_course'));

        return $res ? true : false;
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



