<?php

/**
 * Once a day: the administrators of each client get ONE e-mail (an event of the Event Manager, so it can be switched off or reworded there) that lists the
 * courses employees added to their development plan in the Talent Marketplace since the last one. Does nothing when the plugin is not active. Only counts go in
 * the scheduler log.
 */
class TalentPlanSummaryTask extends AbstractTask {
    protected int $intervalMinutes = 1440;

    public function getName(): string {
        return "Talent Plan Summary Task";
    }

    public function run(): array {
        $response = [
            'success' => true,
            'message' => 'The Talent Marketplace plugin is not active',
        ];

        $pg = new \PluginManager('TalentMarketplace');
        if ($pg::is_plugin_active("TalentMarketplace")) {
            require_once dirname(__DIR__, 2) . '/plugins/TalentMarketplace/Plugin.php';
            try {
                \Plugin\TalentMarketplace\Plugin::bootstrap();
                $result = \Plugin\TalentMarketplace\Service\PlanSummary::run();
                $roles = (new \Plugin\TalentMarketplace\Service\SuccessionService())->refreshAll();
                $response['message'] = 'Summaries sent: ' . $result['emails'] . ', courses: ' . $result['items'] . ', key roles checked: ' . $roles;
            } catch (\Throwable $e) {
                $response['success'] = false;
                $response['message'] = 'Summary failed: ' . $e->getMessage();
            }
        }

        $this->lastRunTimestamp = time();
        $this->logLastRunTimestamp();

        return $response;
    }
}
