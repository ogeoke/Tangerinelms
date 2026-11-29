<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Add user pricing ranges for multitenancy packages.
 */
final class Version20260825000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'add user pricing ranges for multitenancy packages';
    }

    public function up(Schema $schema): void
    {
        if (isMssql()) {
            $this->addSql('
                IF OBJECT_ID(\'core_subscription_package_user_ranges\', \'U\') IS NULL
                CREATE TABLE core_subscription_package_user_ranges (
                    id INT IDENTITY(1,1) NOT NULL,
                    package_id INT NOT NULL,
                    min_users INT NOT NULL,
                    max_users INT NOT NULL,
                    monthly_price DECIMAL(10,2) NOT NULL,
                    created_at DATETIME NULL,
                    updated_at DATETIME NULL,
                    CONSTRAINT PK_package_user_ranges PRIMARY KEY (id)
                )
            ');
            if (!sql_column_exists('core_tenant_subscriptions', 'user_range_id')) {
                $this->addSql("IF COL_LENGTH('core_tenant_subscriptions', 'user_range_id') IS NULL ALTER TABLE core_tenant_subscriptions ADD user_range_id INT NULL");
            }
        } else {
            $this->addSql('
                CREATE TABLE core_subscription_package_user_ranges (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                    package_id INT UNSIGNED NOT NULL,
                    min_users INT UNSIGNED NOT NULL,
                    max_users INT UNSIGNED NOT NULL,
                    monthly_price DECIMAL(10,2) NOT NULL,
                    created_at DATETIME NULL,
                    updated_at DATETIME NULL,
                    PRIMARY KEY (id),
                    INDEX idx_package_user_ranges_package_id (package_id)
                )
            ');
            if (!sql_column_exists('core_tenant_subscriptions', 'user_range_id')) {
                $this->addSql('ALTER TABLE core_tenant_subscriptions ADD COLUMN user_range_id INT NULL DEFAULT NULL');
            }
        }
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
    }
}