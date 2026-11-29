<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Removes the old "Proctoring" plugin, replaced by ProctorPro: its tables, the two columns it added to the
 * test tables, and everything it registered (settings, menu, admin permission, routes, translations, the
 * merge task and the plugin row). Its recordings in files/appLms/proctoring are not touched here.
 * Every statement is guarded, so it can run again and on installs that never had the plugin.
 */
final class Version20261118000001 extends AbstractMigration
{
    private const PLUGIN = "(SELECT plugin_id FROM core_plugin WHERE name = 'Proctoring')";
    private const ROLES = "(SELECT idst FROM core_role WHERE roleid LIKE '/lms/admin/proctoring/%')";

    public function getDescription(): string
    {
        return 'Remove the old Proctoring plugin (replaced by ProctorPro): tables, test columns and registrations';
    }

    public function up(Schema $schema): void
    {
        $mssql = getDatabaseDriver() != 'mysqli';

        if ($this->hasTable('core_plugin', $mssql)) {
            $this->addSql('DELETE FROM core_lang_translation WHERE id_text IN (SELECT id_text FROM core_lang_text WHERE plugin_id = ' . self::PLUGIN . ')');
            $this->addSql('DELETE FROM core_lang_text WHERE plugin_id = ' . self::PLUGIN);
            $this->addSql('DELETE FROM core_menu_under WHERE idMenu IN (SELECT idMenu FROM core_menu WHERE idPlugin = ' . self::PLUGIN . ')');
            $this->addSql('DELETE FROM core_menu WHERE idPlugin = ' . self::PLUGIN);
        }
        $this->addSql('DELETE FROM core_role_members WHERE idst IN ' . self::ROLES);
        $this->addSql('DELETE FROM core_st WHERE idst IN ' . self::ROLES);
        $this->addSql("DELETE FROM core_role WHERE roleid LIKE '/lms/admin/proctoring/%'");
        $this->addSql("DELETE FROM core_requests WHERE name = 'proctoring'"); // ProctorPro's routes are named 'proctorpro'
        $this->addSql("DELETE FROM core_setting WHERE pack = 'Proctoring'");
        if ($this->hasTable('core_scheduler_tasks', $mssql)) {
            $this->addSql("DELETE FROM core_scheduler_tasks WHERE task_name = 'Proctoring Merge Task'");
        }
        $this->addSql("DELETE FROM core_plugin WHERE name = 'Proctoring'");

        foreach (['proctoring_violations', 'core_chunk_path'] as $table) {
            if ($this->hasTable($table, $mssql)) {
                $this->addSql("DROP TABLE $table");
            }
        }
        foreach (['learning_test' => 'enable_proctoring', 'learning_testtrack' => 'proctoring_video_path'] as $table => $column) {
            if (!$this->hasColumn($table, $column, $mssql)) {
                continue;
            }
            if ($mssql) { // a column with a DEFAULT has a generated constraint that must go first
                $this->addSql("DECLARE @c NVARCHAR(256);
                    SELECT @c = d.name FROM sys.default_constraints d
                        JOIN sys.columns c ON c.default_object_id = d.object_id
                        WHERE d.parent_object_id = OBJECT_ID('$table') AND c.name = '$column';
                    IF @c IS NOT NULL EXEC('ALTER TABLE $table DROP CONSTRAINT ' + @c)");
            }
            $this->addSql("ALTER TABLE $table DROP COLUMN $column");
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('The old Proctoring plugin and its data cannot be restored.');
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
