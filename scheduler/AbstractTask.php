<?php

abstract class AbstractTask implements TaskInterface {
    protected int $lastRunTimestamp = 0;
    protected int $intervalMinutes = 60;
    protected int $retryAttempts = 0;
    protected int $maxRetries = 3;
    protected int $retryInterval = 5;

     public function __construct() {
        $this->loadLastRunTimestamp();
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
        $sql = "INSERT INTO task_runs (task_name, last_run)
                VALUES ('$name', '$now')
                ON DUPLICATE KEY UPDATE last_run = '$now'";
        sql_query( $sql);
    }

    public function isDue(DateTime $now): bool {
       return ($now->getTimestamp() - $this->lastRunTimestamp) >= ($this->intervalMinutes * 60);
    }

}
