<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The new learner dashboard block "Due soon" is offered in the Dashboard settings (Add block): its line in dashboard_blocks, and its texts as keys of the Language
 * management. No existing dashboard shows it until an administrator adds it. Nothing is changed when a line or a key exists.
 */
final class Version20261027000600 extends AbstractMigration
{
    public const BLOCK = 'DashboardBlockDuesoonLms';

    /** module, key, English text */
    public const TEXTS = [
        ['dashboardsetting', '_DASHBOARDBLOCKDUESOONLMS', 'Due soon'],
        ['dashboardsetting', '_DASHBOARDBLOCKDUESOONLMS_DESCRIPTION', 'What is coming up in the next 30 days: course end dates, classroom sessions and skills that expire.'],
        ['dashboardsetting', '_INPUT_DASHBOARDBLOCKDUESOONLMS_TITLE', 'Title'],
        ['dashboardsetting', '_INPUT_DASHBOARDBLOCKDUESOONLMS_MAX_ITEMS_NUMBER', 'Number of lines to show (1 to 10, default 5)'],
        ['dashboard', '_DASHBOARDBLOCKDUESOONLMS', 'Due soon'],
        ['dashboard', '_DASHBOARD_TODAY', 'Today'],
        ['dashboard', '_DASHBOARD_TOMORROW', 'Tomorrow'],
        ['dashboard', '_DASHBOARD_IN_DAYS', 'In [days] days'],
        ['dashboard', '_DASHBOARD_DUE_COURSE', 'Course ends'],
        ['dashboard', '_DASHBOARD_DUE_SESSION', 'Classroom session'],
        ['dashboard', '_DASHBOARD_DUE_SKILL', 'Skill expires'],
        ['dashboard', '_DASHBOARD_NOTHING_DUE', 'Nothing is due in the next 30 days.'],
    ];

    public function getDescription(): string
    {
        return 'Offer the dashboard block Due soon in the Dashboard settings and add its texts to the Language management';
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