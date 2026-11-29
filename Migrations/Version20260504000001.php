<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Create scheduler tasks configuration table
 */
final class Version20260504000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create core_scheduler_tasks table for managing task configurations';
    }

    public function up(Schema $schema): void
    {
        $dbDriver = getDatabaseDriver();
        
        if ($dbDriver == 'mysqli') {
            $this->addSql("
                CREATE TABLE IF NOT EXISTS core_scheduler_tasks (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    task_name VARCHAR(255) NOT NULL UNIQUE,
                    enabled TINYINT DEFAULT 1,
                    interval_minutes INT DEFAULT NULL,
                    description LONGTEXT NULL,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");

            // Insert default tasks
            $this->insertDefaultTasksMySQL();
        } elseif ($dbDriver == 'mssql') {
            $this->addSql("
                IF NOT EXISTS (SELECT * FROM sysobjects WHERE name='core_scheduler_tasks' AND xtype='U')
                CREATE TABLE core_scheduler_tasks (
                    id INT IDENTITY(1,1) PRIMARY KEY,
                    task_name NVARCHAR(255) NOT NULL UNIQUE,
                    enabled BIT DEFAULT 1,
                    interval_minutes INT DEFAULT NULL,
                    description NVARCHAR(MAX) NULL,
                    created_at DATETIME DEFAULT GETDATE(),
                    updated_at DATETIME DEFAULT GETDATE()
                )
            ");

            // Insert default tasks for MSSQL
            $this->insertDefaultTasksMSSQL();
        }
    }

    public function down(Schema $schema): void
    {
        $dbDriver = getDatabaseDriver();
        
        if ($dbDriver == 'mysqli') {
            $this->addSql("DROP TABLE IF EXISTS core_scheduler_tasks");
        } elseif ($dbDriver == 'mssql') {
            $this->addSql("
                IF EXISTS (SELECT * FROM sysobjects WHERE name='core_scheduler_tasks' AND xtype='U')
                DROP TABLE core_scheduler_tasks
            ");
        }
    }

    private function insertDefaultTasksMySQL(): void
    {
        $tasks = [
            ['task_name' => 'Proctoring Merge Task', 'interval_minutes' => 5],
            ['task_name' => 'Report Generation Task', 'interval_minutes' => 1],
            ['task_name' => 'Email Dispatch Task', 'interval_minutes' => 1],
            ['task_name' => 'Inactive User Lock Task', 'interval_minutes' => 1440],
            ['task_name' => 'Subscription Maintenance Task', 'interval_minutes' => 1440],
            ['task_name' => 'Database Backup Task', 'interval_minutes' => 10080],
        ];

        foreach ($tasks as $task) {
            $taskName = addslashes($task['task_name']);
            $interval = $task['interval_minutes'];
            $this->addSql(
                "INSERT IGNORE INTO core_scheduler_tasks (task_name, enabled, interval_minutes) 
                 VALUES ('$taskName', 1, $interval)"
            );
        }
    }

    private function insertDefaultTasksMSSQL(): void
    {
        $tasks = [
            ['task_name' => 'Proctoring Merge Task', 'interval_minutes' => 5],
            ['task_name' => 'Report Generation Task', 'interval_minutes' => 1],
            ['task_name' => 'Email Dispatch Task', 'interval_minutes' => 1],
            ['task_name' => 'Inactive User Lock Task', 'interval_minutes' => 1440],
            ['task_name' => 'Subscription Maintenance Task', 'interval_minutes' => 1440],
            ['task_name' => 'Database Backup Task', 'interval_minutes' => 10080],
        ];

        foreach ($tasks as $task) {
            $taskName = addslashes($task['task_name']);
            $interval = $task['interval_minutes'];
            $this->addSql(
                "IF NOT EXISTS (SELECT 1 FROM core_scheduler_tasks WHERE task_name = '$taskName')
                 INSERT INTO core_scheduler_tasks (task_name, enabled, interval_minutes) 
                 VALUES ('$taskName', 1, $interval)"
            );
        }
    }
}



