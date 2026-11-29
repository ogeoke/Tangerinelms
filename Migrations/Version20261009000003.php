<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Vendor service account support: core_user.is_service_account flags the shared vendor login,
 * core_service_operator holds one hashed access code per team member, tied to its account (idst), plus the
 * operator's own authenticator app secret.
 * Also adds the super-admin "Service Account" page under the User Management > Users menu (_LISTUSER).
 */
final class Version20261009000003 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add service account flag, service operators and the Service Account admin menu entry';
    }

    public function up(Schema $schema): void
    {
        // idempotent: a previous partial run or manual setup must not make this fail
        $mssql = getDatabaseDriver() === 'mssql';
        if (!sql_column_exists('core_user', 'is_service_account')) {
            $this->addSql($mssql
                ? "IF COL_LENGTH('core_user', 'is_service_account') IS NULL ALTER TABLE core_user ADD is_service_account BIT NULL"
                : 'ALTER TABLE core_user ADD COLUMN is_service_account TINYINT(1) UNSIGNED NULL');
        }
        if ($mssql) {
            $this->addSql("IF OBJECT_ID('core_service_operator', 'U') IS NULL CREATE TABLE core_service_operator (
                id_operator INT IDENTITY(1,1) PRIMARY KEY,
                idst INT NOT NULL,
                name NVARCHAR(255) NOT NULL,
                email NVARCHAR(255) NOT NULL,
                code_hash NVARCHAR(255) NOT NULL,
                twofa_secret NVARCHAR(255) NULL,
                active BIT NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL DEFAULT GETDATE()
            )");
        } else {
            $this->addSql('CREATE TABLE IF NOT EXISTS core_service_operator (
                id_operator INT AUTO_INCREMENT PRIMARY KEY,
                idst INT NOT NULL,
                name VARCHAR(255) NOT NULL,
                email VARCHAR(255) NOT NULL,
                code_hash VARCHAR(255) NOT NULL,
                twofa_secret VARCHAR(255) NULL,
                active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_service_operator_idst (idst)
            )');
        }
        if ($mssql) {
            $this->addSql("IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'idx_service_operator_idst') CREATE INDEX idx_service_operator_idst ON core_service_operator (idst)");
        }

        $aclManager = \Tangerine365\lib\Tangerine365::getAclManager();
        $rolePath = '/framework/admin/serviceaccount/view';
        $roleInfo = $aclManager->getRole(false, $rolePath);
        $roleId = $roleInfo === false ? $aclManager->registerRole($rolePath, '') : $roleInfo[ACL_INFO_IDST];
        $godadmin = $aclManager->getGroupST('/framework/level/godadmin');
        if (!empty($godadmin)) {
            $aclManager->addToRole($roleId, $godadmin);
        }

        $this->addSql(<<<SQL
            INSERT INTO core_menu (name, image, sequence, is_active, collapse, idParent, idPlugin, of_platform)
            SELECT '_SERVICE_ACCOUNT', '<i class="fa fa-user-secret fa-fw"></i>', 4, 'true', 'true', 11, NULL, 'framework'
            WHERE NOT EXISTS (
                SELECT 1 FROM core_menu WHERE name = '_SERVICE_ACCOUNT' AND idParent = 11 AND of_platform = 'framework'
            )
        SQL
        );
        $this->addSql(<<<SQL
            INSERT INTO core_menu_under (idMenu, module_name, default_name, default_op, associated_token, of_platform, sequence, class_file, class_name, mvc_path)
            SELECT m.idMenu, 'serviceaccount', 'Service Account', '', 'view', 'framework', 4, '', '', 'adm/serviceaccount/show'
            FROM core_menu m
            WHERE m.name = '_SERVICE_ACCOUNT' AND m.idParent = 11 AND m.of_platform = 'framework'
              AND NOT EXISTS (SELECT 1 FROM core_menu_under WHERE mvc_path = 'adm/serviceaccount/show')
        SQL
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM core_menu_under WHERE mvc_path = 'adm/serviceaccount/show'");
        $this->addSql("DELETE FROM core_menu WHERE name = '_SERVICE_ACCOUNT' AND idParent = 11 AND of_platform = 'framework'");
        $this->addSql('DROP TABLE IF EXISTS core_service_operator');
        if (sql_column_exists('core_user', 'is_service_account')) {
            $this->addSql('ALTER TABLE core_user DROP COLUMN is_service_account');
        }
    }
}
