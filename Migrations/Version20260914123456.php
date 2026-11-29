<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Add global Course Library configuration.
 */
final class Version20260914123456 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'add global course library configuration';
    }

    public function up(Schema $schema): void
    {
        if (isMssql()) {
            $this->addSql('
                IF OBJECT_ID(\'core_course_library\', \'U\') IS NULL
                CREATE TABLE core_course_library (
                    id INT IDENTITY(1,1) NOT NULL,
                    price DECIMAL(10,2) NOT NULL DEFAULT 0,
                    course_count INT NOT NULL DEFAULT 500,
                    description NVARCHAR(500) NULL,
                    active BIT NOT NULL DEFAULT 1,
                    created_at DATETIME NULL,
                    updated_at DATETIME NULL,
                    CONSTRAINT PK_course_library PRIMARY KEY (id)
                )
            ');
             if (!sql_column_exists('core_tenant_subscriptions', 'course_library_enabled')) {
                $this->addSql("IF COL_LENGTH('core_tenant_subscriptions', 'course_library_enabled') IS NULL ALTER TABLE core_tenant_subscriptions ADD course_library_enabled BIT NOT NULL DEFAULT 0");
            }
        } else {
            $this->addSql('
                CREATE TABLE core_course_library (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                    price DECIMAL(10,2) NOT NULL DEFAULT 0,
                    course_count INT UNSIGNED NOT NULL DEFAULT 500,
                    description VARCHAR(500) NULL,
                    active TINYINT(1) NOT NULL DEFAULT 1,
                    created_at DATETIME NULL,
                    updated_at DATETIME NULL,
                    PRIMARY KEY (id)
                )
            ');
            if (!sql_column_exists('core_tenant_subscriptions', 'course_library_enabled')) {
                $this->addSql('ALTER TABLE core_tenant_subscriptions ADD COLUMN course_library_enabled TINYINT(1) NOT NULL DEFAULT 0');
            }
        }
    }

    public function down(Schema $schema): void
    {
       // this down() migration is auto-generated, please modify it to your needs
    }
}