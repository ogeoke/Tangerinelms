<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Course Reminder: intervals for one course. The interval table gets "course_id" (empty = the default intervals shared by all courses, as before) and a
 * course gets "reminders_custom" (0 = it uses the default intervals, 1 = it uses its own). Nothing is done where the plugin was never installed or the
 * columns are already there.
 */
final class Version20261030000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Course Reminder: intervals per course (learning_course_reminders_interval.course_id, learning_course.reminders_custom)';
    }

    public function up(Schema $schema): void
    {
        $mssql = getDatabaseDriver() != 'mysqli';
        if (!$this->hasColumn('learning_course_reminders_interval', 'id', $mssql)) {
            return;
        }
        if (!$this->hasColumn('learning_course_reminders_interval', 'course_id', $mssql)) {
            $this->addSql($mssql
                ? 'ALTER TABLE learning_course_reminders_interval ADD course_id INT NULL'
                : 'ALTER TABLE learning_course_reminders_interval ADD COLUMN course_id INT NULL');
        }
        if (!$this->hasColumn('learning_course', 'reminders_custom', $mssql)) {
            $this->addSql($mssql
                ? 'ALTER TABLE learning_course ADD reminders_custom INT NOT NULL CONSTRAINT DF_reminders_custom DEFAULT 0'
                : 'ALTER TABLE learning_course ADD COLUMN reminders_custom INT NOT NULL DEFAULT 0');
        }
    }

    public function down(Schema $schema): void
    {
        $mssql = getDatabaseDriver() != 'mysqli';
        if ($this->hasColumn('learning_course_reminders_interval', 'course_id', $mssql)) {
            $this->addSql('DELETE FROM learning_course_reminders_interval WHERE course_id IS NOT NULL');
            $this->addSql('ALTER TABLE learning_course_reminders_interval DROP COLUMN course_id');
        }
        if ($this->hasColumn('learning_course', 'reminders_custom', $mssql)) {
            if ($mssql) {
                $this->addSql('ALTER TABLE learning_course DROP CONSTRAINT DF_reminders_custom');
            }
            $this->addSql('ALTER TABLE learning_course DROP COLUMN reminders_custom');
        }
    }

    private function hasColumn(string $table, string $column, bool $mssql): bool
    {
        $where = $mssql ? 'table_catalog = DB_NAME()' : 'table_schema = DATABASE()';

        return (int) $this->connection->fetchOne(
            "SELECT COUNT(*) FROM information_schema.columns WHERE $where AND table_name = '$table' AND column_name = '$column'"
        ) > 0;
    }
}
