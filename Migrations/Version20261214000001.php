<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Wording of the classroom calendar invite: the email's subject and body, and the reminder inside the .ics file.
 * The keys had no text, so learners saw the key name. Only missing texts are added; it can run again.
 */
final class Version20261214000001 extends AbstractMigration
{
    /** key, English text (module course) */
    private const TEXTS = [
        ['_COURSE_DATE_CALENDAR_MAILTEXT_TITLE', 'Calendar invite for your classroom course'],
        ['_COURSE_DATE_CALENDAR_MAILTEXT', 'Hello [userid],<br /><br />The sessions of your classroom course are attached to this email. Open the attachment to add them to your calendar.<br /><br />You can see the course on <a href="[url]">[url]</a>'],
        ['_COURSE_CALENDAR_ALARM_TEXT', 'Reminder: [name] starts in 15 minutes'],
    ];

    public function getDescription(): string
    {
        return 'Texts of the classroom calendar invite';
    }

    public function up(Schema $schema): void
    {
        $mssql = getDatabaseDriver() != 'mysqli';
        $now = $mssql ? 'GETDATE()' : 'NOW()';
        $dual = $mssql ? '' : ' FROM DUAL';
        foreach (self::TEXTS as [$key, $english]) {
            $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
                SELECT '$key', 'course', '', 0, $now, $now$dual
                WHERE NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key = '$key' AND text_module = 'course' AND plugin_id = 0)");
            $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at)
                SELECT id_text, 'english', '$english', $now, $now, $now FROM core_lang_text
                WHERE text_key = '$key' AND text_module = 'course' AND plugin_id = 0
                AND NOT EXISTS (SELECT 1 FROM core_lang_translation t WHERE t.id_text = core_lang_text.id_text AND t.lang_code = 'english')");
        }
    }

    public function down(Schema $schema): void
    {
    }
}
