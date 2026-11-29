<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20240629000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info) VALUES('color_primary', '', 'color', 50, 'appearace_settings', 1, (SELECT MAX(sequence)+1 FROM core_setting WHERE regroup=1), 1, 0, '')");

        $this->addSql("INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info) VALUES('color_primary_light', '', 'color', 50, 'appearace_settings', 1, (SELECT MAX(sequence)+1 FROM core_setting WHERE regroup=1), 1, 0, '')");

        $this->addSql("INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info) VALUES('color_primary_lighter', '', 'color', 50, 'appearace_settings', 1, (SELECT MAX(sequence)+1 FROM core_setting WHERE regroup=1), 1, 0, '')");

        $this->addSql("INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info) VALUES('color_primary_text', '', 'color', 50, 'appearace_settings', 1, (SELECT MAX(sequence)+1 FROM core_setting WHERE regroup=1), 1, 0, '')");

        $this->addSql("INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info) VALUES('color_secondary', '', 'color', 50, 'appearace_settings', 1, (SELECT MAX(sequence)+1 FROM core_setting WHERE regroup=1), 1, 0, '')");

        $this->addSql("INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info) VALUES('color_secondary_text', '', 'color', 50, 'appearace_settings', 1, (SELECT MAX(sequence)+1 FROM core_setting WHERE regroup=1), 1, 0, '')");


        $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) VALUES ('_COLOR_PRIMARY', 'configuration', '', 0, GETDATE(), GETDATE());");

        $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) VALUES ((select max(id_text) FROM core_lang_text where text_key= '_COLOR_PRIMARY'), 'english', 'Primary Color', GETDATE(), GETDATE(), GETDATE());");


        $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) VALUES ('_COLOR_PRIMARY_LIGHT', 'configuration', '', 0, GETDATE(), GETDATE());");

        $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) VALUES ((select max(id_text) FROM core_lang_text where text_key= '_COLOR_PRIMARY_LIGHT'), 'english', 'Primary Light Color', GETDATE(), GETDATE(), GETDATE());");


        $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) VALUES ('_COLOR_PRIMARY_LIGHTER', 'configuration', '', 0, GETDATE(), GETDATE());");

        $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) VALUES ((select max(id_text) FROM core_lang_text where text_key= '_COLOR_PRIMARY_LIGHTER'), 'english', 'Primary Lighter Color', GETDATE(), GETDATE(), GETDATE());");

        $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) VALUES ('_COLOR_PRIMARY_TEXT', 'configuration', '', 0, GETDATE(), GETDATE());");

        $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) VALUES ((select max(id_text) FROM core_lang_text where text_key= '_COLOR_PRIMARY_TEXT'), 'english', 'Primary Text Color', GETDATE(), GETDATE(), GETDATE());");


        $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) VALUES ('_COLOR_SECONDARY', 'configuration', '', 0, GETDATE(), GETDATE());");

        $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) VALUES ((select max(id_text) FROM core_lang_text where text_key= '_COLOR_SECONDARY'), 'english', 'Secondary Color', GETDATE(), GETDATE(), GETDATE());");


        $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) VALUES ('_COLOR_SECONDARY_TEXT', 'configuration', '', 0, GETDATE(), GETDATE());");

        $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) VALUES ((select max(id_text) FROM core_lang_text where text_key= '_COLOR_SECONDARY_TEXT'), 'english', 'Secondary Text Color', GETDATE(), GETDATE(), GETDATE());");

        $this->addSql("INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info) VALUES('main_logo', '', 'logo', 65535, 'appearace_settings', 1, (SELECT MAX(sequence)+1 FROM core_setting WHERE regroup=1), 1, 0, '')");

        $this->addSql("INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info) VALUES('secondary_logo', '', 'logo', 65535, 'appearace_settings', 1, (SELECT MAX(sequence)+1 FROM core_setting WHERE regroup=1), 1, 0, '')");

        $this->addSql("INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info) VALUES('favicon', '', 'logo', 65535, 'appearace_settings', 1, (SELECT MAX(sequence)+1 FROM core_setting WHERE regroup=1), 1, 0, '')");

        $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) VALUES ('_MAIN_LOGO', 'configuration', '', 0, GETDATE(), GETDATE());");

        $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) VALUES ((select max(id_text) FROM core_lang_text where text_key= '_MAIN_LOGO'), 'english', 'Main Logo', GETDATE(), GETDATE(), GETDATE());");

        $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) VALUES ('_SECONDARY_LOGO', 'configuration', '', 0, GETDATE(), GETDATE());");

        $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) VALUES ((select max(id_text) FROM core_lang_text where text_key= '_SECONDARY_LOGO'), 'english', 'Secondary Logo', GETDATE(), GETDATE(), GETDATE());");

        $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) VALUES ('_FAVICON', 'configuration', '', 0, GETDATE(), GETDATE());");

        $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) VALUES ((select max(id_text) FROM core_lang_text where text_key= '_FAVICON'), 'english', 'Favicon', GETDATE(), GETDATE(), GETDATE());");
    }


    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs

    }
}
