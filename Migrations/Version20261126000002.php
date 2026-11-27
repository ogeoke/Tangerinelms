<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Media Library: registers the /framework/admin/medialibrary/{view,mod} roles (granted to super admins) and the
 * Contents > Media Library admin menu entry (adm/medialibrary/show) with its label. The page lists core_user_file,
 * so no table is added. Every statement is guarded, so it can run again.
 */
final class Version20261126000002 extends AbstractMigration
{
    private const ROLES = ['/framework/admin/medialibrary/view', '/framework/admin/medialibrary/mod'];

    public function getDescription(): string
    {
        return 'Media Library: roles, Contents admin menu entry and label';
    }

    public function up(Schema $schema): void
    {
        $mssql = getDatabaseDriver() != 'mysqli';

        $acl = \Tangerine365\lib\Tangerine365::getAclManager();
        $godadmin = $acl->getGroupST('/framework/level/godadmin');
        foreach (self::ROLES as $rolePath) {
            $role = $acl->getRole(false, $rolePath);
            $roleId = $role === false ? $acl->registerRole($rolePath, '') : $role[ACL_INFO_IDST];
            if (!empty($godadmin)) {
                $acl->addToRole($roleId, $godadmin);
            }
        }

        // Contents (idMenu 3), after Knowledge Repository (6) and before the add-ons numbered from 100
        $this->addSql("
            INSERT INTO core_menu (name, image, sequence, is_active, collapse, idParent, idPlugin, of_platform)
            SELECT '_MEDIA_LIBRARY', NULL, 7, 'true', 'true', 3, NULL, 'framework'
            WHERE NOT EXISTS (SELECT 1 FROM core_menu WHERE name = '_MEDIA_LIBRARY' AND idParent = 3 AND of_platform = 'framework')
        ");
        $this->addSql("
            INSERT INTO core_menu_under (idMenu, module_name, default_name, default_op, associated_token, of_platform, sequence, class_file, class_name, mvc_path)
            SELECT m.idMenu, 'medialibrary', '_MEDIA_LIBRARY', '', 'view', 'framework', 7, '', '', 'adm/medialibrary/show'
            FROM core_menu m
            WHERE m.name = '_MEDIA_LIBRARY' AND m.idParent = 3 AND m.of_platform = 'framework'
              AND NOT EXISTS (SELECT 1 FROM core_menu_under WHERE mvc_path = 'adm/medialibrary/show')
        ");

        $now = $mssql ? 'GETDATE()' : 'NOW()';
        foreach (['menu', 'menu_over'] as $module) {
            $this->addSql("
                INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id)
                SELECT '_MEDIA_LIBRARY', '$module', '', 0
                WHERE NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key = '_MEDIA_LIBRARY' AND text_module = '$module')
            ");
            $this->addSql("
                INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date)
                SELECT (SELECT id_text FROM core_lang_text WHERE text_key = '_MEDIA_LIBRARY' AND text_module = '$module'),
                       'english', 'Media Library', $now
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_lang_translation t JOIN core_lang_text lt ON t.id_text = lt.id_text
                    WHERE lt.text_key = '_MEDIA_LIBRARY' AND lt.text_module = '$module' AND t.lang_code = 'english'
                )
            ");
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM core_menu_under WHERE mvc_path = 'adm/medialibrary/show'");
        $this->addSql("DELETE FROM core_menu WHERE name = '_MEDIA_LIBRARY' AND idParent = 3 AND of_platform = 'framework'");
        $this->addSql("DELETE FROM core_lang_translation WHERE id_text IN (SELECT id_text FROM core_lang_text WHERE text_key = '_MEDIA_LIBRARY')");
        $this->addSql("DELETE FROM core_lang_text WHERE text_key = '_MEDIA_LIBRARY'");
        $this->addSql("DELETE FROM core_role_members WHERE idst IN (SELECT idst FROM core_role WHERE roleid LIKE '/framework/admin/medialibrary/%')");
        $this->addSql("DELETE FROM core_st WHERE idst IN (SELECT idst FROM core_role WHERE roleid LIKE '/framework/admin/medialibrary/%')");
        $this->addSql("DELETE FROM core_role WHERE roleid LIKE '/framework/admin/medialibrary/%'");
    }
}
