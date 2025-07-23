<?php

class EmailDispatchTask extends AbstractTask {
    protected int $intervalMinutes = 1; //(3 minutes)
    public function getName(): string {
        return "Email Dispatch Task";
    }

    public function run(): array {
        $arr =[];
        $this->lastRunTimestamp = time();
        $this->logLastRunTimestamp();
        return $arr;
    }
}
