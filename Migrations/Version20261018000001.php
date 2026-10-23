<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The scheduler task that deletes what the AI plugins keep for a number of days (once a day)
 */
final class Version20261018000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the AI Maintenance Task to core_scheduler_tasks';
    }

    public function up(Schema $schema): void
    {
        if (getDatabaseDriver() == 'mysqli') {
            $this->addSql("INSERT IGNORE INTO core_scheduler_tasks (task_name, enabled, interval_minutes) VALUES ('AI Maintenance Task', 1, 1440)");
        } else {
            $this->addSql("IF NOT EXISTS (SELECT 1 FROM core_scheduler_tasks WHERE task_name = 'AI Maintenance Task')
                 INSERT INTO core_scheduler_tasks (task_name, enabled, interval_minutes) VALUES ('AI Maintenance Task', 1, 1440)");
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM core_scheduler_tasks WHERE task_name = 'AI Maintenance Task'");
    }
}
