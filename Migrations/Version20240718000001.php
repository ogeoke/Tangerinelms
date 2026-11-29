<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20240718000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("DELETE FROM learning_menucourse_under WHERE idModule IN (SELECT idModule FROM learning_module WHERE default_name = '_VIDEOCONFERENCE');");

        $this->addSql("IF NOT EXISTS (SELECT * FROM core_setting WHERE param_name = 'login_page_bg')
        BEGIN
            INSERT INTO core_setting (
                param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info
            )
            VALUES (
                'login_page_bg', '', 'logo', 65535, 'background_sett', 1,
                (SELECT ISNULL(MAX(sequence), 0) + 1 FROM core_setting WHERE regroup = 1),
                1, 0, '10'
            )
        END");

        $this->addSql("
            IF NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key = '_LOGIN_PAGE_BG')
            BEGIN
                INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
                VALUES ('_LOGIN_PAGE_BG', 'configuration', '', 0, GETDATE(), GETDATE())

                INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at)
                VALUES (
                    (SELECT MAX(id_text) FROM core_lang_text WHERE text_key = '_LOGIN_PAGE_BG'),
                    'english', 'Background Image', GETDATE(), GETDATE(), GETDATE()
                )
            END");

        $this->addSql("
            IF NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key = '_BACKGROUND_SETT')
            BEGIN
                INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
                VALUES ('_BACKGROUND_SETT', 'configuration', '', 0, GETDATE(), GETDATE())

                INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at)
                VALUES (
                    (SELECT MAX(id_text) FROM core_lang_text WHERE text_key = '_BACKGROUND_SETT'),
                    'english', 'Background Settings', GETDATE(), GETDATE(), GETDATE()
                )
            END");


        $this->addSql("IF EXISTS (SELECT * FROM core_setting WHERE param_name = 'customcss' AND value_type = 'code_editor')
        BEGIN
            DELETE FROM core_setting WHERE param_name = 'customcss' AND value_type = 'code_editor'
        END
        ");

    }


    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs

    }
}
