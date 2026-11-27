<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Report menu: Learner engagement, Course effectiveness and Skills gap pages (after Report), with their view role given to
 * super admins. Sub-admins get it through their admin profile. Every statement is guarded, so it can run again.
 */
final class Version20261127000003 extends AbstractMigration
{
    private const ROLE = '/lms/admin/analytics/view';

    // name => [mvc path, sequence, English label]
    private const PAGES = [
        '_ANALYTICS_ENGAGEMENT' => ['alms/analytics/engagement', 2, 'Learner engagement'],
        '_ANALYTICS_EFFECTIVENESS' => ['alms/analytics/effectiveness', 3, 'Course effectiveness'],
        '_ANALYTICS_SKILLS' => ['alms/analytics/skills', 4, 'Skills gap'],
    ];

    // Report menu
    private const REPORT_MENU = 4;

    public function getDescription(): string
    {
        return 'Add Learner engagement, Course effectiveness and Skills gap pages to the Report menu';
    }

    public function up(Schema $schema): void
    {
        $aclManager = \Tangerine365\lib\Tangerine365::getAclManager();
        $roleInfo = $aclManager->getRole(false, self::ROLE);
        $roleId = $roleInfo === false ? $aclManager->registerRole(self::ROLE, '') : $roleInfo[ACL_INFO_IDST];
        $godadmin = $aclManager->getGroupST('/framework/level/godadmin');
        if (!empty($godadmin)) {
            $aclManager->addToRole($roleId, $godadmin);
        }

        foreach (self::PAGES as $name => [$path, $sequence]) {
            $this->addSql("
                INSERT INTO core_menu (name, image, sequence, is_active, collapse, idParent, idPlugin, of_platform)
                SELECT '$name', '', $sequence, 'true', 'true', " . self::REPORT_MENU . ", NULL, 'framework'
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_menu WHERE name = '$name' AND idParent = " . self::REPORT_MENU . "
                )
            ");
            $this->addSql("
                INSERT INTO core_menu_under (idMenu, module_name, default_name, default_op, associated_token, of_platform, sequence, class_file, class_name, mvc_path)
                SELECT m.idMenu, 'analytics', '$name', '', 'view', 'alms', $sequence, '', '', '$path'
                FROM core_menu m
                WHERE m.name = '$name' AND m.idParent = " . self::REPORT_MENU . "
                  AND NOT EXISTS (SELECT 1 FROM core_menu_under WHERE mvc_path = '$path')
            ");
        }

        $this->addTranslations();
    }

    public function down(Schema $schema): void
    {
        foreach (self::PAGES as $name => [$path]) {
            $this->addSql("DELETE FROM core_menu_under WHERE mvc_path = '$path'");
            $this->addSql("DELETE FROM core_menu WHERE name = '$name' AND idParent = " . self::REPORT_MENU);
        }

        $aclManager = \Tangerine365\lib\Tangerine365::getAclManager();
        $roleInfo = $aclManager->getRole(false, self::ROLE);
        if ($roleInfo !== false) {
            $godadmin = $aclManager->getGroupST('/framework/level/godadmin');
            if (!empty($godadmin)) {
                $aclManager->removeFromRole($roleInfo[ACL_INFO_IDST], $godadmin);
            }
        }
    }

    /**
     * English menu labels (module "menu"); other languages fall back to them.
     */
    private function addTranslations(): void
    {
        $now = isMssql() ? 'GETDATE()' : 'NOW()';
        foreach (self::PAGES as $key => [, , $text]) {
            $this->addSql("
                INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
                SELECT '$key', 'menu', '', 0, $now, $now
                WHERE NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key = '$key' AND text_module = 'menu')
            ");
            $this->addSql("
                INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at)
                SELECT t.id_text, 'english', '$text', $now, $now, $now
                FROM core_lang_text t
                WHERE t.text_key = '$key' AND t.text_module = 'menu'
                  AND NOT EXISTS (SELECT 1 FROM core_lang_translation tr WHERE tr.id_text = t.id_text AND tr.lang_code = 'english')
            ");
        }
    }
}
