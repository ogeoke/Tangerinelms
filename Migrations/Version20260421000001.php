<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260421000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'add tenant id to the following tables';
    }

    public function up(Schema $schema): void
    {
        $tables = [
            'learning_tiga_settings',
            'learning_games',
            'learning_quest_category',
            'core_connection',
            'learning_time_period',
            'learning_label',
            'core_customfield',
            'core_field',
        ];

        foreach ($tables as $table) {
            if (sql_column_exists($table, 'tenant_id')) {
                continue;
            }

            if (isMssql()) {
                $this->addSql("IF COL_LENGTH('{$table}', 'tenant_id') IS NULL ALTER TABLE {$table} ADD tenant_id INT NULL");
            } else {
                $this->addSql("ALTER TABLE {$table} ADD COLUMN tenant_id INT UNSIGNED NULL");
            }
        }
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
    }
}
