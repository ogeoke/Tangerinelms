<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Texts that the Dashboard settings page asked for and the Language management did not have (the page then showed the key written in small letters:
 * "dashboard", "dashboard layout caption"). Nothing is changed when a key already exists.
 */
final class Version20261025000004 extends AbstractMigration
{
    /** module, key, English text */
    public const TEXTS = [
        ['standard', '_DASHBOARD', 'Dashboard'],
        ['standard', '_CLONE', 'Clone'],
        ['dashboardsetting', '_DASHBOARD_SETTING_LAYOUT_CAPTION', 'Description of the dashboard'],
        ['dashboardsetting', '_DASHBOARD_LAYOUT_CAPTION', 'Description'],
        ['dashboardsetting', '_DASHBOARD_SETTING_CLONE_LAYOUT', 'Clone the dashboard'],
        ['dashboardsetting', '_TYPE', 'Type'],
    ];

    public function getDescription(): string
    {
        return 'Add the English texts that the Dashboard settings page was missing to the Language management';
    }

    public function up(Schema $schema): void
    {
        $mssql = getDatabaseDriver() != 'mysqli';
        $now = $mssql ? 'GETDATE()' : 'NOW()';
        $dual = $mssql ? '' : ' FROM DUAL';
        foreach (self::TEXTS as [$module, $key, $english]) {
            $text = str_replace("'", "''", $english);
            $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
                SELECT '$key', '$module', '', 0, $now, $now$dual
                WHERE NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key = '$key' AND text_module = '$module' AND plugin_id = 0)");
            $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at)
                SELECT id_text, 'english', '$text', $now, $now, $now FROM core_lang_text
                WHERE text_key = '$key' AND text_module = '$module' AND plugin_id = 0
                AND NOT EXISTS (SELECT 1 FROM core_lang_translation t WHERE t.id_text = core_lang_text.id_text AND t.lang_code = 'english')");
        }
    }

    public function down(Schema $schema): void
    {
        foreach (self::TEXTS as [$module, $key]) {
            $this->addSql("DELETE FROM core_lang_translation WHERE id_text IN (SELECT id_text FROM core_lang_text WHERE text_key = '$key' AND text_module = '$module' AND plugin_id = 0)");
            $this->addSql("DELETE FROM core_lang_text WHERE text_key = '$key' AND text_module = '$module' AND plugin_id = 0");
        }
    }
}
