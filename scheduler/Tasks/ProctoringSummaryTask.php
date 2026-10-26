<?php

/**
 * Every hour: for each proctored test that is over (no attempt running, the last one ended a few hours ago), sends the administrators of the client ONE e-mail
 * with a CSV file of the attempts and their violations; never one message for each violation. Does nothing when the Proctoring plugin is not active.
 * Only counts go in the scheduler log.
 */
class ProctoringSummaryTask extends AbstractTask {
    protected int $intervalMinutes = 60;

    public function getName(): string {
        return "Proctoring Summary Task";
    }

    public function run(): array {
        $response = [
            'success' => true,
            'message' => 'The Proctoring plugin is not active',
        ];

        $pg = new \PluginManager('Proctoring');
        if ($pg::is_plugin_active("Proctoring")) {
            require_once dirname(__DIR__, 2) . '/plugins/Proctoring/Features/lib/ProctoringSummary.php';
            try {
                $result = \ProctoringSummary::run();
                $response['message'] = 'Summaries sent: ' . $result['emails'] . ', tests: ' . $result['tests'] . ', attempts: ' . $result['attempts'];
            } catch (\Throwable $e) {
                $response['success'] = false;
                $response['message'] = 'Summary failed: ' . $e->getMessage();
                \ProctoringNotify::platform('summary_failed', 'The proctoring summary job failed', ['The job that sends the proctoring summaries failed: ' . $e->getMessage()]);
            }
        }

        $this->lastRunTimestamp = time();
        $this->logLastRunTimestamp();

        return $response;
    }
}
