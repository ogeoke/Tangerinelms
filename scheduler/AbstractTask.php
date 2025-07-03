<?php

abstract class AbstractTask implements TaskInterface {
    protected int $lastRunTimestamp = 0;
    protected int $intervalMinutes = 60;
    protected int $retryAttempts = 0;
    protected int $maxRetries = 3;
    protected int $retryInterval = 5;

    public function shouldRetry(): bool {
        return $this->retryAttempts++ < $this->maxRetries;
    }

    public function getRetryInterval(): int {
        return $this->retryInterval;
    }
}
