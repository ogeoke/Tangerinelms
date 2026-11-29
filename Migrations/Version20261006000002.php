<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Rename the Forma PHP class and plugin names stored in the database to their Tangerine365 names:
 * event consumers, import/export connectors and the FormaAuth plugin.
 */
final class Version20261006000002 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Rename stored Forma class and plugin names to Tangerine365';
    }

    public function up(Schema $schema): void
    {
        $this->renameClasses('core_event_consumer', 'consumer_class', 'Forma', 'Tangerine365');
        $this->renameClasses('core_connector', 'class', 'Forma', 'Tangerine365');

        $this->addSql("UPDATE core_plugin SET name = 'Tangerine365Auth', title = 'Tangerine365 Auth' WHERE name = 'FormaAuth'");
    }

    public function down(Schema $schema): void
    {
        $this->renameClasses('core_event_consumer', 'consumer_class', 'Tangerine365', 'Forma');
        $this->renameClasses('core_connector', 'class', 'Tangerine365', 'Forma');

        $this->addSql("UPDATE core_plugin SET name = 'FormaAuth', title = 'Forma Auth' WHERE name = 'Tangerine365Auth'");
    }

    private function renameClasses(string $table, string $column, string $from, string $to): void
    {
        $rest = 'SUBSTRING(' . $column . ', ' . (strlen($from) + 1) . ', 255)';
        $value = isMssql() ? "'$to' + $rest" : "CONCAT('$to', $rest)";

        $this->addSql(
            "UPDATE $table SET $column = $value"
            . " WHERE $column LIKE '$from%'"
            . ($from === 'Forma' ? " AND $column NOT LIKE 'Format%'" : '')
        );
    }
}
