<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20240703000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info) VALUES('color_footer_bg', '', 'color', 50, 'appearace_settings', 1, (SELECT MAX(sequence)+1 FROM core_setting WHERE regroup=1), 1, 0, '')");

        $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) VALUES ('_COLOR_FOOTER_BG', 'configuration', '', 0, GETDATE(), GETDATE());");

        $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) VALUES ((select max(id_text) FROM core_lang_text where text_key= '_COLOR_FOOTER_BG'), 'english', 'Footer Background Color', GETDATE(), GETDATE(), GETDATE());");

        $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) VALUES ('_APPEARACE_SETTINGS', 'configuration', '', 0, GETDATE(), GETDATE());");

        $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) VALUES ((select max(id_text) FROM core_lang_text where text_key= '_APPEARACE_SETTINGS'), 'english', 'Appearace Settings', GETDATE(), GETDATE(), GETDATE());");

        $this->addSql("UPDATE core_setting SET pack='logo_and_favicon' where value_type='logo' AND pack='appearace_settings';");

        $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) VALUES ('_LOGO_AND_FAVICON', 'configuration', '', 0, GETDATE(), GETDATE());");

        $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) VALUES ((select max(id_text) FROM core_lang_text where text_key= '_LOGO_AND_FAVICON'), 'english', 'Logo & Favicon', GETDATE(), GETDATE(), GETDATE());");

        $this->addSql("DECLARE @row_number INT;SET @row_number = 0;UPDATE core_setting SET sequence = @row_number + 1,@row_number = @row_number + 1 WHERE pack = 'logo_favicon';");

    }


    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs

    }
}
