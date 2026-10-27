<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The new learner dashboard block "My skills" is offered in the Dashboard settings (Add block): its line in dashboard_blocks, and its texts as keys of the Language
 * management. No existing dashboard shows it until an administrator adds it. Nothing is changed when a line or a key exists.
 */
final class Version20261027000700 extends AbstractMigration
{
    public const BLOCK = 'DashboardBlockMyskillsLms';

    /** module, key, English text */
    public const TEXTS = [
        ['dashboardsetting', '_DASHBOARDBLOCKMYSKILLSLMS', 'My skills'],
        ['dashboardsetting', '_DASHBOARDBLOCKMYSKILLSLMS_DESCRIPTION', 'The learner\'s skills with a bar for the score the company role asks for, the biggest gaps first.'],
        ['dashboardsetting', '_INPUT_DASHBOARDBLOCKMYSKILLSLMS_TITLE', 'Title'],
        ['dashboardsetting', '_INPUT_DASHBOARDBLOCKMYSKILLSLMS_MAX_SKILLS_NUMBER', 'Number of skills to show (1 to 12, default 5)'],
        ['dashboard', '_DASHBOARDBLOCKMYSKILLSLMS', 'My skills'],
        ['dashboard', '_DASHBOARD_SKILL_OF_REQUIRED', '[got] of [required] required'],
        ['dashboard', '_DASHBOARD_SKILL_SCORE', 'Score [got]'],
        ['dashboard', '_DASHBOARD_SKILL_ACHIEVED', 'Achieved'],
        ['dashboard', '_DASHBOARD_NO_SKILLS', 'Your skills will appear here once you earn them.'],
    ];

    public function getDescription(): string
    {
        return 'Offer the dashboard block My skills in the Dashboard settings and add its texts to the Language management';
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