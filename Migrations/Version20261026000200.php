<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The scheduler task that sends the proctoring summary of a test that is over (every hour)
 */
final class Version20261026000200 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the Proctoring Summary Task to core_scheduler_tasks';
    }

    public function up(Schema $schema): void
    {
        if (getDatabaseDriver() == 'mysqli') {
            $this->addSql("INSERT IGNORE INTO core_scheduler_tasks (task_name, enabled, interval_minutes) VALUES ('Proctoring Summary Task', 1, 60)");
        } else {
            $this->addSql("IF NOT EXISTS (SELECT 1 FROM core_scheduler_tasks WHERE task_name = 'Proctoring Summary Task')
                 INSERT INTO core_scheduler_tasks (task_name, enabled, interval_minutes) VALUES ('Proctoring Summary Task', 1, 60)");
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM core_scheduler_tasks WHERE task_name = 'Proctoring Summary Task'");
    }
}
