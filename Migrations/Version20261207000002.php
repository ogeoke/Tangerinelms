<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * E-learning menu: PMS Assignments page (alms/pmsassignment/show), the courses assigned from Gov PMS. It uses the view
 * role of the courses, so no role is added. CoreMenu hides the entry outside 1Gov. Guarded, so it can run again.
 */
final class Version20261207000002 extends AbstractMigration
{
    private const NAME = '_PMS_ASSIGNMENTS';
    private const PATH = 'alms/pmsassignment/show';
    // E-learning menu
    private const PARENT = 2;
    private const SEQUENCE = 9;

    public function getDescription(): string
    {
        return 'Add the PMS Assignments page to the E-learning menu (1Gov)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("
            INSERT INTO core_menu (name, image, sequence, is_active, collapse, idParent, idPlugin, of_platform)
            SELECT '" . self::NAME . "', '', " . self::SEQUENCE . ", 'true', 'true', " . self::PARENT . ", NULL, 'framework'
            WHERE NOT EXISTS (SELECT 1 FROM core_menu WHERE name = '" . self::NAME . "' AND idParent = " . self::PARENT . ")
        ");
        $this->addSql("
            INSERT INTO core_menu_under (idMenu, module_name, default_name, default_op, associated_token, of_platform, sequence, class_file, class_name, mvc_path)
            SELECT m.idMenu, 'course', '" . self::NAME . "', '', 'view', 'alms', " . self::SEQUENCE . ", '', '', '" . self::PATH . "'
            FROM core_menu m
            WHERE m.name = '" . self::NAME . "' AND m.idParent = " . self::PARENT . "
              AND NOT EXISTS (SELECT 1 FROM core_menu_under WHERE mvc_path = '" . self::PATH . "')
        ");

        // English menu label (module "menu"); other languages fall back to it
        $now = isMssql() ? 'GETDATE()' : 'NOW()';
        $this->addSql("
            INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
            SELECT '" . self::NAME . "', 'menu', '', 0, $now, $now
            WHERE NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key = '" . self::NAME . "' AND text_module = 'menu')
        ");
        $this->addSql("
            INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at)
            SELECT t.id_text, 'english', 'PMS Assignments', $now, $now, $now
            FROM core_lang_text t
            WHERE t.text_key = '" . self::NAME . "' AND t.text_module = 'menu'
              AND NOT EXISTS (SELECT 1 FROM core_lang_translation tr WHERE tr.id_text = t.id_text AND tr.lang_code = 'english')
        ");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM core_menu_under WHERE mvc_path = '" . self::PATH . "'");
        $this->addSql("DELETE FROM core_menu WHERE name = '" . self::NAME . "' AND idParent = " . self::PARENT);
    }
}
