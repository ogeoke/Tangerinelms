<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The new learner dashboard block "Continue learning" is offered in the Dashboard settings (Add block): its line in dashboard_blocks, and its texts as keys of the Language
 * management. No existing dashboard shows it until an administrator adds it. Nothing is changed when a line or a key exists.
 */
final class Version20261027000500 extends AbstractMigration
{
    public const BLOCK = 'DashboardBlockContinuelearningLms';

    /** module, key, English text */
    public const TEXTS = [
        ['dashboardsetting', '_DASHBOARDBLOCKCONTINUELEARNINGLMS', 'Continue learning'],
        ['dashboardsetting', '_DASHBOARDBLOCKCONTINUELEARNINGLMS_DESCRIPTION', 'A large card for the course in progress the learner was in last, with its progress and a Continue button.'],
        ['dashboardsetting', '_INPUT_DASHBOARDBLOCKCONTINUELEARNINGLMS_TITLE', 'Title'],
        ['dashboard', '_DASHBOARDBLOCKCONTINUELEARNINGLMS', 'Continue learning'],
        ['dashboard', '_DASHBOARD_CONTINUE', 'Continue'],
        ['dashboard', '_DASHBOARD_PERCENT_COMPLETE', '[percent]% complete'],
        ['dashboard', '_DASHBOARD_LAST_VISIT', 'Last visit [when]'],
        ['dashboard', '_DASHBOARD_AGO', 'ago'],
        ['dashboard', '_DASHBOARD_NO_COURSE_IN_PROGRESS', 'You have no course in progress. Pick your next one from the catalogue.'],
        ['dashboard', '_DASHBOARD_BROWSE_CATALOGUE', 'Browse the catalogue'],
    ];

    public function getDescription(): string
    {
        return 'Offer the dashboard block Continue learning in the Dashboard settings and add its texts to the Language management';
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