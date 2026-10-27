<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The short lines of the new look of the learner dashboard blocks (a line under each figure of "My progress", under each skill of "My skills", the button of "Recommended for you" and the
 * headline of the test chart) as keys of the Language management (module dashboard), and the text "Welcome back, [firstname]!" (module dashboardsetting, to be used as the welcome text of the Welcome block: that field is a key of the Language management). Nothing is changed when a key exists.
 */
final class Version20261027001000 extends AbstractMigration
{
    /** module, key, English text */
    public const TEXTS = [
        ['dashboard', '_DASHBOARD_PROGRESS_IN_PROGRESS_NOTE', 'Your next steps are waiting'],
        ['dashboard', '_DASHBOARD_PROGRESS_COMPLETED_NOTE', 'Look how far you have come'],
        ['dashboard', '_DASHBOARD_PROGRESS_SUBSCRIBED_NOTE', 'More learning to explore'],
        ['dashboard', '_DASHBOARD_PROGRESS_HOURS_NOTE', 'Every session adds up'],
        ['dashboard', '_DASHBOARD_SKILL_POINTS_TO', '[points] points to your role requirement'],
        ['dashboard', '_DASHBOARD_SKILL_REACHED', 'Role requirement reached'],
        ['dashboard', '_DASHBOARD_SKILL_NO_REQ', 'No role requirement'],
        ['dashboard', '_DASHBOARD_REC_EXPLORE', 'Explore course'],
        ['dashboard', '_DASHBOARD_CHART_LATEST', 'latest result'],
        ['dashboard', '_DASHBOARD_GOOD_MORNING', 'Good morning, [firstname]'],
        ['dashboard', '_DASHBOARD_GOOD_AFTERNOON', 'Good afternoon, [firstname]'],
        ['dashboard', '_DASHBOARD_GOOD_EVENING', 'Good evening, [firstname]'],
        ['dashboard', '_DASHBOARD_WELCOME_PROGRESS', 'You are [percent]% through [course]. Keep going.'],
        ['dashboard', '_DASHBOARD_WELCOME_NO_COURSE', 'Pick a course from the catalogue and start learning today.'],
        ['dashboardsetting', '_DASHBOARD_WELCOME_BACK', 'Welcome back, [firstname]!'],
    ];

    public function getDescription(): string
    {
        return 'Add the short lines of the new look of the learner dashboard blocks to the Language management';
    }

    public function up(Schema $schema): void
    {
        $mssql = getDatabaseDriver() != 'mysqli';
        $now = $mssql ? 'GETDATE()' : 'NOW()';
        $dual = $mssql ? '' : ' FROM DUAL';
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
        foreach (self::TEXTS as [$module, $key]) {
            $this->addSql("DELETE FROM core_lang_translation WHERE id_text IN (SELECT id_text FROM core_lang_text WHERE text_key = '$key' AND text_module = '$module' AND plugin_id = 0)");
            $this->addSql("DELETE FROM core_lang_text WHERE text_key = '$key' AND text_module = '$module' AND plugin_id = 0");
        }
    }
}
