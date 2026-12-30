<?php
require_once __DIR__ . '/TaskInterface.php';
require_once __DIR__ . '/AbstractTask.php';
require_once __DIR__ . '/Tasks/DBBackupTask.php';
require_once __DIR__ . '/Tasks/ReportGenerationTask.php';
// after ReportGenerationTask: cron.report.php relies on the LMS booted by cron.report_queue.php
require_once __DIR__ . '/Tasks/ScheduledReportTask.php';
require_once __DIR__ . '/Tasks/EmailDispatchTask.php';
require_once __DIR__ . '/Tasks/ProctorProRetentionTask.php';
require_once __DIR__ . '/Tasks/TalentPlanSummaryTask.php';
require_once __DIR__ . '/Tasks/GamificationEventsTask.php';
require_once __DIR__ . '/Tasks/InactiveUserLockTask.php';
require_once __DIR__ . '/Tasks/SubscriptionMaintenanceTask.php';
require_once __DIR__ . '/Tasks/AiMaintenanceTask.php';
require_once __DIR__ . '/Tasks/EnrollmentApprovalReminderTask.php';
require_once __DIR__ . '/Tasks/CourseReminderTask.php';
require_once __DIR__ . '/Tasks/AttestationReminderTask.php';
require_once __DIR__ . '/Tasks/AtRiskNudgesTask.php';
require_once __DIR__ . '/Tasks/EcmsSyncTask.php';
require_once __DIR__ . '/Tasks/TenantCourseRemovalTask.php';

class Kernel {
    protected array $tasks = [];

    public function __construct() {
        $this->registerTasks();
    }

    protected function registerTasks(): void {
        // default order, lightest first (SchedulerAdm::TASKS); the run order set on the Scheduler page wins
        $this->tasks[] = new EmailDispatchTask();
        $this->tasks[] = new CourseReminderTask();
        $this->tasks[] = new EnrollmentApprovalReminderTask();
        $this->tasks[] = new AttestationReminderTask();
        $this->tasks[] = new AtRiskNudgesTask();
        $this->tasks[] = new TenantCourseRemovalTask();
        $this->tasks[] = new EcmsSyncTask();
        $this->tasks[] = new InactiveUserLockTask();
        $this->tasks[] = new SubscriptionMaintenanceTask();
        $this->tasks[] = new ProctorProRetentionTask();
        $this->tasks[] = new GamificationEventsTask();
        $this->tasks[] = new ReportGenerationTask();
        $this->tasks[] = new ScheduledReportTask();
        $this->tasks[] = new AiMaintenanceTask();
        $this->tasks[] = new TalentPlanSummaryTask();
        $this->tasks[] = new DBBackupTask();

        $this->applyRunOrder();
    }

    /** core_scheduler_tasks.run_order first to last; tasks without one keep the default order, after the others */
    protected function applyRunOrder(): void {
        $order = [];
        $res = sql_query('SELECT task_name, run_order FROM core_scheduler_tasks WHERE run_order IS NOT NULL');
        while ($res && ($row = sql_fetch_assoc($res))) {
            $order[$row['task_name']] = (int) $row['run_order'];
        }
        $default = array_flip(array_map(static fn($task) => $task->getName(), $this->tasks));
        usort($this->tasks, static function ($a, $b) use ($order, $default) {
            return [$order[$a->getName()] ?? PHP_INT_MAX, $default[$a->getName()]]
                <=> [$order[$b->getName()] ?? PHP_INT_MAX, $default[$b->getName()]];
        });
    }

    public function run(): void {
        $now = new DateTime();

        foreach ($this->tasks as $task) {
            if (!$task->isAvailable() || !$task->isEnabled()) {
                continue;
            }

            $filename= "Task {$task->getName()}";
            $retries = 0;
            try {
                if ($task->isDue($now)) {
                    $resp = $task->run();
                    while(!$resp['success'] && $task->shouldRetry()) {
                        $retries++;
                        sleep($task->getRetryInterval());
                        $resp = $task->run();
                    }
                    $this->log($filename, $resp['success'], $retries, $resp['message']);
                }
            } catch (Exception $e) {
                $this->log($filename, false, $retries,$e->getMessage());
                error_log("Task {$task->getName()} failed: " . $e->getMessage());
            }
        }
    }

    public function log($filename, $status, $retries, $message = ''){
        $date = date("Y-m-d H:i:s");
        $logMessage = "{$date}, {$filename}, status:" . ($status ? ' success' : ' failed') .", Retries : {$retries}, Message : {$message}" . "\n";
        $log_file = __DIR__ . '/logs/scheduler.log';
        file_put_contents($log_file, $logMessage, FILE_APPEND);
    }

}
