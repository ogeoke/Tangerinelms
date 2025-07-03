<?php

class DBBackupTask extends AbstractTask {
    public function getName(): string {
        return "Database Backup Task";
    }

    public function isDue(DateTime $now): bool {
        return ($now->getTimestamp() - $this->lastRunTimestamp) >= ($this->intervalMinutes * 60);
    }

    public function run(): bool {
        echo "Running DB backup...
";
        $this->lastRunTimestamp = time();
        return true;
    }
}
