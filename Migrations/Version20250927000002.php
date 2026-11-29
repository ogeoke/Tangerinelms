<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250927000002 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'NEW UI Migration';
    }

    public function up(Schema $schema): void
    {
        if(isMssql()){
            $this->addSql(<<<'SQL'
                MERGE core_setting AS target
                USING (SELECT 'auto_redirect_admin' AS param_name) AS source
                    ON target.param_name = source.param_name
                WHEN NOT MATCHED THEN
                    INSERT (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
                    VALUES ('auto_redirect_admin', 'off', 'enum', 3, '0', 3,
                            (SELECT ISNULL(MAX(sequence), 0) + 1 FROM core_setting WHERE regroup = 1), 1, 0, '');
                SQL
            );

            $this->addSql(<<<'SQL'
                MERGE core_lang_text AS target
                USING (SELECT '_AUTO_REDIRECT_ADMIN' AS text_key) AS source
                    ON target.text_key = source.text_key
                WHEN NOT MATCHED THEN
                    INSERT (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
                    VALUES ('_AUTO_REDIRECT_ADMIN', 'standard', '', 0, GETDATE(), GETDATE());
                SQL
            );

            $this->addSql("ALTER TABLE learning_games_track ADD first_complete DATETIME NULL");
            $this->addSql("ALTER TABLE learning_games_track ADD last_complete DATETIME NULL");
        }
        else{
            //add redirect to appcore
            $this->addSql("INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
                SELECT 'auto_redirect_admin', 'off', 'enum', 3, '0', 3, IFNULL(MAX(sequence),0)+1, 1, 0, ''
                FROM core_setting cs
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_setting WHERE param_name = 'auto_redirect_admin' AND pack = '0'
                )");

            $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
                       SELECT '_AUTO_REDIRECT_ADMIN','standard','',0,NOW(),NOW()
                       WHERE NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key='_AUTO_REDIRECT_ADMIN')");

            $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at)
                       SELECT (SELECT id_text FROM core_lang_text WHERE text_key='_AUTO_REDIRECT_ADMIN'),'english','Auto Redirect Admin To Admin Dashboard Upon Login',NOW(),NOW(),NOW()
                       WHERE NOT EXISTS (SELECT 1 FROM core_lang_translation t
                                          JOIN core_lang_text lt ON t.id_text=lt.id_text
                                          WHERE lt.text_key='_AUTO_REDIRECT_ADMIN' AND t.lang_code='english')");

            $this->addSql("ALTER TABLE learning_games_track ADD COLUMN first_complete DATETIME NULL");
            $this->addSql("ALTER TABLE learning_games_track ADD COLUMN last_complete DATETIME NULL");
        }
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
    }
}
