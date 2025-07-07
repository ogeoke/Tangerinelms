<?php

class EmailDispatchTask extends AbstractTask {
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
