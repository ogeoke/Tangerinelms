<?php

require_once dirname(__DIR__,2) . '/cron/cron.report_queue.php';

class ReportGenerationTask extends AbstractTask {
    public function getName(): string {
        return "Report Generation Task";
    }

    public function isDue(DateTime $now): bool {
        return ($now->getTimestamp() - $this->lastRunTimestamp) >= ($this->intervalMinutes * 60);
    }

    public function run(): bool {
        $result = process_report_queue();
        if ($result) {
            echo $this->getName() . ": Processed successfully. ";
        } else {
            echo $this->getName() . ": No records found to process. ";
        }
        $this->lastRunTimestamp = time();
        return $result;
    }
}
