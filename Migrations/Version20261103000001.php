<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261103000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the missing course._LEARNING_OBJECTS_NOT_FOUND translation shown by an empty learning object manager';
    }

    public function up(Schema $schema): void
    {
        $now = isMssql() ? 'GETDATE()' : 'NOW()';

        $this->addSql("
            INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id)
            SELECT '_LEARNING_OBJECTS_NOT_FOUND', 'course', '', 0
            WHERE NOT EXISTS (
                SELECT 1 FROM core_lang_text WHERE text_key = '_LEARNING_OBJECTS_NOT_FOUND' AND text_module = 'course'
            )
        ");

        $this->addSql("
            INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date)
            SELECT (SELECT id_text FROM core_lang_text WHERE text_key = '_LEARNING_OBJECTS_NOT_FOUND' AND text_module = 'course'),
                   'english', 'No learning objects in this course yet', " . $now . "
            WHERE NOT EXISTS (
                SELECT 1 FROM core_lang_translation t
                JOIN core_lang_text lt ON t.id_text = lt.id_text
                WHERE lt.text_key = '_LEARNING_OBJECTS_NOT_FOUND' AND lt.text_module = 'course' AND t.lang_code = 'english'
            )
        ");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM core_lang_translation WHERE id_text IN (SELECT id_text FROM core_lang_text WHERE text_key = '_LEARNING_OBJECTS_NOT_FOUND' AND text_module = 'course')");
        $this->addSql("DELETE FROM core_lang_text WHERE text_key = '_LEARNING_OBJECTS_NOT_FOUND' AND text_module = 'course'");
    }
}
