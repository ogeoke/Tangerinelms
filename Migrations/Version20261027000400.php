<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The new learner dashboard block "My level and badges" is offered in the Dashboard settings (Add block): its line in dashboard_blocks, and its texts as keys of the Language
 * management (the field labels of the settings screen too, also those of the block My progress). No existing dashboard shows it until an administrator adds it; it shows nothing when the Gamification plugin is not active. Nothing is changed when a line or a key exists.
 */
final class Version20261027000400 extends AbstractMigration
{
    public const BLOCK = 'DashboardBlockLevelbadgesLms';

    /** module, key, English text */
    public const TEXTS = [
        ['dashboardsetting', '_DASHBOARDBLOCKLEVELBADGESLMS', 'My level and badges'],
        ['dashboardsetting', '_DASHBOARDBLOCKLEVELBADGESLMS_DESCRIPTION', 'The learner\'s level with the progress to the next one, the rank and the badges earned (needs the Gamification plugin).'],
        ['dashboardsetting', '_INPUT_DASHBOARDBLOCKLEVELBADGESLMS_TITLE', 'Title'],
        ['dashboardsetting', '_INPUT_DASHBOARDBLOCKLEVELBADGESLMS_MAX_BADGES_NUMBER', 'Number of badges to show (1 to 12, default 4)'],
        ['dashboardsetting', '_INPUT_DASHBOARDBLOCKPROGRESSLMS_TITLE', 'Title'],
        ['dashboard', '_DASHBOARDBLOCKLEVELBADGESLMS', 'My level and badges'],
        ['dashboard', '_DASHBOARD_LEVEL', 'Level'],
        ['dashboard', '_DASHBOARD_XP_TO_NEXT', '[xp] XP to reach [level]'],
        ['dashboard', '_DASHBOARD_MAX_LEVEL', 'You have reached the highest level'],
        ['dashboard', '_DASHBOARD_RANK', 'Rank [rank] of [total]'],
        ['dashboard', '_DASHBOARD_BADGES_EARNED', '[count] badges earned'],
        ['dashboard', '_DASHBOARD_VIEW_BADGES', 'View all badges'],
        ['dashboard', '_DASHBOARD_NO_BADGES', 'No badges yet. Finish a course to earn your first one.'],
    ];

    public function getDescription(): string
    {
        return 'Offer the dashboard block My level and badges in the Dashboard settings and add its texts to the Language management';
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