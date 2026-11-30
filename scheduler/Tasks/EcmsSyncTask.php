<?php

/**
 * 1Gov: sends learner progress waiting for Gov ECMS and re-reads open ECMS tasks in case a webhook was missed
 * (cron/cron.ecms_sync.php, which needed its own OS cron before). Does nothing where ECMS is not set up.
 */
class EcmsSyncTask extends AbstractTask
{
    protected int $intervalMinutes = 15;

    public function getName(): string
    {
        return 'ECMS Sync Task';
    }

    public function run(): array
    {
        $response = ['success' => true, 'message' => 'ECMS is not set up on this instance'];
        try {
            require_once dirname(__DIR__, 2) . '/cron/cron.ecms_sync.php';
            if (\EcmsTask::enabled()) {
                \EcmsTask::sync();
                $response['message'] = 'ECMS progress and tasks synced';
            }
        } catch (\Throwable $e) {
            $response = ['success' => false, 'message' => 'ECMS sync failed: ' . $e->getMessage()];
        }

        $this->lastRunTimestamp = time();
        $this->logLastRunTimestamp();

        return $response;
    }
}
