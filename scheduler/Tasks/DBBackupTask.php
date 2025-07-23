<?php

class DBBackupTask extends AbstractTask {
    protected int $intervalMinutes = 10080; //(Weekly)
    public function getName(): string {
        return "Database Backup Task";
    }

    public function run(): array {
        require_once dirname(__DIR__,2) . '/cron/cron.dbbackup.php';
        $response = $backupWithCommand = backupWithCommand();
        if ($response['success'] == false) {
            if ($GLOBALS['dbtype'] === 'mysql' || $GLOBALS['dbtype'] === 'mysqli') {
                $response = processMysqlBackup();
            } elseif ($GLOBALS['dbtype'] === 'mssql') {
                $response = processMssqlBackup();
            } else {
                addLog("Unsupported database type: " . $GLOBALS['dbtype'], true);
                $response['success'] = false;
                $response['message'] = "Unsupported database type: " . $GLOBALS['dbtype'];
            }
        }
        else{
            cleanupOldBackups();
        }

        $this->lastRunTimestamp = time();
        $this->logLastRunTimestamp();

        return $response;
    }
}
