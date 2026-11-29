<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251219082957 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'set max password character and special character for user';
    }

    public function up(Schema $schema): void
    {
        if (isMssql()) {
            $this->addSql(<<<SQL
                INSERT INTO core_setting
                    (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
                SELECT
                    'pass_max_char', 16, 'int', 4, 'password', 3, ISNULL(MAX(cs.sequence),0) + 1, 1, 0, ''
                FROM core_setting cs
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_setting WHERE param_name = 'pass_max_char' AND pack = 'password'
                );
            SQL);

            $this->addSql(<<<SQL
                INSERT INTO core_lang_text
                    (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
                SELECT
                    '_PASS_MAX_CHAR', 'configuration', '', 0, GETDATE(), GETDATE()
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_lang_text WHERE text_key = '_PASS_MAX_CHAR'
                );
            SQL);

            $this->addSql(<<<SQL
                INSERT INTO core_lang_translation
                    (id_text, lang_code, translation_text, save_date, created_at, updated_at)
                SELECT
                    (SELECT id_text FROM core_lang_text WHERE text_key = '_PASS_MAX_CHAR'),
                    'english',
                    'Password length, maximum number of characters',
                    GETDATE(), GETDATE(), GETDATE()
                WHERE NOT EXISTS (
                    SELECT 1
                    FROM core_lang_translation t
                    JOIN core_lang_text lt ON t.id_text = lt.id_text
                    WHERE lt.text_key = '_PASS_MAX_CHAR'
                      AND t.lang_code = 'english'
                );
            SQL);

            $this->addSql(<<<SQL
                INSERT INTO core_setting
                    (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
                SELECT
                    'pass_specialchars', 'on', 'enum', 3, 'password', 3, ISNULL(MAX(cs.sequence),0) + 1, 1, 0, ''
                FROM core_setting cs
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_setting WHERE param_name = 'pass_specialchars' AND pack = 'password'
                );
            SQL);

            $this->addSql(<<<SQL
                INSERT INTO core_lang_text
                    (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
                SELECT
                    '_PASS_SPECIALCHARS', 'configuration', '', 0, GETDATE(), GETDATE()
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_lang_text WHERE text_key = '_PASS_SPECIALCHARS'
                );
            SQL);

            $this->addSql(<<<SQL
                INSERT INTO core_lang_translation
                    (id_text, lang_code, translation_text, save_date, created_at, updated_at)
                SELECT
                    (SELECT id_text FROM core_lang_text WHERE text_key = '_PASS_SPECIALCHARS'),
                    'english',
                    'Password must contain special character',
                    GETDATE(), GETDATE(), GETDATE()
                WHERE NOT EXISTS (
                    SELECT 1
                    FROM core_lang_translation t
                    JOIN core_lang_text lt ON t.id_text = lt.id_text
                    WHERE lt.text_key = '_PASS_SPECIALCHARS'
                      AND t.lang_code = 'english'
                );
            SQL);

            $this->addSql(<<<SQL
                INSERT INTO core_setting
                    (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
                SELECT
                    'pass_min_upper', 1, 'int', 4, 'password', 3, ISNULL(MAX(cs.sequence),0) + 1, 1, 0, ''
                FROM core_setting cs
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_setting WHERE param_name = 'pass_min_upper' AND pack = 'password'
                );
            SQL);

            $this->addSql(<<<SQL
                INSERT INTO core_lang_text
                    (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
                SELECT
                    '_PASS_MIN_UPPER', 'configuration', '', 0, GETDATE(), GETDATE()
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_lang_text WHERE text_key = '_PASS_MIN_UPPER'
                );
            SQL);

            $this->addSql(<<<SQL
                INSERT INTO core_lang_translation
                    (id_text, lang_code, translation_text, save_date, created_at, updated_at)
                SELECT
                    (SELECT id_text FROM core_lang_text WHERE text_key = '_PASS_MIN_UPPER'),
                    'english',
                    'Minimum number of upper case characters',
                    GETDATE(), GETDATE(), GETDATE()
                WHERE NOT EXISTS (
                    SELECT 1
                    FROM core_lang_translation t
                    JOIN core_lang_text lt ON t.id_text = lt.id_text
                    WHERE lt.text_key = '_PASS_MIN_UPPER'
                      AND t.lang_code = 'english'
                );
            SQL);

            $this->addSql(<<<SQL
                INSERT INTO core_setting
                    (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
                SELECT
                    'pass_min_lower', 1, 'int', 4, 'password', 3, ISNULL(MAX(cs.sequence),0) + 1, 1, 0, ''
                FROM core_setting cs
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_setting WHERE param_name = 'pass_min_lower' AND pack = 'password'
                );
            SQL);

            $this->addSql(<<<SQL
                INSERT INTO core_lang_text
                    (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
                SELECT
                    '_PASS_MIN_LOWER', 'configuration', '', 0, GETDATE(), GETDATE()
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_lang_text WHERE text_key = '_PASS_MIN_LOWER'
                );
            SQL);

            $this->addSql(<<<SQL
                INSERT INTO core_lang_translation
                    (id_text, lang_code, translation_text, save_date, created_at, updated_at)
                SELECT
                    (SELECT id_text FROM core_lang_text WHERE text_key = '_PASS_MIN_LOWER'),
                    'english',
                    'Minimum number of lower case characters',
                    GETDATE(), GETDATE(), GETDATE()
                WHERE NOT EXISTS (
                    SELECT 1
                    FROM core_lang_translation t
                    JOIN core_lang_text lt ON t.id_text = lt.id_text
                    WHERE lt.text_key = '_PASS_MIN_LOWER'
                      AND t.lang_code = 'english'
                );
            SQL);

            $this->addSql(<<<SQL
                INSERT INTO core_setting
                    (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
                SELECT
                    'pass_min_digits', 1, 'int', 4, 'password', 3, ISNULL(MAX(cs.sequence),0) + 1, 1, 0, ''
                FROM core_setting cs
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_setting WHERE param_name = 'pass_min_digits' AND pack = 'password'
                );
            SQL);

            $this->addSql(<<<SQL
                INSERT INTO core_lang_text
                    (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
                SELECT
                    '_PASS_MIN_DIGITS', 'configuration', '', 0, GETDATE(), GETDATE()
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_lang_text WHERE text_key = '_PASS_MIN_DIGITS'
                );
            SQL);

            $this->addSql(<<<SQL
                INSERT INTO core_lang_translation
                    (id_text, lang_code, translation_text, save_date, created_at, updated_at)
                SELECT
                    (SELECT id_text FROM core_lang_text WHERE text_key = '_PASS_MIN_DIGITS'),
                    'english',
                    'Minimum number of digits',
                    GETDATE(), GETDATE(), GETDATE()
                WHERE NOT EXISTS (
                    SELECT 1
                    FROM core_lang_translation t
                    JOIN core_lang_text lt ON t.id_text = lt.id_text
                    WHERE lt.text_key = '_PASS_MIN_DIGITS'
                      AND t.lang_code = 'english'
                );
            SQL);

            $this->addSql(<<<SQL
                UPDATE core_setting
                SET sequence = CASE param_name
                    WHEN 'pass_alfanumeric'           THEN 1
                    WHEN 'pass_specialchars'          THEN 2
                    WHEN 'pass_algorithm'             THEN 3
                    WHEN 'pass_min_char'              THEN 4
                    WHEN 'pass_max_char'              THEN 5
                    WHEN 'pass_min_upper'             THEN 6
                    WHEN 'pass_min_lower'             THEN 7
                    WHEN 'pass_min_digits'            THEN 8
                    WHEN 'pass_change_first_login'    THEN 9
                    WHEN 'user_pwd_history_length'    THEN 10
                    WHEN 'pass_max_time_valid'        THEN 11
                END
                WHERE pack = 'password'
                  AND param_name IN (
                      'pass_alfanumeric',
                      'pass_specialchars',
                      'pass_algorithm',
                      'pass_min_char',
                      'pass_max_char',
                      'pass_min_upper',
                      'pass_min_lower',
                      'pass_min_digits',
                      'pass_change_first_login',
                      'user_pwd_history_length',
                      'pass_max_time_valid'
                  );
            SQL);

            $this->addSql(<<<SQL
                INSERT INTO core_lang_text
                    (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
                SELECT
                    '_PASSWORD_TOO_LONG', 'configuration', '', 0, GETDATE(), GETDATE()
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_lang_text WHERE text_key = '_PASSWORD_TOO_LONG'
                );
            SQL);

            $this->addSql(<<<SQL
                INSERT INTO core_lang_translation
                    (id_text, lang_code, translation_text, save_date, created_at, updated_at)
                SELECT
                    (SELECT id_text FROM core_lang_text WHERE text_key = '_PASSWORD_TOO_LONG'),
                    'english',
                    'Password exceeds the maximum allowed length',
                    GETDATE(), GETDATE(), GETDATE()
                WHERE NOT EXISTS (
                    SELECT 1
                    FROM core_lang_translation t
                    JOIN core_lang_text lt ON t.id_text = lt.id_text
                    WHERE lt.text_key = '_PASSWORD_TOO_LONG'
                      AND t.lang_code = 'english'
                );
            SQL);

            $this->addSql(<<<SQL
                INSERT INTO core_lang_text
                    (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
                SELECT
                    '_ERR_PASSWORD_MUSTBE_SPECIALCHAR', 'configuration', '', 0, GETDATE(), GETDATE()
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_lang_text WHERE text_key = '_ERR_PASSWORD_MUSTBE_SPECIALCHAR'
                );
            SQL);

            $this->addSql(<<<SQL
                INSERT INTO core_lang_translation
                    (id_text, lang_code, translation_text, save_date, created_at, updated_at)
                SELECT
                    (SELECT id_text FROM core_lang_text WHERE text_key = '_ERR_PASSWORD_MUSTBE_SPECIALCHAR'),
                    'english',
                    'Password must contain at least one special character',
                    GETDATE(), GETDATE(), GETDATE()
                WHERE NOT EXISTS (
                    SELECT 1
                    FROM core_lang_translation t
                    JOIN core_lang_text lt ON t.id_text = lt.id_text
                    WHERE lt.text_key = '_ERR_PASSWORD_MUSTBE_SPECIALCHAR'
                      AND t.lang_code = 'english'
                );
            SQL);

            $this->addSql(<<<SQL
                INSERT INTO core_lang_text
                    (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
                SELECT
                    '_ERR_PASSWORD_MIN_UPPER', 'configuration', '', 0, GETDATE(), GETDATE()
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_lang_text WHERE text_key = '_ERR_PASSWORD_MIN_UPPER'
                );
            SQL);

            $this->addSql(<<<SQL
                INSERT INTO core_lang_translation
                    (id_text, lang_code, translation_text, save_date, created_at, updated_at)
                SELECT
                    (SELECT id_text FROM core_lang_text WHERE text_key = '_ERR_PASSWORD_MIN_UPPER'),
                    'english',
                    'Password must contain at least one uppercase letter',
                    GETDATE(), GETDATE(), GETDATE()
                WHERE NOT EXISTS (
                    SELECT 1
                    FROM core_lang_translation t
                    JOIN core_lang_text lt ON t.id_text = lt.id_text
                    WHERE lt.text_key = '_ERR_PASSWORD_MIN_UPPER'
                      AND t.lang_code = 'english'
                );
            SQL);

            $this->addSql(<<<SQL
                INSERT INTO core_lang_text
                    (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
                SELECT
                    '_ERR_PASSWORD_MIN_LOWER', 'configuration', '', 0, GETDATE(), GETDATE()
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_lang_text WHERE text_key = '_ERR_PASSWORD_MIN_LOWER'
                );
            SQL);

            $this->addSql(<<<SQL
                INSERT INTO core_lang_translation
                    (id_text, lang_code, translation_text, save_date, created_at, updated_at)
                SELECT
                    (SELECT id_text FROM core_lang_text WHERE text_key = '_ERR_PASSWORD_MIN_LOWER'),
                    'english',
                    'Password must contain at least one lowercase letter',
                    GETDATE(), GETDATE(), GETDATE()
                WHERE NOT EXISTS (
                    SELECT 1
                    FROM core_lang_translation t
                    JOIN core_lang_text lt ON t.id_text = lt.id_text
                    WHERE lt.text_key = '_ERR_PASSWORD_MIN_LOWER'
                      AND t.lang_code = 'english'
                );
            SQL);

            $this->addSql(<<<SQL
                INSERT INTO core_lang_text
                    (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
                SELECT
                    '_ERR_PASSWORD_MIN_DIGITS', 'configuration', '', 0, GETDATE(), GETDATE()
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_lang_text WHERE text_key = '_ERR_PASSWORD_MIN_DIGITS'
                );
            SQL);

            $this->addSql(<<<SQL
                INSERT INTO core_lang_translation
                    (id_text, lang_code, translation_text, save_date, created_at, updated_at)
                SELECT
                    (SELECT id_text FROM core_lang_text WHERE text_key = '_ERR_PASSWORD_MIN_DIGITS'),
                    'english',
                    'Password must contain at least one digit',
                    GETDATE(), GETDATE(), GETDATE()
                WHERE NOT EXISTS (
                    SELECT 1
                    FROM core_lang_translation t
                    JOIN core_lang_text lt ON t.id_text = lt.id_text
                    WHERE lt.text_key = '_ERR_PASSWORD_MIN_DIGITS'
                      AND t.lang_code = 'english'
                );
            SQL);
        }
        else {
            $this->addSql(<<<SQL
                    INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
                    SELECT 'pass_max_char', 16, 'int', 4, 'password', 3, IFNULL(MAX(sequence),0)+1, 1, 0, ''
                    FROM core_setting cs
                    WHERE NOT EXISTS (SELECT 1 FROM core_setting WHERE param_name = 'pass_max_char' AND pack = 'password');
                SQL
            );

            $this->addSql(<<<SQL
                INSERT INTO core_lang_text (text_key,text_module,text_attributes,plugin_id,created_at,updated_at) SELECT '_PASS_MAX_CHAR','configuration','',0,NOW(),NOW() WHERE NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key='_PASS_MAX_CHAR');
               SQL
            );

            $this->addSql(<<<SQL
                    INSERT INTO core_lang_translation (id_text,lang_code,translation_text,save_date,created_at,updated_at) SELECT (SELECT id_text FROM core_lang_text WHERE text_key='_PASS_MAX_CHAR'),'english','Password length, maximum number of characters',NOW(),NOW(),NOW() WHERE NOT EXISTS (SELECT 1 FROM core_lang_translation t JOIN core_lang_text lt ON t.id_text=lt.id_text WHERE lt.text_key='_PASS_MAX_CHAR' AND t.lang_code='english');
                SQL
            );

            $this->addSql(<<<SQL
                    INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
                    SELECT 'pass_specialchars', 'on', 'enum', 3, 'password', 3, IFNULL(MAX(sequence),0)+1, 1, 0, ''
                    FROM core_setting cs
                    WHERE NOT EXISTS (SELECT 1 FROM core_setting WHERE param_name = 'pass_specialchars' AND pack = 'password');
                SQL
            );

            $this->addSql(<<<SQL
                INSERT INTO core_lang_text (text_key,text_module,text_attributes,plugin_id,created_at,updated_at) SELECT '_PASS_SPECIALCHARS','configuration','',0,NOW(),NOW() WHERE NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key='_PASS_SPECIALCHARS');
               SQL
            );

            $this->addSql(<<<SQL
                    INSERT INTO core_lang_translation (id_text,lang_code,translation_text,save_date,created_at,updated_at) SELECT (SELECT id_text FROM core_lang_text WHERE text_key='_PASS_SPECIALCHARS'),'english','Password must contain special character',NOW(),NOW(),NOW() WHERE NOT EXISTS (SELECT 1 FROM core_lang_translation t JOIN core_lang_text lt ON t.id_text=lt.id_text WHERE lt.text_key='_PASS_SPECIALCHARS' AND t.lang_code='english');
                SQL
            );

            $this->addSql(<<<SQL
                    INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
                    SELECT 'pass_min_upper', 1, 'int', 4, 'password', 3, IFNULL(MAX(sequence),0)+1, 1, 0, ''
                    FROM core_setting cs
                    WHERE NOT EXISTS (SELECT 1 FROM core_setting WHERE param_name = 'pass_min_upper' AND pack = 'password');
                SQL
            );

            $this->addSql(<<<SQL
                INSERT INTO core_lang_text (text_key,text_module,text_attributes,plugin_id,created_at,updated_at) SELECT '_PASS_MIN_UPPER','configuration','',0,NOW(),NOW() WHERE NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key='_PASS_MIN_UPPER');
               SQL
            );

            $this->addSql(<<<SQL
                    INSERT INTO core_lang_translation (id_text,lang_code,translation_text,save_date,created_at,updated_at) SELECT (SELECT id_text FROM core_lang_text WHERE text_key='_PASS_MIN_UPPER'),'english','Minimum number of upper case characters',NOW(),NOW(),NOW() WHERE NOT EXISTS (SELECT 1 FROM core_lang_translation t JOIN core_lang_text lt ON t.id_text=lt.id_text WHERE lt.text_key='_PASS_MIN_UPPER' AND t.lang_code='english');
                SQL
            );

            $this->addSql(<<<SQL
                    INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
                    SELECT 'pass_min_lower', 1, 'int', 4, 'password', 3, IFNULL(MAX(sequence),0)+1, 1, 0, ''
                    FROM core_setting cs
                    WHERE NOT EXISTS (SELECT 1 FROM core_setting WHERE param_name = 'pass_min_lower' AND pack = 'password');
                SQL
            );

            $this->addSql(<<<SQL
                INSERT INTO core_lang_text (text_key,text_module,text_attributes,plugin_id,created_at,updated_at) SELECT '_PASS_MIN_LOWER','configuration','',0,NOW(),NOW() WHERE NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key='_PASS_MIN_LOWER');
               SQL
            );

            $this->addSql(<<<SQL
                    INSERT INTO core_lang_translation (id_text,lang_code,translation_text,save_date,created_at,updated_at) SELECT (SELECT id_text FROM core_lang_text WHERE text_key='_PASS_MIN_LOWER'),'english','Minimum number of lower case characters',NOW(),NOW(),NOW() WHERE NOT EXISTS (SELECT 1 FROM core_lang_translation t JOIN core_lang_text lt ON t.id_text=lt.id_text WHERE lt.text_key='_PASS_MIN_LOWER' AND t.lang_code='english');
                SQL
            );

            $this->addSql(<<<SQL
                    INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
                    SELECT 'pass_min_digits', 1, 'int', 4, 'password', 3, IFNULL(MAX(sequence),0)+1, 1, 0, ''
                    FROM core_setting cs
                    WHERE NOT EXISTS (SELECT 1 FROM core_setting WHERE param_name = 'pass_min_digits' AND pack = 'password');
                SQL
            );

            $this->addSql(<<<SQL
                INSERT INTO core_lang_text (text_key,text_module,text_attributes,plugin_id,created_at,updated_at) SELECT '_PASS_MIN_DIGITS','configuration','',0,NOW(),NOW() WHERE NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key='_PASS_MIN_DIGITS');
               SQL
            );

            $this->addSql(<<<SQL
                    INSERT INTO core_lang_translation (id_text,lang_code,translation_text,save_date,created_at,updated_at) SELECT (SELECT id_text FROM core_lang_text WHERE text_key='_PASS_MIN_DIGITS'),'english','Minimum number of digits',NOW(),NOW(),NOW() WHERE NOT EXISTS (SELECT 1 FROM core_lang_translation t JOIN core_lang_text lt ON t.id_text=lt.id_text WHERE lt.text_key='_PASS_MIN_DIGITS' AND t.lang_code='english');
                SQL
            );

            $this->addSql(<<<SQL
                UPDATE core_setting
                    SET sequence = CASE param_name
                        WHEN 'pass_alfanumeric'           THEN 1
                        WHEN 'pass_specialchars'          THEN 2
                        WHEN 'pass_algorithm'             THEN 3
                        WHEN 'pass_min_char'              THEN 4
                        WHEN 'pass_max_char'              THEN 5
                        WHEN 'pass_min_upper'             THEN 6
                        WHEN 'pass_min_lower'             THEN 7
                        WHEN 'pass_min_digits'            THEN 8
                        WHEN 'pass_change_first_login'    THEN 9
                        WHEN 'user_pwd_history_length'    THEN 10
                        WHEN 'pass_max_time_valid'        THEN 11
                    END
                    WHERE pack = 'password'
                      AND param_name IN ('pass_alfanumeric', 'pass_specialchars', 'pass_algorithm', 'pass_min_char', 'pass_max_char', 'pass_min_upper', 'pass_min_lower', 'pass_min_digits', 'pass_change_first_login', 'user_pwd_history_length', 'pass_max_time_valid'
                      );
                SQL
            );

            $this->addSql(<<<SQL
                INSERT INTO core_lang_text (text_key,text_module,text_attributes,plugin_id,created_at,updated_at) SELECT '_PASSWORD_TOO_LONG','configuration','',0,NOW(),NOW() WHERE NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key='_PASSWORD_TOO_LONG');
               SQL
            );

            $this->addSql(<<<SQL
                    INSERT INTO core_lang_translation (id_text,lang_code,translation_text,save_date,created_at,updated_at) SELECT (SELECT id_text FROM core_lang_text WHERE text_key='_PASSWORD_TOO_LONG'),'english','Password exceeds the maximum allowed length',NOW(),NOW(),NOW() WHERE NOT EXISTS (SELECT 1 FROM core_lang_translation t JOIN core_lang_text lt ON t.id_text=lt.id_text WHERE lt.text_key='_PASSWORD_TOO_LONG' AND t.lang_code='english');
                SQL
            );

            $this->addSql(<<<SQL
                INSERT INTO core_lang_text (text_key,text_module,text_attributes,plugin_id,created_at,updated_at) SELECT '_ERR_PASSWORD_MUSTBE_SPECIALCHAR','configuration','',0,NOW(),NOW() WHERE NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key='_ERR_PASSWORD_MUSTBE_SPECIALCHAR');
               SQL
            );

            $this->addSql(<<<SQL
                    INSERT INTO core_lang_translation (id_text,lang_code,translation_text,save_date,created_at,updated_at) SELECT (SELECT id_text FROM core_lang_text WHERE text_key='_ERR_PASSWORD_MUSTBE_SPECIALCHAR'),'english','Password must contain at least one special character',NOW(),NOW(),NOW() WHERE NOT EXISTS (SELECT 1 FROM core_lang_translation t JOIN core_lang_text lt ON t.id_text=lt.id_text WHERE lt.text_key='_ERR_PASSWORD_MUSTBE_SPECIALCHAR' AND t.lang_code='english');
                SQL
            );

            $this->addSql(<<<SQL
                INSERT INTO core_lang_text (text_key,text_module,text_attributes,plugin_id,created_at,updated_at) SELECT '_ERR_PASSWORD_MIN_UPPER','configuration','',0,NOW(),NOW() WHERE NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key='_ERR_PASSWORD_MIN_UPPER');
               SQL
            );

            $this->addSql(<<<SQL
                    INSERT INTO core_lang_translation (id_text,lang_code,translation_text,save_date,created_at,updated_at) SELECT (SELECT id_text FROM core_lang_text WHERE text_key='_ERR_PASSWORD_MIN_UPPER'),'english','Password must contain at least one uppercase letter',NOW(),NOW(),NOW() WHERE NOT EXISTS (SELECT 1 FROM core_lang_translation t JOIN core_lang_text lt ON t.id_text=lt.id_text WHERE lt.text_key='_ERR_PASSWORD_MIN_UPPER' AND t.lang_code='english');
                SQL
            );


            $this->addSql(<<<SQL
                INSERT INTO core_lang_text (text_key,text_module,text_attributes,plugin_id,created_at,updated_at) SELECT '_ERR_PASSWORD_MIN_LOWER','configuration','',0,NOW(),NOW() WHERE NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key='_ERR_PASSWORD_MIN_LOWER');
               SQL
            );

            $this->addSql(<<<SQL
                    INSERT INTO core_lang_translation (id_text,lang_code,translation_text,save_date,created_at,updated_at) SELECT (SELECT id_text FROM core_lang_text WHERE text_key='_ERR_PASSWORD_MIN_LOWER'),'english','Password must contain at least one lowercase letter',NOW(),NOW(),NOW() WHERE NOT EXISTS (SELECT 1 FROM core_lang_translation t JOIN core_lang_text lt ON t.id_text=lt.id_text WHERE lt.text_key='_ERR_PASSWORD_MIN_LOWER' AND t.lang_code='english');
                SQL
            );

            $this->addSql(<<<SQL
                INSERT INTO core_lang_text (text_key,text_module,text_attributes,plugin_id,created_at,updated_at) SELECT '_ERR_PASSWORD_MIN_DIGITS','configuration','',0,NOW(),NOW() WHERE NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key='_ERR_PASSWORD_MIN_DIGITS');
               SQL
            );

            $this->addSql(<<<SQL
                    INSERT INTO core_lang_translation (id_text,lang_code,translation_text,save_date,created_at,updated_at) SELECT (SELECT id_text FROM core_lang_text WHERE text_key='_ERR_PASSWORD_MIN_DIGITS'),'english','Password must contain at least one digit',NOW(),NOW(),NOW() WHERE NOT EXISTS (SELECT 1 FROM core_lang_translation t JOIN core_lang_text lt ON t.id_text=lt.id_text WHERE lt.text_key='_ERR_PASSWORD_MIN_DIGITS' AND t.lang_code='english');
                SQL
            );

            $byCrypt = PASSWORD_BCRYPT;
            $this->addSql("UPDATE core_setting SET param_value='$byCrypt' WHERE param_name='pass_algorithm' AND param_value='1'");

        }
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
    }
}
