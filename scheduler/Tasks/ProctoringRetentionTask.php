<?php

/**
 * Once a day: deletes the recordings of proctored attempts that are past the number of days the client keeps them (90 unless the client chose another),
 * tells the administrators of each client about the recordings that will go soon, and registers the recordings that were made before this task existed.
 * Does nothing when the Proctoring plugin is not active. Only counts go in the scheduler log.
 */
class ProctoringRetentionTask extends AbstractTask {
    protected int $intervalMinutes = 1440;

    public function getName(): string {
        return "Proctoring Retention Task";
    }

    public function run(): array {
        $response = [
            'success' => true,
            'message' => 'The Proctoring plugin is not active',
        ];

        $pg = new \PluginManager('Proctoring');
        if ($pg::is_plugin_active("Proctoring")) {
            require_once dirname(__DIR__, 2) . '/plugins/Proctoring/Features/lib/ProctoringRetention.php';
            try {
                $result = \ProctoringRetention::run();
                $response['message'] = 'Recordings deleted: ' . $result['deleted'] . ', recordings warned about: ' . $result['warned'];
            } catch (\Throwable $e) {
                $response['success'] = false;
                $response['message'] = 'Retention failed: ' . $e->getMessage();
                require_once dirname(__DIR__, 2) . '/plugins/Proctoring/Features/lib/ProctoringNotify.php';
                \ProctoringNotify::platform('retention_failed', 'The proctoring deletion job failed', ['The daily job that deletes proctoring recordings after 90 days failed: ' . $e->getMessage()]);
            }
        }

        $this->lastRunTimestamp = time();
        $this->logLastRunTimestamp();

        return $response;
    }
}
