<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The texts of the new look of the user selector and of the report builder's columns step, as English keys in the Language management, so that they can be
 * translated there. Until a language has a text for a key, the screens show the English given here. Nothing is changed when a key already exists.
 */
final class Version20261111000001 extends AbstractMigration
{
    /** module, key, English text */
    public const TEXTS = [
        ['standard', '_MULTIUSERSELECTOR_SUBTITLE', 'Choose who can see and join.'],
        ['standard', '_MUS_WHO_SEES', 'Who should this be shown to?'],
        ['standard', '_MUS_EVERYONE_HINT', 'Available to all users.'],
        ['standard', '_MUS_ONLY_HINT', 'Choose users, groups, organizational units, or roles.'],
        ['standard', '_MUS_NEVER', 'Never'],
        ['standard', '_MUS_SEARCH_USERS', 'Search name, username, or email'],
        ['standard', '_MUS_SEARCH_GROUPS', 'Search groups'],
        ['standard', '_MUS_SEARCH_ROLES', 'Search roles'],
        ['standard', '_MUS_ROWS_PER_PAGE', 'Rows per page'],
        ['standard', '_MUS_INFO_EVERYONE_LEAD', 'Everyone is included.'],
        ['standard', '_MUS_INFO_EVERYONE', 'Switch to Only selected users to choose a specific audience.'],
        ['standard', '_MUS_INFO_ONLY_LEAD', 'Only selected users are included.'],
        ['standard', '_MUS_INFO_ONLY', 'Choose them in the tabs below.'],
        ['standard', '_MUS_AUDIENCE_EVERYONE', 'Audience: Everyone'],
        ['standard', '_MUS_AUDIENCE_SELECTED', 'Audience: {n} selected'],
        ['standard', '_MUS_N_SELECTED', '{n} selected'],
        ['standard', '_MUS_ALL_INCLUDED', 'All included'],
        ['standard', '_MUS_SHOWING', 'Showing _START_-_END_ of _TOTAL_'],
        ['standard', '_MUS_SHOWING_NONE', 'Nothing to show'],
        ['standard', '_MUS_USERS', 'users'],
        ['standard', '_MUS_GROUPS', 'groups'],
        ['standard', '_MUS_ROLES', 'roles'],
        ['report', '_REPORT_CONFIGURE_COLUMNS', 'Configure report columns'],
        ['report', '_REPORT_CONFIGURE_COLUMNS_SUB', 'Choose a time period and the information to include.'],
        ['report', '_REPORT_BACK_TO_ROWS', 'Back to row filters'],
        ['report', '_REPORT_COLUMNS_CARD', 'Report columns'],
        ['report', '_REPORT_FIND_COLUMN', 'Find a column'],
        ['report', '_REPORT_N_SELECTED', '{n} selected'],
        ['report', '_REPORT_SELECTED_COLUMNS', 'Selected columns'],
        ['report', '_REPORT_ONE_COLUMN', '{n} column'],
        ['report', '_REPORT_N_COLUMNS', '{n} columns'],
        ['report', '_REPORT_ONE_COLUMN_SELECTED', '{n} column selected'],
        ['report', '_REPORT_N_COLUMNS_SELECTED', '{n} columns selected'],
        ['report', '_REPORT_COLUMNS_WILL_APPEAR', 'These columns will appear in your report.'],
        ['report', '_REPORT_NO_COLUMNS_YET', 'No column is selected yet. Tick the ones you need.'],
        ['report', '_REPORT_COLUMN_PREVIEW', 'Column preview'],
        ['report', '_REPORT_START_DATE', 'Start date'],
        ['report', '_REPORT_END_DATE', 'End date'],
        ['report', '_REPORT_REMOVE_COLUMN', 'Remove'],
    ];

    public function getDescription(): string
    {
        return 'Add the English texts of the new user selector and report columns screens to the Language management';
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
