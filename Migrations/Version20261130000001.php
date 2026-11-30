<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Registers the Course Reminder Task (every 5 minutes) and the ECMS Sync Task (every 15 minutes), so the scheduler's
 * one OS cron runs them instead of their own crons on the Coursereminder plugin scripts and cron/cron.ecms_sync.php.
 * Guarded, so it can run again.
 */
final class Version20261130000001 extends AbstractMigration
{
    private const TASKS = ['Course Reminder Task' => 5, 'ECMS Sync Task' => 15];

    public function getDescription(): string
    {
        return 'Register the Course Reminder and ECMS Sync tasks in core_scheduler_tasks';
    }

    public function up(Schema $schema): void
    {
        foreach (self::TASKS as $task => $minutes) {
            $this->addSql("INSERT INTO core_scheduler_tasks (task_name, enabled, interval_minutes)
                SELECT '" . $task . "', 1, " . $minutes . " WHERE NOT EXISTS (SELECT 1 FROM core_scheduler_tasks WHERE task_name = '" . $task . "')");
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM core_scheduler_tasks WHERE task_name IN ('" . implode("', '", array_keys(self::TASKS)) . "')");
    }
}
