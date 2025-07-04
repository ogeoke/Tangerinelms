<?php

require_once dirname(__DIR__,2) . '/cron/cron.report_queue.php';

class ReportGenerationTask extends AbstractTask {
    public function getName(): string {
        return "Report Generation Task";
    }

    public function isDue(DateTime $now): bool {
        return ($now->getTimestamp() - $this->lastRunTimestamp) >= ($this->intervalMinutes * 60);
    }

    public function run(): array {
        echo "Report Generation Task running....";
        $report = process_report_queue();
        $this->lastRunTimestamp = time();
        return $report;
    }
}
