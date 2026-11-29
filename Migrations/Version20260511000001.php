<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260511000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add comment to help user during login';
    }

    public function up(Schema $schema): void
    {
        //for only enterprise
        if (!isCloudInstance() || !isTenantInstance()) {
            if(isMssql()){
                $this->addSql(<<<'SQL'
                    MERGE core_setting AS target
                    USING (SELECT 'login_hint' AS param_name) AS source
                        ON target.param_name = source.param_name
                    WHEN NOT MATCHED THEN
                        INSERT (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
                        VALUES ('login_hint', '', 'textarea', 65535, '0', 3,
                                (SELECT ISNULL(MAX(sequence), 0) + 1 FROM core_setting WHERE regroup = 1), 1, 0, '');
                    SQL
                );

                $this->addSql(<<<'SQL'
                    MERGE core_lang_text AS target
                    USING (SELECT '_LOGIN_HINT' AS text_key) AS source
                        ON target.text_key = source.text_key
                    WHEN NOT MATCHED THEN
                        INSERT (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
                        VALUES ('_LOGIN_HINT', 'configuration', '', 0, GETDATE(), GETDATE());
                    SQL
                );
            }
            else{
                $this->addSql("INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
                    SELECT 'login_hint', '', 'textarea', 65535, '0', 3, IFNULL(MAX(sequence),0)+1, 1, 0, ''
                    FROM core_setting cs
                    WHERE NOT EXISTS (
                        SELECT 1 FROM core_setting WHERE param_name = 'login_hint' AND pack = '0'
                    )");

                $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
                        SELECT '_LOGIN_HINT','configuration','',0,NOW(),NOW()
                        WHERE NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key='_LOGIN_HINT')");

                $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at)
                        SELECT (SELECT id_text FROM core_lang_text WHERE text_key='_LOGIN_HINT'),'english','Login Hint',NOW(),NOW(),NOW()
                        WHERE NOT EXISTS (SELECT 1 FROM core_lang_translation t
                                            JOIN core_lang_text lt ON t.id_text=lt.id_text
                                            WHERE lt.text_key='_LOGIN_HINT' AND t.lang_code='english')");
            }
        }
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
    }
}