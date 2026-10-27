<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Talent Marketplace: the daily summary to the administrators of the courses employees added to their development plan. Adds the column that says an item was
 * told (the items that exist now count as told, so nobody gets a message about old choices), registers the event in the Event Manager with its mail template, and
 * adds the scheduler task. Nothing is changed when it is already there, and nothing is done when the plugin was never installed.
 */
final class Version20261027000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Talent Marketplace: development plan summary (column, event, scheduler task)';
    }

    public function up(Schema $schema): void
    {
        $mssql = getDatabaseDriver() != 'mysqli';

        if (!$mssql) {
            // the plan table exists only where the plugin was installed
            $hasTable = (int) $this->connection->fetchOne("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'tm_plan_item'") > 0;
            $hasColumn = $hasTable && (int) $this->connection->fetchOne("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'tm_plan_item' AND column_name = 'notified_at'") > 0;
            if ($hasTable && !$hasColumn) {
                $this->addSql('ALTER TABLE tm_plan_item ADD notified_at DATETIME NULL');
                $this->addSql('UPDATE tm_plan_item SET notified_at = NOW()');
            }
        } else {
            $hasTable = (int) $this->connection->fetchOne("SELECT COUNT(*) FROM sys.tables WHERE name = 'tm_plan_item'") > 0;
            $hasColumn = $hasTable && (int) $this->connection->fetchOne("SELECT COUNT(*) FROM sys.columns WHERE object_id = OBJECT_ID('tm_plan_item') AND name = 'notified_at'") > 0;
            if ($hasTable && !$hasColumn) {
                $this->addSql('ALTER TABLE tm_plan_item ADD notified_at DATETIME NULL');
                $this->addSql('UPDATE tm_plan_item SET notified_at = GETDATE()');
            }
        }

        require_once dirname(__DIR__) . '/lib/lib.plugineventnotifier.php';
        require_once dirname(__DIR__) . '/plugins/TalentMarketplace/src/Support/TalentEvents.php';
        foreach (\Plugin\TalentMarketplace\Support\TalentEvents::all() as $def) {
            foreach (\PluginEventNotifier::registrationSql($def, $mssql) as $sql) {
                $this->addSql($sql);
            }
        }

        if (!$mssql) {
            $this->addSql("INSERT IGNORE INTO core_scheduler_tasks (task_name, enabled, interval_minutes) VALUES ('Talent Plan Summary Task', 1, 1440)");
        } else {
            $this->addSql("IF NOT EXISTS (SELECT 1 FROM core_scheduler_tasks WHERE task_name = 'Talent Plan Summary Task')
                 INSERT INTO core_scheduler_tasks (task_name, enabled, interval_minutes) VALUES ('Talent Plan Summary Task', 1, 1440)");
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM core_scheduler_tasks WHERE task_name = 'Talent Plan Summary Task'");
        require_once dirname(__DIR__) . '/plugins/TalentMarketplace/src/Support/TalentEvents.php';
        foreach (\Plugin\TalentMarketplace\Support\TalentEvents::all() as $def) {
            $class = str_replace("'", "''", $def['class']);
            $this->addSql("DELETE FROM core_event_consumer_class WHERE idClass IN (SELECT idClass FROM core_event_class WHERE class = '$class')");
            $this->addSql("DELETE FROM core_event_manager WHERE idClass IN (SELECT idClass FROM core_event_class WHERE class = '$class')");
            $this->addSql("DELETE FROM core_event_class WHERE class = '$class'");
            $this->addSql("DELETE FROM core_mail_templates WHERE emailCode = '" . str_replace("'", "''", $def['code']) . "'");
        }
    }
}
