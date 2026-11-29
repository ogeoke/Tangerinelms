<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260202060537 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add session inactivity timeout setting (minutes)';
    }

    public function up(Schema $schema): void
    {
        if (isMssql()) {
            // core_setting (enable inactivity timeout)
            $this->addSql(<<<SQL
                INSERT INTO core_setting
                    (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
                SELECT
                    'enable_session_inactivity_timeout', 'off', 'enum', 3, '0', 3,
                    ISNULL(MAX(cs.sequence),0) + 1, 1, 0, ''
                FROM core_setting cs
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_setting
                    WHERE param_name = 'enable_session_inactivity_timeout' AND pack = '0'
                );
            SQL
            );

            // lang text
            $this->addSql(<<<SQL
                INSERT INTO core_lang_text
                    (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
                SELECT
                    '_ENABLE_SESSION_INACTIVITY_TIMEOUT', 'configuration', '', 0, GETDATE(), GETDATE()
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_lang_text WHERE text_key = '_ENABLE_SESSION_INACTIVITY_TIMEOUT'
                );
            SQL
            );

            // lang translation
            $this->addSql(<<<SQL
                INSERT INTO core_lang_translation
                    (id_text, lang_code, translation_text, save_date, created_at, updated_at)
                SELECT
                    (SELECT id_text FROM core_lang_text WHERE text_key = '_ENABLE_SESSION_INACTIVITY_TIMEOUT'),
                    'english',
                    'Enable session inactivity timeout',
                    GETDATE(), GETDATE(), GETDATE()
                WHERE NOT EXISTS (
                    SELECT 1
                    FROM core_lang_translation t
                    JOIN core_lang_text lt ON t.id_text = lt.id_text
                    WHERE lt.text_key = '_ENABLE_SESSION_INACTIVITY_TIMEOUT'
                      AND t.lang_code = 'english'
                );
            SQL
            );

            // core_setting
            $this->addSql(<<<SQL
                INSERT INTO core_setting
                    (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
                SELECT
                    'session_inactivity_timeout', 5, 'int', 5, '0', 3,
                    ISNULL(MAX(cs.sequence),0) + 1, 1, 0, ''
                FROM core_setting cs
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_setting
                    WHERE param_name = 'session_inactivity_timeout' AND pack = '0'
                );
            SQL
            );

            // lang text
            $this->addSql(<<<SQL
                INSERT INTO core_lang_text
                    (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
                SELECT
                    '_SESSION_INACTIVITY_TIMEOUT', 'configuration', '', 0, GETDATE(), GETDATE()
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_lang_text WHERE text_key = '_SESSION_INACTIVITY_TIMEOUT'
                );
            SQL
            );

            // lang translation
            $this->addSql(<<<SQL
                INSERT INTO core_lang_translation
                    (id_text, lang_code, translation_text, save_date, created_at, updated_at)
                SELECT
                    (SELECT id_text FROM core_lang_text WHERE text_key = '_SESSION_INACTIVITY_TIMEOUT'),
                    'english',
                    'Session inactivity timeout (minutes)',
                    GETDATE(), GETDATE(), GETDATE()
                WHERE NOT EXISTS (
                    SELECT 1
                    FROM core_lang_translation t
                    JOIN core_lang_text lt ON t.id_text = lt.id_text
                    WHERE lt.text_key = '_SESSION_INACTIVITY_TIMEOUT'
                      AND t.lang_code = 'english'
                );
            SQL
            );

        } else {
            // core_setting (enable inactivity timeout)
            $this->addSql(<<<SQL
                INSERT INTO core_setting
                    (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
                SELECT
                    'enable_session_inactivity_timeout', 'off', 'enum', 3, '0', 3,
                    IFNULL(MAX(sequence),0)+1, 1, 0, ''
                FROM core_setting cs
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_setting
                    WHERE param_name = 'enable_session_inactivity_timeout' AND pack = '0'
                );
            SQL
            );

            // lang text
            $this->addSql(<<<SQL
                INSERT INTO core_lang_text
                    (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
                SELECT
                    '_ENABLE_SESSION_INACTIVITY_TIMEOUT', 'configuration', '', 0, NOW(), NOW()
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_lang_text WHERE text_key = '_ENABLE_SESSION_INACTIVITY_TIMEOUT'
                );
            SQL
            );

            // lang translation
            $this->addSql(<<<SQL
                INSERT INTO core_lang_translation
                    (id_text, lang_code, translation_text, save_date, created_at, updated_at)
                SELECT
                    (SELECT id_text FROM core_lang_text WHERE text_key = '_ENABLE_SESSION_INACTIVITY_TIMEOUT'),
                    'english',
                    'Enable session inactivity timeout',
                    NOW(), NOW(), NOW()
                WHERE NOT EXISTS (
                    SELECT 1
                    FROM core_lang_translation t
                    JOIN core_lang_text lt ON t.id_text = lt.id_text
                    WHERE lt.text_key = '_ENABLE_SESSION_INACTIVITY_TIMEOUT'
                      AND t.lang_code = 'english'
                );
            SQL
            );


            // core_setting
            $this->addSql(<<<SQL
                INSERT INTO core_setting
                    (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
                SELECT
                    'session_inactivity_timeout', 5, 'int', 5, '0', 3,
                    IFNULL(MAX(sequence),0)+1, 1, 0, ''
                FROM core_setting cs
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_setting
                    WHERE param_name = 'session_inactivity_timeout' AND pack = '0'
                );
            SQL
            );

            // lang text
            $this->addSql(<<<SQL
                INSERT INTO core_lang_text
                    (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
                SELECT
                    '_SESSION_INACTIVITY_TIMEOUT', 'configuration', '', 0, NOW(), NOW()
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_lang_text WHERE text_key = '_SESSION_INACTIVITY_TIMEOUT'
                );
            SQL
            );

            // lang translation
            $this->addSql(<<<SQL
                INSERT INTO core_lang_translation
                    (id_text, lang_code, translation_text, save_date, created_at, updated_at)
                SELECT
                    (SELECT id_text FROM core_lang_text WHERE text_key = '_SESSION_INACTIVITY_TIMEOUT'),
                    'english',
                    'Session inactivity timeout (minutes)',
                    NOW(), NOW(), NOW()
                WHERE NOT EXISTS (
                    SELECT 1
                    FROM core_lang_translation t
                    JOIN core_lang_text lt ON t.id_text = lt.id_text
                    WHERE lt.text_key = '_SESSION_INACTIVITY_TIMEOUT'
                      AND t.lang_code = 'english'
                );
            SQL
            );

        }
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
    }
}
