<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The report queue: the table (it had no migration, so new installs lacked it), the reason a run failed, and the
 * lookup indexes of the queue and of the time-spent figures. Every statement is guarded, so it can run again.
 */
final class Version20261127000001 extends AbstractMigration
{
    private const QUEUE = 'learning_report_queue';

    // index => [table, columns]
    private const INDEXES = [
        'idx_report_queue_report' => [self::QUEUE, 'report_id'],
        'idx_tracksession_course_user' => ['learning_tracksession', 'idCourse, idUser'],
    ];

    public function getDescription(): string
    {
        return 'Report queue table, its error_message column and the report lookup indexes';
    }

    public function up(Schema $schema): void
    {
        $mssql = isMssql();
        if (!$this->tableExists(self::QUEUE)) {
            $this->addSql($mssql
                ? 'CREATE TABLE ' . self::QUEUE . " (
                        id INT IDENTITY(1,1) PRIMARY KEY,
                        report_id INT NOT NULL,
                        report_status VARCHAR(20) NOT NULL DEFAULT 'pending' CHECK (report_status IN ('pending', 'processing', 'completed', 'failed')),
                        file_path NVARCHAR(MAX) NULL,
                        error_message NVARCHAR(1000) NULL,
                        created_at DATETIME2 DEFAULT GETDATE(),
                        updated_at DATETIME2 DEFAULT GETDATE()
                    )"
                : 'CREATE TABLE ' . self::QUEUE . " (
                        id INT AUTO_INCREMENT PRIMARY KEY,
                        report_id INT NOT NULL,
                        report_status ENUM('pending', 'processing', 'completed', 'failed') DEFAULT 'pending',
                        file_path TEXT NULL,
                        error_message VARCHAR(1000) NULL,
                        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                    )");
        } elseif (!$this->columnExists(self::QUEUE, 'error_message')) {
            $this->addSql('ALTER TABLE ' . self::QUEUE . ($mssql ? ' ADD error_message NVARCHAR(1000) NULL' : ' ADD COLUMN error_message VARCHAR(1000) NULL'));
        }

        foreach (self::INDEXES as $name => [$table, $columns]) {
            // the queue table may only just be queued for creation above
            if (($table === self::QUEUE || $this->tableExists($table)) && !$this->indexExists($name, $table)) {
                $this->addSql('CREATE INDEX ' . $name . ' ON ' . $table . ' (' . $columns . ')');
            }
        }
    }

    public function down(Schema $schema): void
    {
        foreach (self::INDEXES as $name => [$table]) {
            if ($this->tableExists($table) && $this->indexExists($name, $table)) {
                $this->addSql(isMssql() ? 'DROP INDEX ' . $name . ' ON ' . $table : 'ALTER TABLE ' . $table . ' DROP INDEX ' . $name);
            }
        }
        // the queue table stays: it points to the generated report files
    }

    private function tableExists(string $table): bool
    {
        return (int) $this->connection->fetchOne(isMssql()
            ? "SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = '" . $table . "'"
            : "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $table . "'") > 0;
    }

    private function columnExists(string $table, string $column): bool
    {
        return (int) $this->connection->fetchOne(isMssql()
            ? "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = '" . $table . "' AND COLUMN_NAME = '" . $column . "'"
            : "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $table . "' AND COLUMN_NAME = '" . $column . "'") > 0;
    }

    private function indexExists(string $index, string $table): bool
    {
        return (int) $this->connection->fetchOne(isMssql()
            ? "SELECT COUNT(*) FROM sys.indexes WHERE name = '" . $index . "' AND object_id = OBJECT_ID('" . $table . "')"
            : "SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $table . "' AND INDEX_NAME = '" . $index . "'") > 0;
    }
}
