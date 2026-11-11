<?php

declare (strict_types = 1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20240809000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'core_appbanners') BEGIN CREATE TABLE core_appbanners (id INT IDENTITY(1,1) PRIMARY KEY, title NVARCHAR(255) NOT NULL, image_path NVARCHAR(255) NOT NULL, link NVARCHAR(255) NULL, status NVARCHAR(20) DEFAULT 'active' CHECK (status IN ('active', 'inactive')), created_at DATETIME DEFAULT GETDATE(), updated_at DATETIME DEFAULT GETDATE())END;");

        $this->addSql("IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'core_appsettings') BEGIN CREATE TABLE core_appsettings (id INT IDENTITY(1,1) PRIMARY KEY, param_name NVARCHAR(255) NOT NULL, param_value NVARCHAR(MAX) NOT NULL, created_at DATETIME DEFAULT GETDATE(), updated_at DATETIME DEFAULT GETDATE()) END;");

        $this->addSql("INSERT INTO core_menu (name, image, sequence, is_active, collapse, idParent, idPlugin, of_platform) VALUES('_MOBILE_APP_SETTINGS', '', (select max(sequence)+1 FROM core_menu where idParent=52), 'true', 'true', 52, NULL, 'framework')");

        $this->addSql("INSERT INTO core_menu_under (idMenu, module_name, default_name, default_op, associated_token, of_platform, sequence, class_file, class_name, mvc_path ) VALUES((select max(idMenu) FROM core_menu where name= '_MOBILE_APP_SETTINGS') ,'setting','_MOBILE_APP_SETTINGS',NULL,'view','framework',2,NULL,NULL,'adm/appsetting/show')");

        $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) VALUES('_MOBILE_APP_SETTINGS', 'menu', '', 0, GETDATE(), GETDATE());");

        $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) VALUES((select max(id_text) FROM core_lang_text where text_key= '_MOBILE_APP_SETTINGS'), 'english', 'Mobile App Settings', GETDATE(), GETDATE(), GETDATE());");

         $this->addSql("MERGE INTO core_appsettings AS target USING (VALUES ('app_name', 'Tangerine365', GETDATE(), GETDATE()), ('app_description', 'Tangerine365 is a mobile learning app offering engaging courses and personalized learning paths to help you master new skills and achieve your career goals on the go.', GETDATE(), GETDATE()), ('app_support_email', 'support@tangerine365.com', GETDATE(), GETDATE()), ('enable_banner', 'true', GETDATE(), GETDATE()), ('maintenance_mode', 'false', GETDATE(), GETDATE())) AS source (param_name, param_value, created_at, updated_at) ON target.param_name = source.param_name WHEN NOT MATCHED BY TARGET THEN INSERT (param_name, param_value, created_at, updated_at) VALUES (source.param_name, source.param_value, source.created_at, source.updated_at);");

        $this->addSql("IF EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'core_footer_banners') BEGIN DROP TABLE core_footer_banners; END;");

        $this->addSql("CREATE TABLE core_footer_banners (id INT IDENTITY(1,1) PRIMARY KEY, title NVARCHAR(255) NOT NULL, image_path NVARCHAR(255) NOT NULL, link NVARCHAR(255) NULL, status NVARCHAR(20) DEFAULT 'active' CHECK (status IN ('active', 'inactive')), created_at DATETIME DEFAULT GETDATE(), updated_at DATETIME DEFAULT GETDATE());");
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs

    }
}
