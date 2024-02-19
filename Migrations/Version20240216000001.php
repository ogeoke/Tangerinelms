<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20240216000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("CREATE TABLE IF NOT EXISTS core_mail_templates (
            `id` int NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `title` varchar(255),
            `emailCode` varchar(255),
            `subject` varchar(255),
            `body` TEXT,
            `status` boolean not null default 0,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ,
            `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY `emailCode` (`emailCode`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='Table for Email Templates'");

        $this->addSql("INSERT INTO `core_menu` ( `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES('_MAIL_TEMPLATE', '', '1', TRUE, TRUE, 52, NULL, 'framework')");
        $this->addSql("INSERT INTO `core_menu_under` (`idUnder`,`idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path` ) VALUES((select max(idMenu) FROM core_menu where name= '_MAIL_TEMPLATE'), (select max(idMenu) FROM core_menu where name= '_MAIL_TEMPLATE') ,'mailconfig','_MAIL_TEMPLATE',NULL,'view','framework',1,NULL,NULL,'adm/mailtemplate/show')");

    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs

    }
}
