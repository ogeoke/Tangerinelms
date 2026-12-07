<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Default courses: when the base Super Administrator takes a course off the default list or deletes it, the tenants'
 * copies can be removed after a notice. learning_course.source_course_id links a tenant's copy to the base default course
 * it was copied from (set by CourseDuplicator from now on). The copies made before are linked here by their code, only
 * where that is unambiguous: one base course with the code, and one course with it in the tenant; the others stay unlinked
 * and are never removed with the base course. learning_course_tenant_removal holds those removals until the Tenant Course
 * Removal Task (hourly) deletes the copies that are due (see appLms/lib/lib.tenantcourseremoval.php). The notice to the
 * tenant administrators is an Event Manager event with its mail template, added here: the database layer rewrites square
 * brackets in the statements it runs at runtime, so the [course] placeholders must not be written by it. Guarded, so it
 * can run again.
 */
final class Version20261202000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Default courses: learning_course.source_course_id, learning_course_tenant_removal and the Tenant Course Removal Task';
    }

    public function up(Schema $schema): void
    {
        $mssql = getDatabaseDriver() != 'mysqli';
        defined('IN_TANGERINE365') || define('IN_TANGERINE365', true);
        require_once dirname(__DIR__) . '/lib/lib.plugineventnotifier.php';
        require_once dirname(__DIR__) . '/appLms/lib/lib.tenantcourseremoval.php';
        foreach (\PluginEventNotifier::registrationSql(\TenantCourseRemoval::event(), $mssql) as $sql) {
            $this->addSql($sql);
        }
        if (!$this->hasColumn('learning_course', 'source_course_id', $mssql)) {
            $this->addSql($mssql ? 'ALTER TABLE learning_course ADD source_course_id INT NULL' : 'ALTER TABLE learning_course ADD COLUMN source_course_id INT NULL');
            $this->addSql('CREATE INDEX idx_course_source ON learning_course (source_course_id)');
        }
        $base = "SELECT code, MIN(idCourse) AS id FROM learning_course WHERE tenant_id IS NULL AND code <> '' GROUP BY code HAVING COUNT(*) = 1";
        $single = 'SELECT tenant_id, code FROM learning_course WHERE tenant_id > 0 GROUP BY tenant_id, code HAVING COUNT(*) = 1';
        $this->addSql($mssql
            ? "UPDATE t SET source_course_id = b.id FROM learning_course t JOIN ($base) b ON b.code = t.code JOIN ($single) u ON u.tenant_id = t.tenant_id AND u.code = t.code WHERE t.tenant_id > 0 AND t.source_course_id IS NULL"
            : "UPDATE learning_course t JOIN ($base) b ON b.code = t.code JOIN ($single) u ON u.tenant_id = t.tenant_id AND u.code = t.code SET t.source_course_id = b.id WHERE t.tenant_id > 0 AND t.source_course_id IS NULL");
        if (!$this->hasTable('learning_course_tenant_removal', $mssql)) {
            $this->addSql($mssql
                ? 'CREATE TABLE learning_course_tenant_removal (id INT IDENTITY(1,1) PRIMARY KEY, id_course INT NOT NULL, tenant_id INT NOT NULL,'
                . " course_name NVARCHAR(255) NOT NULL DEFAULT '', remove_at DATETIME NOT NULL, created_by INT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL, done_at DATETIME NULL)"
                : 'CREATE TABLE learning_course_tenant_removal (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, id_course INT NOT NULL, tenant_id INT NOT NULL,'
                . " course_name VARCHAR(255) NOT NULL DEFAULT '', remove_at DATETIME NOT NULL, created_by INT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL, done_at DATETIME NULL,"
                . ' KEY idx_course_tenant_removal_due (done_at, remove_at))');
        }
        if ($this->hasTable('core_scheduler_tasks', $mssql)) {
            $this->addSql("INSERT INTO core_scheduler_tasks (task_name, enabled, interval_minutes)
                SELECT 'Tenant Course Removal Task', 1, 60 WHERE NOT EXISTS (SELECT 1 FROM core_scheduler_tasks WHERE task_name = 'Tenant Course Removal Task')");
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM core_event_consumer_class WHERE idClass IN (SELECT idClass FROM core_event_class WHERE class = 'DefaultCourseTenantRemoval')");
        $this->addSql("DELETE FROM core_event_manager WHERE idClass IN (SELECT idClass FROM core_event_class WHERE class = 'DefaultCourseTenantRemoval')");
        $this->addSql("DELETE FROM core_event_class WHERE class = 'DefaultCourseTenantRemoval'");
        $this->addSql("DELETE FROM core_mail_templates WHERE emailCode = '_DEFAULT_COURSE_TENANT_REMOVAL_TEXT'");
        $this->addSql("DELETE FROM core_scheduler_tasks WHERE task_name = 'Tenant Course Removal Task'");
        $this->addSql('DROP TABLE IF EXISTS learning_course_tenant_removal');
        $this->addSql('DROP INDEX idx_course_source ON learning_course');
        $this->addSql('ALTER TABLE learning_course DROP COLUMN source_course_id');
    }

    private function hasTable(string $table, bool $mssql): bool
    {
        $where = $mssql ? 'table_catalog = DB_NAME()' : 'table_schema = DATABASE()';

        return (int) $this->connection->fetchOne("SELECT COUNT(*) FROM information_schema.tables WHERE $where AND table_name = '$table'") > 0;
    }

    private function hasColumn(string $table, string $column, bool $mssql): bool
    {
        $where = $mssql ? 'table_catalog = DB_NAME()' : 'table_schema = DATABASE()';

        return (int) $this->connection->fetchOne("SELECT COUNT(*) FROM information_schema.columns WHERE $where AND table_name = '$table' AND column_name = '$column'") > 0;
    }
}
