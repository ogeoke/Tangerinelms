<?php

/**
 * Once a day: deletes what the AI plugins keep for a number of days (learners' conversations, unanswered questions, old drafts and their pictures, call-by-call
 * usage) when the days are over, and tidies their counters. Does nothing when the AI plugins are not active. Counts only go in the scheduler log.
 */
class AiMaintenanceTask extends AbstractTask {
    protected int $intervalMinutes = 1440;

    public function getName(): string {
        return "AI Maintenance Task";
    }

    public function run(): array {
        $response = [
            'success' => true,
            'message' => 'The AI plugins are not active',
        ];

        $pg = new \PluginManager('ai');
        if ($pg::is_plugin_active("AiCore")) {
            $file = dirname(__DIR__, 2) . '/plugins/AiCore/Plugin.php';
            if (is_file($file)) {
                require_once $file;
                $result = (new \Plugin\AiCore\Maintenance\Cleanup())->run();
                $response['success'] = $result['problems'] === [];
                $response['message'] = \Plugin\AiCore\Maintenance\Cleanup::summary($result);
            } else {
                $response['success'] = false;
                $response['message'] = 'The AiCore plugin file was not found.';
            }
        }

        $this->lastRunTimestamp = time();
        $this->logLastRunTimestamp();

        return $response;
    }
}
