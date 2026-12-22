<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Learner menu: every learner sidebar entry becomes a row of User area in LMS > Manage menu, with its own on/off switch
 * and view permission. Curricula, Video conference, Communications, Recommendations, Messages, Certificates and
 * Competences were hard-coded in the sidebar, so they start on; Content library keeps the state of its old tab
 * (lms_middlearea tb_kb). Each view role gets the root org chart group (/oc_0, every registered user) as a member,
 * beside any member it already has. Every statement is guarded, so it can run again.
 */
final class Version20261222000001 extends AbstractMigration
{
    // name => [module, default op, mvc path, sequence, English label]
    private const ITEMS = [
        '_COURSEPATH' => ['coursepath', '', 'lms/coursepath/show', 4, 'Curricula'],
        '_VIDEOCONFERENCE' => ['videoconference', '', 'lms/videoconference/show', 5, 'Video Conference'],
        '_COMMUNICATIONS' => ['communication', '', 'lms/communication/show', 6, 'Communications'],
        '_CONTENT_LIBRARY' => ['kb', '', 'lms/kb/show', 7, 'Content Library'],
        '_RECOMMENDATIONS' => ['home', '', 'lms/home/show', 8, 'Recommendations'],
        '_MY_CERTIFICATE' => ['mycertificate', '', 'lms/mycertificate/show', 9, 'Certificates'],
        '_MYCOMPETENCES' => ['mycompetences', 'mycompetences', null, 10, 'Competences'],
        '_MESSAGES' => ['message', '', 'message/show', 11, 'Messages'],
    ];

    public function getDescription(): string
    {
        return 'Learner menu: add the sidebar entries that were hard-coded to Manage menu';
    }

    public function up(Schema $schema): void
    {
        $mssql = getDatabaseDriver() != 'mysqli';
        $now = $mssql ? 'GETDATE()' : 'NOW()';

        $acl = \Tangerine365\lib\Tangerine365::getAclManager();
        $everyone = $acl->getGroupST('/oc_0');

        foreach (self::ITEMS as $name => [$module, $op, $path, $sequence, $label]) {
            $active = $module === 'kb'
                ? "CASE WHEN EXISTS (SELECT 1 FROM learning_middlearea WHERE obj_index = 'tb_kb' AND disabled <> '1') THEN 'true' ELSE 'false' END"
                : "'true'";
            $this->addSql("
                INSERT INTO core_menu (name, image, sequence, is_active, collapse, idParent, idPlugin, of_platform)
                SELECT '$name', '', $sequence, $active, 'true', NULL, NULL, 'lms'
                WHERE NOT EXISTS (SELECT 1 FROM core_menu_under WHERE of_platform = 'lms' AND module_name = '$module')
                  AND NOT EXISTS (SELECT 1 FROM core_menu WHERE of_platform = 'lms' AND name = '$name')
            ");
            $mvc = $path === null ? 'NULL' : "'$path'";
            $this->addSql("
                INSERT INTO core_menu_under (idMenu, module_name, default_name, default_op, associated_token, of_platform, sequence, class_file, class_name, mvc_path)
                SELECT m.idMenu, '$module', '$name', '$op', 'view', 'lms', $sequence, '', '', $mvc
                FROM core_menu m
                WHERE m.of_platform = 'lms' AND m.name = '$name'
                  AND NOT EXISTS (SELECT 1 FROM core_menu_under WHERE of_platform = 'lms' AND module_name = '$module')
            ");

            $rolePath = "/lms/course/public/$module/view";
            $role = $acl->getRole(false, $rolePath);
            $roleId = $role === false ? $acl->registerRole($rolePath, '') : $role[ACL_INFO_IDST];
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
                           'english', '$label', $now
                    WHERE NOT EXISTS (
                        SELECT 1 FROM core_lang_translation t JOIN core_lang_text lt ON t.id_text = lt.id_text
                        WHERE lt.text_key = '$name' AND lt.text_module = '$langModule' AND t.lang_code = 'english'
                    )
                ");
            }
        }
    }

    public function down(Schema $schema): void
    {
        // roles and labels stay: the roles existed before for some of these pages, and labels are shared
        foreach (self::ITEMS as $name => [$module]) {
            $this->addSql("DELETE FROM core_menu WHERE of_platform = 'lms' AND idMenu IN (SELECT idMenu FROM core_menu_under WHERE of_platform = 'lms' AND module_name = '$module' AND default_name = '$name')");
            $this->addSql("DELETE FROM core_menu_under WHERE of_platform = 'lms' AND module_name = '$module' AND default_name = '$name'");
        }
    }
}
