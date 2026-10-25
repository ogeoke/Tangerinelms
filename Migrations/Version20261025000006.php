<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The scheduler task that deletes the recordings of proctored attempts after the days the client keeps them (once a day)
 */
final class Version20261025000006 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the Proctoring Retention Task to core_scheduler_tasks';
    }

    public function up(Schema $schema): void
    {
        if (getDatabaseDriver() == 'mysqli') {
            $this->addSql("INSERT IGNORE INTO core_scheduler_tasks (task_name, enabled, interval_minutes) VALUES ('Proctoring Retention Task', 1, 1440)");
        } else {
            $this->addSql("IF NOT EXISTS (SELECT 1 FROM core_scheduler_tasks WHERE task_name = 'Proctoring Retention Task')
                 INSERT INTO core_scheduler_tasks (task_name, enabled, interval_minutes) VALUES ('Proctoring Retention Task', 1, 1440)");
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM core_scheduler_tasks WHERE task_name = 'Proctoring Retention Task'");
    }
}
