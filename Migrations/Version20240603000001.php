<?php

declare (strict_types = 1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20240603000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("
        IF NOT EXISTS (SELECT * FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'core_footer_banners')
        BEGIN
            CREATE TABLE core_footer_banners (
                id INT IDENTITY(1,1) PRIMARY KEY,
                title VARCHAR(255),
                description VARCHAR(255),
                image_path VARCHAR(255),
                hyperlink VARCHAR(255),
                status INT DEFAULT 1,
                created_at DATETIME2 DEFAULT GETDATE(),
                updated_at DATETIME2 DEFAULT GETDATE()
            )
        END;");

        $this->addSql("INSERT INTO core_menu (name, image, sequence, is_active, collapse, idParent, idPlugin, of_platform) VALUES('_FOOTER_BANNER', '', (select max(sequence)+1 FROM core_menu where idParent=52), 'true', 'true', 52, NULL, 'framework')");

        $this->addSql("INSERT INTO core_menu_under (idMenu, module_name, default_name, default_op, associated_token, of_platform, sequence, class_file, class_name, mvc_path ) VALUES((select max(idMenu) FROM core_menu where name= '_FOOTER_BANNER') ,'setting','_FOOTER_BANNER',NULL,'view','framework',2,NULL,NULL,'adm/setting/banners')");

        $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) VALUES
            ('_FOOTER_BANNER', 'menu', '', 0, GETDATE(), GETDATE());
        ");

        $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) VALUES
            ((select max(id_text) FROM core_lang_text where text_key= '_FOOTER_BANNER'), 'english', 'Footer Banners', GETDATE(), GETDATE(), GETDATE());
        ");

        $this->addSql("INSERT INTO core_menu (name, image, sequence, is_active, collapse, idParent, idPlugin, of_platform) VALUES('_TEMPLATE_DOWNLOAD', '', (select max(sequence)+1 FROM core_menu where idParent=59), 'true', 'true', 59, NULL, 'framework')");

        $this->addSql("INSERT INTO core_menu_under (idMenu, module_name, default_name, default_op, associated_token, of_platform, sequence, class_file, class_name, mvc_path ) VALUES((select max(idMenu) FROM core_menu where name= '_TEMPLATE_DOWNLOAD') ,'setting','_TEMPLATE_DOWNLOAD',NULL,'view','framework',2,NULL,NULL,'adm/setting/bulkimport')");

        $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) VALUES('_TEMPLATE_DOWNLOAD', 'menu', '', 0, GETDATE(), GETDATE());");

        $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) VALUES((select max(id_text) FROM core_lang_text where text_key= '_TEMPLATE_DOWNLOAD'), 'english', 'Bulk Import Templates', GETDATE(), GETDATE(), GETDATE());");

        $this->addSql("UPDATE core_lang_translation SET translation_text='Consider first row as header?' WHERE id_text IN (select id_text from core_lang_text WHERE text_key like'%_IMPORT_HEADER');");

        $this->addSql("ALTER TABLE learning_category ADD status INT DEFAULT 1;");
        $this->addSql("UPDATE learning_course SET date_begin=NULL,date_end=NULL, can_subscribe=1, subscribe_method=2;");

    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs

    }
}
