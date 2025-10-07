<?php

require_once dirname(__DIR__,2) . '/cron/cron.report_queue.php';

class ReportGenerationTask extends AbstractTask {
    protected int $intervalMinutes = 1;
    public function getName(): string {
        return "Report Generation Task";
    }

    public function run(): array {
        $report = process_report_queue();
        $this->lastRunTimestamp = time();
        $this->logLastRunTimestamp();
        return $report;
    }
}
