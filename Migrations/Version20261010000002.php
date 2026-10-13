<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Event manager notification "Discipline awaiting approval".
 *
 * Sent to the administrators when a learner adds a new discipline from their CV. The email carries who
 * added it ([added_by]), the discipline ([discipline]) and the link to the approval page
 * ([approval_link]). Same registration pattern as the CourseScheduleUpdate event: mail template,
 * language text, event class, event manager row and consumer link. Safe to run twice.
 */
final class Version20261010000002 extends AbstractMigration
{
    private const CLASS_NAME = 'DisciplineApproval';
    private const TEMPLATE_CODE = '_DISCIPLINE_APPROVAL_TEXT';

    public function getDescription(): string
    {
        return 'Register the DisciplineApproval event, its email template and language text';
    }

    public function up(Schema $schema): void
    {
        $now = isMssql() ? 'GETDATE()' : 'NOW()';
        $class = self::CLASS_NAME;
        $code = self::TEMPLATE_CODE;
        $textKey = '_EVENT_CLASS_' . $class;

        $subject = 'New discipline awaiting approval: [discipline]';
        $body = '<p>A learner has added a new discipline to the list from their CV. It is waiting for your approval.</p>'
            . '<ul><li><strong>Added by:</strong> [added_by]</li><li><strong>Discipline:</strong> [discipline]</li></ul>'
            . '<p><a href="[approval_link]">Review and approve</a></p>'
            . '<p>Until it is approved, only the learner who added it can see it in the list.</p>';

        $this->addSql("INSERT INTO core_mail_templates(title, emailCode, subject, body, status, tenant_id)
            SELECT 'Discipline Awaiting Approval', '$code', '$subject', '$body', 1, tenants.tenant_id
            FROM (SELECT DISTINCT tenant_id FROM core_system_variables) tenants
            WHERE NOT EXISTS ( SELECT 1 FROM core_mail_templates mt WHERE mt.emailCode = '$code' 
                            AND (mt.tenant_id = tenants.tenant_id OR (mt.tenant_id IS NULL AND tenants.tenant_id IS NULL)) )");

        $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
            SELECT '$textKey', 'event_manager', '', 0, $now, $now
            WHERE NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key = '$textKey')");

        $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at)
            SELECT (SELECT id_text FROM core_lang_text WHERE text_key = '$textKey'), 'english', 'Discipline Awaiting Approval', $now, $now, $now
            WHERE NOT EXISTS (SELECT 1 FROM core_lang_translation t JOIN core_lang_text lt ON t.id_text = lt.id_text
                              WHERE lt.text_key = '$textKey' AND t.lang_code = 'english')");

        $this->addSql("INSERT INTO core_event_class (class, platform, description)
            SELECT '$class', 'lms-a', ''
            WHERE NOT EXISTS (SELECT 1 FROM core_event_class WHERE class = '$class')");

        $this->addSql("INSERT INTO core_event_manager (idClass, permission, channel, recipients, show_level)
            SELECT (SELECT idClass FROM core_event_class WHERE class = '$class'),
                   'mandatory', 'email', '_EVENT_RECIPIENTS_MODERATORS_GOD', 'godadmin,admin'
            WHERE NOT EXISTS (SELECT 1 FROM core_event_manager WHERE idClass = (SELECT idClass FROM core_event_class WHERE class = '$class'))");

        $this->addSql("INSERT INTO core_event_consumer_class (idConsumer, idClass)
            SELECT 1, (SELECT idClass FROM core_event_class WHERE class = '$class')
            WHERE NOT EXISTS (SELECT 1 FROM core_event_consumer_class WHERE idClass = (SELECT idClass FROM core_event_class WHERE class = '$class'))");
    }

    public function down(Schema $schema): void
    {
        $class = self::CLASS_NAME;
        $textKey = '_EVENT_CLASS_' . $class;
        $this->addSql("DELETE FROM core_event_consumer_class WHERE idClass IN (SELECT idClass FROM core_event_class WHERE class = '$class')");
        $this->addSql("DELETE FROM core_event_manager WHERE idClass IN (SELECT idClass FROM core_event_class WHERE class = '$class')");
        $this->addSql("DELETE FROM core_event_class WHERE class = '$class'");
        $this->addSql("DELETE FROM core_lang_translation WHERE id_text IN (SELECT id_text FROM core_lang_text WHERE text_key = '$textKey')");
        $this->addSql("DELETE FROM core_lang_text WHERE text_key = '$textKey'");
        $this->addSql("DELETE FROM core_mail_templates WHERE emailCode = '" . self::TEMPLATE_CODE . "'");
    }
}
