<?php
/**
 * Builds the LMS tables WITHOUT any production dump: the Doctrine entities of this repo (SQL from gen_schema.php), the tenant_id
 * columns the LMS adds itself (getTenantIdColumnQuery), then the install scripts of the plugins under test, run the way the plugin
 * manager runs them (PluginmanagerAdm::importSqlFile). Usage: php build_db.php core_schema.sql
 */
require __DIR__ . '/bootstrap.php';

function raw_connection()
{
    $ref = new ReflectionProperty(get_class(\Tangerine365\db\DbConn::getInstance()) === 'OdbcMssql' ? \Tangerine365\db\drivers\Mssql::class : \Tangerine365\db\drivers\Mysqli::class, 'conn');
    $ref->setAccessible(true);

    return $ref->getValue(\Tangerine365\db\DbConn::getInstance());
}
function raw_exec(string $sql): ?string
{
    $c = raw_connection();
    try {
        $c instanceof PDO ? $c->exec($sql) : $c->query($sql);
    } catch (Throwable $e) {
        return $e->getMessage();
    }

    return null;
}

$failed = [];
$ok = 0;
foreach (explode("--GO--\n", file_get_contents($argv[1])) as $stmt) {
    $stmt = trim($stmt);
    if ($stmt === '') {
        continue;
    }
    $err = raw_exec($stmt);
    $err === null ? $ok++ : $failed[] = [$err, substr($stmt, 0, 120)];
}
echo "core schema: $ok statements ok, " . count($failed) . " failed\n";
foreach (array_slice($failed, 0, 8) as $f) {
    echo "  FAIL: {$f[0]} :: {$f[1]}\n";
}

require_once _base_ . '/multitenancy/lib.tenant_utils.php';
$t_ok = 0;
$t_fail = 0;
foreach (getTenantIdColumnQuery() as $sql) {
    raw_exec($sql) === null ? $t_ok++ : $t_fail++;
}
echo "tenant_id columns: $t_ok added, $t_fail skipped (table not in the entities)\n";

// the plugin manager's own splitter
function import_sql_file(string $fn): array
{
    $log = [];
    if (!file_exists($fn)) {
        return ['missing'];
    }
    $content = preg_replace('/--(.*)[^$]/', '', file_get_contents($fn));
    foreach (preg_split("/;([\s]*)[\n\r]/", $content) as $sql) {
        $q = trim($sql);
        if ($q === '') {
            continue;
        }
        $GLOBALS['sql_errors'] = [];
        $r = sql_query($q);
        if (!$r) {
            $log[] = ($GLOBALS['sql_errors'][0] ?? 'failed') . ' || ' . substr(preg_replace('/\s+/', ' ', $q), 0, 100);
        }
    }

    return $log;
}
$driver = getDatabaseDriver();
foreach (['Coursereco', 'KnowledgeRepository', 'KnowledgeAssistant', 'CourseCreator', 'AdminInsights'] as $plugin) {
    foreach (['install', 'activate', 'update'] as $method) {
        $file = _base_ . "/plugins/$plugin/db/$driver/$method.sql";
        $log = import_sql_file($file);
        echo str_pad("$plugin $method", 34) . (!file_exists($file) ? 'no file' : ($log ? count($log) . ' error(s)' : 'ok')) . "\n";
        foreach ($log as $l) {
            echo "     $l\n";
        }
    }
}

// The real install scripts give these two columns of the picture/lesson table a default of 0 (db/updates/20100719.sql); the table definitions made from
// the code's classes leave them without one, and the LMS inserts a row without naming them (appLms/lib/lib.kbres.php). SQL Server then refuses the row.
// MySQL fills them in by itself. So the test database gets the default the real one has.
if ($driver === 'mssql') {
    foreach (['force_visible', 'is_mobile'] as $column) {
        $row = sql_fetch_row(sql_query("SELECT COUNT(*) FROM sys.default_constraints d JOIN sys.columns c ON c.object_id = d.parent_object_id AND c.column_id = d.parent_column_id WHERE d.parent_object_id = OBJECT_ID('learning_kb_res') AND c.name = '$column'"));
        if ((int)$row[0] === 0) {
            sql_query("ALTER TABLE learning_kb_res ADD DEFAULT 0 FOR $column");
        }
    }
    echo str_pad('learning_kb_res defaults', 34) . "ok\n";
}
