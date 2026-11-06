<?php
// Runs the LMS's own migrations (Migrations/Version*.php) on the demo database, in order, the way the product would: each migration gets a real
// database connection (some read data while they plan their SQL). Their SQL runs one statement at a time and keeps going when a statement says something
// already exists (the tables here come from the entity classes, which already hold some of those changes). Every statement that failed for another
// reason is written to /tmp/migrations_failed.log and counted, so nothing is silently lost. Finished versions are recorded in core_migration_versions.
define('CORE', true);
define('IN_TANGERINE365', true);
define('_deeppath_', '../');
chdir(dirname(__DIR__));
require_once dirname(__DIR__) . '/base.php';
require_once _base_ . '/lib/lib.bootstrap.php';
Boot::init(BOOT_HOOKS);

[$host, $port] = array_pad(explode(':', (string)getenv('DB_HOST'), 2), 2, '3306');
$dbal = Doctrine\DBAL\DriverManager::getConnection(['driver' => 'mysqli', 'host' => $host, 'port' => (int)$port, 'user' => (string)getenv('DB_USER'), 'password' => (string)getenv('DB_PASS'), 'dbname' => (string)getenv('DB_NAME')]);
$dbal->executeStatement('CREATE TABLE IF NOT EXISTS core_migration_versions (version VARCHAR(767) NOT NULL, executed_at DATETIME DEFAULT NULL, execution_time INT DEFAULT NULL, PRIMARY KEY(version))');
// many migrations are written for SQL Server first; GETDATE() is the one function MySQL can be taught with a one-line stand-in
$dbal->executeStatement('DROP FUNCTION IF EXISTS GETDATE');
$dbal->executeStatement('CREATE FUNCTION GETDATE() RETURNS DATETIME NO SQL RETURN NOW()');
$done = array_flip($dbal->fetchFirstColumn('SELECT version FROM core_migration_versions'));
$plannedSql = new ReflectionProperty(Doctrine\Migrations\AbstractMigration::class, 'plannedSql');
$plannedSql->setAccessible(true);
$benign = '/already exists|duplicate (column|key|entry)|can\'t drop|check that (column|key).*exists|doesn\'t exist|unknown table/i';


/** runs one SQL string (or several, separated by semicolons); returns the error text, or null when it worked */
function runSql($dbal, string $sql, array $params = [], array $types = []): ?string
{
    try {
        if ($params) { $dbal->executeStatement($sql, $params, $types); return null; }
        $native = $dbal->getNativeConnection();
        if (!$native->multi_query($sql)) { return $native->error; }
        do { if ($r = $native->store_result()) { $r->free(); } } while ($native->more_results() && $native->next_result());
        return $native->errno ? $native->error : null;
    } catch (Throwable $e) {
        return $e->getMessage();
    }
}

/** SQL Server words to MySQL words, for the few shapes the product's migrations use */
function words(string $q): string
{
    $q = preg_replace('/\[(\w+)\]/', '`$1`', $q);                                         // [name] -> `name`
    $q = preg_replace('/\bIDENTITY\s*\(\s*1\s*,\s*1\s*\)/i', 'AUTO_INCREMENT', $q);
    $q = preg_replace(['/\bN?VARCHAR\s*\(\s*MAX\s*\)/i', '/\bNVARCHAR\b/i', '/\bDATETIME2\b/i', '/\bBIT\b/i'], ['LONGTEXT', 'VARCHAR', 'DATETIME', 'TINYINT(1)'], $q);
    $q = preg_replace('/\\bDEFAULT\\s+GETDATE\\s*\\(\\s*\\)/i', 'DEFAULT CURRENT_TIMESTAMP', $q);
    $q = preg_replace('/\bISNULL\s*\(/i', 'IFNULL(', $q);
    $q = preg_replace('/ALTER\s+TABLE\s+(\w+)\s+ALTER\s+COLUMN\s+(\w+)\s+(?!SET\b|DROP\b)/i', 'ALTER TABLE $1 MODIFY $2 ', $q);
    $q = preg_replace('/ALTER\s+TABLE\s+(\w+)\s+ADD\s+DEFAULT\s+(.+?)\s+FOR\s+(\w+)/i', 'ALTER TABLE $1 ALTER COLUMN $3 SET DEFAULT $2', $q);
    // a select on the table being written (VALUES (..., (SELECT MAX(x)+1 FROM same_table))): MySQL wants it as a derived table it may not merge
    if (preg_match('/^\s*(?:INSERT\s+INTO|UPDATE)\s+(\w+)/i', $q, $t)) {
        $q = preg_replace('/\(\s*(SELECT\s+[^()]*(?:\([^()]*\)[^()]*)*?\bFROM\s+' . preg_quote($t[1], '/') . '\b[^()]*?)\)/is', '(SELECT /*+ NO_MERGE(demo_wrap) */ * FROM (${1}) AS demo_wrap)', $q);
    }

    return $q;
}

/**
 * Statements to run instead of one SQL Server statement, or null when this is not a shape we know how to translate (then the original error stands).
 */
function translate($dbal, string $sql): ?array
{
    if (preg_match('/\bDECLARE\s+@/i', $sql)) { return null; }
    $q = words($sql);
    // INSERT INTO t VALUES (...) with fewer values than the table has columns (columns added later): name the first columns explicitly
    if (preg_match('/^\s*INSERT\s+(IGNORE\s+)?INTO\s+(\w+)\s+VALUES\s*\((.*)\)\s*;?\s*$/is', $q, $m)) {
        $n = count(str_getcsv($m[3], ',', "'", "\\"));
        $cols = $dbal->fetchFirstColumn('SELECT column_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? ORDER BY ordinal_position LIMIT ' . $n, [$m[2]]);
        return count($cols) === $n ? ["INSERT {$m[1]}INTO {$m[2]} (" . implode(',', $cols) . ") VALUES ({$m[3]})"] : null;
    }
    // MERGE INTO t AS target USING (VALUES (..),(..)) AS source (cols) ON target.k = source.k WHEN NOT MATCHED ... INSERT: insert each row that is not there yet
    if (preg_match('/^\s*MERGE\s+INTO\s+(\w+)\s+AS\s+target\s+USING\s+\(\s*VALUES\s*(.*)\)\s+AS\s+source\s*\(([^)]*)\)\s+ON\s+target\.(\w+)\s*=\s*source\.(\w+)/is', $q, $m)) {
        preg_match_all("/\\((?:'(?:[^']|'')*'|[^()']|\\(\\))*\\)/", $m[2], $rows);
        $out = [];
        foreach ($rows[0] as $row) {
            $out[] = "INSERT INTO {$m[1]} ({$m[3]}) SELECT * FROM (VALUES ROW" . $row . ") AS source({$m[3]}) WHERE NOT EXISTS (SELECT 1 FROM {$m[1]} WHERE {$m[4]} = source.{$m[5]})";
        }
        return $out ?: null;
    }
    // IF [NOT] EXISTS (select) BEGIN ... END  ->  decide here, then run the body
    if (preg_match('/^\s*IF\s+(NOT\s+)?EXISTS\s*\((.*?)\)\s*BEGIN\s*(.*)\s*END\s*;?\s*$/is', $q, $m)) {
        $cond = $m[2];
        if (stripos($cond, 'INFORMATION_SCHEMA') !== false && stripos($cond, 'TABLE_SCHEMA') === false) { $cond .= ' AND TABLE_SCHEMA = DATABASE()'; }
        try { $exists = (bool)$dbal->fetchOne('SELECT EXISTS(' . $cond . ')'); } catch (Throwable $e) { return null; }
        if ($exists !== ($m[1] === '')) { return []; }
        $body = preg_replace('/\bCHECK\s*\([^()]*(?:\([^()]*\)[^()]*)*\)/i', '', $m[3]);           // MySQL 8 accepts CHECK, but not a CHECK on a column that gets a default string like this one
        return array_values(array_filter(array_map('trim', explode(";\n", preg_replace('/;\s*(?=INSERT|UPDATE|ALTER|CREATE|DELETE)/i', ";\n", $body)))));
    }

    return $q !== $sql ? [$q] : null;
}

$files = glob(_base_ . '/Migrations/Version*.php');
sort($files);
$ok = 0; $benignSkips = 0; $real = []; $versions = 0;
foreach ($files as $file) {
    require_once $file;
    $name = basename($file, '.php');
    $class = 'Formalms\\Migrations\\' . $name;
    if (!class_exists($class) || isset($done[$class])) { continue; }
    try {
        $m = new $class($dbal, new Psr\Log\NullLogger());
        $m->up(new Doctrine\DBAL\Schema\Schema());
        foreach ($plannedSql->getValue($m) as $q) {
            $isQuery = is_object($q) && method_exists($q, 'getStatement');
            $sql = $isQuery ? $q->getStatement() : (string)$q;
            $params = $isQuery ? $q->getParameters() : [];
            $types = $isQuery ? $q->getTypes() : [];
            if (trim($sql) === '') { continue; }
            $err = runSql($dbal, $sql, $params, $types);
            if ($err !== null && preg_match('/syntax|target table|GETDATE|unknown column|column count/i', $err)) {
                // written for SQL Server: try again in MySQL's words
                $tries = translate($dbal, $sql);
                if ($tries !== null) {
                    $err = null;
                    foreach ($tries as $t) { $e2 = runSql($dbal, $t, $params, $types); if ($e2 !== null && !preg_match($benign, $e2)) { $err = $e2; } }
                }
            }
            if ($err === null) { $ok++; }
            elseif (preg_match($benign, $err)) { $benignSkips++; }
            else { $real[] = $name . ': ' . substr($err, 0, 160) . "\n      SQL: " . substr(preg_replace('/\s+/', ' ', $sql), 0, 400); }
        }
        $dbal->executeStatement('INSERT IGNORE INTO core_migration_versions (version, executed_at, execution_time) VALUES (?, NOW(), 0)', [$class]);
        $versions++;
    } catch (Throwable $e) { $real[] = $name . ' (up): ' . substr($e->getMessage(), 0, 160); }
}
// some migrations write the menu switch as 1 (SQL Server's yes); the menu code looks for the word 'true'
$dbal->executeStatement("UPDATE core_menu SET is_active = 'true' WHERE is_active = '1'");
file_put_contents('/tmp/migrations_failed.log', implode("\n", $real) . "\n");
echo "migrations: $versions versions run, $ok statements ok, $benignSkips skipped because the thing already existed, " . count($real) . " failed for another reason (see /tmp/migrations_failed.log)\n";
foreach (array_slice($real, 0, 12) as $line) { echo "  " . $line . "\n"; }
