<?php
require_once dirname(__DIR__,2) . '/plugins/Proctoring/cron/cron.proctoring.php';
class ProctoringMergeTask extends AbstractTask {
    protected int $intervalMinutes = 5;
     public function getName(): string {
        return "Proctoring Merge Task";
    }

    public function run(): array {
        $merge = mergechunks();
        $this->lastRunTimestamp = time();
        $this->logLastRunTimestamp();
        return $merge;
    }
}
