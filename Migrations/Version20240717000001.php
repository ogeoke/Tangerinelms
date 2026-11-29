<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20240717000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("DELETE FROM learning_menucourse_under WHERE idModule IN (SELECT idModule FROM learning_module WHERE default_name = '_VIDEOCONFERENCE');");

        $this->addSql("INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info) VALUES('login_page_bg', '', 'logo', 65535, 'background_sett', 1, (SELECT MAX(sequence)+1 FROM core_setting WHERE regroup=1), 1, 0, '10')");

        $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) VALUES ('_LOGIN_PAGE_BG', 'configuration', '', 0, GETDATE(), GETDATE());");

        $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) VALUES ((select max(id_text) FROM core_lang_text where text_key= '_LOGIN_PAGE_BG'), 'english', 'Background Image', GETDATE(), GETDATE(), GETDATE());");

        $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) VALUES ('_BACKGROUND_SETT', 'configuration', '', 0, GETDATE(), GETDATE());");

        $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) VALUES ((select max(id_text) FROM core_lang_text where text_key= '_BACKGROUND_SETT'), 'english', 'Background Settings', GETDATE(), GETDATE(), GETDATE());");

        $this->addSql("INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info) VALUES('customcss', '', 'code_editor', 65535, 'custom_css', 1, (SELECT MAX(sequence)+1 FROM core_setting WHERE regroup=1), 1, 0, '')");

        $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) VALUES ('_CUSTOMCSS', 'configuration', '', 0, GETDATE(), GETDATE());");

        $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) VALUES ((select max(id_text) FROM core_lang_text where text_key= '_CUSTOMCSS'), 'english', 'Write Custom CSS', GETDATE(), GETDATE(), GETDATE());");

        $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) VALUES ('_CUSTOM_CSS', 'configuration', '', 0, GETDATE(), GETDATE());");

        $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) VALUES ((select max(id_text) FROM core_lang_text where text_key= '_CUSTOM_CSS'), 'english', 'Custom CSS', GETDATE(), GETDATE(), GETDATE());");

    }


    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs

    }
}
