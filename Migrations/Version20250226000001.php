<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250226000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Extend 2FA functionality';
    }

    public function up(Schema $schema): void
    {
        $currentDate = date('Y-m-d H:i:s');

        $query1 = "SELECT 1 FROM core_setting WHERE param_name = '2fa_method'";
        $res1 = sql_query($query1);
        if (!$res1 || sql_num_rows($res1) <= 0) {
            $this->addSql("INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
                           SELECT 'twofa_method', 'email', 'twofa_method', 20, 'two_factor_authentication', 9, COALESCE(MAX(sequence), 0) + 1, 1, 0, '' FROM core_setting WHERE regroup = 9");

            $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
                           VALUES ('_TWOFA_METHOD', 'configuration', '', 0, '$currentDate', '$currentDate')");

            $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at)
                           SELECT id_text, 'english', '2FA Method', '$currentDate', '$currentDate', '$currentDate'
                           FROM core_lang_text WHERE text_key = '_TWOFA_METHOD'");
        }

        $query1 = "SELECT 1 FROM core_setting WHERE param_name = 'twofa_override'";
        $res1 = sql_query($query1);
        if (!$res1 || sql_num_rows($res1) <= 0) {
            $this->addSql("INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
                           SELECT 'twofa_override', 'off', 'on_off', 10, 'two_factor_authentication', 9, COALESCE(MAX(sequence), 0) + 1, 1, 0, '' FROM core_setting WHERE regroup = 9");

            $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
                           VALUES ('_TWOFA_OVERRIDE', 'configuration', '', 0, '$currentDate', '$currentDate')");

            $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at)
                           SELECT id_text, 'english', 'Allow Users to override their 2FA method', '$currentDate', '$currentDate', '$currentDate'
                           FROM core_lang_text WHERE text_key = '_TWOFA_OVERRIDE'");
        }

        $dbDriver = getDatabaseDriver();
        if($dbDriver == 'mssql'){
            $this->addSql("ALTER TABLE core_user ADD twofa_secret VARCHAR(255) NULL");
            $this->addSql("ALTER TABLE core_user ADD twofa_method VARCHAR(50) NULL");
        }
        else if($dbDriver == 'mysqli'){
            $this->addSql("ALTER TABLE core_user ADD COLUMN twofa_secret VARCHAR(255) NULL");
            $this->addSql("ALTER TABLE core_user ADD COLUMN twofa_method VARCHAR(50) NULL");
        }

    }


    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs

    }
}
