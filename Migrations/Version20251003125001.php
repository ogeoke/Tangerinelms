<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251003125001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Lock inactive user after x days of inactivity';
    }

    public function up(Schema $schema): void
    {
        if (isMssql()) {
            $this->addSql(<<<SQL
                INSERT INTO core_setting
                    (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
                SELECT
                    'lock_inactive_users', 'off', 'enum', 3, '0', 3, ISNULL(MAX(cs.sequence),0) + 1, 1, 0, ''
                FROM core_setting cs
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_setting
                    WHERE param_name = 'lock_inactive_users' AND pack = '0'
                );
            SQL);

            $this->addSql(<<<SQL
                INSERT INTO core_lang_text
                    (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
                SELECT
                    '_LOCK_INACTIVE_USERS', 'configuration', '', 0, GETDATE(), GETDATE()
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_lang_text WHERE text_key = '_LOCK_INACTIVE_USERS'
                );
            SQL);

            $this->addSql(<<<SQL
                INSERT INTO core_lang_translation
                    (id_text, lang_code, translation_text, save_date, created_at, updated_at)
                SELECT
                    (SELECT id_text FROM core_lang_text WHERE text_key = '_LOCK_INACTIVE_USERS'),
                    'english',
                    'Enable automatic lock for inactive users',
                    GETDATE(), GETDATE(), GETDATE()
                WHERE NOT EXISTS (
                    SELECT 1
                    FROM core_lang_translation t
                    JOIN core_lang_text lt ON t.id_text = lt.id_text
                    WHERE lt.text_key = '_LOCK_INACTIVE_USERS'
                      AND t.lang_code = 'english'
                );
            SQL);

            $this->addSql(<<<SQL
                INSERT INTO core_setting
                    (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
                SELECT
                    'inactive_user_lock_days', 30, 'int', 5, '0', 3, ISNULL(MAX(cs.sequence),0) + 1, 1, 0, ''
                FROM core_setting cs
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_setting
                    WHERE param_name = 'inactive_user_lock_days' AND pack = '0'
                );
            SQL);

            $this->addSql(<<<SQL
                INSERT INTO core_lang_text
                    (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
                SELECT
                    '_INACTIVE_USER_LOCK_DAYS', 'configuration', '', 0, GETDATE(), GETDATE()
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_lang_text WHERE text_key = '_INACTIVE_USER_LOCK_DAYS'
                );
            SQL);

            $this->addSql(<<<SQL
                INSERT INTO core_lang_translation
                    (id_text, lang_code, translation_text, save_date, created_at, updated_at)
                SELECT
                    (SELECT id_text FROM core_lang_text WHERE text_key = '_INACTIVE_USER_LOCK_DAYS'),
                    'english',
                    'Number of inactive days before user is locked',
                    GETDATE(), GETDATE(), GETDATE()
                WHERE NOT EXISTS (
                    SELECT 1
                    FROM core_lang_translation t
                    JOIN core_lang_text lt ON t.id_text = lt.id_text
                    WHERE lt.text_key = '_INACTIVE_USER_LOCK_DAYS'
                      AND t.lang_code = 'english'
                );
            SQL);
        }
        else {
            $this->addSql(<<<SQL
                    INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
                    SELECT 'lock_inactive_users', 'off', 'enum', 3, '0', 3, IFNULL(MAX(sequence),0)+1, 1, 0, ''
                    FROM core_setting cs
                    WHERE NOT EXISTS (SELECT 1 FROM core_setting WHERE param_name = 'lock_inactive_users' AND pack = '0');
                SQL
            );

            $this->addSql(<<<SQL
                INSERT INTO core_lang_text (text_key,text_module,text_attributes,plugin_id,created_at,updated_at) SELECT '_LOCK_INACTIVE_USERS','configuration','',0,NOW(),NOW() WHERE NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key='_LOCK_INACTIVE_USERS');
               SQL
            );

            $this->addSql(<<<SQL
                    INSERT INTO core_lang_translation (id_text,lang_code,translation_text,save_date,created_at,updated_at) SELECT (SELECT id_text FROM core_lang_text WHERE text_key='_LOCK_INACTIVE_USERS'),'english','Enable automatic lock for inactive users',NOW(),NOW(),NOW() WHERE NOT EXISTS (SELECT 1 FROM core_lang_translation t JOIN core_lang_text lt ON t.id_text=lt.id_text WHERE lt.text_key='_LOCK_INACTIVE_USERS' AND t.lang_code='english');
                SQL
            );

            $this->addSql(<<<SQL
                    INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
                    SELECT 'inactive_user_lock_days', 30, 'int', 5, '0', 3, IFNULL(MAX(sequence),0)+1, 1, 0, ''
                    FROM core_setting cs
                    WHERE NOT EXISTS (SELECT 1 FROM core_setting WHERE param_name = 'inactive_user_lock_days' AND pack = '0');
                SQL
            );

            $this->addSql(<<<SQL
                INSERT INTO core_lang_text (text_key,text_module,text_attributes,plugin_id,created_at,updated_at) SELECT '_INACTIVE_USER_LOCK_DAYS','configuration','',0,NOW(),NOW() WHERE NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key='_INACTIVE_USER_LOCK_DAYS');
               SQL
            );

            $this->addSql(<<<SQL
                    INSERT INTO core_lang_translation (id_text,lang_code,translation_text,save_date,created_at,updated_at) SELECT (SELECT id_text FROM core_lang_text WHERE text_key='_INACTIVE_USER_LOCK_DAYS'),'english','Number of inactive days before user is locked',NOW(),NOW(),NOW() WHERE NOT EXISTS (SELECT 1 FROM core_lang_translation t JOIN core_lang_text lt ON t.id_text=lt.id_text WHERE lt.text_key='_INACTIVE_USER_LOCK_DAYS' AND t.lang_code='english');
                SQL
            );

        }
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
    }
}
