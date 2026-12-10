<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Registers the Gamification Events Task (every minute), so the scheduler's one OS cron runs the Gamification event
 * worker instead of its own cron on plugins/Gamification/tools/process-events.php. The scheduler and the Scheduler page
 * only use it while the Gamification plugin is active (SchedulerAdm::TASKS). run_order 75: after ProctorPro Retention
 * (70), before the heavy report tasks (80+), as in SchedulerAdm::TASKS. Guarded, so it can run again.
 */
final class Version20261210000001 extends AbstractMigration
{
    private const TASK = 'Gamification Events Task';

    public function getDescription(): string
    {
        return 'Register the Gamification Events Task in core_scheduler_tasks';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("INSERT INTO core_scheduler_tasks (task_name, enabled, interval_minutes, run_order)
            SELECT '" . self::TASK . "', 1, 1, 75 WHERE NOT EXISTS (SELECT 1 FROM core_scheduler_tasks WHERE task_name = '" . self::TASK . "')");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM core_scheduler_tasks WHERE task_name = '" . self::TASK . "'");
    }
}
