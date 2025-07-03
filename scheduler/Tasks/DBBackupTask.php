<?php

class DBBackupTask extends AbstractTask {
     protected int $intervalMinutes = 90;
    protected int $maxRetries = 2;
    public function getName(): string {
        return "Database Backup Task";
    }

    public function isDue(DateTime $now): bool {
        return ($now->getTimestamp() - $this->lastRunTimestamp) >= ($this->intervalMinutes * 60);
    }

    public function run(): array {
        require_once dirname(__DIR__,2) . '/cron/cron.dbbackup.php';
        echo "Database Backup Task running...";
        $this->lastRunTimestamp = time();
        $backupWithCommand = backupWithCommand();
        $response=[];
       if (!$backupWithCommand['status']) {
            if ($dbtype === 'mysql' || $dbtype === 'mysqli') {
                echo "here";
                return processMysqlBackup();
            } elseif ($dbtype === 'mssql') {
                echo "thhh";
                return processMssqlBackup();
            } else {
                addLog("Unsupported database type: " . $dbtype, true);
                $response['status'] = false;
                $response['message'] = "Unsupported database type: " . $dbtype;
            }
        }
        else{
            cleanupOldBackups();
        }
        // return $response;
    }
}
