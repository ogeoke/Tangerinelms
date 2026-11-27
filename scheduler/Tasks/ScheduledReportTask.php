<?php

require_once dirname(__DIR__, 2) . '/cron/cron.report.php';

/**
 * Sends the daily, weekly, monthly and one shot report schedules set in Report > Schedule.
 */
class ScheduledReportTask extends AbstractTask {
    protected int $intervalMinutes = 5;
    public function getName(): string {
        return "Scheduled Report Task";
    }

    public function run(): array {
        $response = process_scheduled_reports();
        $this->lastRunTimestamp = time();
        $this->logLastRunTimestamp();
        return $response;
    }
}
