<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Enrollment rules: an approval step. A rule can ask for approval ("need_approval") and name who approves ("approver_ids", the ids of the users, separated by
 * commas; empty = the super administrators). When such a rule would enrol people, the enrolments wait in a request (core_rules_approval, with the people and the
 * courses in core_rules_approval_item) until an approver accepts or refuses. The approver is told through the Event Manager: the event "EnrollRuleApproval" is added
 * here, with its mail template. Nothing is done where the tables, columns or the event are already there.
 */
final class Version20261105000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Enrollment rules: approval step (core_rules.need_approval, core_rules.approver_ids, core_rules_approval, core_rules_approval_item)';
    }

    public function up(Schema $schema): void
    {
        $mssql = getDatabaseDriver() != 'mysqli';
        if (!$this->hasTable('core_rules', $mssql)) {
            return;
        }
        $this->addEvents($mssql);
        $this->addReminderTask($mssql);
        if (!$this->hasColumn('core_rules', 'need_approval', $mssql)) {
            $this->addSql($mssql
                ? 'ALTER TABLE core_rules ADD need_approval TINYINT NOT NULL CONSTRAINT DF_core_rules_need_approval DEFAULT 0'
                : 'ALTER TABLE core_rules ADD COLUMN need_approval TINYINT(1) NOT NULL DEFAULT 0');
        }
        if (!$this->hasColumn('core_rules', 'approver_ids', $mssql)) {
            $this->addSql($mssql
                ? "ALTER TABLE core_rules ADD approver_ids VARCHAR(255) NOT NULL CONSTRAINT DF_core_rules_approver_ids DEFAULT ''"
                : "ALTER TABLE core_rules ADD COLUMN approver_ids VARCHAR(255) NOT NULL DEFAULT ''");
        }
        if (!$this->hasTable('core_rules_approval', $mssql)) {
            $this->addSql($mssql
                ? "CREATE TABLE core_rules_approval (id INT IDENTITY(1,1) PRIMARY KEY, id_rule INT NOT NULL, trigger_action VARCHAR(64) NOT NULL DEFAULT '', requested_by INT NOT NULL DEFAULT 0,"
                . " approver_ids VARCHAR(255) NOT NULL DEFAULT '', approval_status VARCHAR(10) NOT NULL DEFAULT 'pending', comment NVARCHAR(MAX) NULL, reviewed_by INT NULL, reviewed_at DATETIME NULL, last_reminded_at DATETIME NULL,"
                . ' created_at DATETIME NOT NULL DEFAULT GETDATE(), tenant_id INT NULL)'
                : "CREATE TABLE core_rules_approval (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, id_rule INT NOT NULL, trigger_action VARCHAR(64) NOT NULL DEFAULT '', requested_by INT NOT NULL DEFAULT 0,"
                . " approver_ids VARCHAR(255) NOT NULL DEFAULT '', approval_status VARCHAR(10) NOT NULL DEFAULT 'pending', comment TEXT NULL, reviewed_by INT NULL, reviewed_at DATETIME NULL, last_reminded_at DATETIME NULL,"
                . ' created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, tenant_id INT NULL, KEY idx_rules_approval_status (approval_status))');
        }
        if ($this->hasTable('core_rules_approval', $mssql) && !$this->hasColumn('core_rules_approval', 'last_reminded_at', $mssql)) {
            $this->addSql($mssql
                ? 'ALTER TABLE core_rules_approval ADD last_reminded_at DATETIME NULL'
                : 'ALTER TABLE core_rules_approval ADD COLUMN last_reminded_at DATETIME NULL');
        }
        if (!$this->hasTable('core_rules_approval_item', $mssql)) {
            $this->addSql($mssql
                ? 'CREATE TABLE core_rules_approval_item (id INT IDENTITY(1,1) PRIMARY KEY, id_approval INT NOT NULL, id_user INT NOT NULL, id_course INT NOT NULL)'
                : 'CREATE TABLE core_rules_approval_item (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, id_approval INT NOT NULL, id_user INT NOT NULL, id_course INT NOT NULL, KEY idx_rules_approval_item (id_approval))');
        }
    }

    /** the scheduler task that reminds the approvers of the requests that wait (it can be switched off in the scheduler settings) */
    private function addReminderTask(bool $mssql): void
    {
        if (!$this->hasTable('core_scheduler_tasks', $mssql)) {
            return;
        }
        $this->addSql($mssql
            ? "IF NOT EXISTS (SELECT 1 FROM core_scheduler_tasks WHERE task_name = 'Enrollment Approval Reminder Task') INSERT INTO core_scheduler_tasks (task_name, enabled, interval_minutes) VALUES ('Enrollment Approval Reminder Task', 1, 1440)"
            : "INSERT IGNORE INTO core_scheduler_tasks (task_name, enabled, interval_minutes) VALUES ('Enrollment Approval Reminder Task', 1, 1440)");
    }

    private function addEvents(bool $mssql): void
    {
        require_once dirname(__DIR__) . '/lib/lib.plugineventnotifier.php';
        require_once dirname(__DIR__) . '/appLms/admin/models/EnrollrulesEvents.php';
        foreach (\EnrollRulesEvents::all() as $def) {
            foreach (\PluginEventNotifier::registrationSql($def, $mssql) as $sql) {
                $this->addSql($sql);
            }
        }
    }

    public function down(Schema $schema): void
    {
        $mssql = getDatabaseDriver() != 'mysqli';
        require_once dirname(__DIR__) . '/appLms/admin/models/EnrollrulesEvents.php';
        foreach (\EnrollRulesEvents::all() as $def) {
            $class = str_replace("'", "''", $def['class']);
            $this->addSql("DELETE FROM core_event_consumer_class WHERE idClass IN (SELECT idClass FROM core_event_class WHERE class = '$class')");
            $this->addSql("DELETE FROM core_event_manager WHERE idClass IN (SELECT idClass FROM core_event_class WHERE class = '$class')");
            $this->addSql("DELETE FROM core_event_class WHERE class = '$class'");
            $this->addSql("DELETE FROM core_mail_templates WHERE emailCode = '" . str_replace("'", "''", $def['code']) . "'");
        }
        $this->addSql("DELETE FROM core_scheduler_tasks WHERE task_name = 'Enrollment Approval Reminder Task'");
        $this->addSql('DROP TABLE IF EXISTS core_rules_approval_item');
        $this->addSql('DROP TABLE IF EXISTS core_rules_approval');
        if ($this->hasColumn('core_rules', 'approver_ids', $mssql)) {
            if ($mssql) {
                $this->addSql('ALTER TABLE core_rules DROP CONSTRAINT DF_core_rules_approver_ids');
            }
            $this->addSql('ALTER TABLE core_rules DROP COLUMN approver_ids');
        }
        if ($this->hasColumn('core_rules', 'need_approval', $mssql)) {
            if ($mssql) {
                $this->addSql('ALTER TABLE core_rules DROP CONSTRAINT DF_core_rules_need_approval');
            }
            $this->addSql('ALTER TABLE core_rules DROP COLUMN need_approval');
        }
    }

    private function hasTable(string $table, bool $mssql): bool
    {
        $where = $mssql ? 'table_catalog = DB_NAME()' : 'table_schema = DATABASE()';

        return (int) $this->connection->fetchOne("SELECT COUNT(*) FROM information_schema.tables WHERE $where AND table_name = '$table'") > 0;
    }

    private function hasColumn(string $table, string $column, bool $mssql): bool
    {
        $where = $mssql ? 'table_catalog = DB_NAME()' : 'table_schema = DATABASE()';

        return (int) $this->connection->fetchOne(
            "SELECT COUNT(*) FROM information_schema.columns WHERE $where AND table_name = '$table' AND column_name = '$column'"
        ) > 0;
    }
}
