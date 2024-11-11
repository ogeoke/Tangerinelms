<?php

declare (strict_types = 1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20241111000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        $dbDriver = getDatabaseDriver();

        $currentDate = sql_get_current_date();

        switch ($dbDriver) {
            case 'mysqli':
                $this->addSql("CREATE TABLE IF NOT EXISTS `core_licmgr` (
                    `id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    `client_name` VARCHAR(255) NOT NULL,
                    `license_key` VARCHAR(255) NOT NULL,
                    `license_date` DATETIME NOT NULL,
                    `expiry_date` DATETIME NOT NULL,
                    `license_status` ENUM('active','expired','terminated') NOT NULL DEFAULT 'active',
                    `allowed_modules` TEXT NOT NULL DEFAULT '',
                    `renewed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                );");
                $this->addSql("SET @max_sequence = (SELECT MAX(sequence) FROM core_menu WHERE idParent = 52);");

                $this->addSql("INSERT INTO core_menu (name, image, sequence, is_active, collapse, idParent, idPlugin, of_platform)
                VALUES ('_LICENSE_MANAGER', '', @max_sequence + 1, 'true', 'true', 52, NULL, 'framework');
                ");
                break;
            default:
                $this->addSql("CREATE TABLE core_licmgr (
                    id INT NOT NULL IDENTITY(1,1) PRIMARY KEY,
                    client_name VARCHAR(255) NOT NULL,
                    license_key VARCHAR(255) NOT NULL,
                    license_date DATETIME NOT NULL,
                    expiry_date DATETIME NOT NULL,
                    license_status VARCHAR(10) NOT NULL DEFAULT 'active' CHECK (license_status IN ('active', 'expired', 'terminated')),
                    allowed_modules TEXT NOT NULL DEFAULT '',
                    renewed_at DATETIME NOT NULL DEFAULT $currentDate,
                    created_at DATETIME NOT NULL DEFAULT $currentDate,
                    updated_at DATETIME NOT NULL DEFAULT $currentDate
                );");
                $this->addSql("INSERT INTO core_menu (name, image, sequence, is_active, collapse, idParent, idPlugin, of_platform) VALUES('_LICENSE_MANAGER', '', (select max(sequence)+1 FROM core_menu where idParent=52), 'true', 'true', 52, NULL, 'framework')");

        }

        $this->addSql("INSERT INTO core_menu_under (idMenu, module_name, default_name, default_op, associated_token, of_platform, sequence, class_file, class_name, mvc_path ) VALUES((select max(idMenu) FROM core_menu where name= '_LICENSE_MANAGER') ,'setting','_LICENSE_MANAGER',NULL,'view','framework',2,NULL,NULL,'adm/licmgr/show')");

        $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) VALUES('_LICENSE_MANAGER', 'menu', '', 0, $currentDate, $currentDate);");

        $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) VALUES((select max(id_text) FROM core_lang_text where text_key= '_LICENSE_MANAGER'), 'english', 'License Manager', $currentDate, $currentDate, $currentDate);");

    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs

    }
}
