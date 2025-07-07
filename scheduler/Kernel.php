<?php
require_once __DIR__ . '/TaskInterface.php';
require_once __DIR__ . '/AbstractTask.php';
require_once __DIR__ . '/Tasks/DBBackupTask.php';
require_once __DIR__ . '/Tasks/ReportGenerationTask.php';
require_once __DIR__ . '/Tasks/EmailDispatchTask.php';

class Kernel {
    protected array $tasks = [];

    public function __construct() {
        $this->registerTasks();
    }

    protected function registerTasks(): void {
        $this->tasks[] = new DBBackupTask();
        $this->tasks[] = new ReportGenerationTask();
        $this->tasks[] = new EmailDispatchTask();
    }

    public function run(): void {
        $now = new DateTime();

        foreach ($this->tasks as $task) {
            $filename= "Task {$task->getName()}";
            $retries = 0;
            try {
                if ($task->isDue($now)) {
                    echo "Running " .$filename;
                    $resp = $task->run();
                    while(!$resp['status'] && $task->shouldRetry()) {
                        $retries++;
                        sleep($task->getRetryInterval());
                        $resp = $task->run();
                    }
                    $this->log($filename, $resp['status'], $retries, $resp['message']);
                }
            } catch (Exception $e) {
                $this->log($filename, false, $retries,$e->getMessage());
                error_log("Task {$task->getName()} failed: " . $e->getMessage());
            }
        }
    }

    public function log($filename, $status, $retries, $error = ''){
        $date = date("Y-m-d H:i:s");
        $message = "$date, $filename, status:" . ($status ? ' success' : ' failed') .", Retries : $retries"  . ($status ? '' : ", Error: $error") . "\n";
        $log_file = __DIR__ . '/logs/scheduler.log';
        file_put_contents($log_file, $message, FILE_APPEND);
    }

}
