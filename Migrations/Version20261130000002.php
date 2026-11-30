<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * core_scheduler_tasks.run_order: the order the scheduler runs its tasks in, set on the Scheduler page. Starts lightest
 * first (keep in step with SchedulerAdm::TASKS), so a heavy task never holds up the light ones behind it. Guarded, so it
 * can run again.
 */
final class Version20261130000002 extends AbstractMigration
{
    private const ORDER = [
        'Email Dispatch Task', 'Course Reminder Task', 'Enrollment Approval Reminder Task', 'ECMS Sync Task',
        'Inactive User Lock Task', 'Subscription Maintenance Task', 'ProctorPro Retention Task',
        'Report Generation Task', 'Scheduled Report Task', 'Database Backup Task',
    ];

    public function getDescription(): string
    {
        return 'Add run_order to core_scheduler_tasks, lightest tasks first';
    }

    public function up(Schema $schema): void
    {
        $mssql = getDatabaseDriver() == 'mssql';
        // MySQL's INFORMATION_SCHEMA lists every database on the server
        $exists = (int) $this->connection->fetchOne("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = 'core_scheduler_tasks' AND COLUMN_NAME = 'run_order'"
            . ($mssql ? '' : ' AND TABLE_SCHEMA = DATABASE()'));
        if (!$exists) {
            $this->addSql($mssql
                ? 'ALTER TABLE core_scheduler_tasks ADD run_order INT NULL'
                : 'ALTER TABLE core_scheduler_tasks ADD COLUMN run_order INT NULL');
        }
        $case = '';
        foreach (self::ORDER as $i => $task) {
            $case .= " WHEN '" . $task . "' THEN " . (($i + 1) * 10);
        }
        $this->addSql('UPDATE core_scheduler_tasks SET run_order = CASE task_name' . $case . ' END WHERE run_order IS NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE core_scheduler_tasks DROP COLUMN run_order');
    }
}
