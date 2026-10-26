<?php

namespace Plugin\TalentMarketplace\Maintenance;

use Plugin\KnowledgeAssistant\Core\Maintenance\Cleanable;
use Plugin\TalentMarketplace\Support\Settings;

/**
 * Run by the AI plugins' scheduled cleanup (AI Maintenance Task), once a day, even when nobody uses the marketplace any more.
 * Deletes by age only and reports counts only. What it deletes: stored AI explanations older than the days set (0 = they are not kept).
 * Applications, history and the vacancies are business records and are not deleted here.
 */
class Cleanup implements Cleanable
{
    public function run(): array
    {
        $days = min(365, Settings::explainDays());
        $cut = date('Y-m-d H:i:s', time() - $days * 86400);
        sql_query("DELETE FROM tm_explanation WHERE created_at < '" . $cut . "'");

        return ['talentmarketplace_explanations' => (int)sql_affected_rows()];
    }
}
