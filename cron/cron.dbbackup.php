<?php
if(!defined('CORE')){
    define('CORE', true);
}
if(!defined('IN_TANGERINE365')){
    define('IN_TANGERINE365', true);
}
if(!defined('_deeppath_')){
    define('_deeppath_', '../');
}

require_once dirname(__DIR__, 1) . '/base.php';

// Initialize
require_once _base_ . '/lib/lib.bootstrap.php';
Boot::init(BOOT_HOOKS);

// Other initializations
require_once _adm_ . '/lib/lib.permission.php';

$roleid = '/admin/view';
$GLOBALS['user_roles'][$roleid] = true;
$roleid = '/admin/view_all';
Lang::set('english');

// Database configurations
$GLOBALS['dbtype'] = \Tangerine365\lib\Get::cfg('db_type') ?: ($cfg['db_type'] ?? false);
$GLOBALS['dbhost'] = \Tangerine365\lib\Get::cfg('db_host') ?: ($cfg['db_host'] ?? false);
$GLOBALS['dbuser'] = \Tangerine365\lib\Get::cfg('db_user') ?: ($cfg['db_user'] ?? false);
$GLOBALS['dbpass'] = \Tangerine365\lib\Get::cfg('db_pass') ?: ($cfg['db_pass'] ?? false);
$GLOBALS['dbname'] = \Tangerine365\lib\Get::cfg('db_name') ?: ($cfg['db_name'] ?? false);
// Dumps hold the whole database: set BACKUP_PATH in .env (or backup_path in config.php) to a folder outside the
// web root. The default db/backups is blocked by .htaccess/web.config and gets its own deny files below.
$GLOBALS['backup_path'] = rtrim((string) (\EnvUtil::getEnv('BACKUP_PATH') ?: \Tangerine365\lib\Get::cfg('backup_path', _base_ . '/db/backups')), '/\\') . '/';
const DB_BACKUPS_TO_KEEP = 3;
if (!function_exists('addLog')) {
    function addLog($message, $echo = false)
    {
        $logFile = 'backup.log';
        $timestamp = date('[Y-m-d H:i:s] ');
        $logMessage = $timestamp . $message . "\n";
        file_put_contents($GLOBALS['backup_path'] . $logFile, $logMessage, FILE_APPEND);
    }
}

if (!is_dir($GLOBALS['backup_path'])) {
    if (!mkdir($GLOBALS['backup_path'], 0777, true)) {
        addLog("Error: Failed to create backup directory at {$GLOBALS['backup_path']}",true);
        die();
    }
} elseif (!is_writable($GLOBALS['backup_path'])) {
    addLog("Error: Backup directory is not writable: {$GLOBALS['backup_path']}",true);
    die();
}

// a backup folder inside the web root must never be served, whatever the server config says
if (strpos(realpath($GLOBALS['backup_path']) . '/', realpath(_base_) . '/') === 0) {
    if (!is_file($GLOBALS['backup_path'] . '.htaccess')) {
        file_put_contents($GLOBALS['backup_path'] . '.htaccess', "Require all denied\n<IfModule !mod_authz_core.c>\n  Order Allow,Deny\n  Deny from all\n</IfModule>\n");
    }
    if (!is_file($GLOBALS['backup_path'] . 'web.config')) {
        file_put_contents($GLOBALS['backup_path'] . 'web.config', "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n");
    }
}

if (!function_exists('backupFileName')) {
    /** db_driver_date_time.ext: SQL Server's native backup is a .bak file, every other dump is .sql */
    function backupFileName(string $extension = 'sql'): string
    {
        return $GLOBALS['backup_path'] . $GLOBALS['dbname'] . '_' . strtolower($GLOBALS['dbtype']) . '_' . date('Y-m-d_H-i-s') . '.' . $extension;
    }
}

if (!function_exists('runBackupTool')) {
    /**
     * Run a dump tool without a shell; the password goes through the environment so it never shows in the process list.
     * Returns [exit code, output].
     */
    function runBackupTool(array $command, array $env): array
    {
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, array_merge(getenv(), $env));
        if (!is_resource($process)) {
            return [1, 'Unable to start ' . $command[0]];
        }
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), trim($output)];
    }
}

if (!function_exists('backupWithCommand')) {
    function backupWithCommand()
    {
        $dbtype = $GLOBALS['dbtype'];
        $dbname = $GLOBALS['dbname'];
        $response = ['success' => false, 'message' => 'Error processing request'];
        $isMysql = $dbtype === 'mysql' || $dbtype === 'mysqli';
        $backupFile = backupFileName($isMysql ? 'sql' : 'bak');
        try {
            if (!$isMysql && $dbtype !== 'mssql') {
                throw new Exception("Unsupported database type: " . $dbtype);
            }
            $tool = $isMysql ? 'mysqldump' : 'sqlcmd';
            exec((strtoupper(substr(PHP_OS, 0, 3)) === 'WIN' ? 'where ' : 'which ') . $tool, $cmdOutput, $cmdReturn);
            if ($cmdReturn !== 0 || empty($cmdOutput)) {
                throw new Exception("Required command-line tool not found: " . $tool);
            }

            if ($isMysql) {
                // --result-file instead of a shell redirect: no shell, and no empty file left behind on failure
                [$code, $output] = runBackupTool(
                    ['mysqldump', '--host=' . $GLOBALS['dbhost'], '--user=' . $GLOBALS['dbuser'], '--result-file=' . $backupFile, $dbname],
                    ['MYSQL_PWD' => (string) $GLOBALS['dbpass']]
                );
            } else {
                // BACKUP DATABASE writes on the SQL Server machine; -b makes sqlcmd exit non-zero when it fails
                $target = str_replace("'", "''", $backupFile);
                [$code, $output] = runBackupTool(
                    ['sqlcmd', '-S', $GLOBALS['dbhost'], '-U', $GLOBALS['dbuser'], '-b', '-Q', "BACKUP DATABASE [$dbname] TO DISK = N'$target' WITH INIT"],
                    ['SQLCMDPASSWORD' => (string) $GLOBALS['dbpass']]
                );
            }

            if ($code !== 0) {
                throw new Exception("Backup failed for database: {$dbname} using command line. Command output: " . $output);
            }
            if ($isMysql && (!is_file($backupFile) || filesize($backupFile) === 0)) {
                throw new Exception("Backup failed for database: {$dbname}: mysqldump wrote an empty file");
            }

            addLog("Backup successful for database: {$dbname}", true);
            cleanupOldBackups();
            $response['success'] = true;
            $response['message'] = "Backup successful for database: {$dbname}";
        } catch (Exception $e) {
            if (is_file($backupFile)) {
                unlink($backupFile);
            }
            addLog("Error: " . $e->getMessage(), true);
            $response['message'] = $e->getMessage();
        }

        return $response;
    }
}

if (!function_exists('processMysqlBackup')) {
    function processMysqlBackup()
    {
        $dbtype = $GLOBALS['dbtype'];
        $backuppath = $GLOBALS['backup_path'];
        $dbhost = $GLOBALS['dbhost'];
        $dbname = $GLOBALS['dbname'];
        $response = ['success' => false, 'message' => 'Error processing request'];
        $backupFile = backupFileName();
        $handle = fopen($backupFile, 'w');

        if (!$handle) {
            $error = error_get_last();
            addLog("Error: Unable to open file for writing: {$backupFile}. PHP Error: " . ($error['message'] ?? 'Unknown'), true);
            return $response;
        }

        try {
            $header = "-- phpMyAdmin SQL Dump\n";
            $header .= "-- Version 5.2.1\n";
            $header .= "-- https://www.phpmyadmin.net/\n";
            $header .= "--\n";
            $header .= "-- Host: {$dbhost}\n";
            $header .= "-- Generation Time: " . date('M d, Y \a\t h:i A') . "\n";
            $header .= "-- Server version: " . sql_fetch_array(sql_query("SELECT VERSION()"))[0] . "\n";
            $header .= "-- PHP Version: " . phpversion() . "\n\n";
            $header .= "SET SQL_MODE = \"NO_AUTO_VALUE_ON_ZERO\";\n";
            $header .= "START TRANSACTION;\n";
            $header .= "SET time_zone = \"+00:00\";\n\n";
            $header .= "--\n-- Database: `{$dbname}`\n--\n\n";

            fwrite($handle, $header);

            $res = sql_query("SHOW TABLES");
            if (!$res || sql_num_rows($res) === 0) {
                throw new Exception("No tables found in database: {$dbname}");
            }

            $totalTables = 0;
            $successfulBackups = 0;
            $failedBackups = 0;

            while ($row = sql_fetch_array($res)) {
                $table = $row[0];
                $totalTables++;

                $createTableRes = sql_query("SHOW CREATE TABLE `$table`");
                if (!$createTableRes || sql_num_rows($createTableRes) === 0) {
                    $failedBackups++;
                    continue;
                }

                $createTableRow = sql_fetch_array($createTableRes);
                $createTableSQL = "-- --------------------------------------------------------\n\n";
                $createTableSQL .= "-- Table structure for table `$table`\n--\n";
                $createTableSQL .= $createTableRow[1] . ";\n\n";

                if (fwrite($handle, $createTableSQL) === false) {
                    $failedBackups++;
                    continue;
                }

                $dataRes = sql_query("SELECT * FROM `$table`");
                if ($dataRes && sql_num_rows($dataRes) > 0) {
                    $columnsRes = sql_query("SHOW COLUMNS FROM `$table`");
                    $columns = [];
                    while ($colRow = sql_fetch_array($columnsRes)) {
                        $columns[] = "`" . $colRow[0] . "`";
                    }
                    $columnsList = implode(", ", $columns);

                    fwrite($handle, "-- Dumping data for table `$table`\n--\n");

                    $insertSQL = "INSERT INTO `$table` ($columnsList) VALUES\n";
                    $rows = [];

                    while ($dataRow = sql_fetch_array($dataRes)) {
                        $values = [];
                        foreach ($columns as $colName) {
                            $colKey = trim($colName, "`");
                            $value = isset($dataRow[$colKey]) ? "'" . sanitizeData($dataRow[$colKey]) . "'" : "NULL";
                            $values[] = $value;
                        }

                        $rows[] = "(" . implode(", ", $values) . ")";
                    }

                    if (!empty($rows)) {
                        $insertSQL .= implode(",\n", $rows) . ";\n\n";
                        fwrite($handle, $insertSQL);
                    }
                }

                $successfulBackups++;
            }

            fwrite($handle, "COMMIT;\n");
        } catch (Throwable $e) {
            if (is_resource($handle)) {
                fclose($handle);
            }
            unlink($backupFile);
            addLog("Error: " . $e->getMessage());
            $response['message'] = $e->getMessage();
            return $response;
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }

        cleanupOldBackups();
        addLog("Backup completed for database: {$dbname}. Total tables: {$totalTables}, Successful: {$successfulBackups}, Failed: {$failedBackups}", true);
        $response['success'] = true;
        $response['message'] = "Backup completed for database: {$dbname}. Total tables: {$totalTables}, Successful: {$successfulBackups}, Failed: {$failedBackups}";
        return $response;
    }
}

if (!function_exists('processMssqlBackup')) {
    function processMssqlBackup()
    {
        global $dbtype, $backuppath, $dbname;
        $dbtype = $GLOBALS['dbtype'];
        $backuppath = $GLOBALS['backup_path'];
        $dbname = $GLOBALS['dbname'];
        $response = ['success' => false, 'message' => 'Error processing request'];
        $totalTables = $successfulBackups = $failedBackups = 0;
        try {
            $backupFile = backupFileName();
            $handle = fopen($backupFile, 'w');

            if (!$handle) {
                $error = error_get_last();
                addLog("Error: Unable to open file for writing: {$backupFile}. PHP Error: " . ($error['message'] ?? 'Unknown'), true);
                return $response;
            }

            fwrite($handle, "-- MSSQL Database Backup\n-- Database: `{$dbname}`\n-- Generated on: " . date('Y-m-d H:i:s') . "\n\nSET XACT_ABORT ON;\nBEGIN TRANSACTION;\n\n");

            $res = sql_query("SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_TYPE = 'BASE TABLE'");
            if (!$res || sql_num_rows($res) === 0) {
                throw new Exception("No tables found in database: {$dbname}");
            }

            $totalTables = 0;
            $successfulBackups = 0;
            $failedBackups = 0;

            while ($row = sql_fetch_array($res)) {
                $table = $row['TABLE_NAME'];
                $totalTables++;

                try {
                    $columnsRes = sql_query("SELECT COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, COLUMNPROPERTY(object_id(TABLE_NAME), COLUMN_NAME, 'IsIdentity') AS IsIdentity FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = '$table'");
                    if (!$columnsRes) {
                        throw new Exception("Failed to fetch columns for table: $table");
                    }

                    $columns = [];
                    $binaryColumns = [];
                    $identityColumn = false;
                    $createTableSQL = "CREATE TABLE [$table] (\n";

                    while ($column = sql_fetch_array($columnsRes)) {
                        $colName = "[{$column['COLUMN_NAME']}]";
                        $dataType = strtoupper($column['DATA_TYPE']);
                        $colDef = "    $colName";

                        if (!empty($column['IsIdentity']) && $column['IsIdentity'] == 1) {
                            $identityColumn = true;
                        }

                        if (in_array($dataType, ['VARBINARY', 'BINARY', 'IMAGE'])) {
                            $binaryColumns[] = $column['COLUMN_NAME'];
                        }

                        if ($dataType == 'DATETIME2') {
                            $colDef .= " DATETIME2(7)";
                        } elseif ($dataType == 'TEXT') {
                            $colDef .= " VARCHAR(MAX)";
                        } elseif ($dataType == 'NTEXT') {
                            $colDef .= " NVARCHAR(MAX)";
                        } elseif ($dataType == 'VARBINARY') {
                            $colDef .= " VARBINARY(MAX)";
                        } else {
                            $colDef .= " {$dataType}";

                            if (!is_null($column['CHARACTER_MAXIMUM_LENGTH']) && $column['CHARACTER_MAXIMUM_LENGTH'] > -1) {
                                $charLength = $column['CHARACTER_MAXIMUM_LENGTH'];

                                if (($dataType == 'VARCHAR' || $dataType == 'NVARCHAR') && (empty($charLength) || $charLength <= 0)) {
                                    $charLength = "MAX";
                                }

                                if (($dataType == 'VARCHAR' && $charLength > 8000) || ($dataType == 'NVARCHAR' && $charLength > 4000)) {
                                    $colDef .= "(MAX)";
                                } else {
                                    $colDef .= "({$charLength})";
                                }
                            } else {
                                if ($dataType == 'VARCHAR' || $dataType == 'NVARCHAR') {
                                    $colDef .= "(MAX)";
                                }
                            }
                        }

                        if (!empty($column['IsIdentity']) && $column['IsIdentity'] == 1) {
                            $colDef .= " IDENTITY(1,1)";
                        }

                        $columns[] = $colDef;
                    }

                    $createTableSQL .= implode(",\n", $columns) . "\n);\n\n";
                    fwrite($handle, $createTableSQL);

                    if ($identityColumn) {
                        fwrite($handle, "SET IDENTITY_INSERT [$table] ON;\n");
                    }

                    $dataRes = sql_query("SELECT * FROM [$table]");
                    if ($dataRes && sql_num_rows($dataRes) > 0) {
                        fwrite($handle, "-- Dumping data for table `$table`\n");

                        $columnsRes = sql_query("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = '$table'");
                        $columnNames = [];
                        while ($colRow = sql_fetch_array($columnsRes)) {
                            $columnNames[] = "[" . $colRow['COLUMN_NAME'] . "]";
                        }
                        $columnsList = implode(", ", $columnNames);

                        while ($dataRow = sql_fetch_array($dataRes)) {
                            $values = [];
                            foreach ($columnNames as $colName) {
                                $colKey = trim($colName, "[]");

                                if (isset($dataRow[$colKey])) {
                                    if (in_array($colKey, $binaryColumns)) {
                                        $value = "CONVERT(VARBINARY(MAX), 0x" . bin2hex($dataRow[$colKey]) . ")";
                                    } else {
                                        $value = "'" . sanitizeData($dataRow[$colKey]) . "'";
                                    }
                                } else {
                                    $value = "NULL";
                                }

                                $values[] = $value;
                            }


                            if (count($columnNames) == count($values)) {
                                $insertSQL = "INSERT INTO [$table] ($columnsList) VALUES (" . implode(", ", $values) . ");\n";
                                fwrite($handle, $insertSQL);
                            } else {
                                throw new Exception("Column count mismatch for table: $table");
                            }
                        }
                    }

                    if ($identityColumn) {
                        fwrite($handle, "SET IDENTITY_INSERT [$table] OFF;\n");
                    }

                    fwrite($handle, "\n\n");
                    $successfulBackups++;
                } catch (Exception $tableError) {
                    $failedBackups++;
                }
            }

            fwrite($handle, "COMMIT;\n");
            fclose($handle);
        } catch (Throwable $e) {
            if (isset($handle) && is_resource($handle)) {
                fclose($handle);
            }
            if (isset($backupFile) && is_file($backupFile)) {
                unlink($backupFile);
            }
            addLog("Error: " . $e->getMessage(), true);
            $response['message'] = $e->getMessage();
            return $response;
        }

        cleanupOldBackups();
        addLog("Backup completed for database: {$dbname}. Total tables: {$totalTables}, Successful: {$successfulBackups}, Failed: {$failedBackups}", true);
        $response['success'] = true;
        $response['message'] = "Backup completed for database: {$dbname}. Total tables: {$totalTables}, Successful: {$successfulBackups}, Failed: {$failedBackups}";
        return $response;
    }
}

if (!function_exists('cleanupOldBackups')) {
    /** Keep the newest DB_BACKUPS_TO_KEEP backups of this database; empty files from failed runs always go. */
    function cleanupOldBackups()
    {
        $prefix = $GLOBALS['backup_path'] . $GLOBALS['dbname'] . '_' . strtolower($GLOBALS['dbtype']) . '_';
        $files = array_merge(glob($prefix . '*.sql') ?: [], glob($prefix . '*.bak') ?: []);

        $kept = [];
        foreach ($files as $file) {
            clearstatcache(true, $file);
            if (filesize($file) === 0) {
                unlink($file);
            } else {
                $kept[] = $file;
            }
        }
        // the date and time in the name sort in creation order, unlike mtime after a copy or restore
        rsort($kept, SORT_STRING);
        foreach (array_slice($kept, DB_BACKUPS_TO_KEEP) as $file) {
            unlink($file);
            addLog("Deleted old backup: " . basename($file), true);
        }
    }
}

