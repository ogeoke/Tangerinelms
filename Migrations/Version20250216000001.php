<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250216000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Adds mobile app settings if they do not exist';
    }

    public function up(Schema $schema): void
    {
        $currentDate = date('Y-m-d H:i:s');

        $query1 = "SELECT 1 FROM core_setting WHERE param_name = 'show_app_buttons'";
        $res1 = sql_query($query1);
        if (!$res1 || sql_num_rows($res1) <= 0) {
            $this->addSql("INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
                           SELECT 'show_app_buttons', 'off', 'on_off', 10, '0', 1, COALESCE(MAX(sequence), 0) + 1, 1, 0, '' FROM core_setting WHERE regroup = 1");

            $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
                           VALUES ('_SHOW_APP_BUTTONS', 'configuration', '', 0, '$currentDate', '$currentDate')");
            $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) VALUES('_MOBILE_APP_SETTINGS', 'menu', '', 0, GETDATE(), GETDATE());");

            $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at)
                           SELECT id_text, 'english', 'Show App download buttons', '$currentDate', '$currentDate', '$currentDate'
                           FROM core_lang_text WHERE text_key = '_SHOW_APP_BUTTONS'");
        }

        $query2 = "SELECT 1 FROM core_setting WHERE param_name = 'ios_app_url'";
        $res2 = sql_query($query2);
        if (!$res2 || sql_num_rows($res2) <= 0) {
            $this->addSql("INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
                           SELECT 'ios_app_url', '', 'string', 255, '0', 1, COALESCE(MAX(sequence), 0) + 1, 1, 0, '' FROM core_setting WHERE regroup = 1");

            $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
                           VALUES ('_IOS_APP_URL', 'configuration', '', 0, '$currentDate', '$currentDate')");

            $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at)
                           SELECT id_text, 'english', 'iOS App Url', '$currentDate', '$currentDate', '$currentDate'
                           FROM core_lang_text WHERE text_key = '_IOS_APP_URL'");
        }

        $query3 = "SELECT 1 FROM core_setting WHERE param_name = 'android_app_url'";
        $res3 = sql_query($query3);
        if (!$res3 || sql_num_rows($res3) <= 0) {
            $this->addSql("INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
                           SELECT 'android_app_url', '', 'string', 255, '0', 1, COALESCE(MAX(sequence), 0) + 1, 1, 0, '' FROM core_setting WHERE regroup = 1");

            $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
                           VALUES ('_ANDROID_APP_URL', 'configuration', '', 0, '$currentDate', '$currentDate')");

            $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at)
                           SELECT id_text, 'english', 'Android App Url', '$currentDate', '$currentDate', '$currentDate'
                           FROM core_lang_text WHERE text_key = '_ANDROID_APP_URL'");
        }


        $this->addSql(sql_alterColumnSize('learning_tracksession', 'lastFunction', 200));
        $this->addSql(sql_alterColumnSize('learning_tracksession', 'lastOp', 200));
        $this->addSql("DELETE FROM core_menu WHERE name='_FOOTER_BANNER'");
        $this->addSql("DELETE FROM core_menu_under WHERE default_name='_FOOTER_BANNER'");


        $dbDriver = getDatabaseDriver();
        if($dbDriver == 'mssql'){
            $this->addSql("ALTER TABLE core_user ADD last_login_ip VARCHAR(45) NULL");
            $this->addSql("ALTER TABLE core_deleted_user ADD extra_info NVARCHAR(MAX) NULL");
            $this->addSql("SELECT * INTO learning_courseuser_deleted FROM learning_courseuser WHERE 1=0");
            $this->addSql("ALTER TABLE learning_courseuser_deleted ADD deleted_at DATETIME NULL");
            $this->addSql("ALTER TABLE learning_courseuser_deleted ADD deleted_by INT NULL");
        }
        else if($dbDriver == 'mysqli'){
            $this->addSql("ALTER TABLE core_user ADD COLUMN last_login_ip VARCHAR(45) NULL");
            $this->addSql("ALTER TABLE core_deleted_user ADD COLUMN extra_info TEXT NULL");
            $this->addSql("CREATE TABLE learning_courseuser_deleted LIKE learning_courseuser");
            $this->addSql("ALTER TABLE learning_courseuser_deleted ADD COLUMN deleted_at DATETIME NULL");
            $this->addSql("ALTER TABLE learning_courseuser_deleted ADD COLUMN deleted_by INT NULL");
        }

        $this->addSql("INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
                           SELECT 'Reset_Appearance', 'index.php?r=adm/setting/resetAppearance', 'button', 2, 'background_sett', 1, COALESCE(MAX(sequence), 0) + 1, 1, 0, '' FROM core_setting WHERE regroup = 1");



    }


    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs

    }
}
