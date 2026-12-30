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
    /**
     * Every task of scheduler/Kernel.php, lightest first: the default run order, so a heavy task never holds up the light
     * ones behind it. interval: the task's own default in minutes (keep in step with scheduler/Tasks). for: the only
     * instances the task belongs on, plugin: the plugin it needs installed and active (see isAvailable()).
     */
    public const TASKS = [
        'Email Dispatch Task' => ['interval' => 1, 'load' => 'light', 'plugin' => 'EmailQueue', 'about' => 'Sends queued emails in small batches.'],
        'Course Reminder Task' => ['interval' => 5, 'load' => 'light', 'plugin' => 'Coursereminder', 'about' => 'Queues the course reminders that are due and sends a batch.'],
        'Enrollment Approval Reminder Task' => ['interval' => 1440, 'load' => 'light', 'about' => 'Reminds approvers of enrollment requests still waiting.'],
        'Attestation Reminder Task' => ['interval' => 60, 'load' => 'light', 'plugin' => 'Attestation', 'about' => 'Emails learners whose attestation is about to expire or has expired.'],
        'At-risk Nudges Task' => ['interval' => 1440, 'load' => 'light', 'plugin' => 'AtRiskNudges', 'about' => 'Lists learners at risk of missing a course deadline, with a drafted reminder for approval.'],
        'Tenant Course Removal Task' => ['interval' => 60, 'load' => 'light', 'for' => 'tenants', 'about' => 'Deletes tenant copies of default courses once their removal notice has run out.'],
        'ECMS Sync Task' => ['interval' => 15, 'load' => 'medium', 'for' => '1gov', 'about' => '1Gov: sends learner progress to Gov ECMS and re-reads open tasks.'],
        'Inactive User Lock Task' => ['interval' => 1440, 'load' => 'medium', 'for' => 'not1gov', 'about' => 'Locks accounts that have been inactive too long.'],
        'Subscription Maintenance Task' => ['interval' => 1440, 'load' => 'medium', 'for' => 'cloud', 'about' => 'Expires and renews subscriptions.'],
        'ProctorPro Retention Task' => ['interval' => 15, 'load' => 'medium', 'plugin' => 'ProctorPro', 'about' => 'Deletes proctoring recordings past their retention period.'],
        'Gamification Events Task' => ['interval' => 1, 'load' => 'medium', 'plugin' => 'Gamification', 'about' => 'Turns queued learning events into XP, badges and streaks, and hands out due rewards.'],
        'Report Generation Task' => ['interval' => 1, 'load' => 'heavy', 'about' => 'Builds the files of queued reports.'],
        'Scheduled Report Task' => ['interval' => 5, 'load' => 'heavy', 'about' => 'Generates and emails scheduled reports.'],
        'AI Maintenance Task' => ['interval' => 1440, 'load' => 'medium', 'about' => 'Deletes what the AI plugins keep once their keep-for days are over.'],
        'Talent Plan Summary Task' => ['interval' => 1440, 'load' => 'light', 'about' => 'Emails each client\'s administrators the courses added to development plans.'],
        'Database Backup Task' => ['interval' => 10080, 'load' => 'heavy', 'about' => 'Backs up the database.'],
    ];

    protected $db;

    /**
     * Whether a task belongs here: its plugin (if any) is installed and active, and the instance matches: '1gov' on 1Gov
     * only, 'not1gov' everywhere but 1Gov, 'cloud' on the cloud instances that sell subscriptions (not 1Gov), 'tenants' on every cloud instance with tenants (1Gov too). The
     * scheduler skips the others and the Scheduler page does not list them.
     */
    public static function isAvailable(string $taskName): bool
    {
        // active for the installation, not per tenant: the scheduler runs for every tenant at once
        $plugin = self::TASKS[$taskName]['plugin'] ?? null;
        if ($plugin !== null && !array_key_exists($plugin, \PluginManager::get_all_plugins())) {
            return false;
        }

        switch (self::TASKS[$taskName]['for'] ?? null) {
            case '1gov':
                return is1Gov();
            case 'not1gov':
                return !is1Gov();
            case 'cloud':
                return isCloudInstance() && !is1Gov();
            case 'tenants':
                return isCloudInstance();
            default:
                return true;
        }
    }

    /** the task's own default interval in minutes, null for a task this list does not know */
    public static function defaultInterval(string $taskName): ?int
    {
        return self::TASKS[$taskName]['interval'] ?? null;
    }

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
        $sql = "SELECT id, task_name, enabled, interval_minutes, description, created_at, updated_at, run_order
                FROM core_scheduler_tasks
                ORDER BY CASE WHEN run_order IS NULL THEN 1 ELSE 0 END, run_order, task_name";

        // last runs read apart: the two task_name columns differ in collation on some MySQL installs, so a join fails
        $lastRuns = [];
        $runs = sql_query('SELECT task_name, last_run FROM task_runs');
        while ($runs && ($row = sql_fetch_assoc($runs))) {
            $lastRuns[$row['task_name']] = $row['last_run'];
        }

        $result = sql_query($sql);
        $tasks = [];

        if ($result) {
            while ($row = sql_fetch_assoc($result)) {
                if (!self::isAvailable($row['task_name'])) {
                    continue;
                }
                $row['last_run'] = $lastRuns[$row['task_name']] ?? null;
                $tasks[] = $row;
            }
        }

        return $tasks;
    }

    /**
     * The order the scheduler runs the tasks in: $taskIds first to last. Ids that are not tasks are ignored.
     */
    public function saveOrder(array $taskIds): bool
    {
        $known = array_column($this->getAllTasks(), 'id');
        $position = 0;
        foreach (array_unique(array_map('intval', $taskIds)) as $taskId) {
            if (!in_array($taskId, array_map('intval', $known), true)) {
                continue;
            }
            $position += 10;
            if (!sql_query('UPDATE core_scheduler_tasks SET run_order = ' . $position . ' WHERE id = ' . $taskId)) {
                return false;
            }
        }

        return $position > 0;
    }

    /** the default run order of self::TASKS, lightest first; tasks it does not know go last */
    public function resetOrder(): bool
    {
        $position = 0;
        $ok = (bool) sql_query('UPDATE core_scheduler_tasks SET run_order = NULL');
        foreach (array_keys(self::TASKS) as $taskName) {
            $position += 10;
            $ok = $ok && sql_query("UPDATE core_scheduler_tasks SET run_order = $position WHERE task_name = '" . $this->db->real_escape_string($taskName) . "'");
        }

        return $ok;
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
            $task = sql_fetch_assoc($result);

            return self::isAvailable($task['task_name']) ? $task : null; // another instance's task is not there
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

        return sql_query($sql) && $this->resetOrder();
    }

    /**
     * Get task statistics for monitoring
     */
    public function getTaskStats()
    {
        $tasks = $this->getAllTasks();
        $enabled = count(array_filter($tasks, static fn($task) => (int) $task['enabled'] === 1));

        return ['total_tasks' => count($tasks), 'enabled_tasks' => $enabled, 'disabled_tasks' => count($tasks) - $enabled];
    }
}

