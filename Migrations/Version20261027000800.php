<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The new learner dashboard block "My learning charts" is offered in the Dashboard settings (Add block): its line in dashboard_blocks, and its texts as keys of the Language
 * management. No existing dashboard shows it until an administrator adds it. Nothing is changed when a line or a key exists.
 */
final class Version20261027000800 extends AbstractMigration
{
    public const BLOCK = 'DashboardBlockLearningchartsLms';

    /** module, key, English text */
    public const TEXTS = [
        ['dashboardsetting', '_DASHBOARDBLOCKLEARNINGCHARTSLMS', 'My learning charts'],
        ['dashboardsetting', '_DASHBOARDBLOCKLEARNINGCHARTSLMS_DESCRIPTION', 'Three charts: the hours of this week, the courses by status and the test results over time.'],
        ['dashboardsetting', '_INPUT_DASHBOARDBLOCKLEARNINGCHARTSLMS_TITLE', 'Title'],
        ['dashboard', '_DASHBOARDBLOCKLEARNINGCHARTSLMS', 'My learning charts'],
        ['dashboard', '_DASHBOARD_CHART_HOURS', 'Hours learned this week'],
        ['dashboard', '_DASHBOARD_CHART_HOURS_NAME', 'Hours'],
        ['dashboard', '_DASHBOARD_CHART_STATUS', 'My courses by status'],
        ['dashboard', '_DASHBOARD_CHART_COURSES', 'courses'],
        ['dashboard', '_DASHBOARD_CHART_TESTS', 'Test results over time'],
        ['dashboard', '_DASHBOARD_CHART_TESTS_NAME', 'Score'],
        ['dashboard', '_DASHBOARD_CHART_NO_TESTS', 'Your test results will appear here once you finish a test.'],
    ];

    public function getDescription(): string
    {
        return 'Offer the dashboard block My learning charts in the Dashboard settings and add its texts to the Language management';
    }

    public function up(Schema $schema): void
    {
        $mssql = getDatabaseDriver() != 'mysqli';
        $now = $mssql ? 'GETDATE()' : 'NOW()';
        $dual = $mssql ? '' : ' FROM DUAL';
        $block = self::BLOCK;
        $this->addSql("INSERT INTO dashboard_blocks (block_class, created_at) SELECT '$block', $now$dual WHERE NOT EXISTS (SELECT 1 FROM dashboard_blocks WHERE block_class = '$block')");
        foreach (self::TEXTS as [$module, $key, $english]) {
            $text = str_replace("'", "''", $english);
            $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
                SELECT '$key', '$module', '', 0, $now, $now$dual
                WHERE NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key = '$key' AND text_module = '$module' AND plugin_id = 0)");
            $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at)
                SELECT id_text, 'english', '$text', $now, $now, $now FROM core_lang_text
                WHERE text_key = '$key' AND text_module = '$module' AND plugin_id = 0
                AND NOT EXISTS (SELECT 1 FROM core_lang_translation t WHERE t.id_text = core_lang_text.id_text AND t.lang_code = 'english')");
        }
    }

    public function down(Schema $schema): void
    {
        $block = self::BLOCK;
        $this->addSql("DELETE FROM dashboard_blocks WHERE block_class = '$block'");
        foreach (self::TEXTS as [$module, $key]) {
            $this->addSql("DELETE FROM core_lang_translation WHERE id_text IN (SELECT id_text FROM core_lang_text WHERE text_key = '$key' AND text_module = '$module' AND plugin_id = 0)");
            $this->addSql("DELETE FROM core_lang_text WHERE text_key = '$key' AND text_module = '$module' AND plugin_id = 0");
        }
    }
}
