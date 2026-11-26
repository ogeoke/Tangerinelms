<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Welcome page editor: core_welcome_content holds the learner Welcome tab as fixed fields (heading, greeting, body,
 * image, sign-off, two optional buttons), one row per tenant (NULL = main platform) and language. The learner page
 * renders them with its own layout; while a tenant/language has no row it keeps showing the "home" web page.
 * Also registers the /framework/admin/welcomepage/{view,mod} roles (granted to super admins) and the
 * Contents > Welcome Page admin menu entry with its label. Every statement is guarded, so it can run again.
 */
final class Version20261126000001 extends AbstractMigration
{
    private const ROLES = ['/framework/admin/welcomepage/view', '/framework/admin/welcomepage/mod'];

    public function getDescription(): string
    {
        return 'Welcome page editor: core_welcome_content table, roles, admin menu entry and label';
    }

    public function up(Schema $schema): void
    {
        $mssql = getDatabaseDriver() != 'mysqli';

        if ($mssql) {
            $this->addSql("
                IF OBJECT_ID('core_welcome_content', 'U') IS NULL
                CREATE TABLE core_welcome_content (
                    id INT IDENTITY(1,1) NOT NULL PRIMARY KEY,
                    tenant_id INT NULL,
                    lang_code NVARCHAR(50) NOT NULL,
                    heading NVARCHAR(255) NOT NULL DEFAULT '',
                    greeting NVARCHAR(255) NOT NULL DEFAULT '',
                    body NVARCHAR(MAX) NULL,
                    image NVARCHAR(255) NOT NULL DEFAULT '',
                    signoff NVARCHAR(255) NOT NULL DEFAULT '',
                    button1_label NVARCHAR(100) NOT NULL DEFAULT '',
                    button1_url NVARCHAR(500) NOT NULL DEFAULT '',
                    button2_label NVARCHAR(100) NOT NULL DEFAULT '',
                    button2_url NVARCHAR(500) NOT NULL DEFAULT '',
                    updated_at DATETIME NULL DEFAULT GETDATE()
                )
            ");
            $this->addSql("
                IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_core_welcome_content_scope')
                CREATE INDEX IX_core_welcome_content_scope ON core_welcome_content (tenant_id, lang_code)
            ");
        } else {
            $this->addSql("
                CREATE TABLE IF NOT EXISTS core_welcome_content (
                    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    tenant_id INT NULL,
                    lang_code VARCHAR(50) NOT NULL,
                    heading VARCHAR(255) NOT NULL DEFAULT '',
                    greeting VARCHAR(255) NOT NULL DEFAULT '',
                    body MEDIUMTEXT NULL,
                    image VARCHAR(255) NOT NULL DEFAULT '',
                    signoff VARCHAR(255) NOT NULL DEFAULT '',
                    button1_label VARCHAR(100) NOT NULL DEFAULT '',
                    button1_url VARCHAR(500) NOT NULL DEFAULT '',
                    button2_label VARCHAR(100) NOT NULL DEFAULT '',
                    button2_url VARCHAR(500) NOT NULL DEFAULT '',
                    updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX IX_core_welcome_content_scope (tenant_id, lang_code)
                )
            ");
        }

        $acl = \Tangerine365\lib\Tangerine365::getAclManager();
        $godadmin = $acl->getGroupST('/framework/level/godadmin');
        foreach (self::ROLES as $rolePath) {
            $role = $acl->getRole(false, $rolePath);
            $roleId = $role === false ? $acl->registerRole($rolePath, '') : $role[ACL_INFO_IDST];
            if (!empty($godadmin)) {
                $acl->addToRole($roleId, $godadmin);
            }
        }

        // Contents (idMenu 3), right after Web pages
        $this->addSql("
            INSERT INTO core_menu (name, image, sequence, is_active, collapse, idParent, idPlugin, of_platform)
            SELECT '_WELCOME_PAGE', NULL, 2, 'true', 'true', 3, NULL, 'framework'
            WHERE NOT EXISTS (SELECT 1 FROM core_menu WHERE name = '_WELCOME_PAGE' AND idParent = 3 AND of_platform = 'framework')
        ");
        $this->addSql("
            INSERT INTO core_menu_under (idMenu, module_name, default_name, default_op, associated_token, of_platform, sequence, class_file, class_name, mvc_path)
            SELECT m.idMenu, 'welcomepage', '_WELCOME_PAGE', '', 'view', 'framework', 2, '', '', 'adm/welcomepage/show'
            FROM core_menu m
            WHERE m.name = '_WELCOME_PAGE' AND m.idParent = 3 AND m.of_platform = 'framework'
              AND NOT EXISTS (SELECT 1 FROM core_menu_under WHERE mvc_path = 'adm/welcomepage/show')
        ");

        $now = $mssql ? 'GETDATE()' : 'NOW()';
        foreach (['menu', 'menu_over'] as $module) {
            $this->addSql("
                INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id)
                SELECT '_WELCOME_PAGE', '$module', '', 0
                WHERE NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key = '_WELCOME_PAGE' AND text_module = '$module')
            ");
            $this->addSql("
                INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date)
                SELECT (SELECT id_text FROM core_lang_text WHERE text_key = '_WELCOME_PAGE' AND text_module = '$module'),
                       'english', 'Welcome Page', $now
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_lang_translation t JOIN core_lang_text lt ON t.id_text = lt.id_text
                    WHERE lt.text_key = '_WELCOME_PAGE' AND lt.text_module = '$module' AND t.lang_code = 'english'
                )
            ");
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM core_menu_under WHERE mvc_path = 'adm/welcomepage/show'");
        $this->addSql("DELETE FROM core_menu WHERE name = '_WELCOME_PAGE' AND idParent = 3 AND of_platform = 'framework'");
        $this->addSql("DELETE FROM core_lang_translation WHERE id_text IN (SELECT id_text FROM core_lang_text WHERE text_key = '_WELCOME_PAGE')");
        $this->addSql("DELETE FROM core_lang_text WHERE text_key = '_WELCOME_PAGE'");
        $this->addSql("DELETE FROM core_role_members WHERE idst IN (SELECT idst FROM core_role WHERE roleid LIKE '/framework/admin/welcomepage/%')");
        $this->addSql("DELETE FROM core_st WHERE idst IN (SELECT idst FROM core_role WHERE roleid LIKE '/framework/admin/welcomepage/%')");
        $this->addSql("DELETE FROM core_role WHERE roleid LIKE '/framework/admin/welcomepage/%'");
        $this->addSql(getDatabaseDriver() != 'mysqli'
            ? "IF OBJECT_ID('core_welcome_content', 'U') IS NOT NULL DROP TABLE core_welcome_content"
            : 'DROP TABLE IF EXISTS core_welcome_content');
    }
}
