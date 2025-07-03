<?php

class EmailDispatchTask extends AbstractTask {
    public function getName(): string {
        return "Email Dispatch Task";
    }

    public function isDue(DateTime $now): bool {
        return ($now->getTimestamp() - $this->lastRunTimestamp) >= ($this->intervalMinutes * 60);
    }

    public function run(): bool {
        echo "Dispatching emails...
";
        $this->lastRunTimestamp = time();
        return true;
    }
}
