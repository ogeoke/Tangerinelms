<?php

/** Emails learners whose attestation is about to expire or has expired, a batch per run (Attestation plugin). Only counts go in the log. */
class AttestationReminderTask extends AbstractTask
{
    protected int $intervalMinutes = 60;

    public function getName(): string
    {
        return 'Attestation Reminder Task';
    }

    public function run(): array
    {
        $response = ['success' => true, 'message' => 'The Attestation plugin is not active'];
        if (\PluginManager::is_plugin_active('Attestation')) {
            try {
                require_once dirname(__DIR__, 2) . '/plugins/Attestation/Features/lib/lib.attestation.php';
                [$sent, $failed] = \Plugin\Attestation\Attestation::sendReminders();
                $response['message'] = "Reminders sent: $sent, not sent: $failed";
            } catch (\Throwable $e) {
                $response = ['success' => false, 'message' => 'Attestation reminders failed: ' . $e->getMessage()];
            }
        }

        $this->lastRunTimestamp = time();
        $this->logLastRunTimestamp();

        return $response;
    }
}
