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

class SchedulerAdmController extends AdmController
{
    public SchedulerAdm $model;

    public function init()
    {
        $this->requireGodAdmin();
        $this->model = new SchedulerAdm();
    }

    /**
     * Show all scheduler tasks
     */
    public function showTask()
    {
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }

        $tasks = $this->model->getAllTasks();
        $stats = $this->model->getTaskStats();
        $msg = Tangerine365\lib\Get::req('msg', DOTY_STRING, '');

        $message = '';
        $messageType = 'info';

        if (!empty($msg)) {
            switch ($msg) {
                case 'task_updated':
                    $message = Lang::t('_OPERATION_SUCCESSFUL', 'standard');
                    $messageType = 'success';
                    break;
                case 'task_reset':
                    $message = Lang::t('_OPERATION_SUCCESSFUL', 'standard') . ' - ' . Lang::t('_TASKS_RESET', 'standard');
                    $messageType = 'success';
                    break;
                case 'invalid_data':
                    $message = Lang::t('_INVALID_DATA', 'standard');
                    $messageType = 'error';
                    break;
                case 'error':
                    $message = Lang::t('_OPERATION_FAILURE', 'standard');
                    $messageType = 'error';
                    break;
            }
        }

        $this->render('show', [
            'tasks' => $tasks,
            'stats' => $stats,
            'message' => $message,
            'messageType' => $messageType,
            'schedulerAdm'=> $this->model
        ]);
    }

    /**
     * Edit a single task
     */
    public function editTask()
    {
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }

        $taskId = Tangerine365\lib\Get::req('taskId', DOTY_INT);

        if (empty($taskId)) {
            Util::jump_to('index.php?r=adm/scheduler/show&msg=invalid_data');
        }

        $task = $this->model->getTaskById($taskId);

        if (!$task) {
            Util::jump_to('index.php?r=adm/scheduler/show&msg=invalid_data');
        }

        $this->render('edit', [
            'task' => $task,
            'schedulerAdm'=> $this->model
        ]);
    }

    /**
     * Save task configuration
     */
    public function saveTask()
    {
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }

        $taskId = Tangerine365\lib\Get::req('taskId', DOTY_INT);
        $enabled = Tangerine365\lib\Get::req('enabled', DOTY_INT, 0);
        $intervalMinutes = Tangerine365\lib\Get::req('interval_minutes', DOTY_STRING, '');

        // If the client didn't post interval_minutes (e.g. JS disabled), support value+unit fallback
        if (empty($intervalMinutes)) {
            $intervalValue = Tangerine365\lib\Get::req('interval_value', DOTY_INT, 0);
            $intervalUnit = Tangerine365\lib\Get::req('interval_unit', DOTY_STRING, 'minutes');
            if (!empty($intervalValue) && is_numeric($intervalValue) && (int)$intervalValue > 0) {
                $v = (int)$intervalValue;
                switch ($intervalUnit) {
                    case 'monthly':
                        $intervalMinutes = $v * 43200; // 30 days
                        break;
                    case 'weekly':
                        $intervalMinutes = $v * 10080;
                        break;
                    case 'daily':
                        $intervalMinutes = $v * 1440;
                        break;
                    case 'custom':
                    case 'minutes':
                    default:
                        $intervalMinutes = $v;
                        break;
                }
            }
        }

        // a task of another instance (getTaskById() hides it) cannot be changed here
        if (empty($taskId) || !$this->model->getTaskById($taskId)) {
            Util::jump_to('index.php?r=adm/scheduler/show&msg=invalid_data');
        }

        // Validate interval minutes
        if (!empty($intervalMinutes)) {
            $intervalMinutes = (int)$intervalMinutes;
            if ($intervalMinutes < 1) {
                Util::jump_to('index.php?r=adm/scheduler/show&msg=invalid_data');
            }
        }

        $auditOld = $this->model->getTaskById($taskId) ?: [];
        if ($this->model->updateTask($taskId, $enabled, $intervalMinutes)) {
            $auditNew = ['enabled' => $enabled, 'interval_minutes' => $intervalMinutes];
            \Tangerine365\lib\Audit\AuditLog::record('Scheduler Task Update', [
                'summary' => 'Scheduler task configuration updated',
                'event_type' => 'scheduler_task.updated',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('scheduler_task', $taskId, $auditOld['task_name'] ?? null, ['label' => 'Scheduler Task']),
                'changes' => \Tangerine365\lib\Audit\AuditLog::diff(array_intersect_key($auditOld, $auditNew), $auditNew, ['labels' => ['enabled' => 'Enabled', 'interval_minutes' => 'Interval (minutes)']]),
            ]);
            Util::jump_to('index.php?r=adm/scheduler/show&msg=task_updated');
        } else {
            Util::jump_to('index.php?r=adm/scheduler/show&msg=error');
        }
    }

    /**
     * Toggle task status via AJAX
     */
    public function toggleTask()
    {
        if (!isAdmin()) {
            die(json_encode(['success' => false, 'message' => 'Access denied']));
        }

        $taskId = Tangerine365\lib\Get::req('taskId', DOTY_INT);

        if (empty($taskId)) {
            die(json_encode(['success' => false, 'message' => 'Invalid task ID']));
        }
        $this->requireAjaxSignature();

        if ($this->model->toggleTask($taskId)) {
            $task = $this->model->getTaskById($taskId);
            \Tangerine365\lib\Audit\AuditLog::record($task['enabled'] ? 'Scheduler Task Enabled' : 'Scheduler Task Disabled', [
                'summary' => $task['enabled'] ? 'Scheduler task enabled' : 'Scheduler task disabled',
                'event_type' => 'scheduler_task.updated',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('scheduler_task', $taskId, $task['task_name'] ?? null, ['label' => 'Scheduler Task']),
            ]);
            die(json_encode([
                'success' => true,
                'enabled' => (bool)$task['enabled'],
                'message' => $task['enabled'] ? 'Task enabled' : 'Task disabled'
            ]));
        } else {
            die(json_encode(['success' => false, 'message' => 'Failed to toggle task']));
        }
    }

    /**
     * Save the run order via AJAX: taskIds[] first to last
     */
    public function saveOrder()
    {
        header('Content-Type: application/json');
        $this->requireAjaxSignature();
        $taskIds = Tangerine365\lib\Get::req('taskIds', DOTY_MIXED, []);
        if (!is_array($taskIds) || !$taskIds) {
            die(json_encode(['success' => false, 'message' => 'No tasks to order']));
        }

        $before = array_column($this->model->getAllTasks(), 'task_name');
        if (!$this->model->saveOrder($taskIds)) {
            die(json_encode(['success' => false, 'message' => 'The order could not be saved']));
        }
        $after = array_column($this->model->getAllTasks(), 'task_name');
        \Tangerine365\lib\Audit\AuditLog::record('Scheduler Task Order Update', [
            'summary' => 'Scheduler run order changed',
            'event_type' => 'scheduler_task.updated',
            'category' => 'settings',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('scheduler_task', null, 'Run order', ['label' => 'Scheduler Task']),
            'context' => ['Before' => implode(' > ', $before), 'After' => implode(' > ', $after)],
        ]);
        die(json_encode(['success' => true, 'message' => 'Run order saved']));
    }

    /** AJAX writes carry the session signature (X-Signature); the bootstrap only enforces it for page requests */
    private function requireAjaxSignature(): void
    {
        $sent = (string) ($_SERVER['HTTP_X_SIGNATURE'] ?? Tangerine365\lib\Get::req('authentic_request', DOTY_STRING, ''));
        if ($sent === '' || !hash_equals((string) Util::getSignature(), $sent)) {
            http_response_code(403);
            die(json_encode(['success' => false, 'message' => 'Your session has expired. Reload the page and try again.']));
        }
    }

    /**
     * Reset all tasks to default configuration
     */
    public function resetAll()
    {
        if (!isAdmin()) {
            Util::jump_to('index.php?r=adm/scheduler/show&msg=error');
        }

        // Verify CSRF token or get confirmation
        $confirm = Tangerine365\lib\Get::req('confirm', DOTY_INT, 0);

        if (!$confirm) {
            $this->render('confirm_reset');
            return;
        }

        if ($this->model->resetAllTasks()) {
            \Tangerine365\lib\Audit\AuditLog::record('Scheduler Tasks Reset', [
                'summary' => 'All scheduler tasks reset to default configuration',
                'event_type' => 'scheduler_task.updated',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('scheduler_task', null, 'All scheduler tasks', ['label' => 'Scheduler Task']),
            ]);
            Util::jump_to('index.php?r=adm/scheduler/show&msg=task_reset');
        } else {
            Util::jump_to('index.php?r=adm/scheduler/show&msg=error');
        }
    }
}

