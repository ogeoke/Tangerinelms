<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The texts of the learner page My Badge Collection as keys of the Language management (module badges), so that they can be changed and translated there.
 * The page shows the English text when a key is missing. Nothing is changed when a key already exists.
 */
final class Version20261026000100 extends AbstractMigration
{
    /** module, key, English text */
    public const TEXTS = [
        ['badges', '_BADGE_TITLE', 'My Badge Collection'],
        ['badges', '_BADGE_INTRO', 'Badges are awarded for what you do on the platform. They are counted for {year}.'],
        ['badges', '_BADGE_TOTAL', '{earned} of {total} badges earned'],
        ['badges', '_BADGE_DASHBOARD', 'Dashboard'],
        ['badges', '_BADGE_OF_LINE', '{earned} of {total} earned'],
        ['badges', '_BADGE_EARNED', 'Earned'],
        ['badges', '_BADGE_LOCKED', 'Not earned yet'],
        ['badges', '_BADGE_NEXT', 'Next goal'],
        ['badges', '_BADGE_DOWNLOAD', 'Download'],
        ['badges', '_BADGE_DOWNLOAD_HOVER', 'Save this badge as an image'],
        ['badges', '_BADGE_COMPLETE', 'All badges of this group earned'],
        ['badges', '_BADGE_EMPTY', 'There are no badges yet.'],
        ['badges', '_BADGE_HOVER_EARNED', '{title}: you earned this badge for {what}.'],
        ['badges', '_BADGE_HOVER_NEXT', '{title}: your next goal in this group. Reach {what} to earn it.'],
        ['badges', '_BADGE_HOVER_LOCKED', '{title}: not earned yet. It is awarded for {what}.'],
        ['badges', '_BADGE_GROUP_ACTIVITY', 'Activity badges'],
        ['badges', '_BADGE_GROUP_LEARNING', 'Learning badges'],
        ['badges', '_BADGE_GROUP_CERTIFICATION', 'Certification badges'],
        ['badges', '_BADGE_GROUP_TEST', 'Test badges'],
        ['badges', '_BADGE_GROUP_COMMUNICATION', 'Communication badges'],
        ['badges', '_BADGE_GROUPDESC_ACTIVITY', 'Awarded for logging in to the platform.'],
        ['badges', '_BADGE_GROUPDESC_LEARNING', 'Awarded for completing courses.'],
        ['badges', '_BADGE_GROUPDESC_CERTIFICATION', 'Awarded for obtaining certifications.'],
        ['badges', '_BADGE_GROUPDESC_TEST', 'Awarded for passing tests.'],
        ['badges', '_BADGE_GROUPDESC_COMMUNICATION', 'Awarded for taking part in discussions (topics and comments).'],
    ];

    public function getDescription(): string
    {
        return 'Add the texts of the My Badge Collection page to the Language management';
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
