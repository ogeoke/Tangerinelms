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
        if ($backupWithCommand['status'] == false) {
            if ($GLOBALS['dbtype'] === 'mysql' || $GLOBALS['dbtype'] === 'mysqli') {
                return processMysqlBackup();
            } elseif ($GLOBALS['dbtype'] === 'mssql') {
                return processMssqlBackup();
            } else {
                addLog("Unsupported database type: " . $GLOBALS['dbtype'], true);
                $response['status'] = false;
                $response['message'] = "Unsupported database type: " . $GLOBALS['dbtype'];
                return $response;
            }
        }
        else{
            cleanupOldBackups();
            return $backupWithCommand;
        }
    }
}
