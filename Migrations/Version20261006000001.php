<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Rebrand stored texts from Forma LMS to Tangerine365: language translations,
 * the copyright setting and mail templates. Links to formalms.org are kept.
 *
 * Not reversible: the original wording is not stored.
 */
final class Version20261006000001 extends AbstractMigration
{
    private const BRAND = 'Tangerine365';

    private const VARIANTS = ['forma.lms', 'Forma.lms', 'FORMA.LMS', 'Forma LMS', 'forma lms', 'FormaLMS', 'Formalms', 'formalms'];

    private const URL_PLACEHOLDER = '~~FORMALMS_ORG~~';

    public function getDescription(): string
    {
        return 'Rebrand stored Forma LMS texts to Tangerine365';
    }

    public function up(Schema $schema): void
    {
        $this->rebrand('core_lang_translation', 'translation_text');
        $this->rebrand('core_setting', 'param_value', "param_name = 'owned_by'");
        $this->rebrand('core_mail_templates', 'subject');
        $this->rebrand('core_mail_templates', 'body');

        // default titles, only where the admin did not change them
        $this->addSql("UPDATE core_setting SET param_value = 'Tangerine365 E-learning' WHERE param_name = 'page_title' AND param_value = 'Forma E-learning'");
        $this->addSql("UPDATE core_setting SET param_value = 'Tangerine365' WHERE param_name = 'title_organigram_chart' AND param_value = 'Forma'");
    }

    public function down(Schema $schema): void
    {
    }

    private function rebrand(string $table, string $column, string $where = ''): void
    {
        $expr = isMssql() ? 'CAST(' . $column . ' AS NVARCHAR(MAX))' : $column;
        $expr = "REPLACE($expr, 'formalms.org', '" . self::URL_PLACEHOLDER . "')";
        foreach (self::VARIANTS as $variant) {
            $expr = "REPLACE($expr, '$variant', '" . self::BRAND . "')";
        }
        $expr = "REPLACE($expr, '" . self::URL_PLACEHOLDER . "', 'formalms.org')";

        $this->addSql(
            "UPDATE $table SET $column = $expr"
            . " WHERE $column LIKE '%forma%lms%'"
            . ($where !== '' ? " AND $where" : '')
        );
    }
}
