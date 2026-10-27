<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The new learner dashboard block "Recommended for you" is offered in the Dashboard settings (Add block): its line in dashboard_blocks, and its texts as keys of the Language
 * management. No existing dashboard shows it until an administrator adds it. Nothing is changed when a line or a key exists.
 */
final class Version20261027000900 extends AbstractMigration
{
    public const BLOCK = 'DashboardBlockRecommendedLms';

    /** module, key, English text */
    public const TEXTS = [
        ['dashboardsetting', '_DASHBOARDBLOCKRECOMMENDEDLMS', 'Recommended for you'],
        ['dashboardsetting', '_DASHBOARDBLOCKRECOMMENDEDLMS_DESCRIPTION', 'A few courses for the learner: recommended by a supervisor, matching the profile, like the courses taken, or popular.'],
        ['dashboardsetting', '_INPUT_DASHBOARDBLOCKRECOMMENDEDLMS_TITLE', 'Title'],
        ['dashboardsetting', '_INPUT_DASHBOARDBLOCKRECOMMENDEDLMS_MAX_COURSES_NUMBER', 'Number of courses to show (1 to 6, default 3)'],
        ['dashboard', '_DASHBOARDBLOCKRECOMMENDEDLMS', 'Recommended for you'],
        ['dashboard', '_DASHBOARD_REC_SUPERVISOR', 'Recommended by your supervisor'],
        ['dashboard', '_DASHBOARD_REC_PROFILE', 'Matches your profile'],
        ['dashboard', '_DASHBOARD_REC_ENROLLED', 'Because you are taking [course]'],
        ['dashboard', '_DASHBOARD_REC_COMPLETED', 'Because you completed [course]'],
        ['dashboard', '_DASHBOARD_REC_LIKE', 'Like the courses you take'],
        ['dashboard', '_DASHBOARD_REC_POPULAR', 'Popular with other learners'],
        ['dashboard', '_DASHBOARD_REC_NONE', 'We have no recommendation for you yet. Take a course and we will suggest the next one.'],
    ];

    public function getDescription(): string
    {
        return 'Offer the dashboard block Recommended for you in the Dashboard settings and add its texts to the Language management';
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
