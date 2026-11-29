<?php
require_once __DIR__ . '/TaskInterface.php';
require_once __DIR__ . '/AbstractTask.php';
require_once __DIR__ . '/Tasks/DBBackupTask.php';
require_once __DIR__ . '/Tasks/ReportGenerationTask.php';
require_once __DIR__ . '/Tasks/EmailDispatchTask.php';
require_once __DIR__ . '/Tasks/ProctoringMergeTask.php';
require_once __DIR__ . '/Tasks/ProctoringRetentionTask.php';
require_once __DIR__ . '/Tasks/ProctoringSummaryTask.php';
require_once __DIR__ . '/Tasks/TalentPlanSummaryTask.php';
require_once __DIR__ . '/Tasks/InactiveUserLockTask.php';
require_once __DIR__ . '/Tasks/SubscriptionMaintenanceTask.php';
require_once __DIR__ . '/Tasks/AiMaintenanceTask.php';
require_once __DIR__ . '/Tasks/EnrollmentApprovalReminderTask.php';

class Kernel {
    protected array $tasks = [];

    public function __construct() {
        $this->registerTasks();
    }

    protected function registerTasks(): void {
        // Lightweight and frequent tasks first
        $this->tasks[] = new ProctoringMergeTask();
        $this->tasks[] = new ReportGenerationTask();
        $this->tasks[] = new EmailDispatchTask();

        // More data-intensive / maintenance tasks next
        $this->tasks[] = new InactiveUserLockTask();
        $this->tasks[] = new SubscriptionMaintenanceTask();
        $this->tasks[] = new AiMaintenanceTask();
        $this->tasks[] = new ProctoringRetentionTask();
        $this->tasks[] = new ProctoringSummaryTask();
        $this->tasks[] = new TalentPlanSummaryTask();
        $this->tasks[] = new EnrollmentApprovalReminderTask();

        // Heavy operation always last
        $this->tasks[] = new DBBackupTask();
    }

    public function run(): void {
        $now = new DateTime();

        foreach ($this->tasks as $task) {
            if (!$task->isEnabled()) {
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
