<?php

class EmailDispatchTask extends AbstractTask {
    protected int $intervalMinutes = 1;
    public function getName(): string {
        return "Email Dispatch Task";
    }

    public function run(): array {
        $response = [
            'success' => true,
            'message' => 'Email queue is not active',
            'processed' => 0,
            'sent' => 0,
            'errors' => 0
        ];

        $pg = new \PluginManager('email');
        if ($pg::is_plugin_active("EmailQueue")) {
            $cronPath = dirname(__DIR__, 2) . '/plugins/EmailQueue/Cron/cron.process_email_queue.php';
            if (file_exists($cronPath)) {
                require_once $cronPath;
                $response = processEmailQueue();
            } else {
                $response['success'] = false;
                $response['message'] = 'EmailQueue cron file not found.';
            }
        }

        $this->lastRunTimestamp = time();
        $this->logLastRunTimestamp();

        return $response;
    }
}
