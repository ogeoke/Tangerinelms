<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Plugin installer provenance.
 *
 * core_plugin.installed_by = core_user.idst of the authenticated administrator who
 * originally installed/registered the plugin; NULL when that is not recorded
 * (existing rows, core/seeded plugins, installs without an authenticated LMS user).
 *
 * Signed INT to match core_user.idst. No foreign key: core_* tables do not use FKs
 * to core_user, and the plugin row must stay valid if the installer account is deleted.
 *
 * Idempotent: column and index are only created when missing.
 */
final class Version20261005000001 extends AbstractMigration
{
    private const TABLE = 'core_plugin';
    private const COLUMN = 'installed_by';
    private const INDEX = 'idx_core_plugin_installed_by';

    public function getDescription(): string
    {
        return 'Add core_plugin.installed_by (installer idst) with index';
    }

    public function up(Schema $schema): void
    {
        $create = 'CREATE INDEX ' . self::INDEX . ' ON ' . self::TABLE . ' (' . self::COLUMN . ')';
        if (isMssql()) {
            // Self-guarded, so the generated script can be run any number of times; EXEC makes the index
            // statement compile after the column exists when everything runs as one batch.
            $this->addSql("IF COL_LENGTH('" . self::TABLE . "', '" . self::COLUMN . "') IS NULL ALTER TABLE " . self::TABLE . ' ADD ' . self::COLUMN . ' INT NULL');
            $this->addSql("IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = '" . self::INDEX . "' AND object_id = OBJECT_ID('" . self::TABLE . "')) EXEC('" . $create . "')");
            return;
        }
        if (!$this->columnExists()) {
            $this->addSql('ALTER TABLE ' . self::TABLE . ' ADD COLUMN ' . self::COLUMN . ' INT NULL DEFAULT NULL');
        }
        if (!$this->indexExists()) {
            $this->addSql($create);
        }
    }

    public function down(Schema $schema): void
    {
        if ($this->indexExists()) {
            $this->addSql(isMssql()
                ? 'DROP INDEX ' . self::INDEX . ' ON ' . self::TABLE
                : 'ALTER TABLE ' . self::TABLE . ' DROP INDEX ' . self::INDEX);
        }
        if ($this->columnExists()) {
            $this->addSql('ALTER TABLE ' . self::TABLE . ' DROP COLUMN ' . self::COLUMN);
        }
    }

    private function columnExists(): bool
    {
        $sql = isMssql()
            ? "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = '" . self::TABLE . "' AND COLUMN_NAME = '" . self::COLUMN . "'"
            : "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . self::TABLE . "' AND COLUMN_NAME = '" . self::COLUMN . "'";

        return (int)$this->connection->fetchOne($sql) > 0;
    }

    private function indexExists(): bool
    {
        $sql = isMssql()
            ? "SELECT COUNT(*) FROM sys.indexes WHERE name = '" . self::INDEX . "' AND object_id = OBJECT_ID('" . self::TABLE . "')"
            : "SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . self::TABLE . "' AND INDEX_NAME = '" . self::INDEX . "'";

        return (int)$this->connection->fetchOne($sql) > 0;
    }
}
