<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260218000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'set max password character and special character for user';
    }

    public function up(Schema $schema): void
    {
        if (isMssql()) {
            $this->addSql(<<<SQL
                INSERT INTO core_mail_templates
                    (title, emailCode , subject, body, status)
                SELECT
                    'Course Schedule Update', '_COURSE_SCHEDULE_UPDATE_TEXT', 
                    'Course: [course] Schedule Updated', '&lt;p&gt; We would like to inform you that the schedule for the course: <strong>[course]</strong> has been updated. &lt;/p&gt;<br />&lt;ul&gt; Previous Timeline:<br />&lt;li&gt; <strong>Start Date:</strong> [old_date_begin]&lt;/li&gt;<br />&lt;li&gt; <strong>End Date:</strong> [old_date_end] &lt;/li&gt;<br />&lt;/ul&gt;<br />&lt;ul&gt; Revised Timeline:&nbsp;<br />&lt;li&gt; <strong>Start Date:&nbsp;</strong>[new_date_begin] &lt;/li&gt;<br />&lt;li&gt; <strong>End Date:&nbsp;</strong>[new_date_end] &lt;/li&gt;<br />&lt;/ul&gt;<br />&lt;p&gt; Please take note of the new dates and adjust your plans accordingly. &lt;/p&gt;<br />&lt;p&gt;If you have any questions, kindly contact the course administrator. &lt;/p&gt;<br />&lt;p&gt;Best regards &lt;/p&gt;',
                    1
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_mail_templates WHERE emailCode = '_COURSE_SCHEDULE_UPDATE_TEXT'
                );
            SQL);

            $this->addSql(<<<SQL
                INSERT INTO core_lang_text
                    (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
                SELECT
                    '_EVENT_CLASS_CourseScheduleUpdate', 'event_manager', '', 0, GETDATE(), GETDATE()
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_lang_text WHERE text_key = '_EVENT_CLASS_CourseScheduleUpdate'
                );
            SQL);

            $this->addSql(<<<SQL
                INSERT INTO core_lang_translation
                    (id_text, lang_code, translation_text, save_date, created_at, updated_at)
                SELECT
                    (SELECT id_text FROM core_lang_text WHERE text_key = '_EVENT_CLASS_CourseScheduleUpdate'),
                    'english',
                    'Course Schedule Updated',
                    GETDATE(), GETDATE(), GETDATE()
                WHERE NOT EXISTS (
                    SELECT 1
                    FROM core_lang_translation t
                    JOIN core_lang_text lt ON t.id_text = lt.id_text
                    WHERE lt.text_key = '_EVENT_CLASS_CourseScheduleUpdate'
                      AND t.lang_code = 'english'
                );
            SQL);

            $this->addSql(<<<SQL
                INSERT INTO core_event_class
                    (class, platform, description)
                SELECT
                    'CourseScheduleUpdate', 'lms-a', ''
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_event_class WHERE class = 'CourseScheduleUpdate'
                );
            SQL);

            $this->addSql(<<<SQL
                INSERT INTO core_event_manager
                    (idClass, permission, channel, recipients, show_level)
                SELECT
                    (SELECT idClass FROM core_event_class WHERE class = 'CourseScheduleUpdate'),
                    'mandatory', 'email', '_EVENT_RECIPIENTS_TEACHER', 'godadmin,admin,user'
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_event_manager WHERE idClass = (SELECT idClass FROM core_event_class WHERE class = 'CourseScheduleUpdate')
                );
            SQL);  

            $this->addSql(<<<SQL
                INSERT INTO core_event_consumer_class
                    (idConsumer, idClass)
                SELECT
                    1,
                    (SELECT idClass FROM core_event_class WHERE class = 'CourseScheduleUpdate')
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_event_consumer_class WHERE idClass = (SELECT idClass FROM core_event_class WHERE class = 'CourseScheduleUpdate')
                );
            SQL);
        }
        else {
            $this->addSql(<<<SQL
                    INSERT INTO core_mail_templates (title, emailCode , subject, body, status)
                    SELECT 
                        'Course Schedule Update', '_COURSE_SCHEDULE_UPDATE_TEXT', 'Course: [course] Schedule Updated', 
                        '&lt;p&gt; We would like to inform you that the schedule for the course: <strong>[course]</strong> has been updated. &lt;/p&gt;<br />&lt;ul&gt; Previous Timeline:<br />&lt;li&gt; <strong>Start Date:</strong> [old_date_begin]&lt;/li&gt;<br />&lt;li&gt; <strong>End Date:</strong> [old_date_end] &lt;/li&gt;<br />&lt;/ul&gt;<br />&lt;ul&gt; Revised Timeline:&nbsp;<br />&lt;li&gt; <strong>Start Date:&nbsp;</strong>[new_date_begin] &lt;/li&gt;<br />&lt;li&gt; <strong>End Date:&nbsp;</strong>[new_date_end] &lt;/li&gt;<br />&lt;/ul&gt;<br />&lt;p&gt; Please take note of the new dates and adjust your plans accordingly. &lt;/p&gt;<br />&lt;p&gt;If you have any questions, kindly contact the course administrator. &lt;/p&gt;<br />&lt;p&gt;Best regards &lt;/p&gt;',
                        1
                    WHERE NOT EXISTS (SELECT 1 FROM core_mail_templates WHERE emailCode = '_COURSE_SCHEDULE_UPDATE_TEXT');
                SQL
            );

            $this->addSql(<<<SQL
                INSERT INTO core_lang_text (text_key,text_module,text_attributes,plugin_id,created_at,updated_at) 
                SELECT  '_EVENT_CLASS_CourseScheduleUpdate', 'event_manager','',0,NOW(),NOW() WHERE NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key='_EVENT_CLASS_CourseScheduleUpdate');
               SQL
            );

            $this->addSql(<<<SQL
                    INSERT INTO core_lang_translation (id_text,lang_code,translation_text,save_date,created_at,updated_at) 
                    SELECT (SELECT id_text FROM core_lang_text WHERE text_key='_EVENT_CLASS_CourseScheduleUpdate'),'english','Course Schedule Updated',NOW(),NOW(),NOW() WHERE NOT EXISTS (SELECT 1 FROM core_lang_translation t JOIN core_lang_text lt ON t.id_text=lt.id_text WHERE lt.text_key='_EVENT_CLASS_CourseScheduleUpdate' AND t.lang_code='english');
                SQL
            );

            $this->addSql(<<<SQL
                    INSERT INTO core_event_class (class, platform, description)
                    SELECT  'CourseScheduleUpdate', 'lms-a', ''
                    WHERE NOT EXISTS (SELECT 1 FROM core_event_class WHERE class = 'CourseScheduleUpdate');
                SQL
            );

            $this->addSql(<<<SQL
                    INSERT INTO core_event_manager (idClass, permission, channel, recipients, show_level)
                    SELECT 
                        (SELECT idClass FROM core_event_class WHERE class = 'CourseScheduleUpdate'), 
                        'mandatory', 'email', '_EVENT_RECIPIENTS_TEACHER', 'godadmin,admin,user'
                    WHERE NOT EXISTS (SELECT 1 FROM core_event_manager WHERE idClass = (SELECT idClass FROM core_event_class WHERE class = 'CourseScheduleUpdate'));
                SQL
            );

            $this->addSql(<<<SQL
                    INSERT INTO core_event_consumer_class (idConsumer, idClass)
                    SELECT 1, (SELECT idClass FROM core_event_class WHERE class = 'CourseScheduleUpdate')
                    WHERE NOT EXISTS (SELECT 1 FROM core_event_consumer_class WHERE idClass = (SELECT idClass FROM core_event_class WHERE class = 'CourseScheduleUpdate'));
                SQL
            );

        }
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
    }
}
