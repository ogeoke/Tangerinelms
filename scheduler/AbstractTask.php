<?php

abstract class AbstractTask implements TaskInterface {
    protected int $lastRunTimestamp = 0;
    protected int $intervalMinutes = 60;
    protected int $retryAttempts = 0;
    protected int $maxRetries = 3;
    protected int $retryInterval = 5;
    protected bool $enabled = true;
    protected ?int $customIntervalMinutes = null;

     public function __construct() {
        $this->loadLastRunTimestamp();
        $this->loadTaskConfiguration();
    }

    /**
     * Load task configuration from database (enabled status and custom interval)
     */
    protected function loadTaskConfiguration(): void {
        $taskName = $this->getName();
        $sql = "SELECT enabled, interval_minutes FROM core_scheduler_tasks WHERE task_name = '" . $taskName . "' LIMIT 1";

        $res = sql_query($sql);

        if($res && sql_num_rows($res) > 0) {
            $row = sql_fetch_assoc($res);
            $enabledValue = $row['enabled'];
            $this->enabled = ($enabledValue == 1 || $enabledValue === true || $enabledValue === '1');
            $this->customIntervalMinutes = !empty($row['interval_minutes']) ? (int)$row['interval_minutes'] : null;
        }
        else{
            $this->enabled = false;
            $this->customIntervalMinutes = null;
        }

    }

    /**
     * Check if this task is enabled
     */
    public function isEnabled(): bool {
        return $this->enabled;
    }

    /** whether the task belongs on this instance at all (SchedulerAdm::isAvailable() hides the others on the Scheduler page) */
    public function isAvailable(): bool {
        return \SchedulerAdm::isAvailable($this->getName());
    }

    /**
     * Get the effective interval minutes (custom if set, otherwise default)
     */
    public function getEffectiveIntervalMinutes(): int {
        return $this->customIntervalMinutes ?? $this->intervalMinutes;
    }

    public function shouldRetry(): bool {
        return $this->retryAttempts++ < $this->maxRetries;
    }

    public function getRetryInterval(): int {
        return $this->retryInterval;
    }

      protected function loadLastRunTimestamp(): void {
        $name = $this->getName();
        $res = sql_query("SELECT last_run FROM task_runs WHERE task_name = '$name' LIMIT 1");
        if ($res && sql_num_rows($res) > 0) {
            $row = sql_fetch_assoc($res);
            $this->lastRunTimestamp = strtotime($row['last_run']);
        }
    }

    protected function logLastRunTimestamp(): void {
        $name = $this->getName();
        $now = date('Y-m-d H:i:s');
        // update, else insert: ON DUPLICATE KEY is MySQL only, and on MSSQL no run was ever recorded, so every task ran on every tick
        sql_query("UPDATE task_runs SET last_run = '$now' WHERE task_name = '$name'");
        $res = sql_query("SELECT 1 FROM task_runs WHERE task_name = '$name'");
        if (!$res || !sql_num_rows($res)) {
            sql_query("INSERT INTO task_runs (task_name, last_run) VALUES ('$name', '$now')");
        }
    }

    public function isDue(DateTime $now): bool {
       return ($now->getTimestamp() - $this->lastRunTimestamp) >= ($this->getEffectiveIntervalMinutes() * 60);
    }

}
