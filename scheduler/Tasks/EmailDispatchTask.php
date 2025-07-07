<?php

class EmailDispatchTask extends AbstractTask {
    public function getName(): string {
        return "Email Dispatch Task";
    }

    public function isDue(DateTime $now): bool {
        return ($now->getTimestamp() - $this->lastRunTimestamp) >= ($this->intervalMinutes * 60);
    }

    public function run(): array {
        echo "Dispatching emails...";
        $arr =[];
        $this->lastRunTimestamp = time();
        return $arr;
    }
}
