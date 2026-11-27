<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Registers the Scheduled Report Task: it sends the Report > Schedule emails (daily, weekly, monthly, once), which
 * needed an OS cron on cron/cron.report.php before. Guarded, so it can run again.
 */
final class Version20261127000002 extends AbstractMigration
{
    private const TASK = 'Scheduled Report Task';

    public function getDescription(): string
    {
        return 'Register the Scheduled Report Task in core_scheduler_tasks';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("INSERT INTO core_scheduler_tasks (task_name, enabled, interval_minutes)
            SELECT '" . self::TASK . "', 1, 5 WHERE NOT EXISTS (SELECT 1 FROM core_scheduler_tasks WHERE task_name = '" . self::TASK . "')");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM core_scheduler_tasks WHERE task_name = '" . self::TASK . "'");
    }
}
