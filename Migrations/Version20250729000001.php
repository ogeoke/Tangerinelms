<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250729000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'migration for tenant package and payment management';
    }

    public function up(Schema $schema): void
    {
        $dbDriver = getDatabaseDriver();
        if($dbDriver == 'mysqli'){
            $this->addSql("
                CREATE TABLE IF NOT EXISTS core_subscription_packages
                (
                    id int NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    name varchar(255) NOT NULL,
                    description text DEFAULT NULL,
                    label varchar(255) DEFAULT NULL,
                    hide_price tinyint(1) NOT NULL DEFAULT 0,
                    monthly_price decimal(10, 2) DEFAULT NULL,
                    annual_discount decimal(5, 2) DEFAULT NULL,
                    active_users_limit   int DEFAULT 0,
                    admin_accounts_limit int DEFAULT 0,
                    course_limit int DEFAULT 0,
                    support_level enum('basic','priority','dedicated') DEFAULT 'basic',
                    call_to_action enum('free_trial','contact_sales') NOT NULL DEFAULT 'free_trial',
                    features json DEFAULT NULL,
                    plugins json DEFAULT NULL,
                    is_active tinyint(1) NOT NULL DEFAULT 1,
                    is_trial tinyint(1) NOT NULL DEFAULT 0,
                    trial_days INT DEFAULT NULL,
                    created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at datetime DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
                );
            ");

            $this->addSql("
                CREATE TABLE IF NOT EXISTS core_subscription_payment_settings
                (
                    id int NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    currency_icon varchar(10) NOT NULL DEFAULT '$',
                    currency_code varchar(3) NOT NULL DEFAULT 'USD',
                    flutterwave_enabled tinyint(1) NOT NULL DEFAULT 0,
                    flutterwave_public_key varchar(255) DEFAULT NULL,
                    flutterwave_secret_key varchar(255) DEFAULT NULL,
                    paystack_enabled tinyint(1) NOT NULL DEFAULT 1,
                    paystack_public_key varchar(255) DEFAULT NULL,
                    paystack_secret_key varchar(255) DEFAULT NULL,
                    created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at datetime DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
                )
            ");

            $this->addSql("
                CREATE TABLE IF NOT EXISTS core_tenant_subscriptions
                (
                    id int NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    tenant_id int NOT NULL,
                    package_id int NOT NULL,
                    billing_cycle enum('monthly','yearly') NOT NULL DEFAULT 'monthly',
                    price_per_cycle decimal(10, 2) NOT NULL,
                    start_date datetime NOT NULL,
                    end_date datetime DEFAULT NULL,
                    renewal_date datetime NOT NULL,
                    status enum('active','pending','canceled','expired','suspended') NOT NULL DEFAULT 'active',
                    is_trial tinyint(1) NOT NULL DEFAULT 0,
                    trial_ends_at datetime NULL,
                    created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at datetime DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
                )
            ");

            $this->addSql("
                CREATE TABLE IF NOT EXISTS core_subscription_payments
                (
                    id int NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    subscription_id int NOT NULL,
                    trx_ref varchar(255) NOT NULL,
                    amount decimal(10, 2) NOT NULL,
                    currency varchar(3) NOT NULL DEFAULT 'NGN',
                    payment_date datetime NOT NULL,
                    billing_period_start datetime NOT NULL,
                    billing_period_end datetime NOT NULL,
                    status enum('pending','completed','failed','refunded','disputed','successful') NOT NULL DEFAULT 'pending',
                    discount_amount decimal(10, 2) DEFAULT NULL,
                    payment_method varchar(255) NOT NULL,
                    created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at datetime DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
                )
            ");

            $this->addSql("
                CREATE TABLE IF NOT EXISTS core_subscription_activation_logs
                (
                    id int NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    tenant_id int NOT NULL,
                    subscription_id int NOT NULL,
                    billing_cycle enum('monthly','yearly') NOT NULL,
                    activation_date datetime NOT NULL
                )
            ");

            $this->addSql("INSERT INTO core_subscription_payment_settings (currency_icon, currency_code, paystack_enabled) VALUES ('$', 'USD', 1)");
        }
        elseif($dbDriver == 'mssql'){
            $this->addSql("
                IF NOT EXISTS (SELECT * FROM sysobjects WHERE name='core_subscription_packages' AND xtype='U')
                CREATE TABLE core_subscription_packages (
                    id INT IDENTITY(1,1) PRIMARY KEY,
                    name NVARCHAR(255) NOT NULL,
                    description NVARCHAR(MAX) NULL,
                    label NVARCHAR(255) NULL,
                    hide_price BIT NOT NULL DEFAULT 0,
                    monthly_price DECIMAL(10, 2) NULL,
                    annual_discount DECIMAL(5, 2) NULL,
                    active_users_limit INT NULL DEFAULT 0,
                    admin_accounts_limit INT NULL DEFAULT 0,
                    course_limit INT NULL DEFAULT 0,
                    support_level NVARCHAR(50) DEFAULT 'basic',
                    call_to_action NVARCHAR(50) NOT NULL DEFAULT 'free_trial',
                    features NVARCHAR(MAX) NULL,
                    plugins NVARCHAR(MAX) NULL,
                    is_active BIT NOT NULL DEFAULT 1,
                    is_trial BIT NOT NULL DEFAULT 0,
                    trial_days INT NULL,
                    created_at DATETIME NOT NULL DEFAULT GETDATE(),
                    updated_at DATETIME NULL
                )
            ");

            $this->addSql("
                IF NOT EXISTS (SELECT * FROM sysobjects WHERE name='core_subscription_payment_settings' AND xtype='U')
                CREATE TABLE core_subscription_payment_settings (
                    id INT IDENTITY(1,1) PRIMARY KEY,
                    currency_icon NVARCHAR(10) NOT NULL DEFAULT '$',
                    currency_code NVARCHAR(3) NOT NULL DEFAULT 'USD',
                    flutterwave_enabled BIT NOT NULL DEFAULT 0,
                    flutterwave_public_key NVARCHAR(255) NULL,
                    flutterwave_secret_key NVARCHAR(255) NULL,
                    paystack_enabled BIT NOT NULL DEFAULT 1,
                    paystack_public_key NVARCHAR(255) NULL,
                    paystack_secret_key NVARCHAR(255) NULL,
                    created_at DATETIME NOT NULL DEFAULT GETDATE(),
                    updated_at DATETIME NULL
                )
            ");

            $this->addSql("
                IF NOT EXISTS (SELECT * FROM sysobjects WHERE name='core_tenant_subscriptions' AND xtype='U')
                CREATE TABLE core_tenant_subscriptions (
                    id INT IDENTITY(1,1) PRIMARY KEY,
                    tenant_id INT NOT NULL,
                    package_id INT NOT NULL,
                    billing_cycle NVARCHAR(50) NOT NULL DEFAULT 'monthly',
                    price_per_cycle DECIMAL(10,2) NOT NULL,
                    start_date DATETIME NOT NULL,
                    end_date DATETIME NULL,
                    renewal_date DATETIME NOT NULL,
                    status NVARCHAR(50) NOT NULL DEFAULT 'active',
                    is_trial BIT NOT NULL DEFAULT 0,
                    trial_ends_at DATETIME NULL,
                    created_at DATETIME NOT NULL DEFAULT GETDATE(),
                    updated_at DATETIME NULL
                )
            ");

            $this->addSql("
                IF NOT EXISTS (SELECT * FROM sysobjects WHERE name='core_subscription_payments' AND xtype='U')
                CREATE TABLE core_subscription_payments (
                    id INT IDENTITY(1,1) PRIMARY KEY,
                    subscription_id INT NOT NULL,
                    trx_ref NVARCHAR(255) NOT NULL,
                    amount DECIMAL(10, 2) NOT NULL,
                    currency NVARCHAR(3) NOT NULL DEFAULT 'NGN',
                    payment_date DATETIME NOT NULL,
                    billing_period_start DATETIME NOT NULL,
                    billing_period_end DATETIME NOT NULL,
                    status NVARCHAR(50) NOT NULL DEFAULT 'pending',
                    discount_amount DECIMAL(10, 2) NULL,
                    payment_method NVARCHAR(255) NOT NULL,
                    created_at DATETIME NOT NULL DEFAULT GETDATE(),
                    updated_at DATETIME NULL
                )
            ");

            $this->addSql("
                IF NOT EXISTS (SELECT * FROM sysobjects WHERE name='core_subscription_activation_logs' AND xtype='U')
                CREATE TABLE core_subscription_activation_logs (
                    id INT IDENTITY(1,1) PRIMARY KEY,
                    tenant_id INT NOT NULL,
                    subscription_id INT NOT NULL,
                    billing_cycle NVARCHAR(50) NOT NULL,
                    activation_date DATETIME NOT NULL
                )
            ");

            $this->addSql("
                IF NOT EXISTS (SELECT * FROM core_subscription_payment_settings)
                INSERT INTO core_subscription_payment_settings (currency_icon, currency_code, paystack_enabled)
                VALUES ('$', 'USD', 1)
            ");

        }

    }


    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs

    }
}
