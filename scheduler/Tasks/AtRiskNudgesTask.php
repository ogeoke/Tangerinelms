<?php

/** Once a day brings the list of learners at risk of missing a deadline up to date (At-risk Nudges plugin). It sends nothing. */
class AtRiskNudgesTask extends AbstractTask
{
    protected int $intervalMinutes = 1440;

    public function getName(): string
    {
        return 'At-risk Nudges Task';
    }

    public function run(): array
    {
        $response = ['success' => true, 'message' => 'At-risk Nudges is not active'];
        if (\PluginManager::is_plugin_active('AtRiskNudges')) {
            try {
                require_once dirname(__DIR__, 2) . '/plugins/AtRiskNudges/Plugin.php';
                if (\Plugin\AtRiskNudges\Support\Settings::enabled()) {
                    $r = \Plugin\AtRiskNudges\Nudges::scan();
                    $response['message'] = "New suggestions: {$r['new']}, waiting: {$r['open']}";
                }
            } catch (\Throwable $e) {
                $response = ['success' => false, 'message' => 'At-risk check failed: ' . $e->getMessage()];
            }
        }

        $this->lastRunTimestamp = time();
        $this->logLastRunTimestamp();

        return $response;
    }
}
