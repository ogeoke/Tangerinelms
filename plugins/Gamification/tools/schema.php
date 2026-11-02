<?php

/*
 * Gamification schema check / recovery, run from the LMS root on the server:
 *
 *   php plugins/Gamification/tools/schema.php check
 *       Lists every learning_gamification_* table, its row count, and
 *       whether it is a version of this plugin's schema. Changes nothing.
 *
 *   php plugins/Gamification/tools/schema.php describe
 *       Read-only report for diagnosing an existing database: every
 *       learning_gamification_* table with its row count, verdict and
 *       differences, its definition (SHOW CREATE TABLE on MySQL / MariaDB,
 *       the column list on SQL Server) and up to 5 sample rows; the plugin's
 *       Plugin Manager row; and the quarantine plan (names it would use,
 *       tables it would leave alone). Changes nothing.
 *
 *   php plugins/Gamification/tools/schema.php quarantine --confirm
 *       Renames (never drops) every INCOMPATIBLE table to
 *       gmf_legacy_<yyyymmddhhmmss>_<name>, so the plugin can then be
 *       installed from the Plugin Manager. Compatible tables (an earlier
 *       version of this plugin) are left alone - the installer upgrades them.
 *
 * Use quarantine only after checking the row counts: it is meant for
 * development / test databases holding tables from another Gamification
 * schema (or a failed installation). Renamed tables keep all their data and
 * can be inspected, migrated by hand, or dropped later by a DBA.
 * See Docs/gamification-plan.md, "Installation, upgrade and recovery".
 */

if (PHP_SAPI !== 'cli') {
    exit('Command line only.');
}

define('IN_TANGERINE365', true);
define('_deeppath_', '');
$root = dirname(__DIR__, 3);
require $root . '/base.php';
require _lib_ . '/lib.bootstrap.php';
Boot::init(BOOT_UTILITY);
while (ob_get_level() > 0) {
    ob_end_flush();
}
require_once dirname(__DIR__) . '/src/bootstrap.php';

use Plugin\Gamification\Install\SchemaInstaller;

$command = $argv[1] ?? 'check';
$installer = SchemaInstaller::forLms();
$conn = \Tangerine365\db\DbConn::getInstance();

$count = static function (string $table) use ($conn): string {
    $result = $conn->query('SELECT COUNT(*) FROM ' . $table);
    if ($result === false) {
        return '?';
    }
    $row = $conn->fetch_row($result);
    return (string)($row[0] ?? '?');
};

$tables = $installer->existingTables();
sort($tables);
$problems = $installer->check();
$bad = array_flip($installer->incompatibleTables());

if ($command === 'check') {
    if ($tables === []) {
        echo "No learning_gamification_* tables: a clean install will create them.\n";
        exit(0);
    }
    foreach ($tables as $table) {
        printf("%-50s %8s rows  %s\n", $table, $count($table), isset($bad[$table]) ? 'INCOMPATIBLE' : 'ok');
    }
    if ($problems === []) {
        echo "\nEvery existing table is a version of this plugin's schema; install / update will upgrade it in place.\n";
        exit(0);
    }
    echo "\nDifferences:\n  - " . implode("\n  - ", $problems) . "\n";
    echo "\nThe installer refuses to run over these tables. On a database whose Gamification data is not needed,\n"
        . "rename them out of the way with:  php plugins/Gamification/tools/schema.php quarantine --confirm\n";
    exit(1);
}

if ($command === 'describe') {
    $rows = static function (string $sql) use ($conn): array {
        $result = $conn->query($sql);
        if ($result === false) {
            return [['error' => (string)$conn->error()]];
        }
        $out = [];
        while (($row = $conn->fetch_assoc($result)) !== false && $row !== null) {
            $out[] = $row;
        }
        return $out;
    };
    $mssql = $conn instanceof \Tangerine365\db\drivers\Mssql;
    echo "Gamification schema report (read-only) - " . date('Y-m-d H:i:s') . ' - ' . ($mssql ? 'SQL Server' : 'MySQL/MariaDB') . "\n";
    echo 'This plugin version expects schema fingerprint ' . $installer->fingerprint() . "; recorded marker: ";
    $marker = in_array('learning_gamification_settings', $tables, true) ? $rows("SELECT setting_value FROM learning_gamification_settings WHERE tenant_id IS NULL AND setting_key = '" . SchemaInstaller::MARKER . "'") : [];
    echo json_encode($marker) . "\n";
    $prefixFw = class_exists(\Tangerine365\lib\Get::class) ? (string)\Tangerine365\lib\Get::cfg('prefix_fw', 'core') : 'core';
    echo "Plugin Manager row: " . json_encode($rows("SELECT name, version, active, core FROM {$prefixFw}_plugin WHERE name = 'Gamification'")) . "\n";
    if ($tables === []) {
        echo "\nNo learning_gamification_* tables.\n";
        exit(0);
    }
    $byTable = [];
    foreach ($problems as $problem) {
        if (preg_match('/^(\w+): (.*)$/', $problem, $m)) {
            $byTable[$m[1]][] = $m[2];
        }
    }
    foreach ($tables as $table) {
        $known = isset(\Plugin\Gamification\Install\CanonicalSchema::TABLES[substr($table, strlen(\Plugin\Gamification\Install\CanonicalSchema::PREFIX))]);
        $verdict = isset($bad[$table]) ? 'INCOMPATIBLE' : ($known ? 'compatible (this schema or an earlier version of it)' : 'not part of this schema (ignored by the installer)');
        echo "\n==================== $table\nrows: " . $count($table) . "\nverdict: $verdict\n";
        foreach ($byTable[$table] ?? [] as $what) {
            echo "  - $what\n";
        }
        if ($mssql) {
            echo "columns:\n";
            foreach ($rows("SELECT COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, IS_NULLABLE, COLUMN_DEFAULT FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = '$table' ORDER BY ORDINAL_POSITION") as $c) {
                echo '  ' . implode(' | ', array_map('strval', $c)) . "\n";
            }
        } else {
            $create = $rows("SHOW CREATE TABLE $table");
            echo (string)(array_values($create[0] ?? [])[1] ?? json_encode($create)) . ";\n";
        }
        echo "sample rows (up to 5):\n";
        foreach ($rows(($mssql ? "SELECT TOP 5 * FROM $table" : "SELECT * FROM $table LIMIT 5")) as $r) {
            echo '  ' . json_encode($r, JSON_UNESCAPED_UNICODE) . "\n";
        }
    }
    echo "\n==================== quarantine plan (NOT executed)\n";
    if ($bad === []) {
        echo "Nothing would be renamed.\n";
    } else {
        foreach (array_keys($bad) as $table) {
            printf("  would rename %-45s (%s rows) -> gmf_legacy_<yyyymmddhhmmss>_%s\n", $table, $count($table), substr($table, strlen(\Plugin\Gamification\Install\CanonicalSchema::PREFIX)));
        }
        $keep = array_diff($tables, array_keys($bad));
        echo 'Left untouched: ' . ($keep === [] ? '(none)' : implode(', ', $keep)) . "\n";
        echo "Command: php plugins/Gamification/tools/schema.php quarantine --confirm\n";
    }
    exit(0);
}

if ($command === 'quarantine') {
    if ($bad === []) {
        echo "Nothing to do: no incompatible learning_gamification_* table.\n";
        exit(0);
    }
    if (!in_array('--confirm', $argv, true)) {
        $stamp = date('YmdHis');
        foreach (array_keys($bad) as $table) {
            printf("would rename %-45s (%s rows) -> gmf_legacy_%s_%s\n", $table, $count($table), $stamp, substr($table, strlen(\Plugin\Gamification\Install\CanonicalSchema::PREFIX)));
        }
        $keep = array_diff($tables, array_keys($bad));
        echo 'Left untouched: ' . ($keep === [] ? '(none)' : implode(', ', $keep)) . "\nRe-run with --confirm to rename them (nothing is dropped; the stamp is the time of that run).\n";
        exit(1);
    }
    foreach ($installer->quarantine(array_keys($bad), date('YmdHis')) as $old => $new) {
        echo "$old -> $new\n";
    }
    echo "Done. Install Gamification from the Plugin Manager (if it is listed as installed after a failed attempt, uninstall it first).\n";
    exit(0);
}

fwrite(STDERR, "Usage: php plugins/Gamification/tools/schema.php check | describe | quarantine [--confirm]\n");
exit(2);
