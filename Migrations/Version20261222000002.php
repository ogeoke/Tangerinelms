<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Learner menu: "Enrol with a code" (course_autoregistration) becomes a row of User area in LMS > Manage menu, replacing
 * the Course subscription block. It controls the code box of the learner's profile menu, so it keeps that block's state
 * (lms_middlearea obj_index 'course'). Its view role gets the root org chart group (/oc_0, every registered user) as a
 * member, beside any member it already has. Every statement is guarded, so it can run again.
 */
final class Version20261222000002 extends AbstractMigration
{
    private const NAME = '_ENROL_WITH_CODE';
    private const MODULE = 'course_autoregistration';

    public function getDescription(): string
    {
        return 'Learner menu: Enrol with a code entry, replacing the Course subscription block';
    }

    public function up(Schema $schema): void
    {
        $name = self::NAME;
        $module = self::MODULE;
        $now = getDatabaseDriver() != 'mysqli' ? 'GETDATE()' : 'NOW()';

        $this->addSql("
            INSERT INTO core_menu (name, image, sequence, is_active, collapse, idParent, idPlugin, of_platform)
            SELECT '$name', '', 12,
                   CASE WHEN EXISTS (SELECT 1 FROM learning_middlearea WHERE obj_index = 'course' AND disabled = '1') THEN 'false' ELSE 'true' END,
                   'true', NULL, NULL, 'lms'
            WHERE NOT EXISTS (SELECT 1 FROM core_menu_under WHERE of_platform = 'lms' AND module_name = '$module')
              AND NOT EXISTS (SELECT 1 FROM core_menu WHERE of_platform = 'lms' AND name = '$name')
        ");
        $this->addSql("
            INSERT INTO core_menu_under (idMenu, module_name, default_name, default_op, associated_token, of_platform, sequence, class_file, class_name, mvc_path)
            SELECT m.idMenu, '$module', '$name', '$module', 'view', 'lms', 12, '', '', NULL
            FROM core_menu m
            WHERE m.of_platform = 'lms' AND m.name = '$name'
              AND NOT EXISTS (SELECT 1 FROM core_menu_under WHERE of_platform = 'lms' AND module_name = '$module')
        ");

        $acl = \Tangerine365\lib\Tangerine365::getAclManager();
        $rolePath = "/lms/course/public/$module/view";
        $role = $acl->getRole(false, $rolePath);
        $roleId = $role === false ? $acl->registerRole($rolePath, '') : $role[ACL_INFO_IDST];
        $everyone = $acl->getGroupST('/oc_0');
        if (!empty($everyone)) {
            $acl->addToRole($roleId, $everyone); // skips a member already there
        }

        foreach (['menu', 'menu_over'] as $langModule) {
            $this->addSql("
                INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id)
                SELECT '$name', '$langModule', '', 0
                WHERE NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key = '$name' AND text_module = '$langModule')
            ");
            $this->addSql("
                INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date)
                SELECT (SELECT id_text FROM core_lang_text WHERE text_key = '$name' AND text_module = '$langModule'),
                       'english', 'Enrol with a code (profile menu)', $now
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_lang_translation t JOIN core_lang_text lt ON t.id_text = lt.id_text
                    WHERE lt.text_key = '$name' AND lt.text_module = '$langModule' AND t.lang_code = 'english'
                )
            ");
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM core_menu WHERE of_platform = 'lms' AND idMenu IN (SELECT idMenu FROM core_menu_under WHERE of_platform = 'lms' AND module_name = '" . self::MODULE . "')");
        $this->addSql("DELETE FROM core_menu_under WHERE of_platform = 'lms' AND module_name = '" . self::MODULE . "'");
    }
}
