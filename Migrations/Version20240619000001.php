<?php

declare (strict_types = 1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20240619000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) VALUES ('_LANDING_PAGE', 'standard', '', 0, GETDATE(), GETDATE());");

        $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) VALUES ((select max(id_text) FROM core_lang_text where text_key= '_LANDING_PAGE'), 'english', 'Landing Page', GETDATE(), GETDATE(), GETDATE());");

        $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) VALUES ('_MY_COURSES', 'standard', '', 0, GETDATE(), GETDATE());");

        $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) VALUES ((select max(id_text) FROM core_lang_text where text_key= '_MY_COURSES'), 'english', 'My Courses', GETDATE(), GETDATE(), GETDATE());");

        $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) VALUES ('_HOME_PAGE', 'standard', '', 0, GETDATE(), GETDATE());");

        $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) VALUES ((select max(id_text) FROM core_lang_text where text_key= '_HOME_PAGE'), 'english', 'Home Page', GETDATE(), GETDATE(), GETDATE());");

        $this->addSql("UPDATE core_lang_translation SET translation_text='Dashboard' WHERE id_text=945 AND translation_text='Welcome Page'");

        $this->addSql("UPDATE core_lang_translation SET translation_text='Dashboard' WHERE id_text=1530 AND translation_text='Welcome Page'");

        $this->addSql("UPDATE core_lang_translation SET translation_text='Dashboard' WHERE id_text=461 AND translation_text='Home page'");

        $this->addSql("UPDATE core_lang_translation SET translation_text= 'Unsubscribe' where translation_text like '%Unsubscribe from the course%'");
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
    }
}
