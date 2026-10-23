<?php
// Admin Insights at scale: how long each report takes on a big site, and what it returns. INVENTED data only.
// Usage (DB_* set): php bench_admin_insights.php [users=20000] [courses=300] [enrolments_per_user=6] [label=run]
// Writes out/bench_<driver>_<label>.json (the timings and a fingerprint of every report) so a run before and a run after a change can be compared.
require __DIR__ . '/harness.php';

use Plugin\AdminInsights\Report\Reports;
use Plugin\AdminInsights\Scope\AdminScope;

$users = (int)($argv[1] ?? 20000);
$courses = (int)($argv[2] ?? 300);
$per = (int)($argv[3] ?? 6);
$label = (string)($argv[4] ?? 'run');
mt_srand(20261014);

wipe();
$mssql = Seed::mssql();
$q = function (string $n) use ($mssql) { return $mssql ? "[$n]" : "`$n`"; };

/** inserts many rows with one statement per chunk; every NOT NULL column that has no default and no value gets the same filler Seed::insert uses */
function bulk(string $table, array $rows, array $fixedIdentity = []): void
{
    global $mssql, $q;
    if (!$rows) { return; }
    $cols = Seed::columns($table);
    $names = [];
    foreach ($cols as $n => $c) {
        if ((int)$c['ident'] === 1 && !array_key_exists($n, $rows[0])) { continue; }
        if (array_key_exists($n, $rows[0]) || (strtoupper($c['nullable']) === 'NO' && $c['d'] === null)) { $names[] = $n; }
    }
    $lit = function ($v) { return $v === null ? 'NULL' : (is_int($v) || is_float($v) ? (string)$v : "'" . str_replace("'", "''", (string)$v) . "'"); };
    $identity = null;
    foreach ($cols as $n => $c) { if ((int)$c['ident'] === 1) { $identity = $n; } }
    $hasId = $identity !== null && in_array($identity, $names, true);
    foreach (array_chunk($rows, 400) as $chunk) {
        $vals = [];
        foreach ($chunk as $r) {
            $one = [];
            foreach ($names as $n) {
                if (array_key_exists($n, $r)) { $one[] = $lit($r[$n]); continue; }
                $t = $cols[$n]['t'];
                $one[] = in_array($t, ['int', 'bigint', 'smallint', 'tinyint', 'bit', 'decimal', 'numeric', 'float', 'double', 'real', 'mediumint'], true) ? '0' : (in_array($t, ['datetime', 'datetime2', 'timestamp', 'date', 'smalldatetime'], true) ? "'2000-01-01 00:00:00'" : "''");
            }
            $vals[] = '(' . implode(',', $one) . ')';
        }
        $sql = "INSERT INTO $table (" . implode(',', array_map($q, $names)) . ') VALUES ' . implode(',', $vals);
        Seed::exec($mssql && $hasId ? "SET IDENTITY_INSERT $table ON; $sql; SET IDENTITY_INSERT $table OFF" : $sql);
    }
}

$t0 = microtime(true);
// users: core_st ids first (identity), then core_user
$base = (int)(Seed::all('SELECT COALESCE(MAX(idst), 0) AS m FROM core_st')[0]['m']);
$sts = [];
for ($i = 1; $i <= $users; ++$i) { $sts[] = ['idst' => $base + $i]; }
bulk('core_st', $sts);
$dates = function (int $from, int $to) { return date('Y-m-d H:i:s', mt_rand($from, $to)); };
$u0 = strtotime('2026-01-01');
$u1 = strtotime('2026-10-13');
$rows = [];
for ($i = 1; $i <= $users; ++$i) {
    $rows[] = ['idst' => $base + $i, 'userid' => "/bench$i", 'firstname' => 'Bench', 'lastname' => 'Learner' . $i, 'valid' => mt_rand(1, 100) <= 95 ? 1 : 0, 'lastenter' => mt_rand(1, 100) <= 15 ? null : $dates($u0, $u1)];
}
bulk('core_user', $rows);
// courses
$cids = [];
$crow = [];
$cbase = (int)(Seed::all('SELECT COALESCE(MAX(idCourse), 0) AS m FROM learning_course')[0]['m']);
for ($i = 1; $i <= $courses; ++$i) {
    $cids[] = $cbase + $i;
    $crow[] = ['idCourse' => $cbase + $i, 'idCategory' => 0, 'code' => "B-$i", 'name' => "Bench course $i", 'status' => 2, 'course_type' => 'elearning', 'create_date' => '2026-01-01 00:00:00', 'can_subscribe' => 0, 'subscribe_method' => 0,
        'date_end' => mt_rand(1, 100) <= 20 ? $dates(strtotime('2026-08-01'), strtotime('2026-12-31')) : null, 'valid_time' => mt_rand(1, 100) <= 30 ? mt_rand(10, 90) : 0];
}
bulk('learning_course', $crow);
// enrolments: $per courses per learner, distinct
$erow = [];
for ($i = 1; $i <= $users; ++$i) {
    $mine = array_rand(array_flip($cids), min($per, $courses));
    foreach ((array)$mine as $c) {
        $r = mt_rand(1, 100);
        $status = $r <= 40 ? 2 : ($r <= 75 ? 1 : 0);
        $inscr = $dates(strtotime('2026-03-01'), strtotime('2026-10-12'));
        $first = $status > 0 || mt_rand(1, 100) <= 10 ? $dates(strtotime($inscr), strtotime('2026-10-13')) : null;
        $erow[] = ['edition_id' => 0, 'idUser' => $base + $i, 'idCourse' => $c, 'level' => 3, 'status' => $status, 'waiting' => mt_rand(1, 100) <= 2 ? 1 : 0, 'date_inscr' => $inscr, 'date_first_access' => $first,
            'date_complete' => $status === 2 ? $dates(strtotime($inscr), strtotime('2026-10-13')) : null,
            'date_expire_validity' => mt_rand(1, 100) <= 25 ? $dates(strtotime('2026-07-01'), strtotime('2027-03-01')) : null];
    }
}
bulk('learning_courseuser', $erow);
$seedTime = microtime(true) - $t0;
fwrite(STDERR, sprintf("seeded %d learners, %d courses, %d enrolments in %.1fs\n", $users, $courses, count($erow), $seedTime));

set_tenant(null);
set_user($base + 1, ADMIN_GROUP_GODADMIN);
$reports = ['overdue' => ['days' => 0], 'due_soon' => ['days' => 30], 'not_started' => ['days' => 14], 'expiring' => ['days' => 30], 'inactive' => ['days' => 60], 'never_logged_in' => [], 'completions' => ['period' => 'this_month'],
    'enrolments' => ['period' => 'this_month'], 'completion_rate' => []];
$out = ['users' => $users, 'courses' => $courses, 'enrolments' => count($erow), 'driver' => getDatabaseDriver(), 'reports' => []];
foreach ($reports as $name => $params) {
    $times = [];
    $res = null;
    for ($k = 0; $k < 3; ++$k) {
        $t = microtime(true);
        $res = (new Reports(new AdminScope()))->run($name, $params + ['days' => 0, 'course' => 0, 'period' => 'this_month'], TODAY, 200);
        $times[] = microtime(true) - $t;
    }
    sort($times);
    $out['reports'][$name] = ['seconds' => round($times[1], 3), 'total' => $res['total'], 'shown' => count($res['rows']), 'notes' => $res['notes'], 'summary' => $res['summary'], 'fingerprint' => md5(json_encode($res['rows']))];
    fwrite(STDERR, sprintf("%-16s %7.3fs  total=%-6d shown=%-4d %s\n", $name, $times[1], $res['total'], count($res['rows']), $res['notes'] ? '(' . $res['notes'][0] . ')' : ''));
}
file_put_contents(__DIR__ . "/out/bench_{$out['driver']}_$label.json", json_encode($out, JSON_PRETTY_PRINT));
