<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2023 (Forma), https://www.formalms.org
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

class SchedulerAdm extends Model
{
    protected $db;

    public static function formatIntervalMinutesReadable($minutes): string
    {
        if ($minutes === null || $minutes === '' || !is_numeric($minutes)) {
            return 'N/A';
        }

        $minutes = (int)$minutes;
        if ($minutes <= 0) {
            return 'N/A';
        }

        $units = [
            'month' => 43200,
            'week' => 10080,
            'day' => 1440,
            'hour' => 60,
            'min' => 1,
        ];

        $parts = [];
        foreach ($units as $name => $value) {
            if ($minutes >= $value) {
                $count = intdiv($minutes, $value);
                $minutes %= $value;
                $parts[] = $count . ' ' . $name . ($count > 1 ? 's' : '');
            }

            if (count($parts) === 2) {
                break;
            }
        }

        return implode(' ', $parts);
    }

    public function __construct()
    {
        $this->db = \Tangerine365\db\DbConn::getInstance();
        parent::__construct();
    }

    /**
     * Permission list used by Admin Rules and the admin menu.
     */
    public function getPerm()
    {
        return [
            'view' => 'standard/view.png',
        ];
    }

    /**
     * Get all scheduler tasks with their current configuration
     */
    public function getAllTasks()
    {
        $sql = "SELECT id, task_name, enabled, interval_minutes, description, created_at, updated_at 
                FROM core_scheduler_tasks 
                ORDER BY task_name ASC";

        $result = sql_query($sql);
        $tasks = [];

        if ($result) {
            while ($row = sql_fetch_assoc($result)) {
                $tasks[] = $row;
            }
        }

        return $tasks;
    }

    /**
     * Get a single task configuration by name
     */
    public function getTaskByName($taskName)
    {
        $taskName = $this->db->real_escape_string($taskName);

        $sql = "SELECT id, task_name, enabled, interval_minutes, description, created_at, updated_at 
                FROM core_scheduler_tasks 
                WHERE task_name = '$taskName' 
                LIMIT 1";

        $result = sql_query($sql);

        if ($result && sql_num_rows($result) > 0) {
            return sql_fetch_assoc($result);
        }

        return null;
    }

    /**
     * Get a single task configuration by id
     */
    public function getTaskById($taskId)
    {
        $taskId = (int)$taskId;

        $sql = "SELECT id, task_name, enabled, interval_minutes, description, created_at, updated_at 
                FROM core_scheduler_tasks 
                WHERE id = $taskId 
                LIMIT 1";

        $result = sql_query($sql);

        if ($result && sql_num_rows($result) > 0) {
            return sql_fetch_assoc($result);
        }

        return null;
    }

    /**
     * Update task configuration
     */
    public function updateTask($taskId, $enabled, $intervalMinutes)
    {
        $taskId = (int)$taskId;
        $enabled = (int)(bool)$enabled;
        $intervalMinutes = $intervalMinutes === '' ? 'NULL' : (int)$intervalMinutes;
        $now = date('Y-m-d H:i:s');

        if ($intervalMinutes === 'NULL') {
            $sql = "UPDATE core_scheduler_tasks 
                    SET enabled = $enabled, interval_minutes = NULL, updated_at = '$now' 
                    WHERE id = $taskId";
        } else {
            $sql = "UPDATE core_scheduler_tasks 
                    SET enabled = $enabled, interval_minutes = $intervalMinutes, updated_at = '$now' 
                    WHERE id = $taskId";
        }

        return (bool)sql_query($sql);
    }

    /**
     * Toggle task enabled/disabled status
     */
    public function toggleTask($taskId)
    {
        $task = $this->getTaskById($taskId);

        if (!$task) {
            return false;
        }

        $newStatus = $task['enabled'] ? 0 : 1;
        $now = date('Y-m-d H:i:s');
        $taskId = (int)$taskId;

        $sql = "UPDATE core_scheduler_tasks 
                SET enabled = $newStatus, updated_at = '$now' 
                WHERE id = $taskId";

        return (bool)sql_query($sql);
    }

    /**
     * Reset all tasks to default enabled state with default intervals
     */
    public function resetAllTasks()
    {
        $now = date('Y-m-d H:i:s');

        $sql = "UPDATE core_scheduler_tasks 
                SET enabled = 1, interval_minutes = NULL, updated_at = '$now'";

        return (bool)sql_query($sql);
    }

    /**
     * Get task statistics for monitoring
     */
    public function getTaskStats()
    {
        $sql = "SELECT 
                    COUNT(*) as total_tasks,
                    SUM(CASE WHEN enabled = 1 THEN 1 ELSE 0 END) as enabled_tasks,
                    SUM(CASE WHEN enabled = 0 THEN 1 ELSE 0 END) as disabled_tasks
                FROM core_scheduler_tasks";

        $result = sql_query($sql);

        if ($result && sql_num_rows($result) > 0) {
            return sql_fetch_assoc($result);
        }

        return ['total_tasks' => 0, 'enabled_tasks' => 0, 'disabled_tasks' => 0];
    }
}

